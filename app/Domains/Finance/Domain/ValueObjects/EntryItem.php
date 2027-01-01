<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use App\Support\Money;

/** Item do lançamento já calculado e classificado, pronto para gravar. */
final readonly class EntryItem
{
    public const REGULAR = 'regular';

    /** Saldo de outro título, já reconhecido no resultado dele. */
    public const CARRIED = 'carried';

    /** @param list<EntryLine> $lines */
    public function __construct(
        public ?int $id,
        /** Nulo na taxa da operadora, classificada pela maquineta. */
        public ?int $itemId,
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
        public string $nature = self::REGULAR,
    ) {}
}
