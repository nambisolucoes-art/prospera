<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Application\Data;

use Illuminate\Support\Facades\Validator;

final readonly class UpdateAccountingRequirementsData
{
    private function __construct(
        public bool $planRequired,
        public bool $costCenterRequired,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, self::rules(), self::messages())->validate();

        return new self((bool) $values['plan_required'], (bool) $values['cost_center_required']);
    }

    /** @return array<string,list<string>> */
    public static function rules(): array
    {
        return [
            'plan_required' => ['required', 'boolean'],
            'cost_center_required' => ['required', 'boolean'],
        ];
    }

    /** @return array<string,string> */
    public static function messages(): array
    {
        return [
            'plan_required.*' => 'Informe se o plano de contas é obrigatório.',
            'cost_center_required.*' => 'Informe se o centro de custos é obrigatório.',
        ];
    }
}
