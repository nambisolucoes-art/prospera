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

    /** Fatura de cartão: liquida o que as compras já reconheceram. Vem da origem do lançamento, e não do cadastro do item. */
    public const CARD_BILL = 'card_bill';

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

    public function billed(): self
    {
        return clone ($this, ['nature' => self::CARD_BILL]);
    }
}
