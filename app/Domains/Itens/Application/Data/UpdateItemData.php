<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Data;

use App\Domains\Itens\Domain\ValueObjects\ItemSettings;
use Illuminate\Support\Facades\Validator;

final readonly class UpdateItemData
{
    public function __construct(
        public string $description,
        public string $unit,
        public ItemSettings $settings,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        foreach (['sale_price', 'reference_cost'] as $field) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = str_replace(',', '.', $input[$field]);
            }
        }

        $values = Validator::make($input, self::rules(), self::messages())->validate();

        return new self(
            description: trim($values['description']),
            unit: $values['unit'],
            settings: ItemSettings::from($values),
        );
    }

    /** @return array<string,list<mixed>> */
    public static function rules(): array
    {
        $money = ['required', 'regex:/^\d{1,12}(\.\d{1,2})?$/D'];
        $percent = ['required', 'regex:/^\d{1,3}(\.\d{1,2})?$/D', 'numeric', 'gt:0', 'max:100'];

        return [
            'description' => ['required', 'string', 'max:180'],
            'unit' => ['required', 'string', 'max:12'],
            'code' => ['nullable', 'string', 'max:60'],
            'sale_price' => $money,
            'reference_cost' => $money,
            'revenue' => ['required', 'boolean'],
            'expense' => ['required', 'boolean'],
            'active' => ['required', 'boolean'],
            'revenue_plan_id' => ['nullable', 'integer', 'min:1'],
            'expense_plan_id' => ['nullable', 'integer', 'min:1'],
            'revenue_allocation' => ['sometimes', 'array', 'list', 'max:100'],
            'revenue_allocation.*' => ['array:center_id,percent'],
            'revenue_allocation.*.center_id' => ['required', 'integer', 'min:1'],
            'revenue_allocation.*.percent' => $percent,
            'expense_allocation' => ['sometimes', 'array', 'list', 'max:100'],
            'expense_allocation.*' => ['array:center_id,percent'],
            'expense_allocation.*.center_id' => ['required', 'integer', 'min:1'],
            'expense_allocation.*.percent' => $percent,
        ];
    }

    /** @return array<string,string> */
    public static function messages(): array
    {
        return [
            'description.required' => 'Informe a descrição.',
            'unit.required' => 'Selecione a unidade de medida.',
            'sale_price.regex' => 'Informe um preço de venda válido com até duas casas decimais.',
            'reference_cost.regex' => 'Informe um custo válido com até duas casas decimais.',
            '*.percent.*' => 'Informe um percentual maior que zero e de até 100%, com até duas casas decimais.',
        ];
    }
}
