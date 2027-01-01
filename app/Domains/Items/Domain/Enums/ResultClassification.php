<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\Enums;

enum ResultClassification: string
{
    case Revenue = 'revenue';
    case Expense = 'expense';
    case Cost = 'cost';

    public function label(): string
    {
        return match ($this) {
            self::Revenue => 'Receita',
            self::Expense => 'Despesa',
            self::Cost => 'Custo',
        };
    }
}
