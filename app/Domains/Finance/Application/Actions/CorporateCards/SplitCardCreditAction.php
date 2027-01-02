<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Divide um crédito em duas linhas da mesma origem. Interna: quem chama trava o cartão. */
final readonly class SplitCardCreditAction
{
    public function execute(\stdClass $credit, Money $used, string $closingOn, string $dueOn): void
    {
        $rest = Money::of($credit->amount)->minus($used);
        DB::table('corporate_card_charges')->where('id', $credit->id)->update(['amount' => $used->decimal()]);
        DB::table('corporate_card_charges')->insert([
            'account_id' => $credit->account_id, 'company_id' => $credit->company_id, 'card_id' => $credit->card_id,
            'purchase_id' => $credit->purchase_id, 'direction' => 'credit', 'operation_id' => $credit->operation_id,
            'sequence' => (int) DB::table('corporate_card_charges')->where('purchase_id', $credit->purchase_id)
                ->where('direction', 'credit')->max('sequence') + 1,
            'posted_on' => substr((string) $credit->posted_on, 0, 10), 'closing_on' => $closingOn, 'due_on' => $dueOn,
            'amount' => $rest->decimal(),
        ]);
    }
}
