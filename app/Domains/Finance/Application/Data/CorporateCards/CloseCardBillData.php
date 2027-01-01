<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\CorporateCards;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final readonly class CloseCardBillData
{
    /** @param list<int> $chargeIds */
    private function __construct(
        public int $cardId,
        public string $cycleOn,
        public CarbonImmutable $closedOn,
        public CarbonImmutable $dueOn,
        public string $referenceMonth,
        public ?string $description,
        public ?Money $printedTotal,
        public array $chargeIds,
        public string $submissionKey,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $date = ['required', 'date_format:Y-m-d', 'before:2100-01-01'];
        $values = Validator::make($input, [
            'card_id' => ['required', 'integer', 'min:1'],
            'cycle_on' => $date,
            'closed_on' => $date,
            'due_on' => $date,
            'reference_month' => ['required', 'date_format:Y-m', 'before:2100-01'],
            'description' => ['nullable', 'string', 'max:120'],
            'printed_total' => ['nullable', 'string', EntryInput::MONEY],
            'charges' => ['required', 'array', 'min:1', 'max:1000'],
            'charges.*' => ['integer', 'min:1', 'distinct'],
            'submission_key' => ['required', 'string', 'max:64'],
        ], [
            'card_id' => 'Selecione o cartão.', 'cycle_on' => 'Recarregue a página e tente de novo.',
            'closed_on' => 'Informe a data de fechamento.', 'due_on' => 'Informe a data de vencimento.',
            'reference_month' => 'Informe mês e ano.', 'description' => 'Use até 120 caracteres.',
            'printed_total' => 'Informe um valor válido.', 'charges' => 'Marque ao menos uma parcela.',
            'submission_key' => 'Recarregue a página e tente de novo.',
        ])->validate();

        return new self(
            (int) $values['card_id'],
            $values['cycle_on'],
            CarbonImmutable::parse($values['closed_on']),
            CarbonImmutable::parse($values['due_on']),
            $values['reference_month'],
            $values['description'] ?? null,
            isset($values['printed_total']) ? Money::of($values['printed_total']) : null,
            array_values(array_map(intval(...), $values['charges'])),
            $values['submission_key'],
        );
    }
}
