<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Cards;

use App\Domains\Finance\Domain\DTOs\CardTerminalDTO;

final readonly class CreateCardTerminalData
{
    private function __construct(public CardTerminalDTO $terminal) {}

    /**
     * @param  array<string,mixed>  $input
     * @param  array{plan:bool,center:bool}  $required
     */
    public static function fromInput(array $input, array $required): self
    {
        return new self(CardTerminalInput::from($input, $required, creating: true));
    }
}
