<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Itens habilitados para o lado do lançamento, com o preço e a classificação que a linha herda. */
final readonly class SearchEntryItemsQuery
{
    public const LIMIT = 30;

    /** @return array{options:list<array<string,mixed>>,more:bool} Uma página. `more` avisa que há outra */
    public function execute(int $accountId, EntryDirection $direction, string $search, int $page, bool $withInactive = false, ?int $only = null): array
    {
        $side = $direction->itemSide();
        $needle = '%'.addcslashes(trim($search), '%_\\').'%';
        $items = DB::table('items')->join('item_units', fn ($join) => $join->on('item_units.code', '=', 'items.unit')
            ->on('item_units.account_id', '=', 'items.account_id'))
            ->leftJoin('item_financial_references as plan', fn ($join) => $join->on('plan.id', '=', 'items.'.$side.'_plan_id')
                ->where('plan.active', true))
            ->where('items.account_id', $accountId)->when($only !== null, fn ($query) => $query->where('items.id', $only))
            ->when(! $withInactive, fn ($query) => $query->where('items.active', true)->where('items.'.$side, true))
            ->when(trim($search) !== '', fn ($query) => $query->where(fn ($match) => $match
                ->whereLike('items.description', $needle)->orWhereLike('items.code', $needle)))
            ->orderBy('items.description')->orderBy('items.id')
            ->offset((max(1, $page) - 1) * self::LIMIT)->limit(self::LIMIT + 1)
            ->get(['items.id', 'items.code', 'items.description', 'items.sale_price', 'items.reference_cost',
                'item_units.abbreviation', 'plan.id as plan_id']);
        $more = $items->count() > self::LIMIT;
        $items = $items->take(self::LIMIT);
        $allocations = DB::table('item_allocations')->join('item_financial_references as center', 'center.id', '=', 'item_allocations.center_id')
            ->whereIn('item_allocations.item_id', $items->pluck('id'))->where('item_allocations.kind', $side)
            ->orderBy('center.code')->get(['item_allocations.item_id', 'item_allocations.center_id', 'item_allocations.basis_points', 'center.active'])
            ->groupBy('item_id');

        return ['more' => $more, 'options' => array_values($items->map(static function ($item) use ($allocations, $direction): array {
            $rates = $allocations->get($item->id, collect());

            return [
                'value' => (string) $item->id, 'label' => $item->description, 'code' => $item->code,
                'unit' => $item->abbreviation,
                'price' => $direction === EntryDirection::Receivable ? $item->sale_price : $item->reference_cost,
                'plan_id' => $item->plan_id,
                // Com um centro inativo o rateio deixa de fechar 100%, e o operador escolhe de novo.
                'allocation' => $rates->every(static fn ($rate): bool => (bool) $rate->active)
                    ? $rates->map(static fn ($rate): array => [
                        'center_id' => (string) $rate->center_id, 'percent' => Money::cents((int) $rate->basis_points)->decimal(),
                    ])->values()->all() : [],
            ];
        })->all())];
    }
}
