<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Engine;

use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Única porta do bloqueio financeiro por data (plano 005, seção 4.7). */
final readonly class AssertFinancialPeriodOpenAction
{
    public function execute(FinanceContext $context, CarbonImmutable $date, string $field): void
    {
        $locked = DB::table('financial_period_locks')->where('company_id', $context->companyId)
            ->orderByDesc('id')->value('locked_through');

        if ($locked !== null && $date->toDateString() <= substr((string) $locked, 0, 10)) {
            throw ValidationException::withMessages([
                $field => 'O financeiro está bloqueado até '.CarbonImmutable::parse($locked)->format('d/m/Y').'.',
            ]);
        }
    }
}
