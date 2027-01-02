<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Checks\ExportChecksAction;
use App\Domains\Finance\Application\Data\Checks\CheckBatch;
use App\Domains\Finance\Application\Data\Checks\ListChecksData;
use App\Domains\Finance\Application\Queries\Checks\AvailableChecksQuery;
use App\Domains\Finance\Application\Queries\Checks\CheckDetailsQuery;
use App\Domains\Finance\Application\Queries\Checks\CheckFilterOptionsQuery;
use App\Domains\Finance\Application\Queries\Checks\CheckOptionsQuery;
use App\Domains\Finance\Application\Queries\Checks\ListChecksQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class CheckController
{
    public function __construct(private FindFinanceContextQuery $findContext) {}

    public function index(
        Request $request,
        OrganizationContext $context,
        ListChecksQuery $list,
        CheckFilterOptionsQuery $options,
    ): JsonResponse|View {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.checks.view', $node);
        $finance = $this->findContext->execute($node->accountId);
        if ($finance === null) {
            return ApiPage::respond(['pending' => true]);
        }
        $filters = ListChecksData::fromInput($request->query());

        return ApiPage::respond([
            'pending' => false,
            ...$list->execute($finance, $filters, Gate::allows('account.financial-balances.view', $node)),
            'filters' => $filters->filters(), ...$options->execute($finance),
            'today' => $finance->today->toDateString(), 'limit' => CheckBatch::LIMIT, 'export_limit' => ExportChecksAction::LIMIT,
            'abilities' => [
                'create' => Gate::allows('account.checks.create', $node),
                'export' => Gate::allows('account.checks.export', $node),
            ],
        ]);
    }

    /** Também serve a baixa de um título, para quem ali cadastra o cheque. */
    public function options(OrganizationContext $context, CheckOptionsQuery $options): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        abort_unless(Gate::any([
            'account.checks.view', 'account.checks.create', 'account.receivables.settle', 'account.payables.settle',
        ], $node), 403);

        return response()->json($options->execute($this->findContext->require($node->accountId)));
    }

    public function available(Request $request, OrganizationContext $context, AvailableChecksQuery $available): JsonResponse
    {
        $values = $request->validate([
            'use' => ['required', 'in:receipt,payment'], 'search' => ['nullable', 'string', 'max:120'],
        ]);
        $node = AccessNode::tenant($context->accountId());
        $receipt = $values['use'] === 'receipt';
        // Quem quita o título precisa ver o cheque que vai usar, mesmo sem abrir o Controle de cheques.
        abort_unless(Gate::any([
            'account.checks.view', $receipt ? 'account.receivables.settle' : 'account.payables.settle',
        ], $node), 403);

        return response()->json(['checks' => $available->execute(
            $this->findContext->require($node->accountId),
            $receipt ? 'receipt' : 'payment',
            (string) ($values['search'] ?? ''),
        )]);
    }

    public function show(OrganizationContext $context, CheckDetailsQuery $details, int $id): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.checks.view', $node);

        return response()->json($details->execute($this->findContext->require($node->accountId), $id));
    }

    public function export(Request $request, OrganizationContext $context, ExportChecksAction $export, string $format): Response
    {
        $csv = $format === 'csv';
        $node = AccessNode::tenant($context->accountId());
        $content = $export->execute($node, $request->query(), (string) $request->user()?->name, $csv);

        return response($content, headers: [
            'Content-Type' => $csv ? 'text/csv; charset=UTF-8' : 'application/pdf',
            // O PDF abre no leitor do navegador, de onde a pessoa imprime ou baixa.
            'Content-Disposition' => ($csv ? 'attachment' : 'inline').'; filename="cheques.'.$format.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
