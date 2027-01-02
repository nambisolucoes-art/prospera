<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Checks;

use App\Domains\Finance\Domain\DTOs\CheckDTO;
use Illuminate\Support\Facades\Validator;

final readonly class CreateCheckData
{
    private function __construct(public CheckDTO $check) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        return new self(CheckInput::dto(Validator::make(
            $input,
            [...CheckInput::rules(), ...CheckInput::amountRules()],
            CheckInput::messages(),
        )->validate()));
    }
}
