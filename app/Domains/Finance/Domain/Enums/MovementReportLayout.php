<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

/** Desenhos do relatório de movimentações. O endereço usa o próprio valor. */
enum MovementReportLayout: string
{
    case Standard = 'padrao';
    case Detailed = 'analitico';
    case Summary = 'sintetico';
    case Csv = 'csv';

    public function title(): string
    {
        return 'Movimentação de Conta'.match ($this) {
            self::Detailed => ' Analítico',
            self::Summary => ' Sintético',
            default => '',
        };
    }
}
