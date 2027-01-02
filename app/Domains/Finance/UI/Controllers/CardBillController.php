<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\CorporateCards\CloseCardBillAction;
use App\Domains\Finance\Application\Actions\CorporateCards\ExportCardChargesAction;
use App\Domains\Finance\Application\Actions\CorporateCards\ReopenCardBillAction;
use App\Domains\Finance\Application\Data\Cards\ReverseCardOperationData;
use App\Domains\Finance\Application\Data\CorporateCards\CloseCardBillData;
use App\Domains\Finance\Application\Data\CorporateCards\ListCardChargesData;
use App\Domains\Finance\Application\Queries\CorporateCards\CardBillDetailsQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CardBillRemaindersQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CardBillTotalsQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\ListCardChargesQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\PrepareCardBillQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\CorporateCard;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Cartões a pagar: as compras do cartão, faturar e desfazer. */
final readonly class CardBillController
{
    public function __construct(private FindFinanceContextQuery $findContext) {}

    public function index(
        Request $request,
        OrganizationContext $context,
        ListCardChargesQuery $charges,
        CardBillTotalsQuery $bills,
        CardBillRemaindersQuery $remainders,
    ): JsonResponse|View {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.card-bills.list', $node);
        $finance = $this->findContext->execute($node->accountId);
        if ($finance === null) {
            return ApiPage::respond(['pending' => true]);
        }
        $filters = ListCardChargesData::fromInput($request->query());
        $abilities = [
            'view' => Gate::allows('account.card-bills.view', $node),
            // Faturar gera e quita um título em Contas a pagar.
            'close' => Gate::allows('account.card-bills.close', $node) && Gate::allows('account.payables.list', $node)
                && Gate::allows('account.payables.create', $node) && Gate::allows('account.payables.settle', $node),
            'reopen' => Gate::allows('account.card-bills.reopen', $node),
            'export' => Gate::allows('account.card-bills.export', $node),
        ];

        $rest = $remainders->rows($finance, $filters);

        return ApiPage::respond([
            'pending' => false, 'remainders' => $rest, 'rows' => $charges->execute($finance, $filters), 'filters' => $filters->filters(),
            'open_count' => $charges->openCount($finance, $filters), 'limit' => PrepareCardBillQuery::LIMIT,
            'export_limit' => ExportCardChargesAction::LIMIT,
            // Somados, os totais por fatura revelam quanto a empresa deve: seguem a permissão de saldo.
            'bills' => $filters->cardId === null ? [] : $bills->execute(
                $finance,
                $filters->cardId,
                Gate::allows('account.financial-balances.view', $node),
            ),
            'cards' => DB::table('corporate_cards')->where('company_id', $finance->companyId)->orderBy('name')->orderBy('id')
                ->get(['id', 'name', 'last_digits', 'supplier_id', 'payment_account_id', 'closing_day', 'due_day', 'active'])
                ->map(static fn (\stdClass $row): array => [
                    'value' => (string) $row->id, 'label' => CorporateCard::title($row->name, $row->last_digits),
                    'supplier_id' => (string) $row->supplier_id,
                    'payment_account_id' => $row->payment_account_id === null ? null : (string) $row->payment_account_id, 'closing_day' => $row->closing_day, 'due_day' => $row->due_day,
                    'active' => (bool) $row->active,
                ])->all(),
            'today' => $finance->today->toDateString(), 'abilities' => $abilities,
        ]);
    }

    public function show(OrganizationContext $context, CardBillDetailsQuery $details, int $id): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.card-bills.view', $node);

        return response()->json($details->execute($this->findContext->require($node->accountId), $id));
    }

    public function prepare(Request $request, OrganizationContext $context, PrepareCardBillQuery $prepare): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.card-bills.close', $node);
        $values = $request->validate([
            'charges' => ['nullable', 'array', 'max:'.PrepareCardBillQuery::LIMIT],
            'charges.*' => ['integer', 'min:1', 'distinct'],
        ]);

        return response()->json($prepare->execute(
            $this->findContext->require($node->accountId),
            ListCardChargesData::fromInput($request->all()),
            isset($values['charges']) ? array_values(array_map(intval(...), $values['charges'])) : null,
        ));
    }

    public function export(Request $request, OrganizationContext $context, ExportCardChargesAction $export, string $format): Response
    {
        $csv = $format === 'csv';
        $content = $export->execute(AccessNode::tenant($context->accountId()), $request->query(), (string) $request->user()?->name, $csv);

        return response($content, headers: [
            'Content-Type' => $csv ? 'text/csv; charset=UTF-8' : 'application/pdf',
            'Content-Disposition' => ($csv ? 'attachment' : 'inline').'; filename="cartoes-a-pagar.'.$format.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function store(Request $request, OrganizationContext $context, CloseCardBillAction $close): JsonResponse
    {
        $data = CloseCardBillData::fromInput($request->all());
        $result = $close->execute($data, AccessNode::tenant($context->accountId()), $request->all());
        ApiPage::toast('Faturamento pago no lançamento '.$result['number'].' de Contas a pagar.');

        return response()->json($result);
    }

    public function reopen(Request $request, OrganizationContext $context, ReopenCardBillAction $reopen, int $id): JsonResponse
    {
        $result = $reopen->execute(
            ReverseCardOperationData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $id,
        );
        ApiPage::toast('Faturamento desfeito. As parcelas voltaram a ficar em aberto no cartão.');

        return response()->json($result);
    }
}
