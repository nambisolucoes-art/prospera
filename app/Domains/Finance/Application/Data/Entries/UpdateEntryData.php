<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Entries;

use Illuminate\Support\Facades\Validator;

final readonly class UpdateEntryData
{
    private function __construct(
        public EntryInput $entry,
        public int $version,
        // A ficha foi aberta só com vencimento e observações liberados.
        public bool $restricted,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            ...EntryInput::rules(),
            // O título gerado por renegociação pode ter mais itens que a ficha aceita. Neles, a edição só anota.
            'items' => ['required', 'array', 'min:1', 'max:1000'],
            'version' => ['required', 'integer', 'min:1'],
            'restricted' => ['sometimes', 'boolean'],
        ], [
            ...EntryInput::messages(),
        ])->validate();

        return new self(
            EntryInput::from($values),
            (int) $values['version'],
            (bool) ($values['restricted'] ?? false),
        );
    }
}
