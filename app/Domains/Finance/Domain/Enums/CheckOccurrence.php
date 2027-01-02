<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

/** O que aconteceu com o cheque. Cada uma é gravada uma vez e nunca muda. */
enum CheckOccurrence: string
{
    case Registered = 'registered';
    case Received = 'received';
    case Issued = 'issued';
    case Endorsed = 'endorsed';
    case Deposited = 'deposited';
    case Cleared = 'cleared';
    case Transferred = 'transferred';
    case Returned = 'returned';
    case Lost = 'lost';
    case Reversed = 'reversed';

    public function label(): string
    {
        return match ($this) {
            self::Registered => 'Cadastro',
            self::Received => 'Recebimento',
            self::Issued => 'Emissão',
            self::Endorsed => 'Repasse a fornecedor',
            self::Deposited => 'Depósito',
            self::Cleared => 'Compensação',
            self::Transferred => 'Transferência',
            self::Returned => 'Devolução',
            self::Lost => 'Perda',
            self::Reversed => 'Estorno',
        };
    }
}
