<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\ReverseFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Engine\ReverseLaterAdjustmentsAction;
use App\Domains\Finance\Application\Actions\Settlements\UndoSettlementAction;
use App\Domains\Finance\Application\Data\Cards\ReverseCardOperationData;
use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Illuminate\Support\Facades\DB;

/** Estorna o pagamento de uma ou mais faturas, ao desfazer o faturamento. */
final readonly class ReverseCardBillPaymentAction
{
    public function __construct(
        private LockFinancialResourcesAction $lock,
        private ReverseFinancialOperationAction $reverse,
        private UndoSettlementAction $undo,
        private ReverseLaterAdjustmentsAction $reverseAdjustments,
        private EnsureFinancialBalancesAction $ensureBalances,
        private CardPositionQuery $position,
    ) {}

    /** Grava o estorno. Interna: quem chama autoriza e abre a transação. */
    public function record(
        FinanceContext $context,
        ReverseCardOperationData $data,
        int $operationId,
        int $submissionId,
        ?FinancialEntry $entry,
    ): int {
        $operation = FinancialOperation::query()->where('company_id', $context->companyId)
            ->where('kind', OperationKind::CardBillPayment)->findOrFail($operationId);
        $this->lock->execute($context, [$operation->id], withAdjustments: $data->withAdjustments);
        $acknowledged = $data->acknowledged || $data->withAdjustments;
        // Faturas anteriores ao título foram pagas sem baixa.
        $reversal = $entry === null
            ? $this->reverse->execute($context, $operation, $data->reason, $acknowledged, checkBalances: false, submissionId: $submissionId)
            : $this->undo->execute(
                $context,
                $entry,
                $operation->id,
                $data->reason,
                $acknowledged,
                checkBalances: false,
                submissionId: $submissionId,
                undoingBill: true,
            );
        $adjustments = $data->withAdjustments
            ? $this->reverseAdjustments->execute($context, $reversal, $data->reason, $submissionId) : [];
        $this->ensureBalances->execute([$reversal->id, ...$adjustments]);
        $this->position->ensure(array_values(DB::table('financial_movements')->where('operation_id', $operation->id)
            ->pluck('financial_account_id')->map(intval(...))->all()));
        $this->audit($context, $operation, $data->reason);

        return $reversal->id;
    }

    private function audit(FinanceContext $context, FinancialOperation $operation, string $reason): void
    {
        $fields = [
            'operation' => ['label' => 'Operação estornada', 'before' => null, 'after' => (string) $operation->number],
            'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $reason],
        ];
        $bills = DB::table('corporate_card_bill_payments as payment')
            ->join('corporate_card_bills as bill', 'bill.id', '=', 'payment.bill_id')
            ->where('payment.operation_id', $operation->id)->distinct()->get(['bill.id', 'bill.card_name', 'bill.reference_month']);
        foreach ($bills as $bill) {
            AuditLog::record('card-bill', (int) $bill->id, $context->accountId, 'bill-payment-reversed',
                'Fatura '.CorporateChargeQuery::month($bill->reference_month).' do '.$bill->card_name, $fields, $context->companyId);
        }
    }
}
