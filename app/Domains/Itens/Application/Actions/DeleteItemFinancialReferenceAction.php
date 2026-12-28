<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Actions;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Auditoria\Application\Actions\AuditLog;
use App\Domains\Itens\Application\Queries\FindFinancialReferenceQuery;
use App\Domains\Itens\Application\Queries\LockItemCompanyQuery;
use App\Domains\Itens\Domain\Enums\FinancialReferenceKind;
use Illuminate\Support\Facades\Gate;

final readonly class DeleteItemFinancialReferenceAction
{
    public function __construct(
        private LockItemCompanyQuery $lockCompany,
        private FindFinancialReferenceQuery $findReference,
    ) {}

    public function execute(AccessNode $node, FinancialReferenceKind $kind, int $id): void
    {
        Gate::authorize('account.financial-registry.delete', $node);

        AuditLog::transaction(function () use ($node, $kind, $id): void {
            $this->lockCompany->execute($node);
            $record = $this->findReference->execute($node, $kind, $id);
            $record->ensureRemovable();
            $record->delete();
        });
    }
}
