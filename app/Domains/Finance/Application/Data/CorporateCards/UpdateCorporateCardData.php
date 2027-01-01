<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\CorporateCards;

use App\Domains\Finance\Domain\DTOs\CorporateCardDTO;
use Illuminate\Support\Facades\Validator;

final readonly class UpdateCorporateCardData
{
    private function __construct(public CorporateCardDTO $card, public string $revision) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, ['revision' => ['required', 'string', 'max:64']], [
            'revision' => 'Recarregue a página para editar este cartão.',
        ])->validate();

        return new self(CorporateCardInput::from($input), $values['revision']);
    }
}
