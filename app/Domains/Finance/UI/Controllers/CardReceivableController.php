<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Cards\ClearCardReceivablesAction;
use App\Domains\Finance\Application\Actions\Cards\ImportCardReceivablesAction;
use App\Domains\Finance\Application\Actions\Cards\ReverseCardClearingAction;
use App\Domains\Finance\Application\Actions\Cards\ReverseCardOpeningAction;
use App\Domains\Finance\Application\Data\Cards\CreateCardClearingsData;
use App\Domains\Finance\Application\Data\Cards\ImportCardReceivablesData;
use App\Domains\Finance\Application\Data\Cards\ListCardReceivablesData;
use App\Domains\Finance\Application\Data\Cards\ReverseCardOperationData;
use App\Domains\Finance\Application\Queries\Cards\CardClearingDetailsQuery;
use App\Domains\Finance\Application\Queries\Cards\ListCardReceivablesQuery;
use App\Domains\Finance\Application\Queries\Cards\PrepareCardClearingQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final readonly class CardReceivableController
{
    public function __construct(private FindFinanceContextQuery $findContext) {}

    public function index(Request $request, OrganizationContext $context, ListCardReceivablesQuery $list): JsonResponse|View
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.card-receivables.list', $node);
        $finance = $this->findContext->execute($node->accountId);
        if ($finance === null) {
            return ApiPage::respond(['pending' => true]);
        }
        $filters = ListCardReceivablesData::fromInput($request->query());
        $balances = Gate::allows('account.financial-balances.view', $node);
        $terminals = DB::table('card_terminals as terminal')
            ->join('financial_accounts as account', 'account.id', '=', 'terminal.settlement_account_id')
            ->where('terminal.company_id', $finance->companyId)->orderBy('terminal.name')
            ->get(['terminal.id', 'terminal.name', 'account.id as account_id', 'account.name as account']);

        return ApiPage::respond([
            'pending' => false, ...$list->execute($finance, $filters, $balances), 'filters' => $filters->filters(),
            'terminals' => $terminals->map(static fn (\stdClass $row): array => ['value' => (string) $row->id, 'label' => $row->name])->all(),
            'accounts' => $terminals->unique('account_id')->sortBy('account')
                ->map(static fn (\stdClass $row): array => ['value' => (string) $row->account_id, 'label' => $row->account])->values()->all(),
            'today' => $finance->today->toDateString(),
            'limit' => CreateCardClearingsData::LIMIT,
            'abilities' => [
                'view' => Gate::allows('account.card-receivables.view', $node),
                'clear' => Gate::allows('account.card-receivables.clear', $node),
                'reverse' => Gate::allows('account.card-receivables.reverse', $node),
                'import' => Gate::allows('account.card-receivables.import', $node),
            ],
        ]);
    }

    public function show(OrganizationContext $context, CardClearingDetailsQuery $details, int $id): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.card-receivables.view', $node);

        return response()->json($details->receivable($this->findContext->require($node->accountId), $id));
    }

    public function deposit(OrganizationContext $context, CardClearingDetailsQuery $details, int $operation): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.card-receivables.view', $node);

        return response()->json($details->deposit($this->findContext->require($node->accountId), $operation));
    }

    public function correction(OrganizationContext $context, CardClearingDetailsQuery $details, int $operation): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.card-receivables.clear', $node);
        Gate::authorize('account.card-receivables.reverse', $node);

        return response()->json($details->correction($this->findContext->require($node->accountId), $operation));
    }

    /** Repasses escolhidos na tela, ou todos os que o filtro encontra, conferidos pela quantidade que a tela mostrava. */
    public function prepare(
        Request $request,
        OrganizationContext $context,
        PrepareCardClearingQuery $prepare,
        ListCardReceivablesQuery $list,
    ): JsonResponse {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.card-receivables.clear', $node);
        $limit = CreateCardClearingsData::LIMIT;
        $values = $request->validate([
            'ids' => ['required_without:filters', 'array', 'min:1', 'max:'.$limit], 'ids.*' => ['integer', 'min:1', 'distinct'],
            'filters' => ['sometimes', 'array'], 'count' => ['required_with:filters', 'integer', 'min:1'],
        ], ['ids' => "Selecione de 1 a {$limit} repasses."]);
        $finance = $this->findContext->require($node->accountId);
        $ids = array_map(intval(...), $values['ids'] ?? []);
        if (isset($values['filters'])) {
            $ids = $list->openIds($finance, ListCardReceivablesData::fromInput((array) $request->input('filters')), $limit);
            if (count($ids) > $limit) {
                throw ValidationException::withMessages(['_form' => "O filtro tem mais de {$limit} repasses em aberto. Reduza o período."]);
            }
            if (count($ids) !== (int) $values['count']) {
                throw new ConflictHttpException('Os repasses deste filtro mudaram. Atualize a listagem e selecione de novo.');
            }
        }

        return response()->json($prepare->execute($finance, array_values($ids)));
    }

    public function clear(Request $request, OrganizationContext $context, ClearCardReceivablesAction $clear): JsonResponse
    {
        $data = CreateCardClearingsData::fromInput($request->all());
        $result = $clear->execute($data, AccessNode::tenant($context->accountId()), $request->all());
        $count = count($data->deposits);
        ApiPage::toast($data->replacesId !== null ? 'Depósito corrigido.'
            : ($count === 1 ? 'Depósito registrado.' : "{$count} depósitos registrados."));

        return response()->json($result);
    }

    public function reverse(Request $request, OrganizationContext $context, ReverseCardClearingAction $reverse, int $operation): JsonResponse
    {
        $result = $reverse->execute(
            ReverseCardOperationData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $operation,
        );
        ApiPage::toast('Depósito estornado.');

        return response()->json($result);
    }

    public function import(Request $request, OrganizationContext $context, ImportCardReceivablesAction $import): JsonResponse
    {
        $data = ImportCardReceivablesData::fromInput($request->all());
        $result = $import->execute($data, AccessNode::tenant($context->accountId()), $request->all());
        ApiPage::toast('Repasses anteriores carregados.');

        return response()->json($result);
    }

    public function reverseImport(Request $request, OrganizationContext $context, ReverseCardOpeningAction $reverse, int $operation): JsonResponse
    {
        $result = $reverse->execute(
            ReverseCardOperationData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $operation,
        );
        ApiPage::toast('Carga estornada.');

        return response()->json($result);
    }
}
