<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Actions;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Auditoria\Application\Actions\AuditLog;
use App\Domains\Itens\Application\Data\CreateItemData;
use App\Domains\Itens\Application\Queries\FindCatalogItemQuery;
use App\Domains\Itens\Application\Queries\FindItemUnitQuery;
use App\Domains\Itens\Domain\DTOs\CreateItemDTO;
use App\Domains\Itens\Domain\Models\CatalogItem;
use App\Domains\Itens\Domain\Models\CompanyItem;
use App\Domains\Itens\Domain\ValueObjects\ItemSettings;
use App\Domains\Organizacao\Application\Queries\Companies\LockActiveCompaniesByCodeQuery;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CreateItemAction
{
    public function __construct(
        private FindItemUnitQuery $findUnit,
        private FindCatalogItemQuery $findCatalog,
        private LockActiveCompaniesByCodeQuery $lockCompanies,
    ) {}

    public function execute(CreateItemData $data, AccessNode $node, string $companyCode): void
    {
        Gate::authorize('account.items.create', $node);

        if (! $data->settings['active']) {
            Gate::authorize('account.items.deactivate', $node);
        }

        try {
            AuditLog::transaction(function () use ($data, $node, $companyCode): void {
                $targets = $this->lockCompanies->execute(
                    $node->accountId,
                    array_values(array_unique([$companyCode, ...$data->additionalCompanies])),
                );
                foreach ($targets as $target) {
                    $companyNode = AccessNode::company($node->accountId, $target->id);
                    Gate::authorize('account.items.create', $companyNode);
                    if (! $data->settings['active']) {
                        Gate::authorize('account.items.deactivate', $companyNode);
                    }
                }
                $itemDTO = new CreateItemDTO(
                    description: $data->description,
                    unit: $data->unit,
                    settings: ItemSettings::from($data->settings),
                );

                if ($data->catalogItemId === null) {
                    $this->findUnit->execute($node->accountId, $data->unit);
                    $catalog = CatalogItem::register($itemDTO, $node->accountId);
                    $catalog->saveOrFail();
                } else {
                    $catalog = $this->findCatalog->execute($node->accountId, $data->catalogItemId, lock: true);
                }

                foreach ($targets as $target) {
                    $configuration = $itemDTO;
                    if ($target->id !== $node->companyId) {
                        $configuration = new CreateItemDTO(
                            description: $data->description,
                            unit: $data->unit,
                            settings: ItemSettings::from([
                                ...$data->settings,
                                'revenue_plan_id' => null, 'expense_plan_id' => null,
                                'revenue_allocation' => [], 'expense_allocation' => [], 'establishment_ids' => [],
                            ]),
                        );
                    }
                    $item = CompanyItem::register($configuration, $node->accountId, $target->id, $catalog->id);
                    $item->validateReferences($configuration->settings);
                    $item->saveOrFail();
                    $item->syncSettings($configuration->settings);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Este item ou código já pertence ao catálogo da empresa.']);
        }
    }
}
