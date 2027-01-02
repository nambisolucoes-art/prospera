<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\ReverseFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Actions\Settlements\UndoSettlementAction;
use App\Domains\Finance\Domain\Enums\CheckKind;
use App\Domains\Finance\Domain\Enums\CheckOccurrence;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialCheck;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Desfaz a última operação vigente do cheque pelo motor de estorno e o leva à situação anterior. Devolver e Perdido repetem
 * este passo até onde precisam. Interna: quem chama autoriza o cheque e trava.
 */
final readonly class UndoCheckStepAction
{
    public function __construct(
        private ReverseFinancialOperationAction $reverse,
        private UndoSettlementAction $undo,
        private AuthorizeEntryAction $authorize,
        private RecordCheckOccurrenceAction $record,
    ) {}

    /** @return int Operação de estorno */
    public function execute(
        FinanceContext $context,
        FinancialCheck $check,
        string $reason,
        CarbonImmutable $on,
        bool $acknowledged,
        int $submissionId,
    ): int {
        $from = $check->status;
        $column = match ($from) {
            CheckStatus::Cleared => 'clearing_operation_id',
            CheckStatus::Deposited => 'deposit_operation_id',
            default => null,
        };
        if ($column === null) {
            return $this->settlement($context, $check, $reason, $acknowledged, $submissionId);
        }

        $reversal = $this->reverse->execute(
            $context,
            FinancialOperation::query()->whereKey($check->getAttribute($column))->sole(),
            $reason,
            $acknowledged,
            checkBalances: false,
            submissionId: $submissionId,
        );
        $check->setAttribute($column, null);
        if ($from === CheckStatus::Deposited) {
            $check->deposit_account_id = null;
        }
        $to = match (true) {
            $from === CheckStatus::Deposited => CheckStatus::InHand,
            $check->kind === CheckKind::Own => CheckStatus::Issued,
            default => CheckStatus::Deposited,
        };
        $check->moveTo($to, $check->lastIn($to));
        $this->record->execute($check, CheckOccurrence::Reversed, $from, $on, $reversal->id, reason: $reason);

        return $reversal->id;
    }

    /** O executor de cheques da baixa muda a situação e grava a ocorrência. */
    private function settlement(FinanceContext $context, FinancialCheck $check, string $reason, bool $acknowledged, int $submissionId): int
    {
        $settlement = DB::table('financial_settlement_payments as payment')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
            ->where('payment.id', $check->issue_payment_id ?? $check->receipt_payment_id)
            ->firstOrFail(['settlement.entry_id', 'settlement.operation_id', 'settlement.direction']);
        $this->authorize->execute(EntryDirection::from($settlement->direction), 'reverse', AccessNode::tenant($context->accountId));
        $reversal = $this->undo->execute(
            $context,
            FinancialEntry::query()->whereKey($settlement->entry_id)->lockForUpdate()->sole(),
            (int) $settlement->operation_id,
            $reason,
            $acknowledged,
            checkBalances: false,
            submissionId: $submissionId,
        );
        $check->refresh();

        return $reversal->id;
    }
}
