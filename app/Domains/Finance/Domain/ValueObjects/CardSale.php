<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use App\Domains\Finance\Domain\Enums\CardModality;
use App\Support\Money;
use Carbon\CarbonImmutable;

/** Venda no cartão já conferida, com a agenda e as taxas previstas. */
final readonly class CardSale
{
    /** @param list<array{due_on:CarbonImmutable,amount:Money,fee:Money,fixed:Money}> $rows */
    public function __construct(
        public \stdClass $terminal,
        public CardModality $modality,
        public Money $amount,
        public CarbonImmutable $soldOn,
        public int $basisPoints,
        public Money $fixedFee,
        public array $rows,
    ) {}
}
