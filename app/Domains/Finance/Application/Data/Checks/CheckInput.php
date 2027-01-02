<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Checks;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Domains\Finance\Domain\DTOs\CheckDTO;
use App\Domains\Finance\Domain\Enums\CheckKind;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

/** Campos do cheque, iguais no cadastro, na edição e no cheque novo de uma baixa. */
final class CheckInput
{
    /** @param array<string,mixed> $values */
    public static function dto(array $values): CheckDTO
    {
        return new CheckDTO(
            kind: CheckKind::from($values['kind']),
            registeredOn: CarbonImmutable::parse($values['registered_on']),
            goodOn: CarbonImmutable::parse($values['good_on']),
            financialAccountId: (int) $values['financial_account_id'],
            number: $values['number'],
            holder: $values['holder'],
            amount: Money::of($values['amount']),
            bankId: isset($values['bank_id']) ? (int) $values['bank_id'] : null,
            branch: $values['branch'] ?? null,
            accountNumber: $values['account_number'] ?? null,
        );
    }

    /**
     * @param  string  $prefix  Caminho até os campos, com ponto no fim
     * @param  string  $presence  Regra de presença: sempre obrigatório, ou só quando há cheque novo
     * @return array<string,list<mixed>>
     */
    public static function rules(string $prefix = '', string $presence = 'required'): array
    {
        $third = 'required_if:'.$prefix.'kind,'.CheckKind::ThirdParty->value;
        $date = ['date_format:Y-m-d', 'after:1999-12-31', 'before:2100-01-01'];

        return [
            $prefix.'kind' => [$presence, 'string', Rule::enum(CheckKind::class)],
            $prefix.'registered_on' => [$presence, ...$date],
            $prefix.'good_on' => [$presence, ...$date],
            $prefix.'financial_account_id' => [$presence, 'integer', 'min:1'],
            $prefix.'number' => [$presence, 'string', 'max:20', 'regex:/^[0-9A-Za-z .\-\/]+$/D'],
            $prefix.'holder' => [$presence, 'string', 'max:120'],
            $prefix.'bank_id' => ['nullable', $third, 'integer', 'min:1'],
            $prefix.'branch' => ['nullable', $third, 'string', 'max:12', 'regex:/^[0-9A-Za-z .\-\/]+$/D'],
            $prefix.'account_number' => ['nullable', $third, 'string', 'max:24', 'regex:/^[0-9A-Za-z .\-\/]+$/D'],
        ];
    }

    /** @return array<string,list<mixed>> */
    public static function amountRules(): array
    {
        return ['amount' => ['required', 'string', EntryInput::MONEY]];
    }

    /** @return array<string,string> */
    public static function messages(string $prefix = ''): array
    {
        return [
            $prefix.'kind' => 'Selecione o tipo do cheque.', $prefix.'registered_on' => 'Informe a data de cadastro.',
            $prefix.'good_on' => 'Informe a data do bom para.', $prefix.'financial_account_id' => 'Selecione a conta.',
            $prefix.'number' => 'Informe o número do cheque, com até 20 caracteres.',
            $prefix.'holder' => 'Informe o titular, com até 120 caracteres.', $prefix.'bank_id' => 'Selecione o banco.',
            $prefix.'branch' => 'Informe a agência, com até 12 caracteres.',
            $prefix.'account_number' => 'Informe a conta do emitente, com até 24 caracteres.',
            $prefix.'amount' => 'Informe o valor.',
        ];
    }
}
