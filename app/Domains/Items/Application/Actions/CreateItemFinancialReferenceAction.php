<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Actions;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Items\Application\Data\CreateItemFinancialReferenceData;
use App\Domains\Items\Application\Queries\FindFinancialReferenceQuery;
use App\Domains\Items\Application\Queries\LockItemAccountQuery;
use App\Domains\Items\Domain\DTOs\CreateItemFinancialReferenceDTO;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use App\Domains\Items\Domain\Models\ItemFinancialReference;
use Illuminate\Support\Facades\Gate;

final readonly class CreateItemFinancialReferenceAction
{
    public function __construct(
        private LockItemAccountQuery $lockAccount,
        private FindFinancialReferenceQuery $findReference,
    ) {}

    public function execute(
        CreateItemFinancialReferenceData $data,
        AccessNode $node,
        FinancialReferenceKind $kind,
    ): ItemFinancialReference {
        Gate::authorize('account.financial-registry.create', $node);

        return AuditLog::transaction(function () use ($data, $node, $kind): ItemFinancialReference {
            $this->lockAccount->execute($node->accountId);
            $parent = $data->parentId === null ? null : $this->findReference->execute($node, $kind, $data->parentId);
            $dto = new CreateItemFinancialReferenceDTO(
                name: $data->name,
                analytical: $data->analytical,
                parentId: $data->parentId,
            );
            $record = ItemFinancialReference::register($dto, $node->accountId, $kind, $parent);
            $record->saveOrFail();

            return $record;
        });
    }
}
