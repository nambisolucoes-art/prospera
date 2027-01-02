<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

/** Onde o cheque está agora. O que aconteceu com ele fica nas ocorrências (plano 008, seção 1.2). */
enum CheckStatus: string
{
    case Registered = 'registered';
    case InHand = 'in_hand';
    case Deposited = 'deposited';
    case Endorsed = 'endorsed';
    case Issued = 'issued';
    case Cleared = 'cleared';
    case Returned = 'returned';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::Registered => 'Cadastrado',
            self::InHand => 'Em carteira',
            self::Deposited => 'Depositado',
            self::Endorsed => 'Repassado a fornecedor',
            self::Issued => 'Emitido',
            self::Cleared => 'Compensado',
            self::Returned => 'Devolvido',
            self::Lost => 'Perdido',
        };
    }

    /** Sem baixa vigente: nada no financeiro depende dele. */
    public function isLoose(): bool
    {
        return in_array($this, [self::Registered, self::Returned, self::Lost], true);
    }

    /** @return list<array{value:string,label:string}> */
    public static function options(): array
    {
        return array_map(static fn (self $status): array => ['value' => $status->value, 'label' => $status->label()], self::cases());
    }
}
