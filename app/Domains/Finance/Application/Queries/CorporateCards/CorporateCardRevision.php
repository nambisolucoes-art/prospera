<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use Illuminate\Support\Facades\DB;

/** Marca do que a ficha do cartão mostrou, para recusar a edição feita sobre dados antigos. */
final readonly class CorporateCardRevision
{
    public function execute(int $cardId): string
    {
        return self::of(DB::table('corporate_cards as card')
            ->join('financial_accounts as account', 'account.id', '=', 'card.financial_account_id')
            ->where('card.id', $cardId)->sole(['card.*', 'account.plan_id']));
    }

    public static function of(\stdClass $row): string
    {
        return hash('xxh128', (string) json_encode([
            $row->name, $row->last_digits, $row->brand_id, $row->supplier_id, $row->closing_day, $row->due_day,
            $row->payment_account_id, $row->plan_id, $row->bill_description, $row->item_id,
        ]));
    }
}
