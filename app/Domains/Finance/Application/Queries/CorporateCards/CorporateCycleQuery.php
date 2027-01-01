<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Domain\ValueObjects\CorporateCardCycle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Próximo ciclo em que uma compra ou crédito ainda pode entrar: pula os que já têm fatura fechada. */
final readonly class CorporateCycleQuery
{
    public function execute(\stdClass $card, CarbonImmutable $date): CarbonImmutable
    {
        $cycle = new CorporateCardCycle((int) $card->closing_day, (int) $card->due_day);
        $closing = $cycle->closingAfter($date);
        $last = DB::table('corporate_card_bills')->where('card_id', $card->id)->whereNull('reopened_at')->max('cycle_on');
        while ($last !== null && $closing->toDateString() <= substr((string) $last, 0, 10)) {
            $closing = $cycle->closingAfter($closing);
        }

        return $closing;
    }
}
