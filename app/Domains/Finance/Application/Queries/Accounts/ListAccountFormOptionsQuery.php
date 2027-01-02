<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Accounts;

use App\Domains\Accounting\Domain\Enums\AccountingModule;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\DB;

final readonly class ListAccountFormOptionsQuery
{
    /** @return array<string,mixed> */
    public function execute(int $accountId): array
    {
        return [
            'plan_required' => Client::query()->findOrFail($accountId)
                ->accountingRequirements(AccountingModule::FinancialAccounts)->planRequired,
            'types' => DB::table('financial_account_types')->where('account_id', $accountId)->where('active', true)
                ->whereIn('nature', array_column(FinancialAccountNature::selectable(), 'value'))
                ->orderBy('name')->get(['id', 'name', 'nature', 'requires_branch', 'requires_number'])->all(),
            'banks' => DB::table('banks')->where('active', true)
                ->where(fn ($query) => $query->whereNull('account_id')->orWhere('account_id', $accountId))
                ->orderByRaw('CASE WHEN code IS NULL THEN 1 ELSE 0 END')->orderBy('code')->orderBy('name')
                ->get(['id', 'code', 'name', 'short_name'])->all(),
            'plans' => DB::table('item_financial_references')->where('account_id', $accountId)->where('kind', 'plan')
                ->where('analytical', true)->where('active', true)->whereIn('nature', ['asset', 'liability'])
                ->orderBy('code')->get(['id', 'code', 'name', 'nature', 'pass_through'])->all(),
        ];
    }
}
