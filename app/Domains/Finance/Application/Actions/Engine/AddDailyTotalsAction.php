<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Engine;

use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Soma os movimentos recém-gravados aos totais do dia. Roda com a conta já travada, na mesma transação dos movimentos. */
final readonly class AddDailyTotalsAction
{
    /** @param list<array<string,mixed>> $movements */
    public function execute(array $movements): void
    {
        $rows = [];
        foreach ($movements as $movement) {
            $day = $rows[$movement['financial_account_id']] ?? [
                'financial_account_id' => $movement['financial_account_id'], 'account_id' => $movement['account_id'],
                'company_id' => $movement['company_id'], 'effective_on' => $movement['effective_on'],
                'inflow' => '0.00', 'outflow' => '0.00', 'reversal_inflow' => '0.00', 'reversal_outflow' => '0.00', 'movements' => 0,
            ];
            $amount = Money::of($movement['amount']);
            $side = $amount->isNegative() ? 'outflow' : 'inflow';
            $day[$side] = Money::of($day[$side])->plus($amount)->decimal();
            if ($movement['reverses_movement_id'] !== null) {
                $day['reversal_'.$side] = Money::of($day['reversal_'.$side])->plus($amount)->decimal();
            }
            $day['movements']++;
            $rows[$movement['financial_account_id']] = $day;
        }

        DB::table('financial_daily_totals')->upsert(array_values($rows), ['financial_account_id', 'effective_on'], [
            'inflow' => DB::raw('financial_daily_totals.inflow + excluded.inflow'),
            'outflow' => DB::raw('financial_daily_totals.outflow + excluded.outflow'),
            'reversal_inflow' => DB::raw('financial_daily_totals.reversal_inflow + excluded.reversal_inflow'),
            'reversal_outflow' => DB::raw('financial_daily_totals.reversal_outflow + excluded.reversal_outflow'),
            'movements' => DB::raw('financial_daily_totals.movements + excluded.movements'),
        ]);
    }
}
