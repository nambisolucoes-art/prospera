<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\CardBrands;

use Illuminate\Support\Facades\Validator;

final readonly class UpdateCardBrandData
{
    private function __construct(public string $name) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, ['name' => ['required', 'string', 'max:40']], [
            'name.required' => 'Informe o nome da bandeira.', 'name.max' => 'Use até 40 caracteres.',
        ])->validate();

        return new self($values['name']);
    }
}
