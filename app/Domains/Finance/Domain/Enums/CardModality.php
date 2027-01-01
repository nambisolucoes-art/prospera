<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

/** Como a venda passou na maquineta. Define a taxa e o prazo. */
enum CardModality: string
{
    /** Parcelas aceitas na venda parcelada. */
    public const MAX_INSTALLMENTS = 24;

    case Debit = 'debit';
    case Credit = 'credit';
    case Installments = 'installments';

    public function label(): string
    {
        return match ($this) {
            self::Debit => 'Débito',
            self::Credit => 'Crédito à vista',
            self::Installments => 'Crédito parcelado',
        };
    }
}
