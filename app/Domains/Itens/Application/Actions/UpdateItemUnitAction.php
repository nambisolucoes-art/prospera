<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Actions;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Auditoria\Application\Actions\AuditLog;
use App\Domains\Itens\Application\Data\UpdateItemUnitData;
use App\Domains\Itens\Domain\DTOs\UpdateItemUnitDTO;
use App\Domains\Itens\Domain\Models\ItemUnit;
use App\Domains\Plataforma\Domain\Models\Client;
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
