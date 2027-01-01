<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Finance\Application\Queries\Entries\EntryClassificationsQuery;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\Classification;
use App\Domains\Finance\Domain\ValueObjects\EntryComposition;
use App\Domains\Finance\Domain\ValueObjects\EntryItem;
use App\Domains\Finance\Domain\ValueObjects\EntryLine;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Copia itens e rateio do original na proporção devolvida, com a classificação do parâmetro de devolução. Interna. */
final readonly class ComposeRefundAction
{
    public function __construct(private EntryClassificationsQuery $classifications) {}

    public function execute(FinancialEntry $entry, Money $total): EntryComposition
    {
        $key = $entry->direction->refund();
        $parameter = $this->classifications->parameter($entry->account_id, $key)
            ?? throw ValidationException::withMessages([
                'outcome' => 'Configure '.mb_strtolower($key->label()).' em Configurações > Financeiro antes de registrar.',
            ]);

        $own = [];
        if ($parameter['own'] !== null) {
            foreach ($this->classifications->references($entry->account_id, array_keys($parameter['own']->points)) as $center) {
                $own[(int) $center->id] = new Classification((int) $center->id, $center->code, $center->name);
            }
        }
        $rows = DB::table('financial_entry_items')->where('entry_id', $entry->id)->orderBy('position')->get();
        $lines = DB::table('financial_entry_lines')->where('entry_id', $entry->id)->orderBy('id')->get()->groupBy('entry_item_id');
        $shares = $total->allocate($rows->map(static fn ($row): int => Money::of($row->net_amount)->cents)->all());

        $items = [];
        foreach ($rows as $index => $row) {
            $share = $shares[$index];
            if ($share->isZero()) {
                continue;
            }
            $centers = $own;
            $weights = $parameter['own']->points ?? [];
            if ($weights === []) {
                // Frete e outros valores do item se juntam a ele: a devolução tem uma classificação só.
                foreach ($lines->get($row->id, collect()) as $line) {
                    $id = (int) $line->center_id;
                    $weights[$id] = ($weights[$id] ?? 0) + Money::of($line->net_amount)->cents;
                    $centers[$id] = $line->center_id === null ? null
                        : new Classification($id, $line->center_code, $line->center_name);
                }
            }
            $points = Money::cents(10000)->allocate($weights);
            $parts = [];
            foreach ($share->allocate($weights) as $id => $amount) {
                if (! $amount->isZero()) {
                    $parts[] = new EntryLine(
                        EntryLine::ITEM,
                        $parameter['plan'],
                        $centers[$id] ?? null,
                        $points[$id]->cents,
                        $amount,
                        Money::zero(),
                    );
                }
            }
            $items[] = new EntryItem(
                id: null,
                itemId: (int) $row->item_id,
                description: $row->description,
                unit: $row->unit,
                unitLabel: $row->unit_label,
                documentNumber: $row->document_number,
                complement: $row->complement,
                sellerId: $row->seller_id === null ? null : (int) $row->seller_id,
                quantity: '1',
                unitPrice: $share->decimal(),
                gross: $share,
                discount: Money::zero(),
                charges: Money::zero(),
                net: $share,
                plan: $parameter['plan'],
                discountPlan: null,
                lines: $parts,
            );
        }

        return new EntryComposition($items);
    }
}
