<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

/** Cartão aceito por uma forma que passa pela maquineta. */
enum CardKind: string
{
    case Debit = 'debit';
    case Credit = 'credit';

    public function label(): string
    {
        return $this === self::Debit ? 'Só débito' : 'Só crédito';
    }

    public function accepts(CardModality $modality): bool
    {
        return ($modality === CardModality::Debit) === ($this === self::Debit);
    }
}
