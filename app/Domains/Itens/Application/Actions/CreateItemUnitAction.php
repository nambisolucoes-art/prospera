<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Actions;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Auditoria\Application\Actions\AuditLog;
use App\Domains\Itens\Application\Data\CreateItemUnitData;
use App\Domains\Itens\Domain\DTOs\CreateItemUnitDTO;
use App\Domains\Itens\Domain\Models\ItemUnit;
use App\Domains\Plataforma\Domain\Models\Client;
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
