<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Actions;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Accounting\Domain\Enums\AccountingModule;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Items\Application\Data\UpdateItemData;
use App\Domains\Items\Application\Queries\FindItemQuery;
use App\Domains\Items\Application\Queries\FindItemUnitQuery;
use App\Domains\Items\Application\Queries\LockItemAccountQuery;
use App\Domains\Items\Domain\DTOs\UpdateItemDTO;
use App\Domains\Items\Domain\ValueObjects\ItemSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class UpdateItemAction
{
    public function __construct(
        private LockItemAccountQuery $lockAccount,
        private FindItemUnitQuery $findUnit,
        private FindItemQuery $findItem,
        private ValidateItemInputAction $validateInput,
    ) {}

    public function execute(UpdateItemData $data, AccessNode $node, int $id): void
    {
        Gate::authorize('account.items.update', $node);

        try {
            AuditLog::transaction(function () use ($data, $node, $id): void {
                $account = $this->lockAccount->execute($node->accountId);
                $item = $this->findItem->execute($node->accountId, $id, lock: true);
                $requirements = $account->accountingRequirements(AccountingModule::Items);
                $values = $this->validateInput->execute($data, $requirements);
                $this->findUnit->execute($node->accountId, $values['unit']);
                $dto = new UpdateItemDTO(
                    description: trim($values['description']),
                    unit: $values['unit'],
                    settings: ItemSettings::from($values),
                    requirements: $requirements,
                );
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
