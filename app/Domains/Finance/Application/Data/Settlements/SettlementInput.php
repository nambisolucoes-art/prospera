<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Settlements;

use App\Domains\Finance\Application\Data\Checks\CheckInput;
use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Domains\Finance\Domain\Enums\CardModality;
use App\Support\Money;
use Carbon\CarbonImmutable;

/** Bloco `settlement`, igual no cadastro com baixa e na baixa posterior. */
final readonly class SettlementInput
{
    /**
     * @param  array<int,array{ref:string,principal:Money,discount:Money,interest:Money,fine:Money}>  $installments  A posição identifica o campo de erro
     * @param  array<int,array<string,mixed>>  $payments
     */
    private function __construct(
        public CarbonImmutable $effectiveOn,
        public ?string $notes,
        public array $installments,
        public array $payments,
    ) {}

    /** @param array<string,mixed> $values */
    public static function from(array $values): self
    {
        return new self(
            CarbonImmutable::parse($values['effective_on']),
            $values['notes'] ?? null,
            array_values(array_map(static fn (array $row): array => [
                'ref' => (string) ($row['id'] ?? $row['key'] ?? ''), 'principal' => Money::of($row['principal']),
                'discount' => Money::of($row['discount'] ?? '0'), 'interest' => Money::of($row['interest'] ?? '0'),
                'fine' => Money::of($row['fine'] ?? '0'),
            ], $values['installments'])),
            array_values($values['payments']),
        );
    }

    /**
     * Uma baixa por data de recebimento e uma para cada cheque: a devolução de um estorna só a parte dele. Cada uma cobre as
     * parcelas em ordem, com desconto, juros e multa na proporção do que recebeu.
     *
     * @return list<self>
     */
    public function byDate(): array
    {
        $groups = [];
        foreach ($this->payments as $index => $payment) {
            $date = $payment['effective_on'] ?? $this->effectiveOn->toDateString();
            $groups[$date.(isset($payment['check']) ? sprintf('|%03d', $index) : '')][$index] = $payment;
        }
        ksort($groups);
        $due = array_map(static fn (array $row): int => $row['principal']->minus($row['discount'])->plus($row['interest'])
            ->plus($row['fine'])->cents, $this->installments);
        $paid = array_sum(array_map(static fn (array $row): int => Money::of($row['amount'])->cents, $this->payments));
        // Sem fechar a conta não há o que repartir: a baixa inteira segue e é recusada com a mensagem certa.
        if ($due === [] || count($groups) === 1 || $paid !== array_sum($due) || min($due) <= 0) {
            return [new self(self::groupDate((string) array_key_first($groups)), $this->notes, $this->installments, $this->payments)];
        }

        $covered = array_map(static fn (): int => 0, $due);
        $settlements = [];
        foreach ($groups as $group => $payments) {
            $left = array_sum(array_map(static fn (array $row): int => Money::of($row['amount'])->cents, $payments));
            $rows = [];
            foreach ($this->installments as $index => $row) {
                $cash = min($left, $due[$index] - $covered[$index]);
                if ($cash <= 0) {
                    continue;
                }
                $share = static fn (Money $charge): Money => Money::cents(
                    intdiv($charge->cents * ($covered[$index] + $cash), $due[$index]) - intdiv($charge->cents * $covered[$index], $due[$index]),
                );
                [$discount, $interest, $fine] = [$share($row['discount']), $share($row['interest']), $share($row['fine'])];
                $rows[$index] = [
                    'ref' => $row['ref'], 'principal' => Money::cents($cash)->plus($discount)->minus($interest)->minus($fine),
                    'discount' => $discount, 'interest' => $interest, 'fine' => $fine,
                ];
                $covered[$index] += $cash;
                $left -= $cash;
            }
            $settlements[] = new self(self::groupDate((string) $group), $this->notes, $rows, $payments);
        }

        return $settlements;
    }

    /** A chave do grupo começa pela data. */
    private static function groupDate(string $group): CarbonImmutable
    {
        return CarbonImmutable::parse(substr($group, 0, 10));
    }

    public function hasChecks(): bool
    {
        return array_any($this->payments, static fn (array $row): bool => isset($row['check']));
    }

    /** @return list<int> Cheques já cadastrados, para travar na ordem */
    public function checkIds(): array
    {
        return array_values(array_filter(array_map(
            static fn (array $row): int => (int) ($row['check']['id'] ?? 0),
            $this->payments,
        )));
    }

    public function hasCharges(): bool
    {
        foreach ($this->installments as $row) {
            if (! $row['discount']->isZero() || ! $row['interest']->isZero() || ! $row['fine']->isZero()) {
                return true;
            }
        }

        return false;
    }

    /** @return list<int> Contas financeiras citadas, para travar na ordem. */
    public function financialAccountIds(): array
    {
        $ids = array_map(
            static fn (array $row): int => (int) ($row['financial_account_id'] ?? $row['check']['new']['financial_account_id'] ?? 0),
            $this->payments,
        );
        $ids = array_values(array_unique(array_filter($ids)));
        sort($ids);

        return $ids;
    }

    /** @return list<int> */
    public function cardTerminalIds(): array
    {
        return array_values(array_filter(array_map(
            static fn (array $row): int => (int) ($row['card']['terminal_id'] ?? 0),
            $this->payments,
        )));
    }

    /** @return list<int> */
    public function corporateCardIds(): array
    {
        return array_values(array_filter(array_map(
            static fn (array $row): int => (int) ($row['card']['corporate_card_id'] ?? 0),
            $this->payments,
        )));
    }

    /** @return array<string,list<mixed>> */
    public static function rules(): array
    {
        $money = ['nullable', 'string', EntryInput::MONEY];

        return [
            'settlement.effective_on' => ['required_with:settlement', 'date_format:Y-m-d'],
            'settlement.notes' => ['nullable', 'string', 'max:1000'],
            'settlement.installments' => ['required_with:settlement', 'array', 'min:1', 'max:120'],
            'settlement.installments.*.id' => ['nullable', 'integer', 'min:1'],
            'settlement.installments.*.key' => ['nullable', 'string', 'max:40'],
            'settlement.installments.*.principal' => ['required', 'string', EntryInput::MONEY],
            'settlement.installments.*.discount' => $money,
            'settlement.installments.*.interest' => $money,
            'settlement.installments.*.fine' => $money,
            'settlement.payments' => ['required_with:settlement', 'array', 'min:1', 'max:50'],
            'settlement.payments.*.payment_method_id' => ['required', 'integer', 'min:1'],
            'settlement.payments.*.financial_account_id' => [
                'nullable', 'required_without_all:settlement.payments.*.card,settlement.payments.*.check', 'integer', 'min:1',
            ],
            'settlement.payments.*.effective_on' => ['nullable', 'date_format:Y-m-d'],
            'settlement.payments.*.amount' => ['required', 'string', EntryInput::MONEY],
            'settlement.payments.*.reference' => ['nullable', 'string', 'max:120'],
            'settlement.payments.*.card' => ['nullable', 'array'],
            ...self::cardRules('settlement.payments.*.card'),
            'settlement.payments.*.check' => ['nullable', 'array'],
            'settlement.payments.*.check.id' => ['nullable', 'integer', 'min:1'],
            'settlement.payments.*.check.new' => ['nullable', 'array'],
            ...CheckInput::rules('settlement.payments.*.check.new.', 'required_with:settlement.payments.*.check.new'),
        ];
    }

    /** @return array<string,string> */
    public static function messages(): array
    {
        return [
            'settlement.effective_on' => 'Informe a data.',
            'settlement.notes' => 'Use até 1.000 caracteres.',
            'settlement.installments' => 'Selecione ao menos uma parcela.',
            'settlement.installments.*.principal' => 'Informe o valor a baixar.',
            'settlement.installments.*.discount' => 'Informe um valor válido.',
            'settlement.installments.*.interest' => 'Informe um valor válido.',
            'settlement.installments.*.fine' => 'Informe um valor válido.',
            'settlement.payments' => 'Informe ao menos uma forma.',
            'settlement.payments.*.payment_method_id' => 'Selecione a forma.',
            'settlement.payments.*.financial_account_id' => 'Selecione a conta financeira.',
            'settlement.payments.*.effective_on' => 'Informe a data.',
            'settlement.payments.*.amount' => 'Informe o valor.',
            'settlement.payments.*.reference' => 'Use até 120 caracteres.',
            ...self::cardMessages('settlement.payments.*.card'),
            'settlement.payments.*.check' => 'Selecione ou cadastre o cheque.',
            ...CheckInput::messages('settlement.payments.*.check.new.'),
        ];
    }

    /** @return array<string,list<mixed>> Venda na maquineta ou compra no cartão de crédito, igual na baixa e na simulação */
    public static function cardRules(string $field): array
    {
        return [
            $field.'.terminal_id' => ['nullable', 'integer', 'min:1'],
            $field.'.corporate_card_id' => ['nullable', 'integer', 'min:1'],
            $field.'.same_day' => ['nullable', 'boolean'],
            $field.'.modality' => ['nullable', 'string', 'max:12'],
            $field.'.installments' => ['nullable', 'integer', 'between:1,'.CardModality::MAX_INSTALLMENTS],
            $field.'.first_on' => ['nullable', 'date_format:Y-m-d', 'before:2100-01-01'],
            $field.'.schedule' => ['nullable', 'array', 'max:'.CardModality::MAX_INSTALLMENTS],
            $field.'.schedule.*.closing_on' => ['nullable', 'date_format:Y-m-d', 'before:2100-01-01'],
            $field.'.schedule.*.due_on' => ['required', 'date_format:Y-m-d', 'before:2100-01-01'],
            $field.'.schedule.*.amount' => ['required', 'string', EntryInput::MONEY],
        ];
    }

    /** @return array<string,string> */
    public static function cardMessages(string $field): array
    {
        return [
            $field.'.terminal_id' => 'Selecione a maquineta.', $field.'.modality' => 'Selecione a modalidade.',
            $field.'.corporate_card_id' => 'Selecione o cartão de crédito.',
            $field.'.schedule.*.closing_on' => 'Informe uma data até 31/12/2099.',
            $field.'.installments' => 'Informe até '.CardModality::MAX_INSTALLMENTS.' parcelas.',
            $field.'.first_on' => 'Informe uma data até 31/12/2099.', $field.'.schedule.*.due_on' => 'Informe uma data até 31/12/2099.',
            $field.'.schedule.*.amount' => 'Informe um valor válido.',
        ];
    }
}
