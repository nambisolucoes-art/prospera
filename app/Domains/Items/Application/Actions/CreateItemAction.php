<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Actions;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Accounting\Domain\Enums\AccountingModule;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Items\Application\Data\CreateItemData;
use App\Domains\Items\Application\Queries\FindItemUnitQuery;
use App\Domains\Items\Application\Queries\LockItemAccountQuery;
use App\Domains\Items\Domain\DTOs\CreateItemDTO;
use App\Domains\Items\Domain\Models\Item;
use App\Domains\Items\Domain\ValueObjects\ItemSettings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CreateItemAction
{
    public function __construct(
        private LockItemAccountQuery $lockAccount,
        private FindItemUnitQuery $findUnit,
        private ValidateItemInputAction $validateInput,
    ) {}

    public function execute(CreateItemData $data, AccessNode $node): void
    {
        Gate::authorize('account.items.create', $node);

        try {
            AuditLog::transaction(function () use ($data, $node): void {
                $account = $this->lockAccount->execute($node->accountId);
                $requirements = $account->accountingRequirements(AccountingModule::Items);
                $values = $this->validateInput->execute($data, $requirements);
                $settings = ItemSettings::from($values);
                if (! $settings->active) {
                    Gate::authorize('account.items.deactivate', $node);
                }
                $this->findUnit->execute($node->accountId, $values['unit']);
                $dto = new CreateItemDTO(
                    description: trim($values['description']),
                    unit: $values['unit'],
                    settings: $settings,
                    requirements: $requirements,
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
