<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Application\Data\CorporateCards\ListCardChargesData;
use App\Domains\Finance\Application\Queries\Entries\SearchEntryItemsQuery;
use App\Domains\Finance\Application\Queries\FinancialPeriodQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\CorporateCard;
use App\Domains\Finance\Domain\ValueObjects\CardBillPlan;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A ficha de Contas a pagar já preenchida com as parcelas marcadas. Nada é gravado aqui. */
final readonly class PrepareCardBillQuery
{
    public const LIMIT = 1000;

    public function __construct(
        private ListCardChargesQuery $list,
        private CardBillSelectionQuery $selection,
        private SearchEntryItemsQuery $items,
        private FinancialPeriodQuery $period,
    ) {}

    /**
     * @param  ?list<int>  $chargeIds  Nulo usa tudo que está em aberto no filtro
     * @return array<string,mixed>
     */
    public function execute(FinanceContext $context, ListCardChargesData $filters, ?array $chargeIds): array
    {
        $card = DB::table('corporate_cards')->where('company_id', $context->companyId)->where('id', $filters->cardId)->first();
        abort_if($card === null, 404);
        $ids = $chargeIds ?? $this->list->openIds($context, $filters, self::LIMIT + 1);
        if (count($ids) > self::LIMIT) {
            throw ValidationException::withMessages(['charges' => 'Selecione até '.self::LIMIT.' registros por vez.']);
        }
        $charges = $this->selection->execute($card, $ids);
        $plan = CardBillPlan::for($charges, $context->today);
        $month = CorporateChargeQuery::month($plan->reference);
        $title = CorporateCard::title($card->name, $card->last_digits);
        // A emissão é a do fechamento. Com o período bloqueado, o título entra hoje.
        $issued = $this->period->lockOver($context, $plan->closedOn) === null ? $plan->closedOn : $context->today;

        return [
            'card_id' => (string) $card->id, 'card' => $title, 'charges' => $charges->pluck('id')->map(intval(...))->all(),
            'total' => CardBillPlan::total($charges)->decimal(),
            'credits' => Money::sum($charges->where('direction', 'credit')->map(static fn (\stdClass $row): Money => Money::of($row->amount))->all())->decimal(),
            'reference' => $month, 'due_on' => $plan->dueOn->toDateString(), 'issued_on' => $issued->toDateString(),
            'description' => $card->bill_description ?? 'Fatura '.$month.' do '.$title,
            'payment_account_id' => $card->payment_account_id === null ? null : (string) $card->payment_account_id,
            'supplier' => ['value' => (string) $card->supplier_id, 'label' => DB::table('suppliers')
                ->join('people', 'people.id', '=', 'suppliers.person_id')->where('suppliers.id', $card->supplier_id)->value('people.name')],
            'item' => $this->items->execute($context->accountId, EntryDirection::Payable, '', 1, only: (int) $card->item_id)['options'][0],
        ];
    }
}
