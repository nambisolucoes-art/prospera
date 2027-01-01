<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Engine;

use App\Domains\Finance\Application\Queries\FinancialPeriodQuery;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/** Única porta do bloqueio financeiro por data (plano 005, seção 4.7). */
final readonly class AssertFinancialPeriodOpenAction
{
    public function __construct(private FinancialPeriodQuery $period) {}

    public function execute(FinanceContext $context, CarbonImmutable $date, string $field): void
    {
        $through = $this->period->lockOver($context, $date);
        if ($through !== null) {
            throw ValidationException::withMessages([
                $field => 'O financeiro está bloqueado até '.$through->format('d/m/Y').'.',
            ]);
        }
    }
}
