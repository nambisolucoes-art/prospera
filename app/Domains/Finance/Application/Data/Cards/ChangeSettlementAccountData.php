<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Data\Cards;

use Illuminate\Support\Facades\Validator;

final readonly class ChangeSettlementAccountData
{
    private function __construct(public int $settlementAccountId, public string $reason, public string $revision) {}

    /** @param array<string,mixed> $input */
    public static function fromInput(array $input): self
    {
        $values = Validator::make($input, [
            'settlement_account_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'revision' => ['required', 'string', 'max:64'],
        ], [
            'settlement_account_id' => 'Selecione a nova conta.', 'reason' => 'Explique o motivo, com ao menos 5 caracteres.',
            'revision' => 'Recarregue a página para alterar a conta.',
        ])->validate();

        return new self((int) $values['settlement_account_id'], $values['reason'], $values['revision']);
    }
}
