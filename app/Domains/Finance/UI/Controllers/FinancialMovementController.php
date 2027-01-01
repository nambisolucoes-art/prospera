<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Movements\CreateBalanceEntryAction;
use App\Domains\Finance\Application\Actions\Movements\CreateTransferAction;
use App\Domains\Finance\Application\Actions\Movements\ExportMovementsAction;
use App\Domains\Finance\Application\Actions\Movements\ReverseBalanceOperationAction;
use App\Domains\Finance\Application\Data\Movements\CreateBalanceEntryData;
use App\Domains\Finance\Application\Data\Movements\CreateTransferData;
use App\Domains\Finance\Application\Data\Movements\ListMovementsData;
use App\Domains\Finance\Application\Data\Movements\ReverseOperationData;
use App\Domains\Finance\Application\Queries\Accounts\ListFinancialAccountOptionsQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Application\Queries\Movements\ListMovementsQuery;
use App\Domains\Finance\Domain\Enums\MovementReportLayout;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
            'can_export' => Gate::allows('account.financial-transfers.export', $node),
            'export_limit' => ExportMovementsAction::LIMIT,
        ]);
    }

    public function export(
        Request $request,
        OrganizationContext $context,
        ExportMovementsAction $export,
        string $layout,
    ): Response|StreamedResponse {
        $format = MovementReportLayout::from($layout);
        $node = AccessNode::tenant($context->accountId());
        $content = $export->execute($node, $request->query(), (string) $request->user()?->name, $format);
        $csv = $format === MovementReportLayout::Csv;
        $name = 'movimentacoes'.($csv ? '.csv' : '-'.$layout.'.pdf');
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

    /** Detalhe de uma operação aberta a partir do extrato. */
    public function show(
        OrganizationContext $context,
        FindFinanceContextQuery $findContext,
        ListMovementsQuery $list,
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

        return response()->json($row);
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

    public function entry(Request $request, OrganizationContext $context, CreateBalanceEntryAction $create): JsonResponse
    {
        $result = $create->execute(
            CreateBalanceEntryData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
        );
        ApiPage::toast('Lançamento para saldo registrado.');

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
        $balance = Gate::allows('account.financial-balances.view', $node);

        return [
            'balance' => $balance,
            'transfer' => Gate::allows('account.financial-transfers.create', $node),
            'reverse_transfer' => Gate::allows('account.financial-transfers.reverse', $node),
            'entry' => $balance && Gate::allows('account.balance-adjustments.create', $node),
            'reverse_entry' => $balance && Gate::allows('account.balance-adjustments.reverse', $node),
        ];
    }
}
