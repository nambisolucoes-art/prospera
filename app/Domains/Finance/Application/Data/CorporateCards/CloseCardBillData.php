<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\CorporateCards;

use App\Domains\Finance\Application\Data\Entries\CreateEntryData;
use App\Domains\Finance\Application\Data\Settlements\SettlementInput;
use App\Domains\Finance\Application\Queries\CorporateCards\PrepareCardBillQuery;
use Illuminate\Support\Facades\Validator;

/** Faturar: as parcelas marcadas de um cartão e a ficha de Contas a pagar, com a quitação obrigatória. */
final readonly class CloseCardBillData
{
    /** @param list<int> $chargeIds */
    private function __construct(
        public int $cardId,
        public array $chargeIds,
        public CreateEntryData $form,
        public SettlementInput $settlement,
    ) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'card_id' => ['required', 'integer', 'min:1'],
            'charges' => ['required', 'array', 'max:'.PrepareCardBillQuery::LIMIT],
            'charges.*' => ['integer', 'min:1', 'distinct'],
            'settlement' => ['required', 'array'],
        ], [
            'card_id' => 'Selecione o cartão.', 'charges' => 'Selecione ao menos uma parcela.',
            'settlement' => 'Informe o pagamento. O faturamento só é salvo quitado.',
        ])->validate();

        return new self(
            (int) $values['card_id'],
            array_values(array_map(intval(...), $values['charges'])),
            $form = CreateEntryData::fromInput($input),
            $form->settlement ?? throw new \LogicException('Faturamento sem quitação.'),
        );
    }
}
