<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Settlements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\AssertFinancialPeriodOpenAction;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\PostFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Actions\Entries\ComposeRefundAction;
use App\Domains\Finance\Application\Actions\Entries\RegisterEntryAction;
use App\Domains\Finance\Application\Data\Settlements\CreateRefundData;
use App\Domains\Finance\Application\Queries\Entries\RefundableAmountQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Finance\Domain\ValueObjects\MovementDraft;
use App\Domains\Finance\Domain\ValueObjects\OperationDraft;
use App\Domains\Finance\Domain\ValueObjects\SettlementPayment;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Devolução de dinheiro que de fato ocorreu (plano 005, seção 6.10). Venda cancelada ou reduzida cria o lançamento
 * contrário, já quitado, e pode abater o saldo em aberto. Com a dívida mantida, o saldo da parcela reabre.
 */
final readonly class CreateRefundAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
        private RunFinancialSubmissionAction $submit,
        private AssertFinancialPeriodOpenAction $assertPeriodOpen,
        private PrepareRefundPaymentsAction $prepare,
        private LockFinancialResourcesAction $lock,
        private RefundableAmountQuery $refundable,
        private ComposeRefundAction $compose,
        private RegisterEntryAction $register,
        private PostFinancialOperationAction $post,
        private ApportionSettlementAction $apportion,
        private StoreSettlementAction $store,
        private EnsureFinancialBalancesAction $ensureBalances,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(CreateRefundData $data, AccessNode $node, EntryDirection $direction, int $entryId, array $payload): array
    {
        $this->authorize->execute($direction, 'refund', $node);
        $payload['entry'] = $entryId;

        return $this->submit->execute($node->accountId, $data->submissionKey, 'refund', $payload,
            function (int $submissionId) use ($data, $node, $direction, $entryId): array {
                $context = $this->findContext->require($node->accountId);
                $entry = FinancialEntry::lockVersion($context->companyId, $direction, $entryId, $data->version);
                $entry->ensureActive();
                $entry->ensureNotRenegotiated();
                if ($entry->origin === 'refund' || $entry->origin === 'card_fee') {
                    throw ValidationException::withMessages(['_form' => 'Este lançamento não aceita devolução.']);
                }
                $this->assertPeriodOpen->execute($context, $data->effectiveOn, 'effective_on');
                // As contas financeiras vêm antes do contador na ordem de travas.
                $sales = array_values(array_unique(array_map(intval(...), array_column($data->payments, 'sale_id'))));
                $this->lock->execute($context, [], array_values(array_unique([
                    ...array_map(intval(...), array_column($data->payments, 'financial_account_id')),
                    ...DB::table('card_transactions')->where('company_id', $context->companyId)->whereIn('id', $sales)
                        ->pluck('financial_account_id')->map(intval(...))->all(),
                    ...DB::table('corporate_card_purchases as purchase')->join('corporate_cards as card', 'card.id', '=', 'purchase.card_id')
                        ->where('purchase.company_id', $context->companyId)
                        ->whereIn('purchase.id', array_filter(array_column($data->payments, 'purchase_id')))
                        ->pluck('card.financial_account_id')->map(intval(...))->all(),
                ])), saleIds: $sales);
                $prepared = $this->prepare->execute($context, $entry, $data);
                $cash = $prepared['total'];
                $rows = $this->installments($entry, $data, $cash, $prepared['errors']);

                $abated = $data->outcome === CreateRefundData::OWED ? Money::zero() : Money::sum($rows);
                $refund = $data->outcome === CreateRefundData::OWED ? null : $this->register->refund(
                    $context,
                    $entry,
                    $this->compose->execute($entry, $cash->plus($abated)),
                    $data->effectiveOn,
                    $data->competence,
                    $data->outcome,
                    $data->reason,
                    $submissionId,
                    $prepared['sale_id'],
                );
                $operation = $this->post($context, $entry, $data, array_keys($rows), $prepared['payments'], $submissionId);
                $lines = array_map(static fn (Money $amount): array => ['principal' => $amount], $rows);
                if ($refund === null) {
                    $parts = $this->apportion->returned($entry, $cash);
                    $this->store->execute($context, $entry, $operation, 'refund', -1, $lines, $prepared['payments'], $parts, $data->reason);
                } else {
                    $this->settleRefund(
                        $context,
                        $operation,
                        $refund,
                        $prepared['payments'],
                        $cash->minus($prepared['withheld']),
                        $abated,
                        $data->reason,
                    );
                    if ($abated->isPositive()) {
                        $parts = $this->apportion->principal($entry, $abated);
                        $this->store->execute(
                            $context,
                            $entry,
                            $operation,
                            'abatement',
                            1,
                            $lines,
                            [SettlementPayment::abatement($abated)],
                            $parts,
                            $data->reason,
                        );
                    }
                }

                $entry->version++;
                $entry->saveOrFail();
                $entry->bringToTop();
                AuditLog::record('financial-entry', $entry->id, $entry->account_id, 'refunded', $entry->auditLabel(), array_filter([
                    'refunded' => ['label' => 'Valor devolvido', 'before' => null, 'after' => $cash->formatted()],
                    'abated' => $abated->isZero() ? null : ['label' => 'Saldo abatido', 'before' => null, 'after' => $abated->formatted()],
                    'outcome' => ['label' => 'O que aconteceu', 'before' => null, 'after' => $direction->refundOutcome($data->outcome)],
                    'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $data->reason],
                ]), $entry->company_id);

                return ['operation_id' => $operation->id, 'entry_id' => $entry->id, 'refund_entry_id' => $refund['entry']->id ?? null];
            });
    }

    /**
     * Confere os limites e devolve as parcelas que mudam, com valor maior que zero.
     *
     * @param  array<string,string>  $errors
     * @return array<int,Money>
     */
    private function installments(FinancialEntry $entry, CreateRefundData $data, Money $cash, array $errors): array
    {
        $saved = DB::table('financial_installments')->where('entry_id', $entry->id)->get()->keyBy('id');
        $received = $this->refundable->total($entry->id);
        $owed = $data->outcome === CreateRefundData::OWED;
        $limits = $owed ? $this->refundable->installments($entry->id)
            : $saved->map(static fn ($row): Money => Money::of($row->amount)->minus(Money::of($row->settled_amount)))->all();
        $done = $entry->direction === EntryDirection::Receivable ? 'recebido' : 'pago';

        if (! $received->isPositive()) {
            throw ValidationException::withMessages(['_form' => "Não há valor {$done} a devolver neste lançamento."]);
        }
        $first = $this->refundable->firstSettlementOn($entry->id);
        if ($first !== null && $data->effectiveOn->toDateString() < $first) {
            $errors['effective_on'] = "A devolução não pode ser anterior ao valor {$done}.";
        }
        if ($cash->cents > $received->cents) {
            $errors['payments'] = "O valor passa do {$done} ainda não devolvido, de ".$received->formatted().'. Juros e multa não entram.';
        }

        if ($data->total->cents !== $cash->cents) {
            $errors['payments'] ??= 'As formas somam '.$cash->formatted().', e a devolução é de '.$data->total->formatted().'.';
        }

        $rows = [];
        foreach (array_keys($data->installments) as $index => $id) {
            $amount = $data->installments[$id];
            abort_if(! $saved->has($id), 404);
            $limit = $limits[$id] ?? Money::zero();
            if ($amount->cents > $limit->cents) {
                $errors["installments.{$index}.amount"] = $owed
                    ? 'Passa do que foi '.$done.' nesta parcela, de '.$limit->formatted().'.'
                    : 'Passa do saldo da parcela, de '.$limit->formatted().'.';
            }
            if ($amount->isPositive()) {
                $rows[$id] = $amount;
            }
        }
        $sum = Money::sum($rows);
        $open = $owed ? Money::zero() : Money::sum($limits);
        if ($owed && $sum->cents !== $cash->cents) {
            $errors['payments'] ??= 'As parcelas somam '.$sum->formatted().', e as formas, '.$cash->formatted().'.';
        }
        if ($data->outcome === CreateRefundData::FULL && ($cash->cents !== $received->cents || $sum->cents !== $open->cents)) {
            $errors['payments'] ??= 'No cancelamento integral, devolva '.$received->formatted()
                .($open->isZero() ? '.' : ' e abata todo o saldo, de '.$open->formatted().'.');
        }
        if ($data->outcome === CreateRefundData::PARTIAL && $cash->plus($sum)->cents >= $received->plus($open)->cents) {
            $errors['payments'] ??= 'Este valor cobre o lançamento inteiro. Escolha o cancelamento integral.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $rows;
    }

    /**
     * @param  list<int>  $installmentIds
     * @param  list<SettlementPayment>  $payments
     */
    private function post(
        FinanceContext $context,
        FinancialEntry $entry,
        CreateRefundData $data,
        array $installmentIds,
        array $payments,
        int $submissionId,
    ): FinancialOperation {
        $sequences = array_values(array_map(intval(...), DB::table('financial_installments')
            ->whereIn('id', $installmentIds)->pluck('sequence')->all()));
        $label = 'Devolução, '.PostSettlementAction::describe($entry, $sequences, $entry->last_sequence);
        $operation = $this->post->execute($context, new OperationDraft(
            kind: OperationKind::Refund,
            effectiveOn: $data->effectiveOn,
            movements: array_map(static fn (SettlementPayment $payment): MovementDraft => new MovementDraft(
                (int) $payment->financialAccountId,
                $entry->direction === EntryDirection::Receivable ? $payment->amount->negated() : $payment->amount,
                $label,
            ), $payments),
            documentNumber: $entry->document_number,
            description: $label,
            reason: $data->reason,
            submissionId: $submissionId,
            acknowledged: $data->acknowledged,
        ), checkBalances: false);
        $this->ensureBalances->execute([$operation->id], 'payments', 'effective_on');

        return $operation;
    }

    /**
     * O lançamento de devolução nasce quitado: parte em dinheiro e parte pelo encontro com o saldo abatido. O que a operadora
     * vai descontar fica em aberto até o depósito.
     *
     * @param  array{entry:FinancialEntry,installments:array<string,int>}  $refund
     * @param  list<SettlementPayment>  $payments
     */
    private function settleRefund(
        FinanceContext $context,
        FinancialOperation $operation,
        array $refund,
        array $payments,
        Money $cash,
        Money $abated,
        string $reason,
    ): void {
        $entry = $refund['entry'];
        $total = $cash->plus($abated);
        if ($abated->isPositive()) {
            $payments[] = SettlementPayment::abatement($abated);
        }
        $rows = $total->isZero() ? [] : array_fill_keys(array_values($refund['installments']), ['principal' => $total]);
        $parts = $this->apportion->principal($entry, $total);
        $this->store->execute($context, $entry, $operation, 'refund', 1, $rows, $payments, $parts, $reason);
        $entry->sequence_locked_at = CarbonImmutable::now();
        $entry->saveOrFail();
    }
}
