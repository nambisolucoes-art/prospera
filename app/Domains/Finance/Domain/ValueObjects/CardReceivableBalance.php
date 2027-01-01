<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use App\Support\Money;

/** O que resta de um repasse e a taxa ainda prevista sobre esse resto (plano 005, 8.3 e 8.4). */
final readonly class CardReceivableBalance
{
    private function __construct(public Money $open, public Money $fee) {}

    /** @param \stdClass $row Linha de `card_receivables` */
    public static function of(\stdClass $row): self
    {
        $gross = Money::of($row->gross);
        $cancelled = Money::of($row->cancelled_amount);
        $open = $gross->minus(Money::of($row->cleared_amount))->minus($cancelled);
        if (! $open->isPositive()) {
            return new self(Money::zero(), Money::zero());
        }
        $due = self::fee($row)->minus(Money::of($row->cleared_fee));

        return new self($open, Money::cents(max(0, min($due->cents, $open->cents))));
    }

    /**
     * Taxa prevista sobre o que não foi cancelado. O cancelamento leva junto a parte percentual; a fixa é da operação e continua.
     *
     * @param  \stdClass  $row  Linha de `card_receivables`
     */
    public static function fee(\stdClass $row): Money
    {
        $kept = Money::of($row->gross)->minus(Money::of($row->cancelled_amount));
        if (! $kept->isPositive()) {
            return Money::zero();
        }
        $fixed = Money::of($row->fixed_fee);

        return Money::of($row->fee)->minus($fixed)->allocate([$kept->cents, Money::of($row->cancelled_amount)->cents])[0]->plus($fixed);
    }

    public function net(): Money
    {
        return $this->open->minus($this->fee);
    }
}
