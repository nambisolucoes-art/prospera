<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use Illuminate\Support\Facades\DB;

/** Conferências dos cartões da empresa (plano 005, seções 9.1 e 9.5), somente leitura. */
final readonly class ListCorporateViolationsQuery
{
    /** @return list<string> */
    public function execute(): array
    {
        $found = [];
        $purchases = DB::table('corporate_card_purchases as purchase')
            ->leftJoin('financial_settlement_payments as payment', 'payment.id', '=', 'purchase.payment_id')
            ->leftJoin('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
            ->leftJoin('financial_operations as reversal', 'reversal.reversal_of_id', '=',
                DB::raw('COALESCE(settlement.operation_id, purchase.operation_id)'))
            ->where(fn ($query) => $query->whereRaw('ROUND(COALESCE(payment.amount, purchase.total) - purchase.total, 2) <> 0')
                ->orWhereRaw("ROUND(purchase.total - (SELECT COALESCE(SUM(amount), 0) FROM corporate_card_charges
                    WHERE purchase_id = purchase.id AND direction = 'charge'), 2) <> 0")
                ->orWhereRaw('(purchase.reversal_operation_id IS NULL) <> (reversal.id IS NULL)'))->pluck('purchase.id');
        foreach ($purchases as $id) {
            $found[] = "Compra no cartão #{$id}: não confere com a baixa.";
        }

        $cancelled = DB::table('corporate_card_charge_cancellations as part')
            ->join('financial_settlement_payments as payment', 'payment.id', '=', 'part.payment_id')
            ->whereNotExists(fn ($query) => $query->from('financial_settlements as reversal')
                ->whereColumn('reversal.reverses_settlement_id', 'payment.settlement_id'))
            ->groupBy('part.charge_id')->select('part.charge_id')->selectRaw('SUM(part.amount) as amount');
        $charges = DB::table('corporate_card_charges as charge')->leftJoinSub($cancelled, 'cancelled', 'cancelled.charge_id', '=', 'charge.id')
            ->whereRaw('ROUND(charge.cancelled_amount - COALESCE(cancelled.amount, 0), 2) <> 0')->pluck('charge.id');
        foreach ($charges as $id) {
            $found[] = "Parcela do cartão #{$id}: o valor cancelado não confere com as devoluções.";
        }

        $credits = DB::table('corporate_card_charges as charge')
            ->join('financial_settlement_payments as payment', 'payment.id', '=', 'charge.payment_id')
            ->leftJoin('financial_settlements as reversal', 'reversal.reverses_settlement_id', '=', 'payment.settlement_id')
            ->where('charge.direction', 'credit')->groupBy('payment.id', 'payment.amount')
            ->havingRaw('ROUND(SUM(charge.amount) - payment.amount, 2) <> 0
                OR SUM(CASE WHEN (charge.reversal_operation_id IS NULL) <> (reversal.id IS NULL) THEN 1 ELSE 0 END) > 0')->pluck('payment.id');
        foreach ($credits as $id) {
            $found[] = "Crédito no cartão, forma #{$id}: não confere com a devolução.";
        }

        $bills = DB::table('corporate_card_bills as bill')
            ->whereRaw('ROUND(bill.total - (SELECT COALESCE(SUM(amount), 0) FROM corporate_card_bill_charges WHERE bill_id = bill.id), 2) <> 0')
            ->orWhereRaw('ROUND('.CorporateChargeQuery::PAID.' - bill.total, 2) > 0')
            ->orWhereRaw('EXISTS (SELECT 1 FROM corporate_card_bill_charges part WHERE part.bill_id = bill.id
                AND (part.released_at IS NULL) <> (bill.reopened_at IS NULL))')
            ->orWhereRaw('(bill.reopened_at IS NOT NULL AND '.CorporateChargeQuery::PAID.' > 0)')->pluck('bill.id');
        foreach ($bills as $id) {
            $found[] = "Fatura #{$id}: total, parcelas e pagamentos não conferem.";
        }

        $billed = CorporateChargeQuery::base()->whereNotNull('bill.id')
            ->where(fn ($query) => $query->whereRaw('ROUND(billed.amount - ('.CorporateChargeQuery::NET.'), 2) <> 0')
                ->orWhereNotNull('purchase.reversal_operation_id')->orWhereNotNull('charge.reversal_operation_id')
                ->orWhereRaw(CorporateChargeQuery::REFUNDED))->pluck('charge.id');
        foreach ($billed as $id) {
            $found[] = "Parcela do cartão #{$id}: mudou depois de entrar na fatura.";
        }

        $moved = CorporateChargeQuery::base()->where(fn ($query) => $query->whereColumn('charge.card_id', '<>', 'purchase.card_id')
            ->orWhereColumn('charge.card_id', '<>', 'bill.card_id'))->pluck('charge.id');
        foreach ($moved as $id) {
            $found[] = "Parcela do cartão #{$id}: está em outro cartão.";
        }

        $accounts = DB::table('corporate_card_bill_payments as payment')->whereNotExists(fn ($query) => $query
            ->from('financial_movements as movement')->whereColumn('movement.operation_id', 'payment.operation_id')
            ->whereColumn('movement.financial_account_id', 'payment.financial_account_id')->where('movement.amount', '<', 0))
            ->pluck('payment.id');
        foreach ($accounts as $id) {
            $found[] = "Pagamento de fatura #{$id}: a conta não é a da saída.";
        }

        $payments = DB::table('financial_operations as operation')->where('operation.kind', 'card_bill_payment')
            ->whereRaw('ROUND((SELECT COALESCE(SUM(amount), 0) FROM corporate_card_bill_payments WHERE operation_id = operation.id)
                + (SELECT COALESCE(SUM(movement.amount), 0) FROM financial_movements movement
                    WHERE movement.operation_id = operation.id AND movement.amount < 0), 2) <> 0')
            ->pluck('operation.id');
        foreach ($payments as $id) {
            $found[] = "Pagamento de fatura, operação #{$id}: as faturas não somam a saída.";
        }

        return $found;
    }
}
