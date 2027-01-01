<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Cards;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/** Compensação convencional: recebíveis e data. `open`, `fee` e `account` são só o que a tela mostrava, para recusar se mudaram. */
final readonly class CompensateCardReceivablesData
{
    /** @param array<int,array{id:int,open:Money,fee:Money,account:int}> $receivables Por recebível */
    private function __construct(
        public CarbonImmutable $effectiveOn,
        public array $receivables,
        public string $submissionKey,
        public bool $acknowledged,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $money = ['required', 'string', EntryInput::MONEY];
        $values = Validator::make($input, [
            'effective_on' => ['required', 'date_format:Y-m-d'],
            'receivables' => ['required', 'array', 'min:1', 'max:'.CreateCardClearingsData::LIMIT],
            'receivables.*.id' => ['required', 'integer', 'min:1', 'distinct'],
            'receivables.*.open' => $money, 'receivables.*.fee' => $money,
            'receivables.*.account_id' => ['required', 'integer', 'min:1'],
            'submission_key' => ['required', 'string', 'max:64'], 'acknowledged' => ['sometimes', 'boolean'],
        ], [
            'effective_on' => 'Informe a data da compensação.',
            'receivables' => 'Selecione de 1 a '.CreateCardClearingsData::LIMIT.' recebíveis.',
            'receivables.*.id.distinct' => 'O mesmo recebível foi enviado duas vezes.',
            'receivables.*.account_id' => 'Recarregue a página e tente de novo.',
            'submission_key' => 'Recarregue a página e tente de novo.',
        ])->validate();

        return new self(
            CarbonImmutable::parse($values['effective_on']),
            array_column(array_map(static fn (array $row): array => [
                'id' => (int) $row['id'], 'open' => Money::of($row['open']), 'fee' => Money::of($row['fee']),
                'account' => (int) $row['account_id'],
            ], $values['receivables']), null, 'id'),
            $values['submission_key'],
            (bool) ($values['acknowledged'] ?? false),
        );
    }
}
