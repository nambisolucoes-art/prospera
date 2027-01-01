<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\Enums;

enum AccountNature: string
{
    case Asset = 'asset';
    case Liability = 'liability';
    case Equity = 'equity';
    case Result = 'result';

    public function label(): string
    {
        return match ($this) {
            self::Asset => 'Ativo',
            self::Liability => 'Passivo',
            self::Equity => 'Patrimônio Líquido',
            self::Result => 'Resultado',
        };
    }
}
