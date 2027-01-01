<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Parameters;

use App\Domains\Finance\Domain\Enums\AllocationMode;
use App\Domains\Finance\Domain\Enums\FinancialParameterKey;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/** Todos os parâmetros da tela, gravados juntos. Chave ausente não é alterada. */
final readonly class UpdateFinancialParametersData
{
    /**
     * @param  array<string,array{
     *     plan_id:?int,
     *     mode:AllocationMode,
     *     rates:list<array{center_id:int|string,percent:int|string|float}>,
     * }> $parameters
     */
    private function __construct(public array $parameters) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, self::rules(), self::messages())->validate();
        $parameters = [];
        foreach (FinancialParameterKey::cases() as $key) {
            $row = $values['parameters'][$key->value] ?? null;
            if ($row !== null) {
                $parameters[$key->value] = [
                    'plan_id' => isset($row['plan_id']) ? (int) $row['plan_id'] : null,
                    'mode' => AllocationMode::from($row['allocation_mode'] ?? 'inherit'),
                    'rates' => array_values($row['allocation'] ?? []),
                ];
            }
        }

        return new self($parameters);
    }

    /** @return array<string,list<mixed>> */
    public static function rules(): array
    {
        return [
            'parameters' => ['required', 'array'],
            'parameters.*.plan_id' => ['nullable', 'integer', 'min:1'],
            'parameters.*.allocation_mode' => ['sometimes', Rule::enum(AllocationMode::class)],
            'parameters.*.allocation' => ['sometimes', 'array', 'max:100'],
            'parameters.*.allocation.*.center_id' => ['required', 'integer', 'min:1'],
            'parameters.*.allocation.*.percent' => ['required', 'string', 'regex:/^\d{1,3}(\.\d{1,2})?$/D'],
        ];
    }

    /** @return array<string,string> */
    public static function messages(): array
    {
        return [
            'parameters.*.plan_id' => 'Selecione um plano de contas válido.',
            'parameters.*.allocation_mode' => 'Escolha como ratear por centro de custos.',
            'parameters.*.allocation.*.center_id' => 'Selecione um centro de custos.',
            'parameters.*.allocation.*.percent' => 'Informe um percentual com até duas casas decimais.',
        ];
    }
}
