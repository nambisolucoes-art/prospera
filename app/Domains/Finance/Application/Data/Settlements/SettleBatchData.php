<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Settlements;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Support\Money;
use Illuminate\Support\Facades\Validator;

/** Quitação rápida: as parcelas escolhidas, com o saldo que a pessoa viu, e uma só data, forma e conta. */
final readonly class SettleBatchData
{
    public const LIMIT = 100;

    /** @param array<int,Money> $balances Parcela => saldo mostrado na tela, na ordem da seleção */
    private function __construct(
        public array $balances,
        public string $effectiveOn,
        public int $paymentMethodId,
        public int $financialAccountId,
        public ?string $notes,
        public string $submissionKey,
        public bool $acknowledged,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'installments' => ['required', 'array', 'list', 'min:1', 'max:'.self::LIMIT],
            'installments.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'installments.*.balance' => ['required', 'string', EntryInput::MONEY],
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'payment_method_id' => ['required', 'integer', 'min:1'],
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'submission_key' => ['required', 'string', 'max:64'],
            'acknowledged' => ['sometimes', 'boolean'],
        ], [
            'installments' => 'Selecione de 1 a '.self::LIMIT.' parcelas.',
            'installments.*.balance' => 'Atualize a lista e tente de novo.',
            'effective_on' => 'Informe a data.',
            'payment_method_id' => 'Selecione a forma.',
            'financial_account_id' => 'Selecione o caixa ou banco.',
            'notes' => 'Use até 1.000 caracteres.',
            'submission_key' => 'Recarregue a página e tente de novo.',
        ])->validate();

        return new self(
            array_map(Money::of(...), array_column($values['installments'], 'balance', 'id')),
            $values['effective_on'],
            (int) $values['payment_method_id'],
            (int) $values['financial_account_id'],
            $values['notes'] ?? null,
            $values['submission_key'],
            (bool) ($values['acknowledged'] ?? false),
        );
    }
}
