<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\CorporateCards\ImportCorporatePurchasesAction;
use App\Domains\Finance\Application\Actions\CorporateCards\PrepareCorporatePurchaseAction;
use App\Domains\Finance\Application\Actions\CorporateCards\RescheduleCorporatePurchaseAction;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Data\CorporateCards\ImportCorporatePurchasesData;
use App\Domains\Finance\Application\Data\CorporateCards\RescheduleCorporatePurchaseData;
use App\Domains\Finance\Application\Data\CorporateCards\SimulateCorporatePurchaseData;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporatePurchaseDetailsQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final readonly class CorporatePurchaseController
{
    public function __construct(private FindFinanceContextQuery $findContext) {}

    public function simulate(
        Request $request,
        OrganizationContext $context,
        AuthorizeEntryAction $authorize,
        PrepareCorporatePurchaseAction $prepare,
    ): JsonResponse {
        $node = AccessNode::tenant($context->accountId());
        $authorize->execute(EntryDirection::Payable, 'settle', $node);
        $data = SimulateCorporatePurchaseData::fromInput($request->all());
        $purchase = $prepare->execute(
            $this->findContext->require($node->accountId),
            $data->card,
            $data->amount,
            $data->purchasedOn,
            'card',
            confirm: false,
        );

        return response()->json(['rows' => array_map(static fn (array $row): array => [
            'closing_on' => $row['closing_on']->toDateString(), 'due_on' => $row['due_on']->toDateString(),
            'amount' => $row['amount']->decimal(),
        ], $purchase->rows)]);
    }

    public function show(OrganizationContext $context, CorporatePurchaseDetailsQuery $details, int $id): JsonResponse
    {
        $node = AccessNode::tenant($context->accountId());
        Gate::authorize('account.card-bills.view', $node);
        $purchase = $details->byPurchase($this->findContext->require($node->accountId), collect([$id]))[$id] ?? null;
        abort_if($purchase === null, 404);

        return response()->json($purchase);
    }

    public function reschedule(
        Request $request,
        OrganizationContext $context,
        RescheduleCorporatePurchaseAction $reschedule,
        int $id,
    ): JsonResponse {
        $reschedule->execute(
            RescheduleCorporatePurchaseData::fromInput($request->all()),
            AccessNode::tenant($context->accountId()),
            $id,
        );
        ApiPage::toast('Agenda ajustada.');

        return response()->json([]);
    }

    public function import(Request $request, OrganizationContext $context, ImportCorporatePurchasesAction $import): JsonResponse
    {
        $data = ImportCorporatePurchasesData::fromInput($request->all());
        $result = $import->execute($data, AccessNode::tenant($context->accountId()), $request->all());
        ApiPage::toast('Compras anteriores carregadas.');

        return response()->json($result);
    }
}
