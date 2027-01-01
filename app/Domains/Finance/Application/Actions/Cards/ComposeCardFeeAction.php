<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Accounting\Domain\Enums\AccountingModule;
use App\Domains\Finance\Application\Queries\Entries\EntryClassificationsQuery;
use App\Domains\Finance\Domain\ValueObjects\Classification;
use App\Domains\Finance\Domain\ValueObjects\EntryComposition;
use App\Domains\Finance\Domain\ValueObjects\EntryItem;
use App\Domains\Finance\Domain\ValueObjects\EntryLine;
use App\Domains\Platform\Domain\Models\Client;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Itens da despesa de taxa de um depósito, um por item de despesa das maquinetas. Interna: não grava.
 * O item pode ter sido inativado depois da venda: a taxa já foi cobrada e precisa ser registrada.
 */
final readonly class ComposeCardFeeAction
{
    public function __construct(private EntryClassificationsQuery $classifications) {}

    /** @param array<int,Money> $fees Item de despesa => taxa cobrada */
    public function execute(int $accountId, array $fees, string $field): EntryComposition
    {
        $items = DB::table('items')->join('item_units', fn ($join) => $join->on('item_units.code', '=', 'items.unit')
            ->on('item_units.account_id', '=', 'items.account_id'))
            ->where('items.account_id', $accountId)->whereIn('items.id', array_keys($fees))
            ->get(['items.*', 'item_units.abbreviation'])->keyBy('id');
        $allocations = DB::table('item_allocations')->whereIn('item_id', array_keys($fees))->where('kind', 'expense')
            ->orderBy('center_id')->get()->groupBy('item_id');
        $references = $this->classifications->references($accountId, array_values(array_map(intval(...), [
            ...$items->pluck('expense_plan_id')->filter()->all(), ...$allocations->flatten(1)->pluck('center_id')->all(),
        ])));
        $centerRequired = Client::query()->findOrFail($accountId)
            ->accountingRequirements(AccountingModule::Payables)->costCenterRequired;

        $composed = [];
        foreach ($fees as $itemId => $amount) {
            $item = $items->get($itemId);
            $plan = $item === null ? null : $references->get((int) $item->expense_plan_id);
            $centers = $allocations->get($itemId, collect());
            if ($item === null || $plan === null || ($centerRequired && $centers->isEmpty())) {
                throw ValidationException::withMessages([
                    $field => 'O item '.($item->description ?? 'da taxa').' está sem '.($plan === null ? 'plano de contas' : 'centro de custos')
                        .' de despesa. Complete o cadastro dele.',
                ]);
            }
            $plan = new Classification((int) $plan->id, $plan->code, $plan->name);
            $points = $centers->mapWithKeys(static fn (\stdClass $row): array => [(int) $row->center_id => (int) $row->basis_points])->all();
            $lines = [];
            foreach ($points === [] ? [0 => $amount] : $amount->allocate($points) as $centerId => $share) {
                $center = $references->get($centerId);
                if (! $share->isZero()) {
                    $lines[] = new EntryLine(
                        EntryLine::ITEM,
                        $plan,
                        $center === null ? null : new Classification((int) $center->id, $center->code, $center->name),
                        $points[$centerId] ?? 10000,
                        $share,
                        Money::zero(),
                    );
                }
            }
            $composed[] = new EntryItem(
                id: null,
                itemId: (int) $item->id,
                description: $item->description,
                unit: $item->unit,
                unitLabel: $item->abbreviation,
                documentNumber: null,
                complement: null,
                sellerId: null,
                quantity: '1',
                unitPrice: $amount->decimal(),
                gross: $amount,
                discount: Money::zero(),
                charges: Money::zero(),
                net: $amount,
                plan: $plan,
                discountPlan: null,
                lines: $lines,
            );
        }

        return new EntryComposition($composed);
    }
}
