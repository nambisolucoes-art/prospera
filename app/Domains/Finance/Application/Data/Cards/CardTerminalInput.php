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

    /** @param array<string,mixed> $input */
    public static function from(array $input): CardTerminalDTO
    {
        $fees = (bool) ($input['fees_enabled'] ?? false);
        $values = Validator::make($input, self::rules($fees), self::messages())->validate();

        return new CardTerminalDTO(
            name: $values['name'],
            number: $values['number'] ?? null,
            settlementAccountId: (int) $values['settlement_account_id'],
            planId: isset($values['plan_id']) ? (int) $values['plan_id'] : null,
            debitDays: (int) $values['debit_days'],
            firstUnit: $values['first_unit'],
            firstCount: (int) $values['first_count'],
            nextUnit: $values['next_unit'],
            nextCount: $values['next_unit'] === 'months' ? 1 : (int) $values['next_count'],
            feesEnabled: $fees,
            fixedFee: Money::of($fees ? $values['fixed_fee'] ?? '0' : '0'),
            rates: $fees ? self::rates($values) : [],
            supplierId: isset($values['supplier_id']) ? (int) $values['supplier_id'] : null,
            feeItemId: isset($values['fee_item_id']) ? (int) $values['fee_item_id'] : null,
            feeMethodId: isset($values['fee_method_id']) ? (int) $values['fee_method_id'] : null,
        );
    }

    /**
     * @param  array<string,mixed>  $values
     * @return list<array{modality:string,from:int,to:int,points:int}>
     */
    private static function rates(array $values): array
    {
        $points = static fn (?string $percent): int => Money::of(str_replace(',', '.', $percent ?? '0'))->cents;
        $rates = [
            ['modality' => CardModality::Debit->value, 'from' => 1, 'to' => 1, 'points' => $points($values['debit_rate'] ?? null)],
            ['modality' => CardModality::Credit->value, 'from' => 1, 'to' => 1, 'points' => $points($values['credit_rate'] ?? null)],
        ];
        $from = 2;
        foreach (array_values($values['rates']) as $index => $rate) {
            $to = (int) $rate['to'];
            if ($to < $from) {
                throw ValidationException::withMessages(["rates.{$index}.to" => "Informe de {$from} a ".CardModality::MAX_INSTALLMENTS.'.']);
            }
            $rates[] = [
                'modality' => CardModality::Installments->value, 'from' => $from, 'to' => $to,
                'points' => $points($rate['percent'] ?? null),
            ];
            $from = $to + 1;
        }

        return $rates;
    }

    /** @return array<string,list<mixed>> */
    private static function rules(bool $fees): array
    {
        $unit = ['required', 'in:days,months'];

        return [
            'name' => ['required', 'string', 'max:50'],
            'number' => ['nullable', 'string', 'max:40'],
            'settlement_account_id' => ['required', 'integer', 'min:1'],
            'plan_id' => ['nullable', 'integer', 'min:1'],
            'debit_days' => ['required', 'integer', 'between:0,60'],
            'first_unit' => $unit,
            'first_count' => ['required', 'integer', 'between:1,365'],
            'next_unit' => $unit,
            'next_count' => ['nullable', 'required_if:next_unit,days', 'integer', 'between:1,365'],
            'fixed_fee' => ['nullable', 'string', EntryInput::MONEY],
            'debit_rate' => ['nullable', 'string', self::PERCENT],
            'credit_rate' => ['nullable', 'string', self::PERCENT],
            'rates' => $fees ? ['required', 'array', 'min:1', 'max:23'] : ['nullable', 'array'],
            'rates.*.to' => ['required', 'integer', 'between:2,'.CardModality::MAX_INSTALLMENTS],
            'rates.*.percent' => ['nullable', 'string', self::PERCENT],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'fee_item_id' => ['nullable', 'integer', 'min:1'],
            'fee_method_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array<string,string> */
    private static function messages(): array
    {
        $rate = 'Informe de 0 a 99,99.';

        return [
            'name.required' => 'Informe o nome da maquineta.', 'name.max' => 'Use até 50 caracteres.',
            'number' => 'Use até 40 caracteres.', 'settlement_account_id' => 'Selecione a conta em que o dinheiro cai.',
            'plan_id' => 'Selecione um plano de contas válido.', 'debit_days' => 'Informe de 0 a 60 dias.',
            'first_unit' => 'Escolha dias ou meses.', 'first_count' => 'Informe de 1 a 365.',
            'next_unit' => 'Escolha o intervalo.', 'next_count' => 'Informe de 1 a 365.',
            'fixed_fee' => 'Informe um valor válido.', 'debit_rate' => $rate, 'credit_rate' => $rate,
            'rates' => 'Informe a taxa do parcelado.', 'rates.*.percent' => $rate,
            'rates.*.to' => 'Informe de 2 a '.CardModality::MAX_INSTALLMENTS.'.',
            'supplier_id' => 'Selecione a operadora.', 'fee_item_id' => 'Selecione o item de despesa.',
            'fee_method_id' => 'Selecione a forma.',
        ];
    }
}
