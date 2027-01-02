<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Accounts\ChangeFinancialAccountStatusAction;
use App\Domains\Finance\Application\Actions\Accounts\CreateFinancialAccountAction;
use App\Domains\Finance\Application\Actions\Accounts\DeleteFinancialAccountAction;
use App\Domains\Finance\Application\Actions\Accounts\ExportFinancialAccountsAction;
use App\Domains\Finance\Application\Actions\Accounts\UpdateFinancialAccountAction;
use App\Domains\Finance\Application\Data\Accounts\CreateFinancialAccountData;
use App\Domains\Finance\Application\Data\Accounts\UpdateFinancialAccountData;
use App\Domains\Finance\Application\Data\Statements\StatementFilterData;
use App\Domains\Finance\Application\Queries\Accounts\FinancialAccountBalanceQuery;
use App\Domains\Finance\Application\Queries\Accounts\ListAccountFormOptionsQuery;
use App\Domains\Finance\Application\Queries\Accounts\ListFinancialAccountOptionsQuery;
use App\Domains\Finance\Application\Queries\Accounts\ListFinancialAccountsQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Support\ApiPage;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class FinancialAccountController
{
    public function index(
        Request $request,
        OrganizationContext $context,
        FindFinanceContextQuery $findContext,
        ListFinancialAccountsQuery $list,
        ListFinancialAccountOptionsQuery $selectable,
    ): JsonResponse|View {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.financial-accounts.list', $node);
        $finance = $findContext->execute($node->accountId);
        if ($finance === null) {
            return ApiPage::respond(['pending' => true]);
        }
        $filters = StatementFilterData::fromInput($request->query(), $finance->today);
        $inactive = $request->query('inactive') === '1';

        return ApiPage::respond([
            'pending' => false,
            ...$list->execute(
                $finance,
                $filters->from,
                $filters->to,
                $inactive,
                Gate::allows('account.financial-balances.view', $node),
            ),
            'options' => $selectable->execute($finance),
            'groups' => ListFinancialAccountsQuery::groups(),
            'filters' => [
                'from' => $filters->from->toDateString(), 'to' => $filters->to->toDateString(),
                'inactive' => $inactive ? '1' : '0',
            ],
            'today' => $finance->today->toDateString(),
            'abilities' => [
                'create' => Gate::allows('account.financial-accounts.create', $node),
                'export' => Gate::allows('account.financial-accounts.export', $node),
                'update' => Gate::allows('account.financial-accounts.update', $node),
                'activate' => Gate::allows('account.financial-accounts.activate', $node),
                'deactivate' => Gate::allows('account.financial-accounts.deactivate', $node),
                'delete' => Gate::allows('account.financial-accounts.delete', $node),
                'statement' => Gate::allows('account.financial-statements.view', $node),
                'transfer' => Gate::allows('account.financial-transfers.create', $node),
                'entry' => Gate::allows('account.balance-adjustments.create', $node)
                    && Gate::allows('account.financial-balances.view', $node),
                'balance' => Gate::allows('account.financial-balances.view', $node),
            ],
        ]);
    }

    public function export(
        Request $request,
        OrganizationContext $context,
        ExportFinancialAccountsAction $export,
        string $format,
    ): Response {
        $csv = $format === 'csv';
        $content = $export->execute(
            AccessNode::tenant($context->accountId()),
            $request->query(),
            (string) $request->user()?->name,
            $csv,
        );

        return response($content, headers: [
            'Content-Type' => $csv ? 'text/csv; charset=UTF-8' : 'application/pdf',
            'Content-Disposition' => ($csv ? 'attachment' : 'inline').'; filename="contas-financeiras.'.$format.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function options(OrganizationContext $context, ListAccountFormOptionsQuery $options): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        if (! Gate::allows('account.financial-accounts.update', $node)) {
            Gate::authorize('account.financial-accounts.create', $node);
        }

        return response()->json($options->execute($node->accountId));
    }

    public function balance(
        Request $request,
        OrganizationContext $context,
        FindFinanceContextQuery $findContext,
        FinancialAccountBalanceQuery $balance,
        int $id,
    ): JsonResponse {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.financial-balances.view', $node);
        $values = $request->validate(['on' => ['required', 'date_format:Y-m-d']]);
        $finance = $findContext->require($node->accountId);

        return response()->json([
            'balance' => $balance->execute($finance, $id, CarbonImmutable::parse($values['on']))->decimal(),
        ]);
    }

    public function store(
        Request $request,
        OrganizationContext $context,
        CreateFinancialAccountAction $create,
    ): JsonResponse {
        $account = $create->execute(
            CreateFinancialAccountData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
        );

        ApiPage::toast('Conta financeira cadastrada.');

        return response()->json(['option' => ['value' => (string) $account->id, 'label' => $account->name]]);
    }

    public function update(
        Request $request,
        OrganizationContext $context,
        UpdateFinancialAccountAction $update,
        int $id,
    ): JsonResponse {
        $update->execute(
            UpdateFinancialAccountData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $id,
        );

        ApiPage::toast('Conta financeira salva.');

        return response()->json([]);
    }

    public function activate(
        OrganizationContext $context,
        ChangeFinancialAccountStatusAction $change,
        int $id,
    ): JsonResponse {
        $change->execute(AccessNode::tenant($context->accountId()), $id, active: true);

        ApiPage::toast('Conta financeira ativada.');

        return response()->json([]);
    }

    public function deactivate(
        OrganizationContext $context,
        ChangeFinancialAccountStatusAction $change,
        int $id,
    ): JsonResponse {
        $change->execute(AccessNode::tenant($context->accountId()), $id, active: false);

        ApiPage::toast('Conta financeira inativada.');

        return response()->json([]);
    }

    public function delete(OrganizationContext $context, DeleteFinancialAccountAction $delete, int $id): JsonResponse
    {
        $delete->execute(AccessNode::tenant($context->accountId()), $id);

        ApiPage::toast('Conta financeira excluída.');

        return response()->json([]);
    }
}
