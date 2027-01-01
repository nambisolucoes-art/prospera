<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\CorporateCards;

use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Domains\Finance\Application\Data\Settlements\SettlementInput;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;

/** Compra ainda não gravada, para mostrar fechamentos, vencimentos e valores antes de salvar. */
final readonly class SimulateCorporatePurchaseData
{
    /** @param array<string,mixed> $card */
    private function __construct(public array $card, public Money $amount, public CarbonImmutable $purchasedOn) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'amount' => ['required', 'string', EntryInput::MONEY],
            'purchased_on' => ['required', 'date_format:Y-m-d'],
            'card' => ['required', 'array'],
            ...SettlementInput::cardRules('card'),
        ], [
            'amount' => 'Informe o valor.', 'purchased_on' => 'Informe a data.', ...SettlementInput::cardMessages('card'),
        ])->validate();

        return new self($values['card'], Money::of($values['amount']), CarbonImmutable::parse($values['purchased_on']));
    }
}
