<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Actions;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Auditoria\Application\Actions\AuditLog;
use App\Domains\Itens\Application\Data\UpdateItemData;
use App\Domains\Itens\Application\Queries\FindCatalogItemQuery;
use App\Domains\Itens\Application\Queries\FindCompanyItemQuery;
use App\Domains\Itens\Application\Queries\FindItemUnitQuery;
use App\Domains\Itens\Application\Queries\LockItemCompanyQuery;
use App\Domains\Itens\Domain\DTOs\UpdateItemDTO;
use App\Domains\Itens\Domain\ValueObjects\ItemSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class UpdateItemAction
{
    public function __construct(
        private FindItemUnitQuery $findUnit,
        private LockItemCompanyQuery $lockCompany,
        private FindCompanyItemQuery $findCompanyItem,
        private FindCatalogItemQuery $findCatalog,
    ) {}

    public function execute(UpdateItemData $data, AccessNode $node, int $id): void
    {
        Gate::authorize('account.items.update', $node);

        try {
            AuditLog::transaction(function () use ($data, $node, $id): void {
                $this->lockCompany->execute($node);
                $lockedItem = $this->findCompanyItem->execute($node, $id, lock: true);
                $catalog = $this->findCatalog->execute($node->accountId, $lockedItem->catalog_item_id, lock: true);
                $itemDTO = new UpdateItemDTO(
                    description: $data->description,
                    unit: $data->unit,
                    settings: ItemSettings::from($data->settings),
                );

                $catalog->revise($itemDTO);
                if ($catalog->isDirty()) {
                    Gate::authorize('account.items.update-shared', AccessNode::tenant($node->accountId));
                    $this->findUnit->execute($node->accountId, $data->unit);
                    $catalog->saveOrFail();
                }

                $lockedItem->revise($itemDTO);
                if ($lockedItem->isDirty('active')) {
                    if ($lockedItem->active) {
                        Gate::authorize('account.items.activate', $node);
                    } else {
                        Gate::authorize('account.items.deactivate', $node);
                    }
                }

                $lockedItem->validateReferences($itemDTO->settings);
                if ($lockedItem->isDirty()) {
                    $lockedItem->saveOrFail();
                }
                $lockedItem->syncSettings($itemDTO->settings);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Este código já está em uso nesta empresa.']);
        }
    }
}
