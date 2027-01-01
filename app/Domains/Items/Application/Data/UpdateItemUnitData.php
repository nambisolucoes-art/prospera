<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Data;

use Illuminate\Support\Facades\Validator;

final readonly class UpdateItemUnitData
{
    public function __construct(public string $name, public string $abbreviation) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'abbreviation' => ['required', 'string', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]{0,11}$/D'],
        ], [
            'name.required' => 'Informe a descrição.',
            'abbreviation.required' => 'Informe a abreviatura.',
            'abbreviation.regex' => 'Informe uma abreviatura de até 12 caracteres, sem espaços.',
        ])->validate();

        return new self(
            trim($validated['name']),
            strtoupper($validated['abbreviation']),
        );
    }
}
