<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries;

use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Até quando o financeiro da empresa está fechado (plano 005, seção 4.7). */
final readonly class FinancialPeriodQuery
{
    /** A data final do bloqueio, quando o dia informado cai nele. */
    public function lockOver(FinanceContext $context, CarbonImmutable $date): ?CarbonImmutable
    {
        $locked = DB::table('financial_period_locks')->where('company_id', $context->companyId)
            ->orderByDesc('id')->value('locked_through');
        $through = $locked === null ? null : CarbonImmutable::parse($locked);

        return $through !== null && $date->toDateString() <= $through->toDateString() ? $through : null;
    }
}
