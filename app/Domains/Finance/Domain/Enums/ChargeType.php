<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

/** Acréscimos da despesa que somam ao líquido do item (plano 005, seção 6.11). */
enum ChargeType: string
{
    case Freight = 'freight';
    case OtherCosts = 'other_costs';
    case OtherExpenses = 'other_expenses';

    public function parameter(): FinancialParameterKey
    {
        return match ($this) {
            self::Freight => FinancialParameterKey::Freight,
            self::OtherCosts => FinancialParameterKey::OtherCosts,
            self::OtherExpenses => FinancialParameterKey::OtherExpenses,
        };
    }
}
