<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Domains\Finance\Domain\Contracts\SettlementPaymentHandler;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Compra no cartão da empresa: quita o fornecedor contra a conta do cartão e cria as parcelas a faturar. */
final readonly class CorporateCardPaymentHandler implements SettlementPaymentHandler
{
    public function __construct(
        private PrepareCorporatePurchaseAction $prepare,
        private StoreCorporatePurchaseAction $store,
    ) {}

    public function supports(EntryDirection $direction, SettlementBehavior $behavior): bool
    {
        return $direction === EntryDirection::Payable && $behavior === SettlementBehavior::CorporateCard;
    }

    public function account(FinanceContext $context, array $line, Money $amount, CarbonImmutable $on, string $field): int
    {
        return (int) $this->prepare->execute($context, (array) ($line['card'] ?? []), $amount, $on, $field.'.card')
            ->card->financial_account_id;
    }

    public function registered(FinanceContext $context, int $paymentId, array $line, Money $amount, CarbonImmutable $on): void
    {
        $this->store->execute($context, $this->prepare->execute($context, (array) ($line['card'] ?? []), $amount, $on, 'card'), [
            'payment_id' => $paymentId, 'purchased_on' => $on->toDateString(), 'receipt' => $line['reference'] ?? null,
        ]);
    }

    public function ensureReversible(int $paymentId): void
    {
        $purchase = DB::table('corporate_card_purchases')->where('payment_id', $paymentId)->first(['id']);
        if ($purchase === null) {
            return;
        }
        $bills = CorporateChargeQuery::billLabels(
            DB::table('corporate_card_charges')->where('purchase_id', $purchase->id)->select('id'),
        );
        if ($bills !== []) {
            throw ValidationException::withMessages([
                '_form' => 'Esta baixa tem parcela '.(count($bills) === 1 ? 'na fatura ' : 'nas faturas ').implode(', ', $bills)
                    .'. Desfaça o fechamento antes, em Cartões a pagar.',
            ]);
        }
        $refunded = DB::table('corporate_card_charges')->where('purchase_id', $purchase->id)
            ->where(fn ($query) => $query->where('cancelled_amount', '>', 0)
                ->orWhere(fn ($credit) => $credit->where('direction', 'credit')->whereNull('reversal_operation_id')))->exists();
        if ($refunded) {
            throw ValidationException::withMessages([
                '_form' => 'Esta compra no cartão tem parcela cancelada ou crédito. Estorne a devolução antes.',
            ]);
        }
    }

    public function reversed(int $paymentId, int $operationId): void
    {
        DB::table('corporate_card_purchases')->where('payment_id', $paymentId)
            ->update(['reversal_operation_id' => $operationId, 'updated_at' => now()]);
    }
}
