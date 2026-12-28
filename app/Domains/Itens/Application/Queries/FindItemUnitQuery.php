<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Queries;

use App\Domains\Itens\Domain\Models\ItemUnit;
use Illuminate\Validation\ValidationException;

final readonly class FindItemUnitQuery
{
    public function execute(int $accountId, string $code): void
    {
        if (ItemUnit::where('account_id', $accountId)->where('code', $code)->lockForUpdate()->first() === null) {
            throw ValidationException::withMessages(['unit' => 'Escolha uma unidade de medida desta conta.']);
        }
    }
}
