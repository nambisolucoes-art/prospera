<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\ReverseFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Engine\ReverseLaterAdjustmentsAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Cards\ReverseCardOperationData;
use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Estorna um pagamento de fatura, um reembolso do emissor ou uma carga de compras anteriores. */
final readonly class ReverseCorporateOperationAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockFinancialResourcesAction $lock,
        private ReverseFinancialOperationAction $reverse,
        private ReverseLaterAdjustmentsAction $reverseAdjustments,
        private EnsureFinancialBalancesAction $ensureBalances,
        private CardPositionQuery $position,
        private UndoCorporatePurchaseAction $undo,
    ) {}

    /** @return array<string,mixed> */
    public function execute(ReverseCardOperationData $data, AccessNode $node, int $operationId, OperationKind $kind): array
    {
        if ($kind === OperationKind::CardOpening) {
            Gate::authorize('account.card-bills.import', $node);
        } else {
            Gate::authorize('account.card-bills.reverse', $node);
        }
        $payload = ['operation' => $operationId, 'reason' => $data->reason, 'adjustments' => $data->withAdjustments];

        return $this->submit->execute($node->accountId, $data->submissionKey, 'reverse-corporate-operation', $payload,
            function (int $submissionId) use ($data, $node, $operationId, $kind): array {
                $context = $this->findContext->require($node->accountId);
                $operation = FinancialOperation::query()->where('company_id', $context->companyId)
                    ->where('kind', $kind)->findOrFail($operationId);
                $this->lock->execute($context, [$operation->id], withAdjustments: $data->withAdjustments);
                if ($kind === OperationKind::CardOpening) {
                    $this->ensureOpeningFree($operation->id);
                }
                $reversal = $this->reverse->execute(
                    $context,
                    $operation,
                    $data->reason,
                    $data->acknowledged || $data->withAdjustments,
                    checkBalances: false,
                    submissionId: $submissionId,
                );
                if ($kind === OperationKind::CardOpening) {
                    foreach (DB::table('corporate_card_purchases')->where('operation_id', $operation->id)->orderBy('id')->get() as $purchase) {
                        $this->undo->execute($context, $purchase, $reversal->id);
                    }
                }
                $adjustments = $data->withAdjustments
                    ? $this->reverseAdjustments->execute($context, $reversal, $data->reason, $submissionId) : [];
                $this->ensureBalances->execute([$reversal->id, ...$adjustments]);
                $this->position->ensure(array_values(DB::table('financial_movements')->where('operation_id', $operation->id)
                    ->pluck('financial_account_id')->map(intval(...))->all()));
                $this->audit($context, $operation, $data->reason);

                return ['operation_id' => $reversal->id];
            });
    }

    private function ensureOpeningFree(int $operationId): void
    {
        $purchases = DB::table('corporate_card_purchases')->where('operation_id', $operationId)->pluck('id');
        // Carga de maquineta usa a mesma espécie de operação e tem estorno próprio.
        abort_if($purchases->isEmpty(), 404);
        $bills = CorporateChargeQuery::billLabels(
            DB::table('corporate_card_charges')->whereIn('purchase_id', $purchases)->select('id'),
        );
        if ($bills !== []) {
            throw ValidationException::withMessages([
                '_form' => 'Há parcela desta carga em fatura fechada: '.implode(', ', $bills).'. Desfaça o fechamento antes.',
            ]);
        }
    }

    private function audit(FinanceContext $context, FinancialOperation $operation, string $reason): void
    {
        $fields = [
            'operation' => ['label' => 'Operação estornada', 'before' => null, 'after' => (string) $operation->number],
            'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $reason],
        ];
        $bills = DB::table('corporate_card_bill_payments as payment')
            ->join('corporate_card_bills as bill', 'bill.id', '=', 'payment.bill_id')
            ->where('payment.operation_id', $operation->id)->get(['bill.id', 'bill.card_name', 'bill.reference_month']);
        foreach ($bills as $bill) {
            AuditLog::record('card-bill', (int) $bill->id, $context->accountId, 'bill-payment-reversed',
                'Fatura '.CorporateChargeQuery::month($bill->reference_month).' do '.$bill->card_name, $fields, $context->companyId);
        }
        if ($bills->isEmpty()) {
            $purchase = (int) (DB::table('corporate_card_credit_refunds as refund')
                ->join('corporate_card_charges as charge', 'charge.id', '=', 'refund.charge_id')
                ->where('refund.operation_id', $operation->id)->value('charge.purchase_id')
                ?? DB::table('corporate_card_purchases')->where('operation_id', $operation->id)->min('id'));
            AuditLog::record('corporate-purchase', $purchase, $context->accountId, 'clearing-reversed',
                (string) $operation->description, $fields, $context->companyId);
        }
    }
}
