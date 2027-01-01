<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Banks;

use Illuminate\Support\Facades\Validator;

final readonly class CreateBankData
{
    private function __construct(
        public string $name,
        public ?string $code,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, self::rules(), self::messages())->validate();

        return new self(
            $values['name'],
            $values['code'] ?? null,
        );
    }

    /** @return array<string,list<mixed>> */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'code' => ['nullable', 'string', 'regex:/^\d{3}$/D'],
        ];
    }

    /** @return array<string,string> */
    public static function messages(): array
    {
        return [
            'name.required' => 'Informe o nome do banco.',
            'name.max' => 'Use até 160 caracteres.',
            'code.regex' => 'Informe os três números do código, com os zeros à esquerda.',
        ];
    }
}
