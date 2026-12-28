<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Data;

final readonly class CreateItemData
{
    /**
     * @param  array<string,mixed>  $settings
     * @param  list<string>  $additionalCompanies
     */
    public function __construct(
        public string $description,
        public string $unit,
        public array $settings,
        public ?int $catalogItemId,
        public array $additionalCompanies,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = ItemInput::validate($input, self::rules());

        return new self(
            description: trim($values['description']),
            unit: $values['unit'],
            settings: $values,
            catalogItemId: isset($values['catalog_item_id']) ? (int) $values['catalog_item_id'] : null,
            additionalCompanies: $values['additional_companies'] ?? [],
        );
    }

    /** @return array<string,list<mixed>> */
    public static function rules(): array
    {
        return [
            ...ItemInput::rules(),
            'additional_companies' => ['sometimes', 'array', 'list'],
            'additional_companies.*' => ['required', 'string', 'distinct', 'max:40'],
            'catalog_item_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
