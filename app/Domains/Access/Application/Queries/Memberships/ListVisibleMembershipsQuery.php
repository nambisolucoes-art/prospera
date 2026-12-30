<?php

declare(strict_types=1);

namespace App\Domains\Access\Application\Queries\Memberships;

use App\Domains\Access\Domain\Models\AccountMembership;
use App\Domains\Access\Domain\ValueObjects\AuthorizedNodes;
use Illuminate\Database\Eloquent\Builder;

final readonly class ListVisibleMembershipsQuery
{
    /** @return Builder<AccountMembership> */
    public function execute(int $accountId, AuthorizedNodes $nodes): Builder
    {
        $query = AccountMembership::where('account_memberships.account_id', $accountId);

        if (! $nodes->tenant) {
            $query->whereHas('assignments', fn (Builder $assignments) => $nodes->apply($assignments));
        }

        return $query;
    }
}
