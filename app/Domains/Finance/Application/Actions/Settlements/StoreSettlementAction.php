<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Settlements;

use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Finance\Domain\ValueObjects\SettlementPayment;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Grava uma quitação, devolução ou abatimento de um lançamento dentro de uma operação já lançada, e atualiza o valor
 * quitado das parcelas. Interna: quem chama valida limites, trava e autoriza.
 */
final readonly class StoreSettlementAction
{
    public function __construct(private CardPositionQuery $position) {}

    /**
     * @param  'settlement'|'refund'|'abatement'  $purpose
     * @param  1|-1  $sign  Negativo reabre o saldo da parcela
     * @param  array<int,array{principal:Money,discount?:Money,interest?:Money,fine?:Money}>  $installments
     * @param  list<SettlementPayment>  $payments
     * @param  list<array<string,mixed>>  $parts
     */
    public function execute(
        FinanceContext $context,
        FinancialEntry $entry,
        FinancialOperation $operation,
        string $purpose,
        int $sign,
        array $installments,
        array $payments,
        array $parts,
        ?string $notes = null,
    ): void {
        $settlementId = DB::table('financial_settlements')->insertGetId([
            'entry_id' => $entry->id, 'account_id' => $entry->account_id, 'company_id' => $entry->company_id,
            'operation_id' => $operation->id, 'direction' => $entry->direction->value, 'purpose' => $purpose, 'sign' => $sign,
            'effective_on' => $operation->effective_on->toDateString(), 'notes' => $notes, 'created_at' => now(),
        ]);
        $scope = ['settlement_id' => $settlementId, 'account_id' => $entry->account_id];
        DB::table('financial_settlement_apportionments')
            ->insert(array_map(static fn (array $part): array => [...$scope, ...$part], $parts));

        $saved = DB::table('financial_installments')->where('entry_id', $entry->id)->get()->keyBy('id');
        foreach ($installments as $id => $row) {
            DB::table('financial_settlement_installments')->insert([
                ...$scope, 'installment_id' => $id, 'principal' => $row['principal']->decimal(),
                'discount' => ($row['discount'] ?? Money::zero())->decimal(),
                'interest' => ($row['interest'] ?? Money::zero())->decimal(),
                'fine' => ($row['fine'] ?? Money::zero())->decimal(),
            ]);
            $settled = Money::cents(Money::of($saved->get($id)?->settled_amount)->cents + $sign * $row['principal']->cents);
            DB::table('financial_installments')->where('id', $id)->update(['settled_amount' => $settled->decimal(), 'changed_at' => now()]);
        }

        // As formas com conta seguem a mesma ordem dos movimentos da operação.
        $movements = DB::table('financial_movements')->where('operation_id', $operation->id)->orderBy('position')
            ->pluck('id')->all();
        foreach ($payments as $position => $payment) {
            $paymentId = DB::table('financial_settlement_payments')->insertGetId([
                ...$scope, 'position' => $position + 1, 'payment_method_id' => $payment->methodId,
                'method_name' => $payment->methodName, 'behavior' => $payment->behavior->value,
                'financial_account_id' => $payment->financialAccountId, 'account_name' => $payment->accountName,
                'movement_id' => $payment->financialAccountId === null ? null : array_shift($movements),
                'amount' => $payment->amount->decimal(), 'reference' => $payment->reference,
            ]);
            $payment->handler?->registered($context, $paymentId, $payment->line, $payment->amount, $operation->effective_on);
        }
        $this->position->ensure(array_values(array_filter(
            array_map(static fn (SettlementPayment $payment): ?int => $payment->financialAccountId, $payments),
        )));
    }
}
