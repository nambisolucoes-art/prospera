<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Cards;

use App\Domains\Finance\Domain\DTOs\CardTerminalDTO;

final readonly class CreateCardTerminalData
{
    private function __construct(public CardTerminalDTO $terminal) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        return new self(CardTerminalInput::from($input));
    }
}
