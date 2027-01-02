<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\ReverseFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Settlements\UndoSettlementAction;
use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Application\Queries\Cards\ListCardReceivablesQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Desfaz um depósito inteiro: repasses, banco, taxa e estornos descontados voltam juntos. Interna: quem chama autoriza e trava. */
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

    /**
     * O depósito que pagou uma venda estornada não sai enquanto outro já descontou o estorno dela.
     *
     * @param  ?list<int>  $receivableIds  Nulo usa os do depósito desfeito
     */
    public function ensureAdjustmentsCovered(?array $receivableIds = null, ?int $operationId = null): void
    {
        $receivableIds ??= DB::table('card_clearing_items as item')->join('card_clearings as clearing', 'clearing.id', '=', 'item.clearing_id')
            ->where('clearing.operation_id', $operationId)->pluck('item.receivable_id')->all();
        $deposit = ListCardReceivablesQuery::standing('card_clearing_adjustments')
            ->join('card_receivables as receivable', 'receivable.id', '=', 'item.receivable_id')
            ->join('financial_operations as operation', 'operation.id', '=', 'clearing.operation_id')
            ->whereIn('item.receivable_id', $receivableIds)->whereColumn('receivable.adjusted_amount', '>', 'receivable.cleared_amount')
            ->max('operation.number');
        if ($deposit !== null) {
            throw ValidationException::withMessages([
                '_form' => "A operadora já descontou o estorno desta venda no depósito {$deposit}. Desfaça antes a compensação dele.",
            ]);
        }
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
            $entry->cancel('Depósito estornado: '.mb_substr($reason, 0, 470), (int) Auth::id());
            $entry->saveOrFail();
        }
        foreach (DB::table('card_clearing_items')->where('clearing_id', $clearing->id)->orderBy('receivable_id')->get() as $item) {
            $row = DB::table('card_receivables')->where('id', $item->receivable_id)->firstOrFail();
            DB::table('card_receivables')->where('id', $row->id)->update([
                'cleared_amount' => Money::of($row->cleared_amount)->minus(Money::of($item->gross))->decimal(),
                'cleared_fee' => Money::of($row->cleared_fee)->minus(Money::of($item->fee))->decimal(),
            ]);
        }
        foreach (DB::table('card_clearing_adjustments')->where('clearing_id', $clearing->id)->orderBy('receivable_id')->get() as $item) {
            $row = DB::table('card_receivables')->where('id', $item->receivable_id)->firstOrFail();
            DB::table('card_receivables')->where('id', $row->id)
                ->update(['adjusted_amount' => Money::of($row->adjusted_amount)->minus(Money::of($item->amount))->decimal()]);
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
