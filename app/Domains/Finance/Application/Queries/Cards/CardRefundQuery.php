<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Vendas no cartão de um título que ainda aceitam cancelamento ou desconto pela operadora (plano 005, seção 6.10). */
final readonly class CardRefundQuery
{
    public function __construct(private CardSaleDetailsQuery $details) {}

    /** @return array<int,Money> Venda => quanto ainda pode voltar pela operadora */
    public function limits(int $entryId): array
    {
        $sales = self::sales($entryId)->get(['sale.id', 'sale.gross']);
        $cancelled = DB::table('card_receivables')->whereIn('transaction_id', $sales->pluck('id'))->groupBy('transaction_id')
            ->selectRaw('transaction_id, SUM(cancelled_amount) as total')->pluck('total', 'transaction_id');
        $withheld = self::withheld()->whereIn('refund.card_transaction_id', $sales->pluck('id'))->get()
            ->groupBy('card_transaction_id')
            ->map(static fn ($rows): Money => Money::sum($rows->map(static fn (\stdClass $row): Money => Money::of($row->total))->all()));

        return $sales->mapWithKeys(static fn (\stdClass $sale): array => [
            (int) $sale->id => Money::of($sale->gross)->minus(Money::of($cancelled->get($sale->id)))
                ->minus($withheld->get($sale->id) ?? Money::zero()),
        ])->all();
    }

    /** @return list<array<string,mixed>> Vendas para a janela de devolução */
    public function options(int $entryId): array
    {
        $limits = array_filter($this->limits($entryId), static fn (Money $limit): bool => $limit->isPositive());

        return array_values(array_map(static fn (array $sale): array => [
            ...$sale, 'limit' => $limits[$sale['id']]->decimal(),
        ], $this->details->bySale(collect(array_keys($limits)))));
    }

    /** Parte de cada devolução que ficou por conta da operadora, já descontada ou não. O histórico inclui as estornadas. */
    public static function withheld(bool $canceled = false): Builder
    {
        return DB::table('financial_entries as refund')->whereNotNull('refund.card_transaction_id')
            ->when(! $canceled, fn (Builder $query) => $query->whereNull('refund.canceled_at'))
            ->select(['refund.id', 'refund.card_transaction_id'])
            ->selectRaw("refund.net_amount - COALESCE((SELECT SUM(part.principal) FROM financial_settlement_installments part
                JOIN financial_settlements settlement ON settlement.id = part.settlement_id
                JOIN financial_operations operation ON operation.id = settlement.operation_id
                WHERE settlement.entry_id = refund.id AND operation.kind = 'refund'), 0) as total");
    }

    public static function sales(int $entryId): Builder
    {
        return DB::table('card_transactions as sale')
            ->join('financial_settlement_payments as payment', 'payment.id', '=', 'sale.payment_id')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
            ->where('settlement.entry_id', $entryId)->whereNull('sale.reversal_operation_id');
    }
}
