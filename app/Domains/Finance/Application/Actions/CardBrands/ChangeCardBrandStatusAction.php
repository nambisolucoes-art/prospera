<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CardBrands;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Domain\Models\CardBrand;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\Gate;

final readonly class ChangeCardBrandStatusAction
{
    public function execute(AccessNode $node, int $id, bool $active): void
    {
        if ($active) {
            Gate::authorize('account.card-brands.activate', $node);
        } else {
            Gate::authorize('account.card-brands.deactivate', $node);
        }

        AuditLog::transaction(function () use ($node, $id, $active): void {
            Client::query()->lockForUpdate()->findOrFail($node->accountId);
            $record = CardBrand::query()->where('account_id', $node->accountId)->lockForUpdate()->findOrFail($id);
            if ($record->active !== $active) {
                $record->active = $active;
                $record->saveOrFail();
            }
        });
    }
}
