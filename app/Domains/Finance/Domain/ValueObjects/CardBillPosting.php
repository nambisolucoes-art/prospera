<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

/** A baixa que paga uma fatura também abate a dívida na conta do cartão, na mesma operação. */
final readonly class CardBillPosting
{
    public function __construct(public int $cardAccountId, public string $label) {}
}
