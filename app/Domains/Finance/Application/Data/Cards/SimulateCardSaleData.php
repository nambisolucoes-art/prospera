<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Cards;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Domains\Finance\Application\Data\Settlements\SettlementInput;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

final readonly class SimulateCardSaleData
{
    /** @param array<string,mixed> $card */
    private function __construct(public array $card, public Money $amount, public CarbonImmutable $soldOn) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'amount' => ['required', 'string', EntryInput::MONEY],
            'sold_on' => ['required', 'date_format:Y-m-d'],
            'card' => ['required', 'array'],
            ...SettlementInput::cardRules('card'),
        ], ['amount' => 'Informe o valor.', 'sold_on' => 'Informe a data.', ...SettlementInput::cardMessages('card')])->validate();

        return new self($values['card'], Money::of($values['amount']), CarbonImmutable::parse($values['sold_on']));
    }
}
