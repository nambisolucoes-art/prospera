<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Banks\ChangeBankStatusAction;
use App\Domains\Finance\Application\Actions\Banks\CreateBankAction;
use App\Domains\Finance\Application\Actions\Banks\DeleteBankAction;
use App\Domains\Finance\Application\Actions\Banks\UpdateBankAction;
use App\Domains\Finance\Application\Data\Banks\CreateBankData;
use App\Domains\Finance\Application\Data\Banks\UpdateBankData;
use App\Domains\Finance\Application\Data\ListCatalogData;
use App\Domains\Finance\Application\Queries\Banks\ListBanksQuery;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class BankController
{
    public function index(Request $request, OrganizationContext $context, ListBanksQuery $list): JsonResponse|View
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.banks.list', $node);
        $filters = ListCatalogData::fromInput($request->query());

        return ApiPage::respond([
            'rows' => $list->execute($node->accountId, $filters),
            'filters' => $filters->filters(),
            'abilities' => [
                'create' => Gate::allows('account.banks.create', $node),
                'update' => Gate::allows('account.banks.update', $node),
                'activate' => Gate::allows('account.banks.activate', $node),
                'deactivate' => Gate::allows('account.banks.deactivate', $node),
                'delete' => Gate::allows('account.banks.delete', $node),
            ],
        ]);
    }

    public function store(Request $request, OrganizationContext $context, CreateBankAction $create): JsonResponse
    {
        $record = $create->execute(
            CreateBankData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
        );

        return response()->json(['option' => ['value' => (string) $record->id, 'label' => $record->name]]);
    }

    public function update(
        Request $request,
        OrganizationContext $context,
        UpdateBankAction $update,
        int $id,
    ): JsonResponse {
        $update->execute(
            UpdateBankData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $id,
        );

        return response()->json([]);
    }

    public function activate(OrganizationContext $context, ChangeBankStatusAction $change, int $id): JsonResponse
    {
        $change->execute(AccessNode::tenant($context->accountId()), $id, active: true);

        return response()->json([]);
    }

    public function deactivate(OrganizationContext $context, ChangeBankStatusAction $change, int $id): JsonResponse
    {
        $change->execute(AccessNode::tenant($context->accountId()), $id, active: false);

        return response()->json([]);
    }

    public function delete(OrganizationContext $context, DeleteBankAction $delete, int $id): JsonResponse
    {
        $delete->execute(AccessNode::tenant($context->accountId()), $id);

        return response()->json([]);
    }
}
