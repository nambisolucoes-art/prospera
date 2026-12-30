<?php

declare(strict_types=1);

namespace App\Domains\Employees\UI\Controllers;

use App\Domains\Access\Application\Context\AccountContext;
use App\Domains\Access\Application\Context\EffectivePermissions;
use App\Domains\Employees\Application\Actions\JobTitles\CreateJobTitleAction;
use App\Domains\Employees\Application\Actions\JobTitles\UpdateJobTitleAction;
use App\Domains\Employees\Application\Data\JobTitles\CreateJobTitleData;
use App\Domains\Employees\Application\Data\JobTitles\ListJobTitlesData;
use App\Domains\Employees\Application\Data\JobTitles\UpdateJobTitleData;
use App\Domains\Employees\Application\Queries\JobTitles\ListJobTitlesQuery;
use App\Domains\Employees\Application\Queries\JobTitles\ShowJobTitleQuery;
use App\Domains\Employees\Domain\Models\JobTitle;
use App\Domains\Organization\Application\Queries\Context\ListNavigableCompaniesQuery;
use App\Domains\Organization\Domain\ValueObjects\NavigableCompany;
use App\Domains\Platform\Domain\Enums\AccountInspectionMode;
use App\Domains\Platform\Infrastructure\Session\AccountInspectionSession;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Funções de todas as empresas que o acesso alcança, na mesma tela. A empresa de cada registro vem do
 * descritor da permissão e, no cadastro, da escolha validada no servidor.
 */
final class JobTitleController
{
    public function index(
        Request $request,
        AccountContext $account,
        EffectivePermissions $permissions,
        ListNavigableCompaniesQuery $listNavigableCompanies,
        ListJobTitlesQuery $query,
    ): JsonResponse|View {
        $accountId = $account->requireId();

        $nodes = $permissions->nodesFor($request->user(), 'account.job-titles.list');
        abort_unless($nodes->reachesCompanies(), 403);

        $filters = ListJobTitlesData::fromInput($request->query());

        $list = $query->execute($accountId, $nodes, $filters, $account->path('funcoes'));

        return ApiPage::respond([
            'job_titles' => $list->through($this->summary(...)),
            'filters' => $filters->toArray(),
            'companies' => $this->options($listNavigableCompanies->execute($accountId, $nodes)),
        ]);
    }

    public function create(
        Request $request,
        AccountContext $account,
        EffectivePermissions $permissions,
        ListNavigableCompaniesQuery $listNavigableCompanies,
    ): JsonResponse {
        $nodes = $permissions->nodesFor($request->user(), 'account.job-titles.create');
        abort_unless($nodes->reachesCompanies(), 403);
        abort_if(AccountInspectionSession::current($request->session())?->mode === AccountInspectionMode::ReadOnly, 403);

        $companies = $listNavigableCompanies->execute($account->requireId(), $nodes);
        abort_if($companies === [], 403, 'Nenhuma empresa ativa está disponível para o cadastro.');

        return response()->json(
            ['creatable' => $this->options($companies)],
            headers: ['Cache-Control' => 'private, no-store'],
        );
    }

    public function show(
        Request $request,
        AccountContext $account,
        EffectivePermissions $permissions,
        ShowJobTitleQuery $query,
        int $itemId,
    ): JsonResponse {
        $nodes = $permissions->nodesFor($request->user(), 'account.job-titles.view');
        abort_unless($nodes->reachesCompanies(), 403);

        $item = $query->execute($account->requireId(), $nodes, $itemId);
        abort_if($item === null, 404);

        return response()->json([
            'id' => $item->id,
            'name' => $item->name,
            'active' => $item->active,
            'company_name' => $item->company->trade_name ?: $item->company->name,
            'created_at' => $item->created_at?->toIso8601String(),
            'updated_at' => $item->updated_at?->toIso8601String(),
        ]);
    }

    public function store(
        Request $request,
        AccountContext $account,
        EffectivePermissions $permissions,
        ListNavigableCompaniesQuery $listNavigableCompanies,
        CreateJobTitleAction $action,
    ): RedirectResponse {
        $nodes = $permissions->nodesFor($request->user(), 'account.job-titles.create');
        abort_unless($nodes->reachesCompanies(), 403);

        $allowed = $listNavigableCompanies->execute($account->requireId(), $nodes);
        abort_if($allowed === [], 403);

        $data = CreateJobTitleData::fromInput($request->all(), $allowed);

        $action->execute($data, $account->requireId());
        ApiPage::toast(count($data->companies) > 1 ? 'Funções salvas.' : 'Função salva.');

        return redirect($account->path('funcoes'));
    }

    public function edit(
        Request $request,
        AccountContext $account,
        EffectivePermissions $permissions,
        ShowJobTitleQuery $query,
        int $itemId,
    ): JsonResponse {
        $nodes = $permissions->nodesFor($request->user(), 'account.job-titles.update');
        abort_unless($nodes->reachesCompanies(), 403);
        abort_if(AccountInspectionSession::current($request->session())?->mode === AccountInspectionMode::ReadOnly, 403);

        $item = $query->execute($account->requireId(), $nodes, $itemId);
        abort_if($item === null, 404);

        return response()->json(['row' => $this->summary($item)], headers: ['Cache-Control' => 'private, no-store']);
    }

    public function update(
        Request $request,
        AccountContext $account,
        EffectivePermissions $permissions,
        ShowJobTitleQuery $query,
        UpdateJobTitleAction $action,
        int $itemId,
    ): RedirectResponse {
        $nodes = $permissions->nodesFor($request->user(), 'account.job-titles.update');
        abort_unless($nodes->reachesCompanies(), 403);

        $item = $query->execute($account->requireId(), $nodes, $itemId);
        abort_if($item === null, 404);

        $data = UpdateJobTitleData::fromInput($request->all(), $item->company_id, $item->id);

        $action->execute($data, $item);
        ApiPage::toast('Função salva.');

        return redirect($account->path('funcoes'));
    }

    /** @return array<string, mixed> */
    private function summary(JobTitle $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->name,
            'active' => $item->active,
            'company' => $item->company->trade_name ?: $item->company->name,
            'company_code' => $item->company->code,
            'updated_at' => $item->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  list<NavigableCompany>  $companies
     * @return list<array{code: string, name: string}>
     */
    private function options(array $companies): array
    {
        return array_map(fn (NavigableCompany $company) => $company->toArray(), $companies);
    }
}
