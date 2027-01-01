<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Movements\CreateBalanceAdjustmentAction;
use App\Domains\Finance\Application\Actions\Movements\CreateOpeningBalanceAction;
use App\Domains\Finance\Application\Actions\Movements\CreateTransferAction;
use App\Domains\Finance\Application\Actions\Movements\ReverseBalanceOperationAction;
use App\Domains\Finance\Application\Data\Movements\CreateBalanceAdjustmentData;
use App\Domains\Finance\Application\Data\Movements\CreateOpeningBalanceData;
use App\Domains\Finance\Application\Data\Movements\CreateTransferData;
use App\Domains\Finance\Application\Data\Movements\ListMovementsData;
use App\Domains\Finance\Application\Data\Movements\ReverseOperationData;
use App\Domains\Finance\Application\Queries\Accounts\ListFinancialAccountOptionsQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Application\Queries\Movements\ListMovementsQuery;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

final readonly class FinancialMovementController
{
    public function index(
        Request $request,
        OrganizationContext $context,
        FindFinanceContextQuery $findContext,
        ListMovementsQuery $list,
        ListFinancialAccountOptionsQuery $accounts,
    ): JsonResponse|View {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.financial-transfers.list', $node);
        $finance = $findContext->execute($node->accountId);
        if ($finance === null) {
            return ApiPage::respond(['pending' => true]);
        }
        $filters = ListMovementsData::fromInput($request->query());
        $balance = Gate::allows('account.financial-balances.view', $node);

        return ApiPage::respond([
            'pending' => false,
            'rows' => $list->execute($finance, $filters, $balance),
            'filters' => $filters->filters(),
            'accounts' => $accounts->execute($finance, withInactive: true),
            'today' => $finance->today->toDateString(),
            'abilities' => $this->abilities($node),
        ]);
    }

    /** Detalhe de uma operação aberta a partir do extrato. */
    public function show(
        OrganizationContext $context,
        FindFinanceContextQuery $findContext,
        ListMovementsQuery $list,
        ListFinancialAccountOptionsQuery $accounts,
        int $id,
    ): JsonResponse {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.financial-transfers.list', $node);
        $finance = $findContext->require($node->accountId);
        $row = $list->execute(
            $finance,
            ListMovementsData::fromInput([]),
            Gate::allows('account.financial-balances.view', $node),
            $id,
        )->items()[0] ?? null;
        abort_if($row === null, 404);

        return response()->json([
            'row' => $row, 'accounts' => $accounts->execute($finance), 'today' => $finance->today->toDateString(),
            'abilities' => $this->abilities($node),
        ]);
    }

    public function transfer(Request $request, OrganizationContext $context, CreateTransferAction $create): JsonResponse
    {
        $result = $create->execute(
            CreateTransferData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
        );
        ApiPage::toast('Transferência registrada.');

        return response()->json($result);
    }

    public function opening(
        Request $request,
        OrganizationContext $context,
        CreateOpeningBalanceAction $create,
    ): JsonResponse {
        $result = $create->execute(
            CreateOpeningBalanceData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
        );
        ApiPage::toast('Saldo inicial registrado.');

        return response()->json($result);
    }

    public function adjustment(
        Request $request,
        OrganizationContext $context,
        CreateBalanceAdjustmentAction $create,
    ): JsonResponse {
        $result = $create->execute(
            CreateBalanceAdjustmentData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
        );
        ApiPage::toast('Ajuste registrado.');

        return response()->json($result);
    }

    public function reverse(
        Request $request,
        OrganizationContext $context,
        ReverseBalanceOperationAction $reverse,
        int $id,
    ): JsonResponse {
        $result = $reverse->execute(
            ReverseOperationData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $id,
        );
        ApiPage::toast('Operação estornada.');

        return response()->json($result);
    }

    /** @return array<string,bool> */
    private function abilities(AccessNode $node): array
    {
        return [
            'balance' => Gate::allows('account.financial-balances.view', $node),
            'transfer' => Gate::allows('account.financial-transfers.create', $node),
            'reverse_transfer' => Gate::allows('account.financial-transfers.reverse', $node),
            'opening' => Gate::allows('account.opening-balances.create', $node),
            'reverse_opening' => Gate::allows('account.opening-balances.reverse', $node),
            'adjustment' => Gate::allows('account.balance-adjustments.create', $node),
            'reverse_adjustment' => Gate::allows('account.balance-adjustments.reverse', $node),
        ];
    }
}
