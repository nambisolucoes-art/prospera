<?php

declare(strict_types=1);

namespace App\Domains\Accounting\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Accounting\Application\Actions\UpdateAccountingRequirementsAction;
use App\Domains\Accounting\Application\Data\UpdateAccountingRequirementsData;
use App\Domains\Accounting\Application\Queries\ShowAccountingRequirementsQuery;
use App\Domains\Accounting\Domain\Enums\AccountingModule;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class AccountingRequirementsController
{
    public function show(
        Request $request,
        OrganizationContext $context,
        ShowAccountingRequirementsQuery $show,
    ): JsonResponse|View {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.accounting.view', $node);

        if (! $request->expectsJson()) {
            return ApiPage::respond();
        }

        return ApiPage::respond([
            'requirements' => $show->execute($node->accountId),
            'can_update' => Gate::allows('account.accounting.update', $node),
        ]);
    }

    public function update(
        Request $request,
        OrganizationContext $context,
        AccountingModule $module,
        UpdateAccountingRequirementsAction $update,
    ): JsonResponse {
        $update->execute(
            UpdateAccountingRequirementsData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $module,
        );
        ApiPage::toast('Configuração contábil atualizada.');

        return response()->json([]);
    }
}
