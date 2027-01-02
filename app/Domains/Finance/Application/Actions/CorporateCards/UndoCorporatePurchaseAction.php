<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateCycleQuery;
use App\Domains\Finance\Domain\ValueObjects\CorporateCardCycle;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Compra estornada: a parcela a faturar sai da agenda, e a que já está em fatura fechada vira crédito na próxima
 * (plano 005, seção 9.7). Interna: quem chama lança o estorno e trava o cartão.
 */
final readonly class UndoCorporatePurchaseAction
{
    public function __construct(private CorporateCycleQuery $cycles) {}

    public function execute(FinanceContext $context, \stdClass $purchase, int $operationId): void
    {
        $charges = CorporateChargeQuery::base()->where('charge.purchase_id', $purchase->id)->orderBy('charge.id')
            ->get(['charge.id', 'charge.amount', 'bill.id as bill_id']);
        DB::table('corporate_card_charges')->whereIn('id', $charges->whereNull('bill_id')->pluck('id'))
            ->update(['reversal_operation_id' => $operationId]);
        $billed = Money::sum($charges->whereNotNull('bill_id')->map(static fn (\stdClass $row): Money => Money::of($row->amount))->all());
        if ($billed->isPositive()) {
            $card = DB::table('corporate_cards')->where('id', $purchase->card_id)->sole();
            $closing = $this->cycles->execute($card, $context->today);
            DB::table('corporate_card_charges')->insert([
                'account_id' => $context->accountId, 'company_id' => $context->companyId, 'card_id' => $card->id,
                'purchase_id' => $purchase->id, 'direction' => 'credit', 'sequence' => 1, 'operation_id' => $operationId,
                'posted_on' => $context->today->toDateString(), 'closing_on' => $closing->toDateString(),
                'due_on' => (new CorporateCardCycle((int) $card->closing_day, (int) $card->due_day))->dueFor($closing)->toDateString(),
                'amount' => $billed->decimal(),
            ]);
        }
        DB::table('corporate_card_purchases')->where('id', $purchase->id)
            ->update(['reversal_operation_id' => $operationId, 'updated_at' => now()]);
    }
}
