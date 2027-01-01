<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

/** Formatos do extrato. O endereço usa o próprio valor. */
enum FinancialStatementLayout: string
{
    case Portrait = 'retrato';
    case Landscape = 'paisagem';
    case Csv = 'csv';
}
