<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\CorporateCards;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/** Uma saída de caixa ou banco que paga uma ou mais faturas. */
final readonly class PayCardBillsData
{
    /** @param list<array{id:int,amount:Money}> $bills */
    private function __construct(
        public int $financialAccountId,
        public CarbonImmutable $effectiveOn,
        public ?string $reference,
        public ?string $notes,
        public array $bills,
        public string $submissionKey,
        public bool $acknowledged,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'financial_account_id' => ['required', 'integer', 'min:1'],
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:500'],
            'bills' => ['required', 'array', 'min:1', 'max:50'],
            'bills.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'bills.*.amount' => ['required', 'string', EntryInput::MONEY],
            'submission_key' => ['required', 'string', 'max:64'],
            'acknowledged' => ['sometimes', 'boolean'],
        ], [
            'financial_account_id' => 'Selecione a conta que pagou.', 'effective_on' => 'Informe a data do pagamento.',
            'reference' => 'Use até 60 caracteres.', 'notes' => 'Use até 500 caracteres.', 'bills' => 'Selecione ao menos uma fatura.',
            'bills.*.amount' => 'Informe o valor.', 'submission_key' => 'Recarregue a página e tente de novo.',
        ])->validate();

        return new self(
            (int) $values['financial_account_id'],
            CarbonImmutable::parse($values['effective_on']),
            $values['reference'] ?? null,
            $values['notes'] ?? null,
            array_values(array_map(static fn (array $row): array => [
                'id' => (int) $row['id'], 'amount' => Money::of($row['amount']),
            ], $values['bills'])),
            $values['submission_key'],
            (bool) ($values['acknowledged'] ?? false),
        );
    }
}
