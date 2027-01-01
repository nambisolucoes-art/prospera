<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries;

use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Application\Queries\Cards\ListCardViolationsQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\ListCorporateViolationsQuery;
use App\Domains\Finance\Application\Queries\Entries\RefundableAmountQuery;
use App\Domains\Finance\Domain\Models\FinancialEntryAttachment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Conferências do motor (plano 005, seção 4.3), somente leitura. */
final readonly class ListFinancialViolationsQuery
{
    public function __construct(private RefundableAmountQuery $refundable, private CardPositionQuery $cards, private ListCardViolationsQuery $clearings, private ListCorporateViolationsQuery $corporate) {}

    /** @return list<string> */
    public function execute(): array
    {
        $found = [];
        foreach (FinancialEntryAttachment::query()->lazyById() as $attachment) {
            if (! Storage::disk(FinancialEntryAttachment::DISK)->exists($attachment->path)) {
                $found[] = "Anexo #{$attachment->id}: arquivo ausente.";
            }
        }
        $zeroSum = DB::table('financial_operations as operation')
            ->join('financial_movements as movement', 'movement.operation_id', '=', 'operation.id')
            ->whereIn('operation.kind', ['transfer', 'card_bill_payment', 'card_credit_refund'])
            ->groupBy('operation.id')->havingRaw('ROUND(SUM(movement.amount), 2) <> 0')->pluck('operation.id');
        foreach ($zeroSum as $id) {
            $found[] = "Operação #{$id}: as pontas não se anulam.";
        }

        $reversals = DB::table('financial_operations as reversal')->whereNotNull('reversal.reversal_of_id')
            ->leftJoin('financial_movements as movement', function ($join): void {
                $join->on('movement.operation_id', '=', 'reversal.id')
                    ->orOn('movement.operation_id', '=', 'reversal.reversal_of_id');
            })
            ->groupBy('reversal.id', 'movement.financial_account_id')
            ->havingRaw('ROUND(SUM(movement.amount), 2) <> 0')->pluck('reversal.id')->unique();
        foreach ($reversals as $id) {
            $found[] = "Estorno #{$id}: não espelha a operação original.";
        }

        $sums = DB::table('financial_movements')->groupBy('financial_account_id', 'effective_on')
            ->select(['financial_account_id', 'effective_on'])
            ->selectRaw('SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END) as inflow')
            ->selectRaw('SUM(CASE WHEN amount < 0 THEN amount ELSE 0 END) as outflow')
            ->selectRaw('SUM(CASE WHEN amount > 0 AND reverses_movement_id IS NOT NULL THEN amount ELSE 0 END) as reversal_inflow')
            ->selectRaw('SUM(CASE WHEN amount < 0 AND reverses_movement_id IS NOT NULL THEN amount ELSE 0 END) as reversal_outflow')
            ->selectRaw('COUNT(*) as movements');
        $days = DB::query()->fromSub($sums, 'sums')->join('financial_daily_totals as total', function ($join): void {
            $join->on('total.financial_account_id', '=', 'sums.financial_account_id')
                ->on('total.effective_on', '=', 'sums.effective_on');
        }, type: 'full')->where(function ($query): void {
            $query->whereNull('sums.movements')->orWhereNull('total.movements');
            foreach (['inflow', 'outflow', 'reversal_inflow', 'reversal_outflow', 'movements'] as $column) {
                $query->orWhereRaw("ROUND(sums.{$column} - total.{$column}, 2) <> 0");
            }
        })->get([DB::raw('COALESCE(sums.financial_account_id, total.financial_account_id) as id'),
            DB::raw('COALESCE(sums.effective_on, total.effective_on) as day')]);
        foreach ($days as $row) {
            $found[] = "Conta financeira #{$row->id}: total de ".substr((string) $row->day, 0, 10).' diferente dos movimentos.';
        }

        $dates = DB::table('financial_movements as movement')
            ->join('financial_operations as operation', 'operation.id', '=', 'movement.operation_id')
            ->whereRaw(self::date('movement.effective_on').' <> '.self::date('operation.effective_on'))->distinct()->pluck('operation.id');
        foreach ($dates as $id) {
            $found[] = "Operação #{$id}: movimento com data diferente.";
        }

        // Devolução toda por conta da operadora só movimenta dinheiro no depósito.
        $empty = DB::table('financial_operations')->whereNotIn('kind', ['opening_balance', 'reversal', 'refund'])
            ->whereNotExists(fn ($query) => $query->from('financial_movements')
                ->whereColumn('financial_movements.operation_id', 'financial_operations.id'))->pluck('id');
        foreach ($empty as $id) {
            $found[] = "Operação #{$id}: sem movimento.";
        }

        $adjustments = DB::table('financial_operations as operation')
            ->join('financial_movements as movement', 'movement.operation_id', '=', 'operation.id')
            ->where('operation.kind', 'adjustment')->groupBy('operation.id')
            ->havingRaw('COUNT(*) <> 1 OR ROUND(MIN(operation.counted_balance - operation.computed_balance)'
                .' - SUM(movement.amount), 2) <> 0')->pluck('operation.id');
        foreach ($adjustments as $id) {
            $found[] = "Ajuste #{$id}: o valor não é a diferença entre contado e calculado.";
        }

        $openings = DB::table('financial_accounts as account')
            ->leftJoin('financial_operations as operation', 'operation.id', '=', 'account.opening_operation_id')
            ->where(fn ($query) => $query->whereRaw('(account.opening_operation_id IS NULL) <> (account.opening_on IS NULL)')
                ->orWhere('operation.kind', '<>', 'opening_balance')
                ->orWhereRaw(self::date('operation.effective_on').' <> '.self::date('account.opening_on'))
                ->orWhereExists(fn ($reversal) => $reversal->from('financial_operations as reversal')
                    ->whereColumn('reversal.reversal_of_id', 'operation.id')))->pluck('account.id');
        foreach ($openings as $id) {
            $found[] = "Conta financeira #{$id}: saldo inicial sem a operação correspondente.";
        }

        $installments = DB::table('financial_installments as installment')
            ->leftJoin('financial_settlement_installments as part', 'part.installment_id', '=', 'installment.id')
            ->leftJoin('financial_settlements as settlement', 'settlement.id', '=', 'part.settlement_id')
            ->groupBy('installment.id', 'installment.settled_amount')
            ->havingRaw('ROUND(COALESCE(SUM(part.principal * settlement.sign), 0) - installment.settled_amount, 2) <> 0')
            ->pluck('installment.id');
        foreach ($installments as $id) {
            $found[] = "Parcela #{$id}: o valor quitado não confere com as baixas.";
        }

        foreach ([
            'financial_installments' => ['amount', 'as parcelas não somam o líquido'],
            'financial_entry_items' => ['net_amount', 'os itens não somam o líquido'],
            'financial_entry_lines' => ['net_amount', 'o rateio não soma o líquido'],
        ] as $table => [$column, $message]) {
            $entries = DB::table('financial_entries as entry')->leftJoin($table.' as part', 'part.entry_id', '=', 'entry.id')
                ->groupBy('entry.id', 'entry.net_amount')
                ->havingRaw("ROUND(COALESCE(SUM(part.{$column}), 0) - entry.net_amount, 2) <> 0")->pluck('entry.id');
            foreach ($entries as $id) {
                $found[] = "Lançamento #{$id}: {$message}.";
            }
        }

        $settlements = DB::table('financial_settlements as settlement')
            ->whereRaw('ROUND((SELECT SUM(amount) FROM financial_settlement_payments WHERE settlement_id = settlement.id)
                - (SELECT SUM(principal - discount + interest + fine) FROM financial_settlement_installments
                    WHERE settlement_id = settlement.id), 2) <> 0')
            ->orWhereRaw("ROUND((SELECT SUM(amount) FROM financial_settlement_apportionments
                WHERE settlement_id = settlement.id AND component = 'principal')
                - (SELECT SUM(principal) FROM financial_settlement_installments WHERE settlement_id = settlement.id), 2) <> 0")
            ->pluck('settlement.id');
        foreach ($settlements as $id) {
            $found[] = "Baixa #{$id}: formas, parcelas e apropriação não conferem.";
        }

        // O caixa precisa contar a mesma história das formas, com o sinal do lado. Abatimento não movimenta.
        $payments = DB::table('financial_settlement_payments as payment')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
            ->leftJoin('financial_movements as movement', 'movement.id', '=', 'payment.movement_id')
            ->whereNotNull('payment.financial_account_id')
            ->where(fn ($query) => $query->whereNull('movement.id')
                ->orWhereColumn('movement.operation_id', '<>', 'settlement.operation_id')
                ->orWhereColumn('movement.financial_account_id', '<>', 'payment.financial_account_id')
                ->orWhereRaw("ROUND(movement.amount - payment.amount * settlement.sign
                    * CASE WHEN settlement.direction = 'receivable' THEN 1 ELSE -1 END, 2) <> 0"))
            ->distinct()->pluck('settlement.id');
        foreach ($payments as $id) {
            $found[] = "Baixa #{$id}: o movimento não confere com a forma.";
        }
        $loose = DB::table('financial_movements as movement')
            ->join('financial_settlements as settlement', 'settlement.operation_id', '=', 'movement.operation_id')
            ->join('financial_operations as operation', 'operation.id', '=', 'movement.operation_id')
            ->leftJoin('financial_operations as original', 'original.id', '=', 'operation.reversal_of_id')
            ->whereRaw("COALESCE(original.kind, operation.kind) <> 'card_clearing'")
            ->whereNotExists(fn ($query) => $query->from('financial_settlement_payments as payment')
                ->whereColumn('payment.movement_id', 'movement.id'))->distinct()->pluck('movement.operation_id');
        foreach ($loose as $id) {
            $found[] = "Operação #{$id}: movimento sem forma correspondente.";
        }

        foreach ($this->cards->mismatches() as $name) {
            $found[] = "{$name}: o saldo não é a soma da agenda do cartão.";
        }
        $sales = DB::table('card_transactions as sale')
            ->leftJoin('financial_settlement_payments as payment', 'payment.id', '=', 'sale.payment_id')
            ->where(fn ($query) => $query->whereColumn('sale.financial_account_id', '<>', 'payment.financial_account_id')
                ->orWhereRaw('ROUND(sale.gross - payment.amount, 2) <> 0')
                ->orWhereRaw('ROUND(sale.gross - (SELECT COALESCE(SUM(gross), 0) FROM card_receivables
                    WHERE transaction_id = sale.id), 2) <> 0')
                ->orWhereRaw('sale.installments <> (SELECT COUNT(*) FROM card_receivables WHERE transaction_id = sale.id)')
                ->orWhereRaw('(sale.reversal_operation_id IS NULL) = EXISTS (SELECT 1 FROM financial_operations reversal
                    WHERE reversal.reversal_of_id = COALESCE(sale.operation_id, (SELECT settlement.operation_id
                        FROM financial_settlements settlement WHERE settlement.id = payment.settlement_id)))'))
            ->pluck('sale.id');
        foreach ($sales as $id) {
            $found[] = "Venda no cartão #{$id}: não confere com a baixa.";
        }
        foreach ([...$this->clearings->execute(), ...$this->corporate->execute()] as $message) {
            $found[] = $message;
        }

        $changes = DB::table('financial_installments as installment')
            ->whereRaw(self::date('installment.due_on').' <> '.self::date('COALESCE((SELECT change.new_due_on FROM financial_installment_reschedules change
                WHERE change.installment_id = installment.id ORDER BY change.sequence DESC LIMIT 1), installment.original_due_on)'))
            ->pluck('installment.id');
        foreach ($changes as $id) {
            $found[] = "Parcela #{$id}: o vencimento não confere com o histórico.";
        }

        foreach ($this->renegotiations() as $message) {
            $found[] = $message;
        }

        $refunds = DB::table('financial_entries as refund')->where('refund.origin', 'refund')
            ->whereRaw("(refund.canceled_at IS NULL) <> EXISTS (SELECT 1 FROM financial_settlements settlement
                WHERE settlement.entry_id = refund.id AND settlement.purpose = 'refund' AND NOT EXISTS (
                    SELECT 1 FROM financial_settlements reversal WHERE reversal.reverses_settlement_id = settlement.id))")
            ->pluck('refund.id');
        foreach ($refunds as $id) {
            $found[] = "Devolução #{$id}: a situação não confere com a operação.";
        }

        foreach (DB::table('financial_entries')->whereNull('refund_of_entry_id')
            ->whereExists(fn ($query) => $query->from('financial_operations')
                ->join('financial_settlements', 'financial_settlements.operation_id', '=', 'financial_operations.id')
                ->where('financial_operations.kind', 'refund')
                ->where(fn ($match) => $match->whereColumn('financial_settlements.entry_id', 'financial_entries.id')
                    ->orWhereIn('financial_settlements.entry_id', fn ($refund) => $refund->from('financial_entries as refund')
                        ->select('refund.id')->whereColumn('refund.refund_of_entry_id', 'financial_entries.id'))))
            ->pluck('id') as $id) {
            if ($this->refundable->total((int) $id)->isNegative()) {
                $found[] = "Lançamento #{$id}: devolvido mais do que o recebido ou pago.";
            }
        }

        return $found;
    }

    /**
     * O saldo encerrado, o título gerado e a composição precisam contar a mesma história.
     *
     * @return list<string>
     */
    private function renegotiations(): array
    {
        $found = [];
        $installments = DB::table('financial_installments as installment')
            ->whereRaw('ROUND(installment.renegotiated_amount - COALESCE((SELECT SUM(part.carried_amount)
                FROM financial_renegotiation_installments part
                JOIN financial_renegotiations deal ON deal.id = part.renegotiation_id AND deal.undone_at IS NULL
                WHERE part.installment_id = installment.id), 0), 2) <> 0')
            ->orWhereRaw('ROUND(installment.amount - installment.settled_amount - installment.renegotiated_amount, 2) < 0')->pluck('installment.id');
        foreach ($installments as $id) {
            $found[] = "Parcela #{$id}: o valor renegociado não confere.";
        }
        $deals = DB::table('financial_renegotiations as deal')->join('financial_entries as generated', 'generated.id', '=', 'deal.generated_entry_id')
            ->where(fn ($query) => $query->whereRaw('(deal.undone_at IS NULL) <> (generated.canceled_at IS NULL)')
                ->orWhereRaw("generated.origin <> 'renegotiated' OR generated.direction <> deal.direction")
                ->orWhereRaw('ROUND(generated.net_amount - deal.total_amount, 2) <> 0')
                ->orWhereRaw('ROUND(deal.carried_amount - (SELECT SUM(carried_amount) FROM financial_renegotiation_installments
                    WHERE renegotiation_id = deal.id), 2) <> 0')
                ->orWhereRaw("ROUND(deal.carried_amount - (SELECT COALESCE(SUM(gross_amount), 0) FROM financial_entry_items
                    WHERE entry_id = generated.id AND nature = 'carried'), 2) <> 0")
                ->orWhereRaw("ROUND(deal.items_amount - (SELECT COALESCE(SUM(net_amount), 0) FROM financial_entry_items
                    WHERE entry_id = generated.id AND nature = 'regular'), 2) <> 0"))->pluck('deal.id');
        $shares = DB::table('financial_renegotiations as deal')->whereNull('deal.undone_at')
            ->whereRaw('ROUND(deal.carried_amount - COALESCE((SELECT SUM(amount) FROM financial_renegotiation_apportionments
                WHERE renegotiation_id = deal.id), 0), 2) <> 0')->pluck('deal.id');
        foreach ($shares as $id) {
            $found[] = "Renegociação #{$id}: o rateio do saldo transferido não confere.";
        }
        foreach ($deals as $id) {
            $found[] = "Renegociação #{$id}: o novo título não confere com a composição.";
        }
        foreach (DB::table('financial_entries as entry')->where('entry.origin', 'renegotiated')->whereNotExists(fn ($query) => $query
            ->from('financial_renegotiations')->whereColumn('generated_entry_id', 'entry.id'))->pluck('entry.id') as $id) {
            $found[] = "Lançamento #{$id}: gerado por renegociação sem o registro dela.";
        }

        return $found;
    }

    /**
     * Só o dia, em texto: o SQLite dos testes guarda a hora junto.
     *
     * @param  literal-string  $column
     * @return literal-string
     */
    private static function date(string $column): string
    {
        return 'SUBSTR(CAST('.$column.' AS TEXT), 1, 10)';
    }
}
