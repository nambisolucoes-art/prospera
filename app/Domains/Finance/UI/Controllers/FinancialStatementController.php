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
use App\Domains\Finance\Application\Queries\Statements\StatementPartsQuery;
use App\Domains\Finance\Domain\Enums\FinancialStatementLayout;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class FinancialStatementController
{
    public function show(
        Request $request,
        OrganizationContext $context,
        FindFinanceContextQuery $findContext,
        FinancialStatementQuery $statement,
        ListFinancialAccountOptionsQuery $accounts,
        StatementPartsQuery $parts,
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
        // Sem conta escolhida, a tela abre vazia.
        $selected = (int) $filters->financialAccountId;
        abort_unless($selected === 0 || in_array((string) $selected, array_column($options, 'value'), true), 404);
        $summary = $statement->summary($selected, $filters);
        $page = $statement->page($finance, $selected, $filters, (int) $summary['visible']);
        $account = $selected === 0 ? null : FinancialAccount::query()->where('company_id', $finance->companyId)->findOrFail($selected);

        return ApiPage::respond([
            'pending' => false,
            ...$page,
            // Tudo discriminado: o que compõe cada linha já vem com ela.
            'parts' => (object) ($account === null ? [] : $parts->execute(
                $account,
                $account->type()->firstOrFail()->nature,
                array_values($page['rows']->items()),
                Gate::allows('account.card-receivables.view', $node),
                Gate::allows('account.card-bills.view', $node),
                Gate::allows('account.checks.view', $node),
            )),
            'summary' => $summary,
            'accounts' => $options,
            'filters' => [...$filters->filters(), 'account' => $selected === 0 ? '' : (string) $selected],
            'today' => $finance->today->toDateString(),
            'export_limit' => ExportFinancialStatementAction::LIMIT,
            'can_export' => Gate::allows('account.financial-statements.export', $node),
        ]);
    }

    public function export(
        Request $request,
        OrganizationContext $context,
        ExportFinancialStatementAction $export,
        string $layout,
    ): Response|StreamedResponse {
        $format = FinancialStatementLayout::from($layout);
        $node = AccessNode::tenant($context->accountId());
        $content = $export->execute($node, $request->query(), (string) $request->user()?->name, $format);
        $csv = $format === FinancialStatementLayout::Csv;
        $name = 'extrato'.($csv ? '.csv' : '-'.$layout.'.pdf');
        $headers = [
            'Content-Type' => $csv ? 'text/csv; charset=UTF-8' : 'application/pdf',
            // O PDF abre no leitor do navegador, de onde a pessoa imprime ou baixa.
            'Content-Disposition' => ($csv ? 'attachment' : 'inline').'; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        return is_string($content) ? response($content, headers: $headers)
            : response()->stream(static function () use ($content): void {
                fpassthru($content);
            }, headers: $headers);
    }
}
