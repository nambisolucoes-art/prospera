<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Cards;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Domains\Finance\Domain\Enums\CardModality;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/** Repasses de vendas feitas antes de usar o sistema, um por linha. */
final readonly class ImportCardReceivablesData
{
    /** @param list<array{description:?string,receipt:?string,sold_on:string,due_on:string,gross:Money,fee:Money}> $rows */
    private function __construct(
        public int $terminalId,
        public CarbonImmutable $effectiveOn,
        public CardModality $modality,
        public array $rows,
        public string $submissionKey,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $date = ['required', 'date_format:Y-m-d', 'before:2100-01-01'];
        $values = Validator::make($input, [
            'terminal_id' => ['required', 'integer', 'min:1'],
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'modality' => ['required', 'in:'.implode(',', array_column(CardModality::cases(), 'value'))],
            'rows' => ['required', 'array', 'min:1', 'max:100'],
            'rows.*.description' => ['nullable', 'string', 'max:120'],
            'rows.*.receipt' => ['nullable', 'string', 'max:120'],
            'rows.*.sold_on' => $date,
            'rows.*.due_on' => $date,
            'rows.*.gross' => ['required', 'string', EntryInput::MONEY, 'not_in:0,0.0,0.00'],
            'rows.*.fee' => ['nullable', 'string', EntryInput::MONEY],
            'submission_key' => ['required', 'string', 'max:64'],
        ], [
            'terminal_id' => 'Selecione a maquineta.', 'effective_on' => 'Informe a data de início.',
            'modality' => 'Selecione a modalidade.', 'rows' => 'Informe ao menos um repasse e no máximo 100.',
            'rows.*.description' => 'Use até 120 caracteres.', 'rows.*.receipt' => 'Use até 120 caracteres.',
            'rows.*.sold_on' => 'Informe a data da venda.', 'rows.*.due_on' => 'Informe a data prevista.',
            'rows.*.gross' => 'Informe um valor maior que zero.', 'rows.*.fee' => 'Informe um valor válido.',
            'submission_key' => 'Recarregue a página e tente de novo.',
        ])->validate();

        return new self(
            (int) $values['terminal_id'],
            CarbonImmutable::parse($values['effective_on']),
            CardModality::from($values['modality']),
            array_values(array_map(static fn (array $row): array => [
                'description' => $row['description'] ?? null, 'receipt' => $row['receipt'] ?? null,
                'sold_on' => $row['sold_on'], 'due_on' => $row['due_on'], 'gross' => Money::of($row['gross']),
                'fee' => Money::of($row['fee'] ?? '0'),
            ], $values['rows'])),
            $values['submission_key'],
        );
    }
}
