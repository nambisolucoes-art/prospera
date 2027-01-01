<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\Classification;
use App\Domains\Finance\Domain\ValueObjects\EntryComposition;
use App\Domains\Finance\Domain\ValueObjects\EntryItem;
use App\Domains\Finance\Domain\ValueObjects\EntryLine;
use Illuminate\Support\Facades\DB;

/** Grava itens e linhas já compostos, por ID. Interna: quem chama valida, trava e autoriza. */
final readonly class StoreEntryAction
{
    public function execute(FinancialEntry $entry, EntryComposition $composition): void
    {
        $scope = ['entry_id' => $entry->id, 'account_id' => $entry->account_id, 'company_id' => $entry->company_id];
        $keep = array_values(array_filter(array_map(static fn (EntryItem $item): ?int => $item->id, $composition->items)));
        DB::table('financial_entry_lines')->where('entry_id', $entry->id)->delete();
        DB::table('financial_entry_items')->where('entry_id', $entry->id)->whereNotIn('id', $keep)->delete();

        $lines = [];
        foreach ($composition->items as $position => $item) {
            $values = [
                ...$scope, 'position' => $position + 1, 'item_id' => $item->itemId, 'nature' => $item->nature, 'description' => $item->description,
                'unit' => $item->unit, 'unit_label' => $item->unitLabel, 'document_number' => $item->documentNumber,
                'complement' => $item->complement, 'seller_id' => $item->sellerId, 'quantity' => $item->quantity,
                'unit_price' => $item->unitPrice, 'gross_amount' => $item->gross->decimal(),
                'discount_amount' => $item->discount->decimal(), 'charges_amount' => $item->charges->decimal(),
                'net_amount' => $item->net->decimal(), ...Classification::columns($item->plan, 'plan'),
                ...Classification::columns($item->discountPlan, 'discount_plan'),
            ];
            $id = $item->id;
            if ($id === null) {
                $id = DB::table('financial_entry_items')->insertGetId($values);
            } else {
                DB::table('financial_entry_items')->where('id', $id)->update($values);
            }
            array_push($lines, ...array_map(static fn (EntryLine $line): array => [
                ...$scope, 'entry_item_id' => $id, 'type' => $line->type,
                ...Classification::columns($line->plan, 'plan'), ...Classification::columns($line->center, 'center'),
                'basis_points' => $line->basisPoints, 'net_amount' => $line->net->decimal(),
                'discount_amount' => $line->discount->decimal(),
            ], $item->lines));
        }
        foreach (array_chunk($lines, 500) as $chunk) {
            DB::table('financial_entry_lines')->insert($chunk);
        }
    }
}
