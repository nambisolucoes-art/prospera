<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\CorporateCards;

use App\Domains\Finance\Domain\DTOs\CorporateCardDTO;

final readonly class CreateCorporateCardData
{
    private function __construct(public CorporateCardDTO $card) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        return new self(CorporateCardInput::from($input));
    }
}
