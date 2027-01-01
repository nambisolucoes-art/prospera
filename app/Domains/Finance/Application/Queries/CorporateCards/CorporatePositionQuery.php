<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Domain\Models\CorporateCard;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Totais por cartão: faturado em aberto, a faturar, próximos meses e total devido. Só para quem vê saldo. */
final readonly class CorporatePositionQuery
{
    /** @return list<array<string,mixed>> */
    public function execute(FinanceContext $context, ?int $cardId = null): array
    {
        $today = $context->today->toDateString();
        $open = CorporateChargeQuery::open()->where('charge.company_id', $context->companyId)->groupBy('charge.card_id')
            ->selectRaw('charge.card_id, SUM(CASE WHEN charge.closing_on <= ? THEN '.CorporateChargeQuery::NET.' ELSE 0 END) as unbilled', [$today])
            ->selectRaw('SUM(CASE WHEN charge.closing_on > ? THEN '.CorporateChargeQuery::NET.' ELSE 0 END) as planned', [$today])
            ->get()->keyBy('card_id');
        $billed = DB::table('corporate_card_bills as bill')->where('bill.company_id', $context->companyId)->whereNull('bill.reopened_at')
            ->groupBy('bill.card_id')->selectRaw('bill.card_id, SUM(bill.total - '.CorporateChargeQuery::PAID.') as total')
            ->pluck('total', 'card_id');

        return array_values(DB::table('corporate_cards')->where('company_id', $context->companyId)
            ->when($cardId !== null, fn ($query) => $query->where('id', $cardId))->orderBy('name')->orderBy('id')
            ->get(['id', 'name', 'last_digits', 'active'])->map(static function (\stdClass $card) use ($open, $billed): array {
                $owed = Money::of($billed->get($card->id));
                $unbilled = Money::of($open->get($card->id)?->unbilled);
                $planned = Money::of($open->get($card->id)?->planned);

                return [
                    'id' => (string) $card->id, 'card' => CorporateCard::title($card->name, $card->last_digits),
                    'active' => (bool) $card->active, 'billed' => $owed->decimal(), 'unbilled' => $unbilled->decimal(),
                    'planned' => $planned->decimal(), 'total' => $owed->plus($unbilled)->plus($planned)->decimal(),
                ];
            })->filter(static fn (array $row): bool => $row['active'] || $row['total'] !== '0.00')->all());
    }
}
