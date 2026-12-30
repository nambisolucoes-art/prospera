<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Actions;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Auditoria\Application\Actions\AuditLog;
use App\Domains\Itens\Application\Data\UpdateItemData;
use App\Domains\Itens\Application\Queries\FindItemQuery;
use App\Domains\Itens\Application\Queries\FindItemUnitQuery;
use App\Domains\Itens\Application\Queries\LockItemAccountQuery;
use App\Domains\Itens\Domain\DTOs\UpdateItemDTO;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class UpdateItemAction
{
    public function __construct(
        private LockItemAccountQuery $lockAccount,
        private FindItemUnitQuery $findUnit,
        private FindItemQuery $findItem,
    ) {}

    public function execute(UpdateItemData $data, AccessNode $node, int $id): void
    {
        Gate::authorize('account.items.update', $node);

        try {
            AuditLog::transaction(function () use ($data, $node, $id): void {
                $this->lockAccount->execute($node->accountId);
                $this->findUnit->execute($node->accountId, $data->unit);
                $dto = new UpdateItemDTO(
                    description: $data->description,
                    unit: $data->unit,
                    settings: $data->settings,
                );
                $item = $this->findItem->execute($node->accountId, $id, lock: true);
                $item->revise($dto);
                if ($item->isDirty('active')) {
                    if ($item->active) {
                        Gate::authorize('account.items.activate', $node);
                    } else {
                        Gate::authorize('account.items.deactivate', $node);
                    }
                }
                if ($item->isDirty()) {
                    $item->saveOrFail();
                }
                $item->syncSettings($dto->settings);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Este código já está em uso nesta conta.']);
        }
    }
}
