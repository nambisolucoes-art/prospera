<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Compras no cartão de um título que ainda aceitam cancelamento de parcela ou crédito (plano 005, seção 9.7). */
final readonly class CorporateRefundQuery
{
    public function __construct(private CorporatePurchaseDetailsQuery $details) {}

    /** @return array<int,Money> Compra => pago no cartão, menos cancelamentos e créditos já dados */
    public function limits(int $entryId): array
    {
        $purchases = DB::table('corporate_card_purchases as purchase')
            ->join('financial_settlement_payments as payment', 'payment.id', '=', 'purchase.payment_id')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
            ->where('settlement.entry_id', $entryId)->whereNull('purchase.reversal_operation_id')->get(['purchase.id', 'purchase.total']);
        $returned = DB::table('corporate_card_charges')->whereIn('purchase_id', $purchases->pluck('id'))
            ->whereNull('reversal_operation_id')->groupBy('purchase_id')
            ->selectRaw("purchase_id, SUM(CASE WHEN direction = 'credit' THEN amount ELSE cancelled_amount END) as total")
            ->pluck('total', 'purchase_id');

        return $purchases->mapWithKeys(static fn (\stdClass $row): array => [
            (int) $row->id => Money::of($row->total)->minus(Money::of($returned->get($row->id))),
        ])->all();
    }

    /** @return list<array<string,mixed>> Compras para a janela de devolução */
    public function options(FinanceContext $context, int $entryId): array
    {
        $limits = array_filter($this->limits($entryId), static fn (Money $limit): bool => $limit->isPositive());

        return array_values(array_map(static fn (array $row): array => [
            ...$row, 'limit' => $limits[$row['id']]->decimal(),
        ], $this->details->byPurchase($context, collect(array_keys($limits)))));
    }
}
