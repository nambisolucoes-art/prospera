<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\AccountTypes;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Domain\Models\FinancialAccountType;
use App\Domains\Finance\Domain\ValueObjects\CatalogSuggestions;
use App\Domains\Platform\Domain\Models\Client;
use App\Support\NormalizedName;
use Illuminate\Support\Facades\Gate;

final readonly class AddFinancialAccountTypeSuggestionsAction
{
    /** @param list<string> $names */
    public function execute(AccessNode $node, array $names): int
    {
        Gate::authorize('account.financial-account-types.create', $node);

        return AuditLog::transaction(function () use ($node, $names): int {
            Client::query()->lockForUpdate()->findOrFail($node->accountId);
            $known = FinancialAccountType::query()->where('account_id', $node->accountId)->pluck('normalized_name')->all();
            $added = 0;

            foreach (CatalogSuggestions::accountTypes() as $suggestion) {
                if (! in_array($suggestion->name, $names, true)
                    || in_array(NormalizedName::key($suggestion->name), $known, true)) {
                    continue;
                }
                FinancialAccountType::register($suggestion, $node->accountId)->saveOrFail();
                $added++;
            }

            return $added;
        });
    }
}
