<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\PaymentMethods;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Domain\Models\PaymentMethod;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\Gate;

final readonly class DeletePaymentMethodAction
{
    public function execute(AccessNode $node, int $id): void
    {
        Gate::authorize('account.payment-methods.delete', $node);

        AuditLog::transaction(function () use ($node, $id): void {
            Client::query()->lockForUpdate()->findOrFail($node->accountId);
            $record = PaymentMethod::query()->where('account_id', $node->accountId)->lockForUpdate()->findOrFail($id);
            $record->ensureRemovable();
            $record->delete();
        });
    }
}
