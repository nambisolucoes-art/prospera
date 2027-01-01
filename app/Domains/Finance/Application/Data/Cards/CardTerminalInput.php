<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Cards;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Domains\Finance\Domain\DTOs\CardTerminalDTO;
use App\Domains\Finance\Domain\Enums\CardModality;
use App\Support\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Campos da maquineta, iguais no cadastro e na edição. */
final readonly class CardTerminalInput
{
    private const PERCENT = 'regex:/^\d{1,2}([.,]\d{1,2})?$/D';

    /**
     * @param  array<string,mixed>  $input
     * @param  array{plan:bool,center:bool}  $required
     */
    public static function from(array $input, array $required, bool $creating): CardTerminalDTO
    {
        $fees = (bool) ($input['fees_enabled'] ?? false);
        $values = Validator::make($input, self::rules($fees, $required, $creating), self::messages())->validate();

        return new CardTerminalDTO(
            name: $values['name'],
            number: $values['number'],
            settlementAccountId: isset($values['settlement_account_id']) ? (int) $values['settlement_account_id'] : null,
            planId: isset($values['plan_id']) ? (int) $values['plan_id'] : null,
            debitDays: (int) $values['debit_days'],
            firstUnit: $values['first_unit'],
            firstCount: (int) $values['first_count'],
            nextUnit: $values['next_unit'],
            nextCount: $values['next_unit'] === 'months' ? 1 : (int) $values['next_count'],
            feesEnabled: $fees,
            fixedFee: Money::of($fees ? $values['fixed_fee'] : '0'),
            rates: $fees ? self::rates($values) : [],
            supplierId: $fees ? (int) $values['supplier_id'] : null,
            feePlanId: $fees ? (int) $values['fee_plan_id'] : null,
            feeCenterId: $fees && isset($values['fee_center_id']) ? (int) $values['fee_center_id'] : null,
        );
    }

    /**
     * @param  array<string,mixed>  $values
     * @return list<array{modality:string,from:int,to:int,points:int}>
     */
    private static function rates(array $values): array
    {
        $points = static fn (string $percent): int => Money::of(str_replace(',', '.', $percent))->cents;
        $rates = [
            ['modality' => CardModality::Debit->value, 'from' => 1, 'to' => 1, 'points' => $points($values['debit_rate'])],
            ['modality' => CardModality::Credit->value, 'from' => 1, 'to' => 1, 'points' => $points($values['credit_rate'])],
        ];
        $from = 2;
        foreach (array_values($values['rates']) as $index => $rate) {
            $to = (int) $rate['to'];
            if ($to < $from) {
                throw ValidationException::withMessages(["rates.{$index}.to" => "Informe de {$from} a ".CardModality::MAX_INSTALLMENTS.'.']);
            }
            $rates[] = [
                'modality' => CardModality::Installments->value, 'from' => $from, 'to' => $to,
                'points' => $points($rate['percent']),
            ];
            $from = $to + 1;
        }

        return $rates;
    }

    /**
     * @param  array{plan:bool,center:bool}  $required
     * @return array<string,list<mixed>>
     */
    private static function rules(bool $fees, array $required, bool $creating): array
    {
        $unit = ['required', 'in:days,months'];
        // Com o controle ligado, a taxa é sempre dita: 0 é uma taxa contratada, e vazio é configuração que falta.
        $charged = $fees ? 'required' : 'nullable';

        return [
            'name' => ['required', 'string', 'max:50'],
            'number' => ['required', 'string', 'max:40'],
            'settlement_account_id' => [$creating ? 'required' : 'nullable', 'integer', 'min:1'],
            'plan_id' => [$required['plan'] ? 'required' : 'nullable', 'integer', 'min:1'],
            'debit_days' => ['required', 'integer', 'between:0,60'],
            'first_unit' => $unit,
            'first_count' => ['required', 'integer', 'between:1,365'],
            'next_unit' => $unit,
            'next_count' => ['nullable', 'required_if:next_unit,days', 'integer', 'between:1,365'],
            'fixed_fee' => [$charged, 'string', EntryInput::MONEY],
            'debit_rate' => [$charged, 'string', self::PERCENT],
            'credit_rate' => [$charged, 'string', self::PERCENT],
            'rates' => $fees ? ['required', 'array', 'min:1', 'max:23'] : ['nullable', 'array'],
            'rates.*.to' => ['required', 'integer', 'between:2,'.CardModality::MAX_INSTALLMENTS],
            'rates.*.percent' => [$charged, 'string', self::PERCENT],
            'supplier_id' => [$charged, 'integer', 'min:1'],
            'fee_plan_id' => [$charged, 'integer', 'min:1'],
            'fee_center_id' => [$fees && $required['center'] ? 'required' : 'nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string,string> */
    private static function messages(): array
    {
        $rate = 'Informe de 0 a 99,99. Use 0 se não houver taxa.';

        return [
            'name.required' => 'Informe o nome da maquineta.', 'name.max' => 'Use até 50 caracteres.',
            'number.required' => 'Informe o código de identificação.', 'number.max' => 'Use até 40 caracteres.', 'settlement_account_id' => 'Selecione a conta em que o dinheiro cai.',
            'plan_id' => 'Selecione o plano de contas dos recebíveis.', 'debit_days' => 'Informe de 0 a 60 dias.',
            'first_unit' => 'Escolha dias ou meses.', 'first_count' => 'Informe de 1 a 365.',
            'next_unit' => 'Escolha o intervalo.', 'next_count' => 'Informe de 1 a 365.',
            'fixed_fee' => 'Informe o valor. Use 0 se não houver taxa fixa.', 'debit_rate' => $rate, 'credit_rate' => $rate,
            'rates' => 'Informe a taxa do parcelado.', 'rates.*.percent' => $rate,
            'rates.*.to' => 'Informe de 2 a '.CardModality::MAX_INSTALLMENTS.'.',
            'supplier_id' => 'Selecione a operadora que cobra a taxa.',
            'fee_plan_id' => 'Selecione o plano de contas da despesa com taxas.',
            'fee_center_id' => 'Selecione o centro de custos das taxas.',
        ];
    }
}
