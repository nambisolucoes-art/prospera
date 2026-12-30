<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Actions;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Auditoria\Application\Actions\AuditLog;
use App\Domains\Itens\Application\Data\UpdateItemFinancialReferenceData;
use App\Domains\Itens\Application\Queries\FindFinancialReferenceQuery;
use App\Domains\Itens\Application\Queries\LockItemAccountQuery;
use App\Domains\Itens\Domain\DTOs\UpdateItemFinancialReferenceDTO;
use App\Domains\Itens\Domain\Enums\FinancialReferenceKind;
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
