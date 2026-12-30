<?php

declare(strict_types=1);

namespace App\Domains\Organization\Application\Queries\Establishments;

use App\Domains\Access\Domain\ValueObjects\AuthorizedNodes;
use App\Domains\Organization\Domain\Models\Company;
use App\Domains\Organization\Domain\Models\Establishment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator;

final readonly class ListOrganizationBranchesQuery
{
    /**
     * @param  list<int>  $companyIds
     * @return array<int, LengthAwarePaginator<int, Establishment>>
     */
    public function execute(int $accountId, array $companyIds, AuthorizedNodes $nodes, int $pageSize): array
    {
        if ($companyIds === []) {
            return [];
        }

        $scope = function (Builder $units) use ($accountId, $nodes): void {
            $units->where('establishments.account_id', $accountId);
            $nodes->apply($units, 'establishments.company_id', 'establishments.id');
        };

        $companies = Company::query()
            ->select(['id', 'name', 'trade_name'])
            ->where('account_id', $accountId)
            ->whereKey($companyIds)
            ->withCount(['establishments as visible_establishments_count' => $scope])
            ->with(['establishments' => function (HasMany $units) use ($scope, $pageSize): void {
                $scope($units->getQuery());
                $units->select([
                    'id', 'account_id', 'company_id', 'name', 'trade_name', 'tax_document',
                    'is_headquarters', 'is_primary', 'active',
                ])->orderBy('name')->orderBy('id');
                $units->limit($pageSize);
            }])
            ->get();

        $branches = [];
        foreach ($companies as $company) {
            $units = $company->establishments;
            foreach ($units as $unit) {
                $unit->setRelation('company', $company);
            }

            $branches[$company->id] = new LengthAwarePaginator(
                $units,
                (int) $company->getAttribute('visible_establishments_count'),
                $pageSize,
                1,
                ['pageName' => 'unidades'],
            );
        }

        return $branches;
    }
}
