<?php

declare(strict_types=1);

namespace App\Domains\Items\Domain\ValueObjects;

/** Unidades de medida com que toda conta nasce. São registros comuns: podem ser renomeados e excluídos. */
final class DefaultItemUnits
{
    public const UNITS = [
        'UN' => 'Unidade', 'KG' => 'Quilograma', 'G' => 'Grama', 'L' => 'Litro',
        'M' => 'Metro', 'H' => 'Hora', 'MES' => 'Mês', 'SERV' => 'Serviço',
    ];
}
