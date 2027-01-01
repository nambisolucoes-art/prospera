<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

/** Desenhos do relatório de parcelas. O endereço usa o próprio valor. */
enum EntryReportLayout: string
{
    case Portrait = 'retrato';
    case Landscape = 'paisagem';
    case Summary = 'sintetico';
    case Csv = 'csv';

    /** Acima disso a exportação é recusada, sem cortar linhas. */
    public function limit(): int
    {
        return $this === self::Csv ? 100_000 : 20_000;
    }
}
