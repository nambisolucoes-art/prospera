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
 * Itens da despesa de taxa de um depósito, um por classificação das maquinetas. Interna: não grava.
 * Vale a classificação da época, mesmo inativada depois: a taxa já foi cobrada e precisa ser registrada.
 */
final readonly class ComposeCardFeeAction
{
    public function __construct(private EntryClassificationsQuery $classifications) {}

    /** @param list<array{plan_id:?int,center_id:?int,item_id:?int,amount:Money}> $parts Item só nas maquinetas anteriores ao plano de contas próprio */
    public function execute(int $accountId, array $parts, string $field): EntryComposition
    {
        $fees = [];
        $composed = [];
        $own = $this->classifications->references($accountId, array_values(array_filter([
            ...array_column($parts, 'plan_id'), ...array_column($parts, 'center_id'),
        ])));
        foreach ($parts as $part) {
            if ($part['plan_id'] === null) {
                $fees[(int) $part['item_id']] = $part['amount'];

                continue;
            }
            $plan = $own->get($part['plan_id']) ?? throw ValidationException::withMessages([
                $field => 'O plano de contas da taxa não foi encontrado. Confira a maquineta.',
            ]);
            $center = $part['center_id'] === null ? null : $own->get($part['center_id']);
            $plan = new Classification((int) $plan->id, $plan->code, $plan->name);
            $composed[] = self::item(null, 'Taxa de cartão', 'UN', 'un', $part['amount'], $plan, [new EntryLine(
                EntryLine::ITEM,
                $plan,
                $center === null ? null : new Classification((int) $center->id, $center->code, $center->name),
                10000,
                $part['amount'],
                Money::zero(),
            )]);
        }
        if ($fees === []) {
            return new EntryComposition($composed);
        }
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
            $composed[] = self::item((int) $item->id, $item->description, $item->unit, $item->abbreviation, $amount, $plan, $lines);
        }

        return new EntryComposition($composed);
    }

    /** @param list<EntryLine> $lines */
    private static function item(?int $id, string $description, string $unit, string $label, Money $amount, Classification $plan, array $lines): EntryItem
    {
        return new EntryItem(
            id: null,
            itemId: $id,
            description: $description,
            unit: $unit,
            unitLabel: $label,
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
}
