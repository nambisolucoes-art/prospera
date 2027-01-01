<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Periods;

use Illuminate\Support\Facades\DB;

final readonly class ListPeriodLocksQuery
{
    /** @return list<array<string,mixed>> As dez mudanças mais recentes. A primeira é a que vale. */
    public function execute(int $accountId): array
    {
        return array_values(DB::table('financial_period_locks as period')->join('users', 'users.id', '=', 'period.user_id')
            ->join('companies', 'companies.id', '=', 'period.company_id')->where('companies.is_primary', true)
            ->where('period.account_id', $accountId)->orderByDesc('period.id')->limit(10)
            ->get(['period.id', 'period.locked_through', 'period.reason', 'period.created_at', 'users.name'])
            ->map(fn ($row): array => [
                'id' => $row->id, 'reason' => $row->reason, 'user' => $row->name, 'at' => $row->created_at,
                'locked_through' => $row->locked_through === null ? null : substr((string) $row->locked_through, 0, 10),
            ])->all());
    }
}
