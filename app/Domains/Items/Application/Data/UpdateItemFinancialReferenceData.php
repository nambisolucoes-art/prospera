<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Data;

use Illuminate\Support\Facades\Validator;

final readonly class UpdateItemFinancialReferenceData
{
    public function __construct(public string $name, public bool $analytical) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'analytical' => ['required', 'boolean'],
        ], [
            'name.required' => 'Informe a descrição.',
        ])->validate();

        return new self(
            trim($validated['name']),
            (bool) $validated['analytical'],
        );
    }
}
