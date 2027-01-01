<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use App\Support\Money;

/** Item do lançamento já calculado e classificado, pronto para gravar. */
final readonly class EntryItem
{
    /** @param list<EntryLine> $lines */
    public function __construct(
        public ?int $id,
        public int $itemId,
        public string $description,
        public string $unit,
        public string $unitLabel,
        public ?string $documentNumber,
        public ?string $complement,
        public ?int $sellerId,
        public string $quantity,
        public string $unitPrice,
        public Money $gross,
        public Money $discount,
        public Money $charges,
        public Money $net,
        public ?Classification $plan,
        public ?Classification $discountPlan,
        public array $lines,
    ) {}
}
