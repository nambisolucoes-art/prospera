<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Checks;

use App\Domains\Finance\Domain\Enums\CheckAccount;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Saldo das contas de cheques contra os cheques em cada situação, que precisam ser iguais (plano 008, seção 1.1). */
final readonly class CheckPositionQuery
{
    /**
     * @param  ?list<int>  $financialAccountIds  Nulo confere todas
     * @return list<string> Contas que divergem
     */
    public function mismatches(?array $financialAccountIds = null): array
    {
        $accounts = DB::table('financial_accounts')->whereIn('technical_key', array_column(CheckAccount::cases(), 'value'))
            ->when($financialAccountIds !== null, fn ($query) => $query->whereIn('id', $financialAccountIds))
            ->orderBy('id')->get(['id', 'company_id', 'name', 'technical_key']);
        $found = [];
        foreach ($accounts as $account) {
            $kind = CheckAccount::from($account->technical_key);
            $balance = Money::of(DB::table('financial_daily_totals')->where('financial_account_id', $account->id)
                ->sum(DB::raw('inflow + outflow')));
            $open = Money::of(DB::table('financial_checks')->where('company_id', $account->company_id)
                ->where('status', $kind->status()->value)->sum('amount'));
            if ($balance->cents !== ($kind === CheckAccount::Issued ? $open->negated() : $open)->cents) {
                $found[] = $account->name;
            }
        }

        return $found;
    }

    /**
     * Confere só as contas que as operações tocaram: elas estão travadas, e as outras podem mudar durante a leitura.
     *
     * @param  list<int>  $operationIds
     */
    public function ensure(array $operationIds): void
    {
        $accounts = DB::table('financial_movements')->whereIn('operation_id', $operationIds)->distinct()
            ->pluck('financial_account_id')->map(static fn (mixed $id): int => (int) $id)->all();
        $names = $accounts === [] ? [] : $this->mismatches(array_values($accounts));
        if ($names !== []) {
            throw new \LogicException('Saldo de cheques diferente dos cheques: '.implode(', ', $names));
        }
    }
}
