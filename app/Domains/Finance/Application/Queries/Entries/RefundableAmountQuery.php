<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Quanto do lançamento foi recebido ou pago em dinheiro e ainda não voltou (plano 005, seção 6.10): principal já sem
 * desconto financeiro, menos estornos e devoluções. Juros, multa e abatimentos ficam de fora.
 */
final readonly class RefundableAmountQuery
{
    private const PURPOSE = 'COALESCE(original.purpose, settlement.purpose)';

    public function total(int $entryId): Money
    {
        $kept = Money::sum($this->installments($entryId));
        // Devolução por venda cancelada ou reduzida mora no lançamento oposto, e ocupa o limite mesmo antes de ser quitada.
        $returned = DB::table('financial_entries')->where('refund_of_entry_id', $entryId)->whereNull('canceled_at')
            ->sum('net_amount');
        $abated = DB::table('financial_settlement_payments as payment')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
            ->join('financial_entries as entry', 'entry.id', '=', 'settlement.entry_id')
            ->where('entry.refund_of_entry_id', $entryId)->whereNull('entry.canceled_at')->where('payment.behavior', 'offset')
            ->selectRaw('SUM(settlement.sign * payment.amount) as total')->value('total');

        return $kept->minus(Money::of($returned))->plus(Money::of($abated));
    }

    /** Devolução registrada que ainda não foi paga nem descontada. */
    public function unpaid(int $entryId): Money
    {
        $returned = DB::table('financial_entries')->where('refund_of_entry_id', $entryId)->whereNull('canceled_at')->sum('net_amount');
        $settled = DB::table('financial_settlement_installments as part')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'part.settlement_id')
            ->join('financial_entries as entry', 'entry.id', '=', 'settlement.entry_id')
            ->where('entry.refund_of_entry_id', $entryId)->whereNull('entry.canceled_at')
            ->selectRaw('SUM(settlement.sign * part.principal) as total')->value('total');

        return Money::of($returned)->minus(Money::of($settled));
    }

    /** Data da primeira baixa ainda valendo. */
    public function firstSettlementOn(int $entryId): ?string
    {
        return $this->firstOn(DB::table('financial_settlements as settlement')->where('settlement.entry_id', $entryId)
            ->where('settlement.purpose', 'settlement'));
    }

    /** Data da primeira devolução ainda valendo, com a dívida mantida ou não. */
    public function firstRefundOn(int $entryId): ?string
    {
        $entry = DB::table('financial_entries')->where('refund_of_entry_id', $entryId)->whereNull('canceled_at')->min('issued_on');
        $owed = $this->firstOn(DB::table('financial_settlements as settlement')->where('settlement.entry_id', $entryId)
            ->where('settlement.purpose', 'refund'));
        $dates = array_filter([$entry === null ? null : substr((string) $entry, 0, 10), $owed]);

        return $dates === [] ? null : min($dates);
    }

    private function firstOn(Builder $settlements): ?string
    {
        $date = $settlements->whereNotExists(fn (Builder $reversal) => $reversal->from('financial_settlements as reversal')
            ->whereColumn('reversal.reverses_settlement_id', 'settlement.id'))->min('settlement.effective_on');

        return $date === null ? null : substr((string) $date, 0, 10);
    }

    /** @return array<int,Money> Parcela => dinheiro que entrou por ela e não foi devolvido com a dívida mantida */
    public function installments(int $entryId): array
    {
        return DB::table('financial_settlement_installments as part')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'part.settlement_id')
            ->leftJoin('financial_settlements as original', 'original.id', '=', 'settlement.reverses_settlement_id')
            ->where('settlement.entry_id', $entryId)->whereRaw(self::PURPOSE." IN ('settlement', 'refund')")
            ->groupBy('part.installment_id')->select('part.installment_id')
            ->selectRaw('SUM(settlement.sign * (part.principal - part.discount)) as total')->pluck('total', 'installment_id')
            ->map(static fn ($total): Money => Money::of($total))->all();
    }
}
