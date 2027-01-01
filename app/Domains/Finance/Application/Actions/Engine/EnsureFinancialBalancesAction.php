<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Engine;

use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Recusa a operação que deixa negativo, ou mais negativo, o fechamento de um dia em conta que não permite.
 * O efeito é somado por conta antes da conferência, e a entrada que só melhora o saldo nunca é recusada.
 */
final readonly class EnsureFinancialBalancesAction
{
    /** @param list<int> $operationIds Tudo o que a gravação registrou, inclusive o estorno de uma correção */
    public function execute(array $operationIds, string $field = '_form', string $dateField = '_form'): void
    {
        $guarded = DB::table('financial_accounts')->where('allows_negative', false)->where('system_managed', false)
            ->whereIn('id', DB::table('financial_movements')->whereIn('operation_id', $operationIds)
                ->select('financial_account_id'))->orderBy('id')->get(['id', 'name', 'company_id']);

        foreach ($guarded as $account) {
            $days = DB::table('financial_daily_totals')->where('financial_account_id', $account->id)
                ->orderBy('effective_on')->get(['effective_on', DB::raw('inflow + outflow as total')]);
            $effects = DB::table('financial_movements')->where('financial_account_id', $account->id)
                ->whereIn('operation_id', $operationIds)->groupBy('effective_on')->select('effective_on')
                ->selectRaw('SUM(amount) as effect')->pluck('effect', 'effective_on');
            $balance = Money::zero();
            $effect = Money::zero();
            foreach ($days as $day) {
                $balance = $balance->plus(Money::of($day->total));
                $effect = $effect->plus(Money::of($effects->get($day->effective_on)));
                if ($balance->isNegative() && $effect->isNegative()) {
                    Log::info('Operação financeira recusada por saldo.', [
                        'company' => $account->company_id, 'financial_account' => $account->id, 'user' => Auth::id(),
                    ]);
                    $total = Money::sum($days->map(static fn ($row): Money => Money::of($row->total))->all());
                    throw ValidationException::withMessages($total->isNegative()
                        ? [$field => 'Saldo insuficiente na conta '.$account->name.'.']
                        : [$dateField => 'A conta '.$account->name.' ficaria negativa em '
                            .date('d/m/Y', (int) strtotime((string) $day->effective_on)).'. Confira a data.']);
                }
            }
        }
    }
}
