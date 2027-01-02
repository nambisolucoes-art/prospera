<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Fechamento, vencimento e mês da fatura, tirados das parcelas marcadas e da data em que se fatura. */
final readonly class CardBillPlan
{
    private function __construct(public CarbonImmutable $closedOn, public CarbonImmutable $dueOn, public string $reference) {}

    /**
     * As compras marcadas são todas da mesma fatura. O crédito abate, mas não muda o vencimento, a não ser que seja
     * posterior a ele.
     *
     * @param  Collection<int,\stdClass>  $charges
     */
    public static function for(Collection $charges, CarbonImmutable $on): self
    {
        $day = static fn (mixed $value): string => substr((string) $value, 0, 10);
        $base = $charges->where('direction', 'charge')
            ->sortBy(static fn (\stdClass $row): string => $day($row->closing_on).$day($row->due_on))->values()->last();
        if ($base === null) {
            throw new \LogicException('Fatura sem compra.');
        }
        $posted = (string) $charges->map(static fn (\stdClass $row): string => $day($row->posted_on))->max();
        $closed = max(min($day($base->closing_on), $on->toDateString()), $posted);

        return new self(CarbonImmutable::parse($closed), CarbonImmutable::parse(max($day($base->due_on), $closed)), substr($day($base->due_on), 0, 7));
    }

    /**
     * Compras menos créditos. Zero quando os créditos cobrem tudo, e então não há o que faturar.
     *
     * @param  Collection<int,\stdClass>  $charges
     */
    public static function total(Collection $charges): Money
    {
        $sum = static fn (string $direction): Money => Money::sum($charges->where('direction', $direction)
            ->map(static fn (\stdClass $row): Money => Money::of($row->amount))->all());
        $total = $sum('charge')->minus($sum('credit'));

        return $total->isNegative() ? Money::zero() : $total;
    }
}
