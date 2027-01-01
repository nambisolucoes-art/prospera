<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Accounts;

use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Saldo de uma conta no fim do dia, para conferir antes de transferir ou ajustar. */
final readonly class FinancialAccountBalanceQuery
{
    public function execute(FinanceContext $context, int $financialAccountId, CarbonImmutable $on): Money
    {
        abort_unless(DB::table('financial_accounts')->where('company_id', $context->companyId)
            ->where('id', $financialAccountId)->exists(), 404);

        return Money::of(DB::table('financial_daily_totals')->where('financial_account_id', $financialAccountId)
            ->where('effective_on', '<=', $on->toDateString())->sum(DB::raw('inflow + outflow')));
    }
}
