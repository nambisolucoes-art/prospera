<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use Illuminate\Support\Facades\DB;

/** Conferências dos depósitos da operadora (plano 005, seção 8.4), somente leitura. */
final readonly class ListCardViolationsQuery
{
    private const SETTLED = "(SELECT COALESCE(SUM(payment.amount), 0) FROM financial_settlement_payments payment
        JOIN financial_settlements settlement ON settlement.id = payment.settlement_id
        WHERE settlement.operation_id = clearing.operation_id AND settlement.purpose = 'settlement')";

    /** @return list<string> */
    public function execute(): array
    {
        $found = [];
        $clearings = DB::table('card_clearings as clearing')
            ->whereRaw('ROUND('.self::movements('=').' - clearing.deposited, 2) <> 0')
            ->orWhereRaw('ROUND('.self::movements('<>').' + clearing.gross - clearing.adjustments, 2) <> 0')
            ->orWhereRaw('ROUND('.self::items('gross').' - clearing.gross, 2) <> 0')
            ->orWhereRaw('ROUND('.self::items('fee').' - clearing.fee, 2) <> 0')
            ->orWhereRaw('ROUND('.self::items('amount', 'card_clearing_adjustments').' - clearing.adjustments, 2) <> 0')
            ->orWhereRaw('ROUND('.self::items('net').' - clearing.adjustments - clearing.deposited, 2) <> 0')
            ->orWhereRaw('ROUND('.self::SETTLED.' - clearing.fee, 2) <> 0')
            ->pluck('clearing.operation_id');
        foreach ($clearings as $id) {
            $found[] = "Depósito #{$id}: composição, movimentos, taxa e estornos não conferem.";
        }

        $standing = ListCardReceivablesQuery::standing()->groupBy('item.receivable_id')->select('item.receivable_id')
            ->selectRaw('SUM(item.gross) as gross, SUM(item.fee) as fee');
        $adjusted = ListCardReceivablesQuery::standing('card_clearing_adjustments')->groupBy('item.receivable_id')
            ->select('item.receivable_id')->selectRaw('SUM(item.amount) as amount');
        $receivables = DB::table('card_receivables as receivable')
            ->leftJoinSub($standing, 'standing', 'standing.receivable_id', '=', 'receivable.id')
            ->join('card_transactions as sale', 'sale.id', '=', 'receivable.transaction_id')
            ->leftJoinSub($adjusted, 'adjusted', 'adjusted.receivable_id', '=', 'receivable.id')
            ->whereRaw('ROUND(receivable.cleared_amount - COALESCE(standing.gross, 0), 2) <> 0')
            ->orWhereRaw('ROUND(receivable.cleared_amount - receivable.gross, 2) > 0')
            ->orWhereRaw('ROUND(receivable.cleared_fee - COALESCE(standing.fee, 0), 2) <> 0')
            ->orWhereRaw('ROUND(receivable.adjusted_amount - COALESCE(adjusted.amount, 0), 2) <> 0')
            ->orWhereRaw('receivable.adjusted_amount > (CASE WHEN sale.reversal_operation_id IS NULL THEN 0 ELSE receivable.cleared_amount END)')
            ->pluck('receivable.id');
        foreach ($receivables as $id) {
            $found[] = "Repasse #{$id}: o valor compensado ou descontado não confere com os registros.";
        }

        $fees = DB::table('financial_entries as entry')->where('entry.origin', 'card_fee')
            ->leftJoin('card_clearings as clearing', 'clearing.fee_entry_id', '=', 'entry.id')
            ->leftJoin('financial_operations as reversal', 'reversal.reversal_of_id', '=', 'clearing.operation_id')
            ->where(fn ($query) => $query->whereNull('clearing.id')
                ->orWhereColumn('entry.supplier_id', '<>', 'clearing.supplier_id')
                ->orWhereRaw('(entry.canceled_at IS NULL) <> (reversal.id IS NULL)'))->pluck('entry.id');
        foreach ($fees as $id) {
            $found[] = "Taxa #{$id}: a situação não confere com o depósito.";
        }

        return $found;
    }

    /**
     * @param  '='|'<>'  $operator
     * @return literal-string
     */
    private static function movements(string $operator): string
    {
        return '(SELECT COALESCE(SUM(movement.amount), 0) FROM financial_movements movement
            WHERE movement.operation_id = clearing.operation_id AND movement.financial_account_id '.$operator.' clearing.financial_account_id)';
    }

    /**
     * @param  literal-string  $column
     * @param  literal-string  $table
     * @return literal-string
     */
    private static function items(string $column, string $table = 'card_clearing_items'): string
    {
        return '(SELECT COALESCE(SUM(item.'.$column.'), 0) FROM '.$table.' item WHERE item.clearing_id = clearing.id)';
    }
}
