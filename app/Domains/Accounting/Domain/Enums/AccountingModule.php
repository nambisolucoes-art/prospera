<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Domain\Enums;

enum AccountingModule: string
{
    case Items = 'items';
    case Receivables = 'receivables';
    case Payables = 'payables';

    public function label(): string
    {
        return match ($this) {
            self::Items => 'Itens',
            self::Receivables => 'Contas a receber',
            self::Payables => 'Contas a pagar',
        };
    }
}
