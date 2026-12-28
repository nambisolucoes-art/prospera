<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Data;

use Illuminate\Support\Facades\Validator;

final readonly class CreateItemFinancialReferenceData
{
    public function __construct(public string $name, public bool $analytical, public ?int $parentId) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'analytical' => ['required', 'boolean'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
        ], [
            'name.required' => 'Informe a descrição.',
        ])->validate();

        return new self(
            trim($validated['name']),
            (bool) $validated['analytical'],
            isset($validated['parent_id']) ? (int) $validated['parent_id'] : null,
        );
    }
}
