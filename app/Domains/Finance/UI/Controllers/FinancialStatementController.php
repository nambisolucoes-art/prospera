<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Statements\ExportFinancialStatementAction;
use App\Domains\Finance\Application\Data\Statements\StatementFilterData;
use App\Domains\Finance\Application\Queries\Accounts\ListFinancialAccountOptionsQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Application\Queries\Statements\FinancialStatementQuery;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class FinancialStatementController
{
    public function show(
        Request $request,
        OrganizationContext $context,
        FindFinanceContextQuery $findContext,
        FinancialStatementQuery $statement,
        ListFinancialAccountOptionsQuery $accounts,
    ): JsonResponse|View {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.financial-statements.view', $node);
        Gate::authorize('account.financial-balances.view', $node);
        $finance = $findContext->execute($node->accountId);
        if ($finance === null) {
            return ApiPage::respond(['pending' => true]);
        }

        $filters = StatementFilterData::fromInput($request->query(), $finance->today);
        $options = $accounts->execute($finance, withInactive: true, withSystem: true);
        $selected = $filters->financialAccountId ?? (int) ($options[0]['value'] ?? 0);
        abort_unless(in_array((string) $selected, array_column($options, 'value'), true), 404);
        $summary = $statement->summary($selected, $filters);

        return ApiPage::respond([
            'pending' => false,
            ...$statement->page($selected, $filters, (int) $summary['visible']),
            'summary' => $summary,
            'accounts' => $options,
            'filters' => [...$filters->filters(), 'account' => (string) $selected],
            'today' => $finance->today->toDateString(),
            'can_export' => Gate::allows('account.financial-statements.export', $node),
        ]);
    }

    public function pdf(
        Request $request,
        OrganizationContext $context,
        ExportFinancialStatementAction $export,
    ): Response {
        $node = AccessNode::tenant($context->accountId());

        return response($export->execute($node, $request->query(), (string) $request->user()?->name), headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="extrato.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
