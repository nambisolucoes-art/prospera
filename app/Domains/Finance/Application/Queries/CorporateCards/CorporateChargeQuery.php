<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Domain\Enums\CorporateChargeStatus;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Parcelas e créditos do cartão com a fatura vigente e o pagamento dela. Base única das telas e das conferências. */
final class CorporateChargeQuery
{
    /** Pagamentos da fatura que ainda valem. */
    public const PAID = '(SELECT COALESCE(SUM(payment.amount), 0) FROM corporate_card_bill_payments payment
        WHERE payment.bill_id = bill.id AND NOT EXISTS (SELECT 1 FROM financial_operations reversal
            WHERE reversal.reversal_of_id = payment.operation_id))';

    /** Crédito já depositado pelo emissor em conta da empresa. */
    public const REFUNDED = 'EXISTS (SELECT 1 FROM corporate_card_credit_refunds refund WHERE refund.charge_id = charge.id
        AND NOT EXISTS (SELECT 1 FROM financial_operations reversal WHERE reversal.reversal_of_id = refund.operation_id))';

    /** Valor que a parcela ainda soma à dívida: a cobrança aumenta, o crédito reduz. */
    public const NET = "CASE WHEN charge.direction = 'credit' THEN -charge.amount ELSE charge.amount - charge.cancelled_amount END";

    /** Todas as parcelas e créditos, com a fatura vigente de cada um. */
    public static function base(): Builder
    {
        return DB::table('corporate_card_charges as charge')
            ->join('corporate_card_purchases as purchase', 'purchase.id', '=', 'charge.purchase_id')
            ->leftJoin('corporate_card_bill_charges as billed', fn ($join) => $join->on('billed.charge_id', '=', 'charge.id')
                ->whereNull('billed.released_at'))
            ->leftJoin('corporate_card_bills as bill', 'bill.id', '=', 'billed.bill_id');
    }

    /** As de compras e créditos que não foram estornados. */
    public static function active(): Builder
    {
        return self::base()
            ->whereNull('purchase.reversal_operation_id')->whereNull('charge.reversal_operation_id');
    }

    /** As que ainda podem entrar em uma fatura. */
    public static function open(): Builder
    {
        return self::active()->whereNull('bill.id')
            ->whereRaw("(charge.direction = 'credit' OR charge.amount > charge.cancelled_amount)")->whereRaw('NOT '.self::REFUNDED);
    }

    /** Colunas que `status()` precisa. */
    public static function withStatus(Builder $query): Builder
    {
        return $query->selectRaw('CASE WHEN '.self::REFUNDED.' THEN 1 ELSE 0 END as refunded')->selectRaw(self::PAID.' as bill_paid')
            ->selectRaw('CASE WHEN purchase.reversal_operation_id IS NOT NULL OR charge.reversal_operation_id IS NOT NULL
                THEN 1 ELSE 0 END as reversed')
            ->addSelect(['bill.id as bill_id', 'bill.total as bill_total', 'bill.reference_month as bill_reference',
                'bill.closed_on as bill_closed_on']);
    }

    public static function status(\stdClass $row, string $today): CorporateChargeStatus
    {
        $paid = $row->bill_id !== null && Money::of($row->bill_paid)->cents >= Money::of($row->bill_total)->cents;

        return match (true) {
            $row->reversed || ($row->direction === 'charge'
                && Money::of($row->amount)->cents === Money::of($row->cancelled_amount)->cents) => CorporateChargeStatus::Cancelled,
            (bool) $row->refunded => CorporateChargeStatus::Refunded,
            $paid => CorporateChargeStatus::Paid,
            $row->bill_id !== null => CorporateChargeStatus::Billed,
            substr((string) $row->closing_on, 0, 10) > $today => CorporateChargeStatus::Planned,
            default => CorporateChargeStatus::Unbilled,
        };
    }

    /** @return list<string> Faturas vigentes que contêm as parcelas */
    public static function billLabels(Builder $charges): array
    {
        return array_values(DB::table('corporate_card_bills as bill')
            ->join('corporate_card_bill_charges as billed', 'billed.bill_id', '=', 'bill.id')
            ->whereNull('billed.released_at')->whereIn('billed.charge_id', $charges)
            ->distinct()->orderBy('bill.closed_on')->get(['bill.id', 'bill.closed_on', 'bill.reference_month', 'bill.card_name'])
            ->map(static fn (\stdClass $bill): string => self::month((string) $bill->reference_month).' do '.$bill->card_name)
            ->unique()->all());
    }

    /** 2027-01 vira 01/2027. */
    public static function month(string $reference): string
    {
        return substr($reference, 5, 2).'/'.substr($reference, 0, 4);
    }
}
