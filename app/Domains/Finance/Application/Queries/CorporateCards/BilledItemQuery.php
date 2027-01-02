<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\Classification;
use App\Domains\Finance\Domain\ValueObjects\EntryItem;
use App\Domains\Finance\Domain\ValueObjects\EntryLine;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** O item do faturamento como foi gravado, para a edição do título devolver igual. */
final readonly class BilledItemQuery
{
    public function execute(FinancialEntry $entry): EntryItem
    {
        $item = DB::table('financial_entry_items')->where('entry_id', $entry->id)->where('nature', EntryItem::CARD_BILL)->sole();
        $class = static fn (\stdClass $row, string $name): ?Classification => $row->{$name.'_id'} === null ? null
            : new Classification((int) $row->{$name.'_id'}, $row->{$name.'_code'}, $row->{$name.'_name'});

        return new EntryItem(
            id: (int) $item->id,
            itemId: (int) $item->item_id,
            description: $item->description,
            unit: $item->unit,
            unitLabel: $item->unit_label,
            documentNumber: $item->document_number,
            complement: $item->complement,
            sellerId: $item->seller_id === null ? null : (int) $item->seller_id,
            quantity: (string) $item->quantity,
            unitPrice: (string) $item->unit_price,
            gross: Money::of($item->gross_amount),
            discount: Money::of($item->discount_amount),
            charges: Money::of($item->charges_amount),
            net: Money::of($item->net_amount),
            plan: $class($item, 'plan'),
            discountPlan: $class($item, 'discount_plan'),
            lines: array_values(DB::table('financial_entry_lines')->where('entry_item_id', $item->id)->orderBy('id')->get()
                ->map(static fn (\stdClass $line): EntryLine => new EntryLine($line->type, $class($line, 'plan'), $class($line, 'center'),
                    (int) $line->basis_points, Money::of($line->net_amount), Money::of($line->discount_amount)))->all()),
            nature: EntryItem::CARD_BILL,
        );
    }
}
