<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\CorporateCards\CloseCardBillAction;
use App\Domains\Finance\Application\Actions\CorporateCards\PayCardBillsAction;
use App\Domains\Finance\Application\Actions\CorporateCards\RefundCardCreditAction;
use App\Domains\Finance\Application\Actions\CorporateCards\ReopenCardBillAction;
use App\Domains\Finance\Application\Actions\CorporateCards\ReverseCorporateOperationAction;
use App\Domains\Finance\Application\Data\Cards\ReverseCardOperationData;
use App\Domains\Finance\Application\Data\CorporateCards\CloseCardBillData;
use App\Domains\Finance\Application\Data\CorporateCards\ListCardBillsData;
use App\Domains\Finance\Application\Data\CorporateCards\ListCardChargesData;
use App\Domains\Finance\Application\Data\CorporateCards\PayCardBillsData;
use App\Domains\Finance\Application\Data\CorporateCards\RefundCardCreditData;
use App\Domains\Finance\Application\Queries\Accounts\ListFinancialAccountOptionsQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CardBillDetailsQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporatePositionQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\ListCardBillsQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\ListCardChargesQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\PrepareCardBillQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\CorporateCard;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Cartões a pagar: parcelas, faturas, pagamentos, créditos e estornos. */
final readonly class CardBillController
{
    public function __construct(private FindFinanceContextQuery $findContext) {}

    public function index(
        Request $request,
        OrganizationContext $context,
        ListCardBillsQuery $bills,
        ListCardChargesQuery $charges,
        CorporatePositionQuery $position,
        ListFinancialAccountOptionsQuery $accounts,
    ): JsonResponse|View {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.card-bills.list', $node);
        $finance = $this->findContext->execute($node->accountId);
        if ($finance === null) {
            return ApiPage::respond(['pending' => true]);
        }
        $view = $request->query('view') === 'charges' ? 'charges' : 'bills';
        $filters = $view === 'charges' ? ListCardChargesData::fromInput($request->query()) : ListCardBillsData::fromInput($request->query());
        $abilities = [
            'view' => Gate::allows('account.card-bills.view', $node),
            'reschedule' => Gate::allows('account.card-bills.reschedule', $node),
            'close' => Gate::allows('account.card-bills.close', $node),
            'reopen' => Gate::allows('account.card-bills.reopen', $node),
            'pay' => Gate::allows('account.card-bills.pay', $node),
            'reverse' => Gate::allows('account.card-bills.reverse', $node),
            'refund_credit' => Gate::allows('account.card-bills.refund-credit', $node),
            'import' => Gate::allows('account.card-bills.import', $node),
        ];

        return ApiPage::respond([
            'pending' => false, 'view' => $view,
            'rows' => $filters instanceof ListCardChargesData ? $charges->execute($finance, $filters) : $bills->execute($finance, $filters),
            'filters' => ['view' => $view, ...$filters->filters()],
            // Somados, os totais por cartão revelam quanto a empresa deve: seguem a permissão de saldo.
            'totals' => Gate::allows('account.financial-balances.view', $node)
                ? $position->execute($finance, $filters->cardId) : null,
            'cards' => DB::table('corporate_cards')->where('company_id', $finance->companyId)->orderBy('name')->orderBy('id')
                ->get(['id', 'name', 'last_digits', 'supplier_id', 'payment_account_id', 'closing_day', 'due_day', 'active'])
                ->map(static fn (\stdClass $row): array => [
                    'value' => (string) $row->id, 'label' => CorporateCard::title($row->name, $row->last_digits),
                    'supplier_id' => (string) $row->supplier_id,
                    'payment_account_id' => $row->payment_account_id === null ? null : (string) $row->payment_account_id, 'closing_day' => $row->closing_day, 'due_day' => $row->due_day,
                    'active' => (bool) $row->active,
                ])->all(),
            'accounts' => $abilities['pay'] || $abilities['refund_credit'] ? array_values(array_filter(
                $accounts->execute($finance),
                static fn (array $account): bool => in_array($account['nature'], ['cash', 'institution'], true),
            )) : [],
            'today' => $finance->today->toDateString(), 'abilities' => $abilities,
        ]);
    }

    public function show(OrganizationContext $context, CardBillDetailsQuery $details, int $id): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.card-bills.view', $node);

        return response()->json($details->execute($this->findContext->require($node->accountId), $id));
    }

    public function payment(OrganizationContext $context, CardBillDetailsQuery $details, int $operation): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.card-bills.view', $node);

        return response()->json($details->payment($this->findContext->require($node->accountId), $operation));
    }

    public function prepare(Request $request, OrganizationContext $context, PrepareCardBillQuery $prepare): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.card-bills.close', $node);
        $values = $request->validate([
            'card' => ['required', 'integer', 'min:1'], 'cycle' => ['nullable', 'date_format:Y-m-d', 'before:2100-01-01'],
        ]);

        return response()->json($prepare->execute(
            $this->findContext->require($node->accountId),
            (int) $values['card'],
            $values['cycle'] ?? null,
        ));
    }

    public function store(Request $request, OrganizationContext $context, CloseCardBillAction $close): JsonResponse
    {
        $data = CloseCardBillData::fromInput($request->all());
        $result = $close->execute($data, AccessNode::tenant($context->accountId()), $request->all());
        ApiPage::toast('Fatura fechada.');

        return response()->json($result);
    }

    public function reopen(Request $request, OrganizationContext $context, ReopenCardBillAction $reopen, int $id): JsonResponse
    {
        $result = $reopen->execute(
            ReverseCardOperationData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $id,
        );
        ApiPage::toast('Fechamento desfeito. As parcelas voltaram a faturar.');

        return response()->json($result);
    }

    public function pay(Request $request, OrganizationContext $context, PayCardBillsAction $pay): JsonResponse
    {
        $data = PayCardBillsData::fromInput($request->all());
        $result = $pay->execute($data, AccessNode::tenant($context->accountId()), $request->all());
        ApiPage::toast('Pagamento registrado.');

        return response()->json($result);
    }

    public function reversePayment(
        Request $request,
        OrganizationContext $context,
        ReverseCorporateOperationAction $reverse,
        int $operation,
    ): JsonResponse {
        return $this->reverse($request, $context, $reverse, $operation, OperationKind::CardBillPayment, 'Pagamento estornado.');
    }

    public function refundCredit(Request $request, OrganizationContext $context, RefundCardCreditAction $refund, int $charge): JsonResponse
    {
        $data = RefundCardCreditData::fromInput($request->all());
        $result = $refund->execute($data, AccessNode::tenant($context->accountId()), $charge, $request->all());
        ApiPage::toast('Reembolso registrado.');

        return response()->json($result);
    }

    public function reverseRefund(
        Request $request,
        OrganizationContext $context,
        ReverseCorporateOperationAction $reverse,
        int $operation,
    ): JsonResponse {
        return $this->reverse($request, $context, $reverse, $operation, OperationKind::CardCreditRefund, 'Reembolso estornado.');
    }

    public function reverseImport(
        Request $request,
        OrganizationContext $context,
        ReverseCorporateOperationAction $reverse,
        int $operation,
    ): JsonResponse {
        return $this->reverse($request, $context, $reverse, $operation, OperationKind::CardOpening, 'Carga estornada.');
    }

    private function reverse(
        Request $request,
        OrganizationContext $context,
        ReverseCorporateOperationAction $reverse,
        int $operation,
        OperationKind $kind,
        string $message,
    ): JsonResponse {
        $result = $reverse->execute(
            ReverseCardOperationData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $operation,
            $kind,
        );
        ApiPage::toast($message);

        return response()->json($result);
    }
}
