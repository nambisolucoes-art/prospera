<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\EntryItem;
use Illuminate\Support\Facades\DB;

/** Conferências dos cartões de crédito (plano 005, seções 9.1 e 9.5), somente leitura. */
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

        // Da compra estornada, o que ficou em fatura precisa ter o mesmo valor em crédito.
        $credits = DB::table('corporate_card_charges as charge')->join('corporate_card_purchases as purchase', 'purchase.id', '=', 'charge.purchase_id')
            ->groupBy('purchase.id', 'purchase.reversal_operation_id')
            ->havingRaw("(purchase.reversal_operation_id IS NULL AND SUM(CASE WHEN charge.direction = 'credit'
                    OR charge.reversal_operation_id IS NOT NULL THEN 1 ELSE 0 END) > 0)
                OR (purchase.reversal_operation_id IS NOT NULL AND ROUND(SUM(CASE WHEN charge.reversal_operation_id IS NOT NULL THEN 0
                    WHEN charge.direction = 'credit' THEN -charge.amount ELSE charge.amount END), 2) <> 0)")->pluck('purchase.id');
        foreach ($credits as $id) {
            $found[] = "Compra no cartão #{$id}: o crédito não confere com o estorno.";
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
                ->orWhereNotNull('charge.reversal_operation_id')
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

        // O título do faturamento tem só a própria parcela quitada, e vale enquanto a fatura valer.
        $titles = DB::table('corporate_card_bills as bill')->join('financial_entries as entry', 'entry.id', '=', 'bill.entry_id')
            ->join('financial_installments as installment', 'installment.id', '=', 'bill.installment_id')
            ->where(fn ($query) => $query->where('entry.origin', '<>', FinancialEntry::CARD_BILL)
                ->orWhereColumn('installment.entry_id', '<>', 'entry.id')
                ->orWhereRaw('ROUND(installment.amount - bill.total, 2) <> 0')
                ->orWhereRaw('(entry.canceled_at IS NULL) <> (bill.reopened_at IS NULL)')
                ->orWhereRaw('ROUND(installment.settled_amount - '.CorporateChargeQuery::PAID.', 2) <> 0')
                ->orWhereRaw('(bill.reopened_at IS NULL AND ROUND(installment.settled_amount - bill.total, 2) <> 0)')
                ->orWhereRaw("ROUND(bill.total - (SELECT COALESCE(SUM(item.net_amount), 0) FROM financial_entry_items item
                    WHERE item.entry_id = entry.id AND item.nature = 'card_bill'), 2) <> 0"))->pluck('bill.id');
        foreach ($titles as $id) {
            $found[] = "Fatura #{$id}: o título em Contas a pagar não confere.";
        }
        $orphans = DB::table('financial_entries as entry')->where(fn ($query) => $query->where('entry.origin', FinancialEntry::CARD_BILL)
            ->orWhereExists(fn ($item) => $item->from('financial_entry_items as item')->whereColumn('item.entry_id', 'entry.id')
                ->where('item.nature', EntryItem::CARD_BILL)))
            ->whereNotExists(fn ($query) => $query->from('corporate_card_bills as bill')->whereColumn('bill.entry_id', 'entry.id'))->pluck('entry.id');
        foreach ($orphans as $id) {
            $found[] = "Lançamento #{$id}: gerado por faturamento sem a fatura.";
        }

        return $found;
    }
}
