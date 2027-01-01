<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use App\Support\Money;

/** Um movimento a gravar. Positivo melhora a posição da empresa; negativo piora. */
final readonly class MovementDraft
{
    public function __construct(
        public int $financialAccountId,
        public Money $amount,
        public ?string $description = null,
        public string $role = 'principal',
        public ?int $reversesMovementId = null,
    ) {}
}
