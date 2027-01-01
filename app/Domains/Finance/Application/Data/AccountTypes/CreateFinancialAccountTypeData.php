<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\AccountTypes;

use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final readonly class CreateFinancialAccountTypeData
{
    private function __construct(
        public string $name,
        public FinancialAccountNature $nature,
        public bool $requiresBranch,
        public bool $requiresNumber,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, self::rules(), self::messages())->validate();

        return new self(
            $values['name'],
            FinancialAccountNature::from($values['nature']),
            (bool) ($values['requires_branch'] ?? false),
            (bool) ($values['requires_number'] ?? false),
        );
    }

    /** @return array<string,list<mixed>> */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'nature' => ['required', Rule::enum(FinancialAccountNature::class)],
            'requires_branch' => ['sometimes', 'boolean'],
            'requires_number' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string,string> */
    public static function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do tipo.',
            'name.max' => 'Use até 80 caracteres.',
            'nature' => 'Escolha a natureza do tipo de conta.',
        ];
    }
}
