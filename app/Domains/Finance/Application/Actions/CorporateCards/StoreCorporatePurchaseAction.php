<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Finance\Domain\Models\CorporateCard;
use App\Domains\Finance\Domain\ValueObjects\CorporatePurchase;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Grava a compra e as parcelas do cartão. Interna: serve a baixa e a carga de compras anteriores. */
final readonly class StoreCorporatePurchaseAction
{
    /** @param array{payment_id?:int,operation_id?:int,purchased_on:string,receipt:?string,description?:?string} $source */
    public function execute(FinanceContext $context, CorporatePurchase $purchase, array $source): int
    {
        $card = $purchase->card;
        $scope = ['account_id' => $context->accountId, 'company_id' => $context->companyId, 'card_id' => $card->id];
        $id = DB::table('corporate_card_purchases')->insertGetId([
            ...$scope, ...$source, 'card_name' => CorporateCard::title($card->name, $card->last_digits),
            'installments' => count($purchase->rows), 'total' => Money::sum(array_column($purchase->rows, 'amount'))->decimal(),
            'closing_day' => $card->closing_day, 'due_day' => $card->due_day, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('corporate_card_charges')->insert(array_map(static fn (array $row, int $index): array => [
            ...$scope, 'purchase_id' => $id, 'direction' => 'charge', 'sequence' => $index + 1,
            'posted_on' => $source['purchased_on'], 'closing_on' => $row['closing_on']->toDateString(),
            'due_on' => $row['due_on']->toDateString(), 'amount' => $row['amount']->decimal(),
        ], $purchase->rows, array_keys($purchase->rows)));

        return $id;
    }
}
