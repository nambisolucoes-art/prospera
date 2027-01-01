<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Data;

use App\Domains\Items\Domain\Enums\AccountNature;
use App\Domains\Items\Domain\Enums\ResultClassification;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final readonly class CreateItemFinancialReferenceData
{
    public function __construct(
        public string $name,
        public bool $analytical,
        public ?int $parentId,
        public ?AccountNature $nature = null,
        public ?ResultClassification $resultClassification = null,
        public bool $transitory = false,
        public bool $passThrough = false,
        public bool $active = true,
        public ?string $code = null,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $validated = Validator::make($input, self::rules(), self::messages())->validate();

        return new self(
            name: trim($validated['name']),
            code: $validated['code'] ?? null,
            analytical: (bool) $validated['analytical'],
            parentId: isset($validated['parent_id']) ? (int) $validated['parent_id'] : null,
            nature: isset($validated['nature']) ? AccountNature::from($validated['nature']) : null,
            resultClassification: isset($validated['result_classification'])
                ? ResultClassification::from($validated['result_classification']) : null,
            transitory: (bool) ($validated['transitory'] ?? false),
            passThrough: (bool) ($validated['pass_through'] ?? false),
            active: (bool) ($validated['active'] ?? true),
        );
    }

    /** @return array<string,list<mixed>> */
    public static function rules(): array
    {
        return [
            'code' => ['nullable', 'string', 'max:240', 'regex:/\A[1-9][0-9]{0,14}(?:\.[1-9][0-9]{0,14})*\z/'],
            'name' => ['required', 'string', 'max:120'],
            'analytical' => ['required', 'boolean'],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'nature' => ['nullable', Rule::enum(AccountNature::class)],
            'result_classification' => ['nullable', Rule::enum(ResultClassification::class)],
            'transitory' => ['sometimes', 'boolean'],
            'pass_through' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string,string> */
    public static function messages(): array
    {
        return [
            'code.regex' => 'Use números positivos separados por pontos, sem zeros à esquerda.',
            'name.required' => 'Informe a descrição.',
        ];
    }
}
