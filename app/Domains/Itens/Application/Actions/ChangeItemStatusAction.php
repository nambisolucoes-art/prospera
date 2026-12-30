<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Actions;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Auditoria\Application\Actions\AuditLog;
use App\Domains\Itens\Application\Queries\FindItemQuery;
use App\Domains\Itens\Application\Queries\LockItemAccountQuery;
use Illuminate\Support\Facades\Gate;

final readonly class ChangeItemStatusAction
{
    public function __construct(private LockItemAccountQuery $lockAccount, private FindItemQuery $findItem) {}

    public function execute(AccessNode $node, int $id, bool $active): void
    {
        if ($active) {
            Gate::authorize('account.items.activate', $node);
        } else {
            Gate::authorize('account.items.deactivate', $node);
        }

        AuditLog::transaction(function () use ($node, $id, $active): void {
            $this->lockAccount->execute($node->accountId);
            $lockedItem = $this->findItem->execute($node->accountId, $id, lock: true);

            if ($lockedItem->active !== $active) {
                $lockedItem->active = $active;
                $lockedItem->saveOrFail();
            }
        });
    }
}
