<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Settlements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Cards\AcquirerCancellationHandler;
use App\Domains\Finance\Application\Actions\CorporateCards\CorporateCardRefundHandler;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\ReverseFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Engine\ReverseLaterAdjustmentsAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Data\Settlements\ReverseSettlementData;
use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Devolução registrada por engano: desfaz o dinheiro, o abatimento e o lançamento contrário, sempre juntos. */
final readonly class ReverseRefundAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
        private RunFinancialSubmissionAction $submit,
        private LockFinancialResourcesAction $lock,
        private ReverseFinancialOperationAction $reverse,
        private ReverseLaterAdjustmentsAction $reverseAdjustments,
        private UndoSettlementAction $undo,
        private EnsureFinancialBalancesAction $ensureBalances,
        private AcquirerCancellationHandler $cancellation,
        private CorporateCardRefundHandler $corporate,
        private CardPositionQuery $position,
    ) {}

    /** @return array<string,mixed> */
    public function execute(
        ReverseSettlementData $data,
        AccessNode $node,
        EntryDirection $direction,
        int $entryId,
        int $operationId,
    ): array {
        $this->authorize->execute($direction, 'reverse', $node);
        $payload = ['entry' => $entryId, 'operation' => $operationId, 'reason' => $data->reason, 'version' => $data->version,
            'adjustments' => $data->withAdjustments];

        return $this->submit->execute($node->accountId, $data->submissionKey, 'reverse-refund', $payload,
            function (int $submissionId) use ($data, $node, $direction, $entryId, $operationId): array {
                $context = $this->findContext->require($node->accountId);
                $entry = FinancialEntry::lockVersion($context->companyId, $direction, $entryId, $data->version);
                // O estorno parte sempre do título: só ele desfaz o abatimento junto e confere a permissão do lado certo.
                abort_if($entry->origin === 'refund', 404);
                $entry->ensureNotRenegotiated();
                $refunds = FinancialEntry::query()->where('refund_of_entry_id', $entry->id)->orderBy('id')->lockForUpdate()
                    ->get()->keyBy('id');
                $operation = FinancialOperation::query()->where('company_id', $context->companyId)
                    ->where('kind', OperationKind::Refund)->findOrFail($operationId);
                $settlements = DB::table('financial_settlements')->where('operation_id', $operation->id)
                    ->whereIn('entry_id', [$entry->id, ...$refunds->keys()])->orderBy('id')->get();
                abort_if($settlements->isEmpty(), 404);
                $this->undo->ensureNotUndone($entry->id, $settlements->pluck('entry_id')->all());

                $this->ensureUnpaid($refunds->only($settlements->pluck('entry_id')->all())->modelKeys(), $operation->id);
                $this->lock->execute($context, [$operationId], withAdjustments: $data->withAdjustments);
                $payments = DB::table('financial_settlement_payments')->whereIn('settlement_id', $settlements->pluck('id'))
                    ->orderBy('id')->get(['id', 'financial_account_id']);
                foreach ($payments as $payment) {
                    $this->corporate->ensureReversible((int) $payment->id);
                }
                $reversal = $this->reverse->execute(
                    $context,
                    $operation,
                    $data->reason,
                    $data->acknowledged || $data->withAdjustments,
                    checkBalances: false,
                    submissionId: $submissionId,
                );
                foreach ($settlements as $settlement) {
                    $this->undo->mirror($settlement, $reversal, $data->reason);
                    $refund = $refunds->get($settlement->entry_id);
                    if ($refund !== null) {
                        $refund->cancel('Devolução estornada: '.mb_substr($data->reason, 0, 470), (int) Auth::id());
                        $refund->saveOrFail();
                    }
                }
                foreach ($payments as $payment) {
                    $this->cancellation->reversed((int) $payment->id, $reversal->id);
                    $this->corporate->reversed((int) $payment->id, $reversal->id);
                }
                $this->position->ensure(array_values($payments->pluck('financial_account_id')->filter()->map(intval(...))->all()));
                $adjustments = $data->withAdjustments
                    ? $this->reverseAdjustments->execute($context, $reversal, $data->reason, $submissionId) : [];
                $this->ensureBalances->execute([$reversal->id, ...$adjustments]);

                $entry->version++;
                $entry->saveOrFail();
                $entry->bringToTop();
                AuditLog::record('financial-entry', $entry->id, $entry->account_id, 'refund-reversed', $entry->auditLabel(), [
                    'reversed' => ['label' => 'Operação estornada', 'before' => null, 'after' => (string) $operation->number],
                    'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $data->reason],
                ], $entry->company_id);

                return ['operation_id' => $reversal->id, 'entry_id' => $entry->id];
            });
    }

    /**
     * O que foi pago ou descontado depois continua valendo: precisa sair primeiro.
     *
     * @param  array<array-key,mixed>  $refundIds
     */
    private function ensureUnpaid(array $refundIds, int $operationId): void
    {
        $later = DB::table('financial_settlements as settlement')
            ->join('financial_operations as operation', 'operation.id', '=', 'settlement.operation_id')
            ->join('financial_entries as entry', 'entry.id', '=', 'settlement.entry_id')
            ->whereIn('settlement.entry_id', $refundIds)->where('settlement.operation_id', '<>', $operationId)
            ->whereNull('settlement.reverses_settlement_id')
            ->whereNotExists(fn ($query) => $query->from('financial_settlements as reversal')
                ->whereColumn('reversal.reverses_settlement_id', 'settlement.id'))
            ->orderBy('operation.id')->first(['operation.kind', 'operation.number', 'entry.number as entry_number']);
        if ($later !== null) {
            throw ValidationException::withMessages([
                '_form' => $later->kind === OperationKind::CardClearing->value
                    ? "A operadora já descontou esta devolução no depósito {$later->number}. Estorne o depósito antes."
                    : "A devolução, lançamento {$later->entry_number}, já teve pagamento. Estorne o pagamento dela antes.",
            ]);
        }
    }
}
