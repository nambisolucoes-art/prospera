<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Accounts;

use App\Domains\Finance\Domain\DTOs\FinancialAccountDTO;
use Illuminate\Support\Facades\Validator;

final readonly class CreateFinancialAccountData
{
    private function __construct(
        public FinancialAccountDTO $account,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, self::rules(), self::messages())->validate();

        return new self(
            new FinancialAccountDTO(
                name: $values['name'],
                typeId: (int) $values['type_id'],
                bankId: isset($values['bank_id']) ? (int) $values['bank_id'] : null,
                branch: $values['branch'] ?? null,
                branchDigit: isset($values['branch_digit']) ? strtoupper($values['branch_digit']) : null,
                number: $values['number'] ?? null,
                numberDigit: isset($values['number_digit']) ? strtoupper($values['number_digit']) : null,
                planId: isset($values['plan_id']) ? (int) $values['plan_id'] : null,
                allowsNegative: (bool) $values['allows_negative'],
                purpose: $values['purpose'] ?? null,
                bankReason: $values['bank_reason'] ?? null,
                acknowledged: (bool) ($values['acknowledged'] ?? false),
            ),
        );
    }

    /** @return array<string,list<mixed>> */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'type_id' => ['required', 'integer', 'min:1'],
            'bank_id' => ['nullable', 'integer', 'min:1'],
            'branch' => ['nullable', 'string', 'regex:/^[0-9]{1,10}$/D'],
            'branch_digit' => ['nullable', 'string', 'regex:/^[0-9Xx]{1,2}$/D'],
            'number' => ['nullable', 'string', 'regex:/^[0-9A-Za-z.]{1,20}$/D'],
            'number_digit' => ['nullable', 'string', 'regex:/^[0-9Xx]{1,2}$/D'],
            'plan_id' => ['nullable', 'integer', 'min:1'],
            'allows_negative' => ['required', 'boolean'],
            'purpose' => ['nullable', 'string', 'max:160'],
            'bank_reason' => ['nullable', 'string', 'min:5', 'max:500'],
            'acknowledged' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string,string> */
    public static function messages(): array
    {
        return [
            'name.required' => 'Informe o nome da conta.',
            'name.max' => 'Use até 80 caracteres.',
            'type_id' => 'Selecione o tipo da conta.',
            'bank_id' => 'Selecione o banco.',
            'branch' => 'Informe a agência só com números.',
            'branch_digit' => 'Informe o dígito da agência.',
            'number' => 'Informe o número da conta sem o dígito.',
            'number_digit' => 'Informe o dígito da conta.',
            'plan_id' => 'Selecione um plano de contas válido.',
            'allows_negative' => 'Informe se a conta aceita saldo negativo.',
            'purpose' => 'Use até 160 caracteres.',
            'bank_reason' => 'Explique a correção, com ao menos 5 caracteres.',
        ];
    }
}
