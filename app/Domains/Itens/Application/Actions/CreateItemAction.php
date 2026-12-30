<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Actions;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Auditoria\Application\Actions\AuditLog;
use App\Domains\Itens\Application\Data\CreateItemData;
use App\Domains\Itens\Application\Queries\FindItemUnitQuery;
use App\Domains\Itens\Application\Queries\LockItemAccountQuery;
use App\Domains\Itens\Domain\DTOs\CreateItemDTO;
use App\Domains\Itens\Domain\Models\Item;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CreateItemAction
{
    public function __construct(
        private LockItemAccountQuery $lockAccount,
        private FindItemUnitQuery $findUnit,
    ) {}

    public function execute(CreateItemData $data, AccessNode $node): void
    {
        Gate::authorize('account.items.create', $node);

        if (! $data->settings->active) {
            Gate::authorize('account.items.deactivate', $node);
        }

        try {
            AuditLog::transaction(function () use ($data, $node): void {
                $this->lockAccount->execute($node->accountId);
                $this->findUnit->execute($node->accountId, $data->unit);
                $dto = new CreateItemDTO(
                    description: $data->description,
                    unit: $data->unit,
                    settings: $data->settings,
                );
                $item = Item::register($dto, $node->accountId);
                $item->saveOrFail();
                $item->syncSettings($dto->settings);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Este código já está em uso nesta conta.']);
        }
    }
}
