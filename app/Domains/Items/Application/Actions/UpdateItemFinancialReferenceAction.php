<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Actions;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Items\Application\Data\UpdateItemFinancialReferenceData;
use App\Domains\Items\Application\Queries\FindFinancialReferenceQuery;
use App\Domains\Items\Application\Queries\LockItemAccountQuery;
use App\Domains\Items\Domain\DTOs\UpdateItemFinancialReferenceDTO;
use App\Domains\Items\Domain\Enums\FinancialReferenceKind;
use Illuminate\Support\Facades\Gate;

final readonly class UpdateItemFinancialReferenceAction
{
    public function __construct(
        private LockItemAccountQuery $lockAccount,
        private FindFinancialReferenceQuery $findReference,
    ) {}

    public function execute(UpdateItemFinancialReferenceData $data, AccessNode $node, FinancialReferenceKind $kind, int $id): void
    {
        Gate::authorize('account.financial-registry.update', $node);

        AuditLog::transaction(function () use ($data, $node, $kind, $id): void {
            $this->lockAccount->execute($node->accountId);
            $record = $this->findReference->execute($node, $kind, $id);
            $dto = new UpdateItemFinancialReferenceDTO(name: $data->name, analytical: $data->analytical);
            $record->revise($dto);
            if ($record->isDirty()) {
                $record->saveOrFail();
            }
        });
    }
}
