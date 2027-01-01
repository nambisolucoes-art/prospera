<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Actions;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Items\Application\Data\CreateItemFinancialReferenceData;
use App\Domains\Items\Application\Queries\FindFinancialParentByCodeQuery;
use App\Domains\Items\Application\Queries\FindFinancialReferenceQuery;
use App\Domains\Items\Application\Queries\HasProtectedFinancialRootsQuery;
use App\Domains\Items\Application\Queries\LockItemAccountQuery;
use App\Domains\Items\Application\Queries\NextFinancialReferenceCodeQuery;
use App\Domains\Items\Domain\DTOs\CreateItemFinancialReferenceDTO;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use App\Domains\Items\Domain\Exceptions\InvalidFinancialReference;
use App\Domains\Items\Domain\Models\ItemFinancialReference;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;

final readonly class CreateItemFinancialReferenceAction
{
    public function __construct(
        private LockItemAccountQuery $lockAccount,
        private HasProtectedFinancialRootsQuery $protectedRoots,
        private FindFinancialReferenceQuery $findReference,
        private FindFinancialParentByCodeQuery $findParentByCode,
        private NextFinancialReferenceCodeQuery $nextCode,
    ) {}

    public function execute(
        CreateItemFinancialReferenceData $data,
        AccessNode $node,
        FinancialReferenceKind $kind,
    ): ItemFinancialReference {
        Gate::authorize('account.financial-registry.create', $node);
        if (! $data->active) {
            Gate::authorize('account.financial-registry.deactivate', $node);
        }

        return AuditLog::transaction(function () use ($data, $node, $kind): ItemFinancialReference {
            $this->lockAccount->execute($node->accountId);
            $parent = $data->parentId === null
                ? $this->findParentByCode->execute($node, $kind, $data->code)
                : $this->findReference->execute($node, $kind, $data->parentId);
            $dto = new CreateItemFinancialReferenceDTO(
                name: $data->name,
                analytical: $data->analytical,
                nature: $data->nature,
                resultClassification: $data->resultClassification,
                transitory: $data->transitory,
                passThrough: $data->passThrough,
                active: $data->active,
            );
            $code = $data->code ?? $this->nextCode->execute($node->accountId, $kind, $parent);
            $standardPlan = $parent === null && $this->protectedRoots->execute($node->accountId, $kind);
            $record = ItemFinancialReference::register($dto, $node->accountId, $kind, $parent, $code, $standardPlan);
            try {
                $record->saveOrFail();
            } catch (UniqueConstraintViolationException) {
                throw InvalidFinancialReference::withMessages(['code' => 'Já existe um registro com esse código.']);
            }

            return $record;
        });
    }
}
