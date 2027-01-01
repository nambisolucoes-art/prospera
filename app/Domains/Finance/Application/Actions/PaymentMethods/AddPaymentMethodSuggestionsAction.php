<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\PaymentMethods;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Domain\Models\PaymentMethod;
use App\Domains\Finance\Domain\ValueObjects\CatalogSuggestions;
use App\Domains\Platform\Domain\Models\Client;
use App\Support\NormalizedName;
use Illuminate\Support\Facades\Gate;

final readonly class AddPaymentMethodSuggestionsAction
{
    /** @param list<string> $names */
    public function execute(AccessNode $node, array $names): int
    {
        Gate::authorize('account.payment-methods.create', $node);

        return AuditLog::transaction(function () use ($node, $names): int {
            Client::query()->lockForUpdate()->findOrFail($node->accountId);
            $known = PaymentMethod::query()->where('account_id', $node->accountId)->pluck('normalized_name')->all();
            $added = 0;

            foreach (CatalogSuggestions::paymentMethods() as $suggestion) {
                if (! in_array($suggestion->name, $names, true)
                    || in_array(NormalizedName::key($suggestion->name), $known, true)) {
                    continue;
                }
                PaymentMethod::register($suggestion, $node->accountId)->saveOrFail();
                $added++;
            }

            return $added;
        });
    }
}
