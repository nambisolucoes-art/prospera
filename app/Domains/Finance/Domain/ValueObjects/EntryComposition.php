<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use App\Support\Money;

/** Itens calculados no servidor e os totais do lançamento. */
final readonly class EntryComposition
{
    public Money $gross;

    public Money $discount;

    public Money $charges;

    public Money $net;

    /** @param list<EntryItem> $items */
    public function __construct(public array $items)
    {
        $this->gross = Money::sum(array_map(static fn (EntryItem $item): Money => $item->gross, $items));
        $this->discount = Money::sum(array_map(static fn (EntryItem $item): Money => $item->discount, $items));
        $this->charges = Money::sum(array_map(static fn (EntryItem $item): Money => $item->charges, $items));
        $this->net = Money::sum(array_map(static fn (EntryItem $item): Money => $item->net, $items));
    }
}
