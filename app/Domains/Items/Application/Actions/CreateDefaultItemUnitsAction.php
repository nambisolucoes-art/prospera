<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Actions;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Items\Domain\DTOs\CreateItemUnitDTO;
use App\Domains\Items\Domain\Models\ItemUnit;
use App\Domains\Items\Domain\ValueObjects\DefaultItemUnits;

/** Provisionamento interno da conta nova. Não há operador a autorizar: roda dentro do cadastro da conta. */
final readonly class CreateDefaultItemUnitsAction
{
    public function execute(int $accountId): void
    {
        AuditLog::transaction(function () use ($accountId): void {
            if (ItemUnit::query()->where('account_id', $accountId)->exists()) {
                return;
            }

            foreach (DefaultItemUnits::UNITS as $code => $name) {
                $dto = new CreateItemUnitDTO(name: $name, abbreviation: $code);
                ItemUnit::register($dto, $accountId, $code)->saveOrFail();
            }
        });
    }
}
