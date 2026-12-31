<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Domain\Enums;

enum AccountingModule: string
{
    case Items = 'items';

    public function label(): string
    {
        return match ($this) {
            self::Items => 'Itens',
        };
    }
}
