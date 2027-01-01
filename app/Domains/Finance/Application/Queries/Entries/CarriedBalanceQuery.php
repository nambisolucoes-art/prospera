<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Domains\Finance\Domain\Enums\FinancialParameterKey;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\Classification;
use App\Domains\Finance\Domain\ValueObjects\EntryComposition;
use App\Domains\Finance\Domain\ValueObjects\EntryItem;
use App\Domains\Finance\Domain\ValueObjects\EntryLine;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saldo das parcelas renegociadas de um título como itens do próximo (plano 005, seção 6.8). Cada item leva só o que falta de cada plano e centro,
 * e os ajustes negociados entram em linhas próprias, para não se confundirem com a dívida.
 */
final readonly class CarriedBalanceQuery
{
    private const NAMES = [
        'freight' => 'frete', 'other_costs' => 'outros custos', 'other_expenses' => 'outras despesas',
        EntryLine::CORRECTION => 'correção', EntryLine::INTEREST => 'juros', EntryLine::FINE => 'multa',
    ];

    private const ADJUSTMENTS = ['Saldo de correção', 'Saldo de juros', 'Saldo de multa'];

    public function __construct(private EntryClassificationsQuery $classifications) {}

    /**
     * @param  list<array{line:\stdClass,settled:Money,open:Money}>  $shares  O que sai de cada linha, de EntryLineBalanceQuery::share
     * @param  array<string,Money>  $adjustments  correction, interest, fine e discount, já em valor
     */
    public function execute(FinancialEntry $entry, array $shares, array $adjustments = []): EntryComposition
    {
        $source = DB::table('financial_entry_items')->where('entry_id', $entry->id)->get()->keyBy('id');
        $groups = [];
        foreach ($shares as $row) {
            if (! $row['open']->isPositive()) {
                continue;
            }
            $item = $source->get($row['line']->entry_item_id);
            $description = self::describe($row['line']->type, $item->description);
            // Correção, juros e multa de todos os itens viram um só por plano: sem isso, cada acordo multiplicaria os itens.
            $key = in_array($description, self::ADJUSTMENTS, true) ? 'z|'.$description.'|'.$row['line']->plan_id : $item->position.'|'.$row['line']->type;
            $center = (int) $row['line']->center_id;
            $known = $groups[$key][$center] ?? null;
            $groups[$key][$center] = $known === null ? $row : [...$known, 'open' => $known['open']->plus($row['open'])];
        }
        ksort($groups, SORT_NATURAL);
        $groups = array_map(array_values(...), array_values($groups));
        $gross = array_map(static fn (array $rows): Money => Money::sum(array_column($rows, 'open')), $groups);
        $weights = array_map(static fn (Money $value): int => $value->cents, $gross);

        $discounts = ($adjustments['discount'] ?? Money::zero())->allocate($weights);
        $discount = Money::sum($discounts)->isZero() ? null
            : $this->parameter($entry, $entry->direction->financialDiscount(), 'discount');
        $charges = [];
        foreach ([
            EntryLine::CORRECTION => $entry->direction->interest(), EntryLine::INTEREST => $entry->direction->interest(),
            EntryLine::FINE => $entry->direction->fine(),
        ] as $type => $key) {
            $amount = $adjustments[$type] ?? Money::zero();
            if (! $amount->isZero()) {
                $charges[$type] = ['shares' => $amount->allocate($weights), ...$this->parameter($entry, $key, $type)];
            }
        }

        $items = [];
        foreach ($groups as $index => $rows) {
            $first = $rows[0]['line'];
            $item = $source->get($first->entry_item_id);
            $plan = self::classification($first, 'plan');
            $parts = array_map(static fn (array $row): int => $row['open']->cents, $rows);
            $points = Money::cents(10000)->allocate($parts);
            $reduced = $discounts[$index]->allocate($parts);
            $lines = [];
            foreach ($rows as $position => $row) {
                $lines[] = new EntryLine(
                    EntryLine::ITEM,
                    $plan,
                    self::classification($row['line'], 'center'),
                    $points[$position]->cents,
                    $row['open']->minus($reduced[$position]),
                    $reduced[$position],
                );
            }
            $added = Money::zero();
            foreach ($charges as $type => $charge) {
                $added = $added->plus($charge['shares'][$index]);
                array_push($lines, ...$this->charge($type, $charge, $charge['shares'][$index], $rows));
            }
            $items[] = new EntryItem(
                id: null,
                itemId: (int) $item->item_id,
                description: self::describe($first->type, $item->description),
                unit: $item->unit,
                unitLabel: $item->unit_label,
                documentNumber: $item->document_number,
                complement: $item->complement,
                sellerId: $item->seller_id === null ? null : (int) $item->seller_id,
                quantity: '1',
                unitPrice: $gross[$index]->decimal(),
                gross: $gross[$index],
                discount: $discounts[$index],
                charges: $added,
                net: $gross[$index]->minus($discounts[$index])->plus($added),
                plan: $plan,
                discountPlan: $discounts[$index]->isZero() ? null : $discount['plan'] ?? null,
                lines: $lines,
                nature: EntryItem::CARRIED,
            );
        }

        return new EntryComposition($items);
    }

    /**
     * Acréscimo de um item: rateio do parâmetro, quando há, ou o mesmo do item.
     *
     * @param  array{plan:Classification,points:array<int,int>,centers:array<int,Classification>}  $charge
     * @param  non-empty-list<array{line:\stdClass,settled:Money,open:Money}>  $rows
     * @return list<EntryLine>
     */
    private function charge(string $type, array $charge, Money $amount, array $rows): array
    {
        $weights = $charge['points'];
        $centers = $charge['centers'];
        if ($weights === []) {
            foreach ($rows as $row) {
                $id = (int) $row['line']->center_id;
                $weights[$id] = ($weights[$id] ?? 0) + $row['open']->cents;
                $centers[$id] = self::classification($row['line'], 'center');
            }
        }
        $points = Money::cents(10000)->allocate($weights);
        $lines = [];
        foreach ($amount->allocate($weights) as $id => $share) {
            if (! $share->isZero()) {
                $lines[] = new EntryLine($type, $charge['plan'], $centers[$id] ?? null, $points[$id]->cents, $share, Money::zero());
            }
        }

        return $lines;
    }

    /** @return array{plan:Classification,points:array<int,int>,centers:array<int,Classification>} */
    private function parameter(FinancialEntry $entry, FinancialParameterKey $key, string $field): array
    {
        $parameter = $this->classifications->parameter($entry->account_id, $key)
            ?? throw ValidationException::withMessages([
                $field => 'Configure '.mb_strtolower($key->label()).' em Configurações > Financeiro antes de informar este valor.',
            ]);
        $points = $parameter['own']->points ?? [];
        $centers = [];
        foreach ($this->classifications->references($entry->account_id, array_keys($points)) as $center) {
            $centers[(int) $center->id] = new Classification((int) $center->id, $center->code, $center->name);
        }

        return ['plan' => $parameter['plan'], 'points' => $points, 'centers' => $centers];
    }

    private static function classification(\stdClass $line, string $prefix): ?Classification
    {
        return $line->{$prefix.'_id'} === null ? null
            : new Classification((int) $line->{$prefix.'_id'}, $line->{$prefix.'_code'}, $line->{$prefix.'_name'});
    }

    /** O nome não acumula prefixos em renegociações seguidas. */
    private static function describe(string $type, string $description): string
    {
        $name = self::NAMES[$type] ?? null;
        if (in_array('Saldo de '.$name, self::ADJUSTMENTS, true)) {
            return 'Saldo de '.$name;
        }
        if ($name === null && str_starts_with($description, 'Saldo')) {
            return $description;
        }

        return mb_substr(($name === null ? 'Saldo: ' : "Saldo de {$name}: ").preg_replace('/^Saldo[^:]{0,20}: /u', '', $description), 0, 180);
    }
}
