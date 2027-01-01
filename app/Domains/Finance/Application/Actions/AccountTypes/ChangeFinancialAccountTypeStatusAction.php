<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\AccountTypes;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Domain\Models\FinancialAccountType;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\Gate;

final readonly class ChangeFinancialAccountTypeStatusAction
{
    public function execute(AccessNode $node, int $id, bool $active): void
    {
        if ($active) {
            Gate::authorize('account.financial-account-types.activate', $node);
        } else {
            Gate::authorize('account.financial-account-types.deactivate', $node);
        }

        AuditLog::transaction(function () use ($node, $id, $active): void {
            Client::query()->lockForUpdate()->findOrFail($node->accountId);
            $record = FinancialAccountType::query()->where('account_id', $node->accountId)->lockForUpdate()->findOrFail($id);
            if ($record->active !== $active) {
                if (! $active) {
                    $record->ensureCanDeactivate();
                }
                $record->active = $active;
                $record->saveOrFail();
            }
        });
    }
}
