<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use App\Support\Money;
use Carbon\CarbonImmutable;

/** Compra no cartão da empresa, conferida e com a agenda pronta para gravar. */
final readonly class CorporatePurchase
{
    /** @param list<array{closing_on:CarbonImmutable,due_on:CarbonImmutable,amount:Money}> $rows */
    public function __construct(public \stdClass $card, public array $rows) {}
}
