<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

/** Por que parte de um repasse não entrou no depósito. Só descreve: nenhuma despesa nasce daqui. */
enum CardPendingNature: string
{
    case Partial = 'partial';
    case Retention = 'retention';
    case Advance = 'advance';
    case Dispute = 'dispute';
    case Cancellation = 'cancellation';
    case Unidentified = 'unidentified';

    public function label(): string
    {
        return match ($this) {
            self::Partial => 'Depósito parcial',
            self::Retention => 'Retenção temporária',
            self::Advance => 'Antecipação',
            self::Dispute => 'Contestação',
            self::Cancellation => 'Cancelamento',
            self::Unidentified => 'Não identificada',
        };
    }

    /** @return list<array{value:string,label:string}> */
    public static function options(): array
    {
        return array_map(static fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases());
    }
}
