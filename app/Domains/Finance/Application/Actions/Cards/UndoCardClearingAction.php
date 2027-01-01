<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\ReverseFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Settlements\UndoSettlementAction;
use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Desfaz um depósito inteiro: repasses, banco, taxa e devoluções voltam juntos. Interna: quem chama autoriza e trava. */
final readonly class UndoCardClearingAction
{
    public function __construct(
        private ReverseFinancialOperationAction $reverse,
        private UndoSettlementAction $undo,
        private CardPositionQuery $position,
    ) {}

    public function find(FinanceContext $context, int $operationId): FinancialOperation
    {
        return FinancialOperation::query()->where('company_id', $context->companyId)
            ->where('kind', OperationKind::CardClearing)->findOrFail($operationId);
    }

    /** @return list<int> Lançamentos quitados pelo depósito, para travar antes da operação */
    public function entryIds(int $operationId): array
    {
        return array_values(DB::table('financial_settlements')->where('operation_id', $operationId)->orderBy('entry_id')
            ->pluck('entry_id')->map(intval(...))->all());
    }

    public function execute(
        FinanceContext $context,
        FinancialOperation $operation,
        string $reason,
        bool $acknowledged,
        int $submissionId,
    ): FinancialOperation {
        $reversal = $this->reverse->execute($context, $operation, $reason, $acknowledged, checkBalances: false, submissionId: $submissionId);
        $clearing = DB::table('card_clearings')->where('operation_id', $operation->id)->firstOrFail();

        foreach (DB::table('financial_settlements')->where('operation_id', $operation->id)->orderBy('entry_id')->get() as $settlement) {
            $this->undo->mirror($settlement, $reversal, $reason);
            $entry = FinancialEntry::query()->whereKey($settlement->entry_id)->lockForUpdate()->sole();
            if ($entry->id === (int) $clearing->fee_entry_id) {
                $entry->cancel('Depósito estornado: '.mb_substr($reason, 0, 470), (int) Auth::id());
            } else {
                $entry->version++;
                AuditLog::record('financial-entry', $entry->id, $entry->account_id, 'settlement-reversed', $entry->auditLabel(), [
                    'reversed' => ['label' => 'Operação estornada', 'before' => null, 'after' => (string) $operation->number],
                    'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $reason],
                ], $entry->company_id);
            }
            $entry->saveOrFail();
        }
        foreach (DB::table('card_clearing_items')->where('clearing_id', $clearing->id)->orderBy('receivable_id')->get() as $item) {
            $row = DB::table('card_receivables')->where('id', $item->receivable_id)->firstOrFail();
            DB::table('card_receivables')->where('id', $row->id)->update([
                'cleared_amount' => Money::of($row->cleared_amount)->minus(Money::of($item->gross))->decimal(),
                'cleared_fee' => Money::of($row->cleared_fee)->minus(Money::of($item->fee))->decimal(),
            ]);
        }
        $this->position->ensure(array_values(DB::table('financial_movements')->where('operation_id', $operation->id)
            ->pluck('financial_account_id')->map(intval(...))->all()));

        AuditLog::record('card-clearing', $operation->id, $context->accountId, 'clearing-reversed', (string) $operation->description, [
            'deposited' => ['label' => 'Valor depositado', 'before' => Money::of($clearing->deposited)->formatted(), 'after' => null],
            'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $reason],
        ], $context->companyId);

        return $reversal;
    }
}
