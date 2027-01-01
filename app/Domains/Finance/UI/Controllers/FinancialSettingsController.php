<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Parameters\UpdateFinancialParametersAction;
use App\Domains\Finance\Application\Actions\Periods\ChangePeriodLockAction;
use App\Domains\Finance\Application\Data\Parameters\UpdateFinancialParametersData;
use App\Domains\Finance\Application\Data\Periods\ChangePeriodLockData;
use App\Domains\Finance\Application\Queries\Parameters\ListFinancialParametersQuery;
use App\Domains\Finance\Application\Queries\Periods\ListPeriodLocksQuery;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class FinancialSettingsController
{
    public function show(
        OrganizationContext $context,
        ListFinancialParametersQuery $list,
        ListPeriodLocksQuery $locks,
    ): JsonResponse|View {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.financial-settings.view', $node);

        return ApiPage::respond([
            ...$list->execute($node->accountId),
            'locks' => Gate::allows('account.financial-periods.view', $node)
                ? $locks->execute($node->accountId) : null,
            'can_close' => Gate::allows('account.financial-periods.close', $node),
            'can_reopen' => Gate::allows('account.financial-periods.reopen', $node),
            'can_update' => Gate::allows('account.financial-settings.update', $node),
        ]);
    }

    public function update(
        Request $request,
        OrganizationContext $context,
        UpdateFinancialParametersAction $update,
    ): JsonResponse {
        $update->execute(
            UpdateFinancialParametersData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
        );
        ApiPage::toast('Configuração financeira atualizada.');

        return response()->json([]);
    }

    public function lock(Request $request, OrganizationContext $context, ChangePeriodLockAction $change): JsonResponse
    {
        $change->execute(
            ChangePeriodLockData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
        );
        ApiPage::toast('Bloqueio financeiro atualizado.');

        return response()->json([]);
    }
}
