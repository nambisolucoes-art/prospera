<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Data;

final readonly class UpdateItemData
{
    /** @param array<string,mixed> $settings */
    public function __construct(
        public string $description,
        public string $unit,
        public array $settings,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = ItemInput::validate($input, self::rules());

        return new self(
            description: trim($values['description']),
            unit: $values['unit'],
            settings: $values,
        );
    }

    /** @return array<string,list<mixed>> */
    public static function rules(): array
    {
        return [
            ...ItemInput::rules(),
        ];
    }
}
