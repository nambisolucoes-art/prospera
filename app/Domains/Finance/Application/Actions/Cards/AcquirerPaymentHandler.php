<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Finance\Domain\Contracts\SettlementPaymentHandler;
use App\Domains\Finance\Domain\Enums\CardKind;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Venda na maquineta: quita o título contra a conta Cartões a receber e cria os repasses. */
final readonly class AcquirerPaymentHandler implements SettlementPaymentHandler
{
    public function __construct(private PrepareCardSaleAction $prepare) {}

    public function supports(EntryDirection $direction, SettlementBehavior $behavior): bool
    {
        return $direction === EntryDirection::Receivable && $behavior === SettlementBehavior::Acquirer;
    }

    public function account(FinanceContext $context, array $line, Money $amount, CarbonImmutable $on, string $field): int
    {
        $sale = $this->prepare->execute($context, (array) ($line['card'] ?? []), $amount, $on, $field.'.card');
        $kind = CardKind::tryFrom((string) DB::table('payment_methods')->where('account_id', $context->accountId)
            ->where('id', $line['payment_method_id'] ?? 0)->value('card_kind'));
        if ($kind !== null && ! $kind->accepts($sale->modality)) {
            throw ValidationException::withMessages([
                $field.'.card.modality' => 'Esta forma é '.mb_strtolower($kind->label()).'. Troque a forma ou a modalidade.',
            ]);
        }

        return (int) $sale->terminal->financial_account_id;
    }

    public function registered(FinanceContext $context, int $paymentId, array $line, Money $amount, CarbonImmutable $on): void
    {
        $sale = $this->prepare->execute($context, (array) ($line['card'] ?? []), $amount, $on, 'card');
        $terminal = $sale->terminal;
        $scope = ['account_id' => $context->accountId, 'company_id' => $context->companyId];
        $transactionId = DB::table('card_transactions')->insertGetId([
            ...$scope, 'payment_id' => $paymentId, 'terminal_id' => $terminal->id, 'terminal_name' => $terminal->name,
            'financial_account_id' => $terminal->financial_account_id, 'sold_on' => $on->toDateString(),
            'modality' => $sale->modality->value, 'receipt' => $line['reference'] ?? null,
            'installments' => count($sale->rows), 'gross' => $amount->decimal(), 'basis_points' => $sale->basisPoints,
            'fixed_fee' => $sale->fixedFee->decimal(), 'terms' => json_encode([
                'debit_days' => $terminal->debit_days, 'first_unit' => $terminal->first_unit,
                'first_count' => $terminal->first_count, 'next_unit' => $terminal->next_unit,
                'next_count' => $terminal->next_count,
            ], JSON_THROW_ON_ERROR),
            'supplier_id' => $terminal->supplier_id, 'fee_plan_id' => $terminal->fee_plan_id,
            'fee_center_id' => $terminal->fee_center_id, 'fee_item_id' => $terminal->fee_item_id,
            'fee_method_id' => $terminal->fee_method_id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('card_receivables')->insert(array_map(static fn (array $row, int $index): array => [
            ...$scope, 'transaction_id' => $transactionId, 'sequence' => $index + 1,
            'due_on' => $row['due_on']->toDateString(), 'gross' => $row['amount']->decimal(),
            'fee' => $row['fee']->decimal(), 'fixed_fee' => $row['fixed']->decimal(),
        ], $sale->rows, array_keys($sale->rows)));
    }

    public function ensureReversible(int $paymentId): void
    {
        $sale = DB::table('card_transactions')->where('payment_id', $paymentId)->first(['id']);
        if ($sale === null) {
            return;
        }
        $deposits = self::deposits((int) $sale->id);
        if ($deposits !== []) {
            throw ValidationException::withMessages([
                '_form' => 'Esta baixa tem recebível do cartão já compensado. Estorne antes '
                    .(count($deposits) === 1 ? 'o depósito ' : 'os depósitos ').implode(', ', $deposits).', em Cartões a receber.',
            ]);
        }
        $refunded = DB::table('card_receivables')->where('transaction_id', $sale->id)->where('cancelled_amount', '>', 0)->exists()
            || DB::table('financial_entries')->where('card_transaction_id', $sale->id)->whereNull('canceled_at')->exists();
        if ($refunded) {
            throw ValidationException::withMessages([
                '_form' => 'Esta venda no cartão tem devolução pela operadora. Estorne a devolução antes.',
            ]);
        }
    }

    /** @return list<int> Números dos depósitos ainda valendo que compensaram esta venda */
    private static function deposits(int $saleId): array
    {
        return array_values(DB::table('card_clearing_items as item')
            ->join('card_receivables as receivable', 'receivable.id', '=', 'item.receivable_id')
            ->join('card_clearings as clearing', 'clearing.id', '=', 'item.clearing_id')
            ->join('financial_operations as operation', 'operation.id', '=', 'clearing.operation_id')
            ->where('receivable.transaction_id', $saleId)
            ->whereNotExists(fn ($query) => $query->from('financial_operations as reversal')
                ->whereColumn('reversal.reversal_of_id', 'operation.id'))
            ->distinct()->orderBy('operation.number')->pluck('operation.number')->map(intval(...))->all());
    }

    public function reversed(int $paymentId, int $operationId): void
    {
        DB::table('card_transactions')->where('payment_id', $paymentId)
            ->update(['reversal_operation_id' => $operationId, 'updated_at' => now()]);
    }
}
