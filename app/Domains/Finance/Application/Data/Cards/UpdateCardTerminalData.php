<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Cards;

use App\Domains\Finance\Domain\DTOs\CardTerminalDTO;
use Illuminate\Support\Facades\Validator;

final readonly class UpdateCardTerminalData
{
    private function __construct(public CardTerminalDTO $terminal, public string $revision) {}

    /**
     * @param  array<string,mixed>  $input
     * @param  array{plan:bool,center:bool}  $required
     */
    public static function fromInput(array $input, array $required): self
    {
        $values = Validator::make($input, ['revision' => ['required', 'string', 'max:64']], [
            'revision' => 'Recarregue a página para editar esta maquineta.',
        ])->validate();

        return new self(CardTerminalInput::from($input, $required, creating: false), $values['revision']);
    }
}
