<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Actions;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Items\Domain\Models\ItemUnit;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\Gate;

final readonly class DeleteItemUnitAction
{
    public function execute(AccessNode $node, int $id): void
    {
        Gate::authorize('account.item-units.delete', $node);

        AuditLog::transaction(function () use ($node, $id): void {
            Client::query()->lockForUpdate()->findOrFail($node->accountId);
            $record = ItemUnit::query()->where('account_id', $node->accountId)->lockForUpdate()->findOrFail($id);
            $record->ensureRemovable();
            $record->delete();
        });
    }
}
