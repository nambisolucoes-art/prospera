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
        $open = Money::of($row->gross)->minus(Money::of($row->cleared_amount));
        if (! $open->isPositive()) {
            return new self(Money::zero(), Money::zero());
        }
        $due = Money::of($row->fee)->minus(Money::of($row->cleared_fee));

        return new self($open, Money::cents(max(0, min($due->cents, $open->cents))));
    }

    /**
     * Venda estornada depois de compensada: o que a operadora ainda vai descontar.
     *
     * @param  \stdClass  $row  Linha de `card_receivables` com `reversal_operation_id` da venda
     */
    public static function adjustment(\stdClass $row): Money
    {
        return $row->reversal_operation_id === null ? Money::zero()
            : Money::of($row->cleared_amount)->minus(Money::of($row->adjusted_amount));
    }

    public function net(): Money
    {
        return $this->open->minus($this->fee);
    }
}
