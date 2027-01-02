<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Faturas de um cartão por mês: o que já foi faturado e o que está em aberto, contando o restante das pagas a menor. */
final readonly class CardBillTotalsQuery
{
    /** @return list<array{reference:string,open:?string,billed:?string}> */
    public function execute(FinanceContext $context, int $cardId, bool $balances): array
    {
        $open = CorporateChargeQuery::open()->where('charge.company_id', $context->companyId)->where('charge.card_id', $cardId)
            ->groupByRaw('SUBSTR(CAST(charge.due_on AS TEXT), 1, 7)')
            ->selectRaw('SUBSTR(CAST(charge.due_on AS TEXT), 1, 7) as reference, SUM('.CorporateChargeQuery::NET.') as total')
            ->pluck('total', 'reference');
        $billed = DB::table('corporate_card_bills as bill')->where('bill.company_id', $context->companyId)
            ->where('bill.card_id', $cardId)->whereNull('bill.reopened_at')->groupBy('bill.reference_month')
            ->selectRaw('bill.reference_month as reference, SUM(bill.total) as total, SUM(bill.total - '.CorporateChargeQuery::PAID.') as owed')
            ->get()->keyBy('reference');
        $shown = static fn (mixed $value): ?string => $balances ? Money::of($value)->decimal() : null;

        return array_values($open->keys()->merge($billed->keys())->unique()->sort()->map(static fn (string $reference): array => [
            'reference' => $reference,
            'open' => $shown(Money::of($open->get($reference))->plus(Money::of($billed->get($reference)?->owed))->decimal()),
            'billed' => $shown(Money::of($billed->get($reference)?->total)->minus(Money::of($billed->get($reference)?->owed))->decimal()),
        ])->all());
    }
}
