<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Quanto de cada linha classificada do lançamento já foi baixado ou renegociado. Base da apropriação e do saldo renegociado. */
final readonly class EntryLineBalanceQuery
{
    /** @return list<array{line:\stdClass,settled:Money,open:Money}> */
    public function execute(int $entryId): array
    {
        $done = DB::table('financial_settlement_apportionments as part')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'part.settlement_id')
            ->where('settlement.entry_id', $entryId)->where('part.component', 'principal')
            ->groupBy('part.entry_item_id', 'part.type', 'part.center_id')
            ->get(['part.entry_item_id', 'part.type', 'part.center_id', DB::raw('SUM(part.amount * settlement.sign) as total')])
            ->mapWithKeys(fn ($row): array => [
                self::key($row) => Money::of($row->total)->cents,
            ]);

        $carried = DB::table('financial_renegotiation_apportionments as part')
            ->join('financial_renegotiations as deal', 'deal.id', '=', 'part.renegotiation_id')
            ->where('deal.original_entry_id', $entryId)->whereNull('deal.undone_at')
            ->groupBy('part.entry_item_id', 'part.type', 'part.center_id')
            ->get(['part.entry_item_id', 'part.type', 'part.center_id', DB::raw('SUM(part.amount) as total')])
            ->mapWithKeys(fn ($row): array => [self::key($row) => Money::of($row->total)->cents]);

        $lines = DB::table('financial_entry_lines')->where('entry_id', $entryId)->orderBy('id')->get()->values()->all();
        $settled = array_map(static fn (\stdClass $line): int => (int) $done->get(self::key($line), 0), $lines);
        $open = self::level(array_map(static fn (\stdClass $line, int $part): int => Money::of($line->net_amount)->cents - $part - (int) $carried->get(self::key($line), 0), $lines, $settled));
        $settled = self::level($settled);

        return array_map(static fn (\stdClass $line, int $part, int $rest): array => [
            'line' => $line, 'settled' => Money::cents($part), 'open' => Money::cents($rest),
        ], $lines, $settled, $open);
    }

    /**
     * O que sai de cada linha quando parte do saldo é renegociada, na proporção do que falta em cada uma.
     *
     * @return list<array{line:\stdClass,settled:Money,open:Money}>
     */
    public function share(int $entryId, Money $amount): array
    {
        $rows = $this->execute($entryId);
        $weights = array_map(static fn (array $row): int => $row['open']->cents, $rows);
        if ($amount->cents > array_sum($weights)) {
            throw ValidationException::withMessages(['_form' => 'O saldo das parcelas não confere com o dos itens. Nada foi gravado: avise o suporte.']);
        }

        return array_map(static fn (array $row, Money $part): array => [...$row, 'open' => $part], $rows, $amount->allocate($weights));
    }

    private static function key(\stdClass $row): string
    {
        return $row->entry_item_id.'|'.$row->type.'|'.$row->center_id;
    }

    /**
     * Baixas e devoluções seguidas podem levar uma linha um centavo além do que ela vale. As outras absorvem a diferença,
     * e a soma das linhas continua igual ao saldo do título.
     *
     * @param  array<int,int>  $cents
     * @return array<int,int>
     */
    private static function level(array $cents): array
    {
        $excess = -array_sum(array_filter($cents, static fn (int $value): bool => $value < 0));
        $cents = array_map(static fn (int $value): int => max(0, $value), $cents);
        if ($excess === 0 || $excess > array_sum($cents)) {
            return $cents;
        }

        return array_map(static fn (int $value, Money $share): int => $value - $share->cents, $cents, Money::cents($excess)->allocate($cents));
    }
}
