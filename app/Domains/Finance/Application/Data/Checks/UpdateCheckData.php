<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Checks;

use App\Domains\Finance\Domain\DTOs\CheckDTO;
use Illuminate\Support\Facades\Validator;

final readonly class UpdateCheckData
{
    private function __construct(public CheckDTO $check, public int $version) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make(
            $input,
            [...CheckInput::rules(), ...CheckInput::amountRules(), 'version' => ['required', 'integer', 'min:1']],
            [...CheckInput::messages(), 'version' => 'Recarregue a página e tente de novo.'],
        )->validate();

        return new self(CheckInput::dto($values), (int) $values['version']);
    }
}
