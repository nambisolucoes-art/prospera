<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Actions;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Items\Application\Data\CreateItemUnitData;
use App\Domains\Items\Domain\DTOs\CreateItemUnitDTO;
use App\Domains\Items\Domain\Models\ItemUnit;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final readonly class CreateItemUnitAction
{
    public function execute(CreateItemUnitData $data, AccessNode $node): ItemUnit
    {
        Gate::authorize('account.item-units.create', $node);

        try {
            return AuditLog::transaction(function () use ($data, $node): ItemUnit {
                Client::query()->lockForUpdate()->findOrFail($node->accountId);
                $dto = new CreateItemUnitDTO(name: $data->name, abbreviation: $data->abbreviation);
                $record = ItemUnit::register($dto, $node->accountId, Str::random(12));
                $record->saveOrFail();

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['abbreviation' => 'Esta abreviatura já está cadastrada.']);
        }
    }
}
