<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Cards\PrepareCardSaleAction;
use App\Domains\Finance\Application\Actions\Cards\RescheduleCardSaleAction;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Data\Cards\RescheduleCardSaleData;
use App\Domains\Finance\Application\Data\Cards\SimulateCardSaleData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Support\ApiPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class CardSaleController
{
    public function simulate(
        Request $request,
        OrganizationContext $context,
        AuthorizeEntryAction $authorize,
        FindFinanceContextQuery $findContext,
        PrepareCardSaleAction $prepare,
    ): JsonResponse {
        $node = AccessNode::tenant($context->accountId());
        $authorize->execute(EntryDirection::Receivable, 'settle', $node);
        $data = SimulateCardSaleData::fromInput($request->all());
        $sale = $prepare->execute($findContext->require($node->accountId), $data->card, $data->amount, $data->soldOn, 'card');

        return response()->json(['rows' => array_map(static fn (array $row): array => [
            'due_on' => $row['due_on']->toDateString(), 'amount' => $row['amount']->decimal(),
            'fee' => $row['fee']->decimal(), 'net' => $row['amount']->minus($row['fee'])->decimal(),
        ], $sale->rows)]);
    }

    public function reschedule(Request $request, OrganizationContext $context, RescheduleCardSaleAction $reschedule, int $id): JsonResponse
    {
        $reschedule->execute(RescheduleCardSaleData::fromInput($request->all()), AccessNode::tenant($context->accountId()), $id);
        ApiPage::toast('Agenda ajustada.');

        return response()->json([]);
    }
}
