<?php

declare(strict_types=1);

namespace App\Domains\Organization\UI\Controllers;

use App\Domains\Access\Application\Context\AccountContext;
use App\Domains\Access\Application\Context\EffectivePermissions;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Organization\Application\Data\Companies\ListCompaniesData;
use App\Domains\Organization\Application\Data\Establishments\ListEstablishmentsData;
use App\Domains\Organization\Application\Queries\Companies\ListCompaniesQuery;
use App\Domains\Organization\Application\Queries\Companies\ListCompanyOptionsQuery;
use App\Domains\Organization\Application\Queries\Companies\ShowCompanyQuery;
use App\Domains\Organization\Application\Queries\Establishments\ListEstablishmentsQuery;
use App\Domains\Organization\Application\Queries\Establishments\ListOrganizationBranchesQuery;
use App\Domains\Organization\Domain\Models\Company;
use App\Domains\Organization\Domain\Models\Establishment;
use App\Models\User;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class OrganizationController
{
    public function __invoke(
        Request $request,
        AccountContext $context,
        ListCompaniesQuery $listCompanies,
        ShowCompanyQuery $showCompany,
        ListCompanyOptionsQuery $listCompanyOptions,
        ListEstablishmentsQuery $listEstablishments,
        ListOrganizationBranchesQuery $listBranches,
        EffectivePermissions $permissions,
    ): JsonResponse|View {
        $user = $request->user();
        $companyNodes = $permissions->nodesFor($user, 'account.companies.list');
        $unitNodes = $permissions->nodesFor($user, 'account.establishments.list');
        $canListCompanies = ! $companyNodes->isEmpty();
        $canListUnits = ! $unitNodes->isEmpty();

        abort_unless(
            $canListCompanies || $canListUnits || $user->can('account.account-data.update')
                || $user->can('account.companies.create'),
            403,
        );

        $account = $context->requireAccount();
        $path = $context->path('configuracoes/organizacao');
        $filters = ListCompaniesData::fromInput($request->query());
        $requestedCompany = $request->integer('empresa') ?: null;
        $companyPage = $canListCompanies
            ? $listCompanies->execute($account->id, $filters, $path, $companyNodes)
            : null;

        $expanded = null;
        $focusedCompany = null;

        if ($canListCompanies && $requestedCompany !== null) {
            abort_unless($companyNodes->covers(AccessNode::company($account->id, $requestedCompany)), 404);
            $listedCompany = $companyPage?->getCollection()->find($requestedCompany);
            $focusedCompany = $listedCompany === null && $filters->search === '' && $filters->active === null
                ? $showCompany->execute($account->id, $requestedCompany)
                : null;

            $expanded = $requestedCompany;
        } elseif ($canListUnits && $requestedCompany !== null) {
            $allowed = $listCompanyOptions->execute($account->id, $unitNodes);
            abort_unless($allowed->contains($requestedCompany), 404);
            $expanded = $requestedCompany;
        } elseif ($canListUnits && (
            $request->query('nivel') === 'estabelecimentos'
            || ($companyPage?->total() === 1 && ! $request->boolean('recolhida'))
        )) {
            $expanded = $companyPage?->first()?->id;
        }

        $expandedInput = $request->query('expandidas');
        $expanding = $canListCompanies && $canListUnits
            && ($request->boolean('expandir') || is_string($expandedInput));
        $branches = [];
        if ($expanding && $companyPage !== null) {
            $visibleIds = $companyPage->getCollection()->modelKeys();
            if ($focusedCompany !== null) {
                $visibleIds[] = $focusedCompany->id;
            }
            $requestedIds = is_string($expandedInput) ? explode(',', $expandedInput) : [];
            $selected = $request->boolean('expandir')
                ? $visibleIds
                : array_values(array_filter($visibleIds, fn (int $id): bool => in_array((string) $id, $requestedIds, true)));
            $pagedCompany = $request->integer('unidade_empresa');
            $pageSize = ListEstablishmentsData::fromInput([])->pageSize;
            $firstPageIds = array_values(array_filter($selected, fn (int $id): bool => $id !== $pagedCompany));
            $branches = $listBranches->execute($account->id, $firstPageIds, $unitNodes, $pageSize);

            if (in_array($pagedCompany, $selected, true)) {
                $branches[$pagedCompany] = $listEstablishments->execute(
                    $account->id,
                    ListEstablishmentsData::fromInput(['company' => $pagedCompany]),
                    $path,
                    'unidades',
                    $unitNodes,
                );
            }

            foreach ($branches as $companyId => $branch) {
                $branch->withPath($path)->withQueryString()->appends('unidade_empresa', (string) $companyId);
                $branch->through(fn (Establishment $unit): array => $this->unit($user, $unit));
            }
        }

        $unitPage = ! $expanding && $canListUnits && (! $canListCompanies || $expanded !== null)
            ? $listEstablishments->execute(
                $account->id,
                ListEstablishmentsData::fromInput([
                    ...($canListCompanies ? [] : $request->query()),
                    'company' => $expanded,
                ]),
                $path,
                $canListCompanies ? 'unidades' : 'page',
                $unitNodes,
            )
            : null;

        return ApiPage::respond([
            'account' => $account->only(['name']),
            'filters' => $filters->toArray(),
            'companies' => $companyPage?->through(fn (Company $company) => $this->company($user, $company)),
            'focusedCompany' => $focusedCompany === null ? null : $this->company($user, $focusedCompany),
            'establishments' => $unitPage?->through(fn (Establishment $unit): array => $this->unit($user, $unit)),
            'branches' => $branches,
            'expandedCompany' => $expanded,
            'level' => $request->query('nivel') === 'conta' ? 'conta' : null,
        ]);
    }

    /** @return array<string, mixed> */
    private function unit(User $user, Establishment $unit): array
    {
        $node = AccessNode::establishment($unit->account_id, $unit->company_id, $unit->id);

        return [
            'id' => $unit->id,
            'name' => $unit->name,
            'trade_name' => $unit->trade_name,
            'classification' => $unit->legalClassification(),
            'is_primary' => $unit->is_primary,
            'active' => $unit->active,
            'company_name' => $unit->company->trade_name ?: $unit->company->name,
            'can_view' => $user->can('account.establishments.view', $node),
            'can_update' => $user->can('account.establishments.update', $node),
        ];
    }

    /** @return array<string, mixed> */
    private function company(User $user, Company $company): array
    {
        $node = AccessNode::company($company->account_id, $company->id);

        return [
            'can_view' => $user->can('account.companies.view', $node),
            'can_update' => $user->can('account.companies.update', $node),
            'can_add_establishments' => $user->can('account.establishments.create', $node),
            'id' => $company->id,
            'name' => $company->name,
            'trade_name' => $company->trade_name,
            'active' => $company->active,
        ];
    }
}
