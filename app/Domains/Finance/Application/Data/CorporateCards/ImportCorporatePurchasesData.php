<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\CorporateCards;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/** Parcelas de compras feitas antes de usar o sistema, uma por linha. */
final readonly class ImportCorporatePurchasesData
{
    /** @param list<array{description:string,receipt:?string,purchased_on:string,closing_on:string,due_on:string,amount:Money}> $rows */
    private function __construct(
        public int $cardId,
        public CarbonImmutable $effectiveOn,
        public array $rows,
        public string $submissionKey,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $date = ['required', 'date_format:Y-m-d', 'before:2100-01-01'];
        $values = Validator::make($input, [
            'card_id' => ['required', 'integer', 'min:1'],
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'rows' => ['required', 'array', 'min:1', 'max:100'],
            'rows.*.description' => ['required', 'string', 'max:120'],
            'rows.*.receipt' => ['nullable', 'string', 'max:120'],
            'rows.*.purchased_on' => $date,
            'rows.*.closing_on' => $date,
            'rows.*.due_on' => $date,
            'rows.*.amount' => ['required', 'string', EntryInput::MONEY, 'not_in:0,0.0,0.00'],
            'submission_key' => ['required', 'string', 'max:64'],
        ], [
            'card_id' => 'Selecione o cartão.', 'effective_on' => 'Informe a data de início.',
            'rows' => 'Informe ao menos uma parcela e no máximo 100.', 'rows.*.description' => 'Informe o fornecedor ou a compra.',
            'rows.*.receipt' => 'Use até 120 caracteres.', 'rows.*.purchased_on' => 'Informe a data da compra.',
            'rows.*.closing_on' => 'Informe o fechamento.', 'rows.*.due_on' => 'Informe o vencimento.',
            'rows.*.amount' => 'Informe um valor maior que zero.', 'submission_key' => 'Recarregue a página e tente de novo.',
        ])->validate();

        return new self(
            (int) $values['card_id'],
            CarbonImmutable::parse($values['effective_on']),
            array_values(array_map(static fn (array $row): array => [
                'description' => $row['description'], 'receipt' => $row['receipt'] ?? null, 'purchased_on' => $row['purchased_on'],
                'closing_on' => $row['closing_on'], 'due_on' => $row['due_on'], 'amount' => Money::of($row['amount']),
            ], $values['rows'])),
            $values['submission_key'],
        );
    }
}
