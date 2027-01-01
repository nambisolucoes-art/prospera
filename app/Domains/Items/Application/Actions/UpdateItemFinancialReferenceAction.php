<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Actions;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Items\Application\Data\UpdateItemFinancialReferenceData;
use App\Domains\Items\Application\Queries\FindFinancialParentByCodeQuery;
use App\Domains\Items\Application\Queries\FindFinancialReferenceQuery;
use App\Domains\Items\Application\Queries\HasProtectedFinancialRootsQuery;
use App\Domains\Items\Application\Queries\LockItemAccountQuery;
use App\Domains\Items\Application\Queries\NextFinancialReferenceCodeQuery;
use App\Domains\Items\Domain\DTOs\UpdateItemFinancialReferenceDTO;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use App\Domains\Items\Domain\Exceptions\InvalidFinancialReference;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;

final readonly class UpdateItemFinancialReferenceAction
{
    public function __construct(
        private LockItemAccountQuery $lockAccount,
        private HasProtectedFinancialRootsQuery $protectedRoots,
        private FindFinancialReferenceQuery $findReference,
        private FindFinancialParentByCodeQuery $findParentByCode,
        private NextFinancialReferenceCodeQuery $nextCode,
        private UpdateFinancialSubtreeAction $updateSubtree,
    ) {}

    public function execute(
        UpdateItemFinancialReferenceData $data,
        AccessNode $node,
        FinancialReferenceKind $kind,
        int $id,
    ): void {
        Gate::authorize('account.financial-registry.update', $node);

        AuditLog::transaction(function () use ($data, $node, $kind, $id): void {
            $this->lockAccount->execute($node->accountId);
            $record = $this->findReference->execute($node, $kind, $id);
            $before = clone $record;
            $parentId = $data->parentId ?? ($data->parentSpecified || $data->code !== null ? null : $record->parent_id);
            $parent = $parentId === null
                ? $this->findParentByCode->execute($node, $kind, $data->code)
                : $this->findReference->execute($node, $kind, $parentId);
            $code = $data->code ?? ($parent?->id === $record->parent_id
                ? $record->code : $this->nextCode->execute($node->accountId, $kind, $parent));
            $dto = new UpdateItemFinancialReferenceDTO(
                name: $data->name,
                analytical: $data->analytical,
                nature: $data->nature,
                resultClassification: $data->resultClassification,
                transitory: $data->transitory,
                passThrough: $data->passThrough,
                active: $data->active,
            );
            $standardPlan = $parent === null && $this->protectedRoots->execute($node->accountId, $kind);
            $record->revise($dto, $parent, $code, $standardPlan);
            if ($record->isDirty('active')) {
                if ($record->active) {
                    Gate::authorize('account.financial-registry.activate', $node);
                } else {
                    Gate::authorize('account.financial-registry.deactivate', $node);
                }
            }
            if ($record->isDirty()) {
                try {
                    $record->saveOrFail();
                } catch (UniqueConstraintViolationException) {
                    throw InvalidFinancialReference::withMessages(['code' => 'Já existe um registro com esse código.']);
                }
                if ($record->wasChanged(['code', 'level', 'nature', 'result_classification'])) {
                    $this->updateSubtree->execute($before, $record);
                }
            }
        });
    }
}
