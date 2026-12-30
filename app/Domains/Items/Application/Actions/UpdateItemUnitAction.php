<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Actions;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Items\Application\Data\UpdateItemUnitData;
use App\Domains\Items\Domain\DTOs\UpdateItemUnitDTO;
use App\Domains\Items\Domain\Models\ItemUnit;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class UpdateItemUnitAction
{
    public function execute(UpdateItemUnitData $data, AccessNode $node, int $id): void
    {
        Gate::authorize('account.item-units.update', $node);

        try {
            AuditLog::transaction(function () use ($data, $node, $id): void {
                Client::query()->lockForUpdate()->findOrFail($node->accountId);
                $record = ItemUnit::query()->where('account_id', $node->accountId)->lockForUpdate()->findOrFail($id);
                $dto = new UpdateItemUnitDTO(name: $data->name, abbreviation: $data->abbreviation);
                $record->revise($dto);
                if ($record->isDirty()) {
                    $record->saveOrFail();
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['abbreviation' => 'Esta abreviatura já está cadastrada.']);
        }
    }
}
