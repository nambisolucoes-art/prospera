<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CardBrands;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Domain\Models\CardBrand;
use App\Domains\Finance\Domain\ValueObjects\CatalogSuggestions;
use App\Domains\Platform\Domain\Models\Client;
use App\Support\NormalizedName;
use Illuminate\Support\Facades\Gate;

final readonly class AddCardBrandSuggestionsAction
{
    /** @param list<string> $names */
    public function execute(AccessNode $node, array $names): int
    {
        Gate::authorize('account.card-brands.create', $node);

        return AuditLog::transaction(function () use ($node, $names): int {
            Client::query()->lockForUpdate()->findOrFail($node->accountId);
            $known = CardBrand::query()->where('account_id', $node->accountId)->pluck('normalized_name')->all();
            $added = 0;

            foreach (CatalogSuggestions::cardBrands() as $suggestion) {
                if (! in_array($suggestion, $names, true)
                    || in_array(NormalizedName::key($suggestion), $known, true)) {
                    continue;
                }
                CardBrand::register($suggestion, $node->accountId)->saveOrFail();
                $added++;
            }

            return $added;
        });
    }
}
