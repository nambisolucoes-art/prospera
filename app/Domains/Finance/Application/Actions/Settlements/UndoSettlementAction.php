<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Settlements;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\ReverseFinancialOperationAction;
use App\Domains\Finance\Application\Data\Settlements\CreateRefundData;
use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Application\Queries\Entries\RefundableAmountQuery;
use App\Domains\Finance\Domain\Contracts\SettlementPaymentHandler;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Estorna uma baixa com espelho exato das linhas gravadas. Interna: quem chama autoriza, trava o lançamento e confere a versão.
 */
final readonly class UndoSettlementAction
{
    /** @param iterable<SettlementPaymentHandler> $handlers */
    public function __construct(
        private ReverseFinancialOperationAction $reverse,
        private RefundableAmountQuery $refundable,
        private CardPositionQuery $position,
        #[Tag('finance.payment-handler')] private iterable $handlers,
    ) {}

    public function execute(
        FinanceContext $context,
        FinancialEntry $entry,
        int $operationId,
        string $reason,
        bool $acknowledged,
        bool $checkBalances,
        int $submissionId,
    ): FinancialOperation {
        $operation = FinancialOperation::query()->where('company_id', $context->companyId)
            ->where('kind', OperationKind::Settlement)->findOrFail($operationId);
        $settlement = DB::table('financial_settlements')->where('operation_id', $operation->id)
            ->where('entry_id', $entry->id)->first();
        abort_if($settlement === null, 404);
        $payments = $this->ensureReversible($entry, (int) $settlement->id);
        $reversal = $this->reverse->execute($context, $operation, $reason, $acknowledged, $checkBalances, $submissionId);
        $this->mirror($settlement, $reversal, $reason);
        foreach ($payments as $payment) {
            foreach ($this->handlers as $handler) {
                $handler->reversed((int) $payment->id, $reversal->id);
            }
        }
        $this->position->ensure(array_values($payments->pluck('financial_account_id')->filter()->map(intval(...))->all()));

        $entry->version++;
        $entry->saveOrFail();
        AuditLog::record('financial-entry', $entry->id, $entry->account_id, 'settlement-reversed', $entry->auditLabel(), [
            'reversed' => ['label' => 'Operação estornada', 'before' => null, 'after' => (string) $operation->number],
            'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $reason],
        ], $entry->company_id);

        return $reversal;
    }

    /**
     * O que impede o estorno antes de gravar: renegociação, cancelamento integral e o que nasceu no cartão.
     *
     * @return Collection<int,\stdClass> Formas da baixa
     */
    public function ensureReversible(FinancialEntry $entry, int $settlementId): Collection
    {
        $entry->ensureInstallmentsFree(DB::table('financial_settlement_installments')->where('settlement_id', $settlementId)
            ->pluck('installment_id')->map(intval(...))->all());
        $this->ensureNotUndone($entry->id);

        $payments = DB::table('financial_settlement_payments')->where('settlement_id', $settlementId)->orderBy('position')->get();
        foreach ($payments as $payment) {
            foreach ($this->handlers as $handler) {
                $handler->ensureReversible((int) $payment->id);
            }
        }

        return $payments;
    }

    /**
     * O cancelamento integral foi calculado sobre as operações anteriores: enquanto vale, ele sai primeiro.
     *
     * @param  array<array-key,mixed>  $reversing  Lançamentos de devolução estornados agora
     */
    public function ensureNotUndone(int $entryId, array $reversing = []): void
    {
        $number = DB::table('financial_entries')->where('refund_of_entry_id', $entryId)->whereNull('canceled_at')
            ->where('refund_scope', CreateRefundData::FULL)->whereNotIn('id', $reversing)->value('number');
        if ($number !== null) {
            throw ValidationException::withMessages([
                '_form' => "O cancelamento integral, lançamento {$number}, ainda vale. Estorne-o antes.",
            ]);
        }
    }

    /** Depois de estornar ou corrigir uma baixa, o que já foi devolvido precisa continuar coberto. */
    public function ensureRefundsCovered(FinancialEntry $entry): void
    {
        // O próprio lançamento de devolução não tem devolução sobre ele: a liquidação dele é a devolução.
        if ($entry->origin === 'refund') {
            return;
        }
        if ($this->refundable->total($entry->id)->isNegative()) {
            throw ValidationException::withMessages([
                '_form' => 'Há devolução sobre este valor. Estorne a devolução antes.',
            ]);
        }
        $refunded = $this->refundable->firstRefundOn($entry->id);
        if ($refunded !== null && $refunded < ($this->refundable->firstSettlementOn($entry->id) ?? $refunded)) {
            throw ValidationException::withMessages([
                '_form' => 'A baixa ficaria depois de uma devolução já registrada. Estorne a devolução antes.',
            ]);
        }
    }

    /** Grava o espelho de uma baixa na operação de estorno e devolve o saldo às parcelas. */
    public function mirror(\stdClass $settlement, FinancialOperation $reversal, string $reason): void
    {
        $mirrorId = DB::table('financial_settlements')->insertGetId([
            'entry_id' => $settlement->entry_id, 'account_id' => $settlement->account_id,
            'company_id' => $settlement->company_id, 'operation_id' => $reversal->id,
            'direction' => $settlement->direction, 'purpose' => 'reversal', 'sign' => -1 * (int) $settlement->sign,
            'effective_on' => substr((string) $settlement->effective_on, 0, 10), 'notes' => $reason,
            'reverses_settlement_id' => $settlement->id, 'created_at' => now(),
        ]);
        $movements = DB::table('financial_movements')->where('operation_id', $reversal->id)
            ->pluck('id', 'reverses_movement_id');
        foreach ([
            'financial_settlement_installments', 'financial_settlement_payments', 'financial_settlement_apportionments',
        ] as $table) {
            $rows = DB::table($table)->where('settlement_id', $settlement->id)->orderBy('id')->get()
                ->map(function ($row) use ($mirrorId, $movements): array {
                    $values = (array) $row;
                    unset($values['id']);
                    if (isset($values['movement_id'])) {
                        $values['movement_id'] = $movements->get($values['movement_id']);
                    }

                    return [...$values, 'settlement_id' => $mirrorId];
                })->all();
            DB::table($table)->insert($rows);
        }

        foreach (DB::table('financial_settlement_installments')->where('settlement_id', $settlement->id)->get() as $row) {
            $installment = DB::table('financial_installments')->where('id', $row->installment_id)->first();
            $settled = Money::cents(Money::of($installment?->settled_amount)->cents
                - (int) $settlement->sign * Money::of($row->principal)->cents);
            if ($settled->isNegative() || $settled->cents > Money::of($installment?->amount)->cents) {
                throw ValidationException::withMessages([
                    '_form' => 'Uma operação posterior depende deste registro. Estorne a mais recente antes.',
                ]);
            }
            DB::table('financial_installments')->where('id', $row->installment_id)
                ->update(['settled_amount' => $settled->decimal(), 'changed_at' => now()]);
        }
    }
}
