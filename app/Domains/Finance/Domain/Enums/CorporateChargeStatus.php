<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

/** Situação da parcela do cartão de crédito. Sempre calculada, nunca gravada. */
enum CorporateChargeStatus: string
{
    case Planned = 'planned';
    case Unbilled = 'unbilled';
    case Billed = 'billed';
    case Paid = 'paid';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Em aberto',
            self::Unbilled => 'Em aberto',
            self::Billed => 'Faturado',
            self::Paid => 'Faturado',
            self::Cancelled => 'Estornado',
            self::Refunded => 'Reembolsado',
        };
    }

    /** @return list<array{value:string,label:string}> */
    public static function options(): array
    {
        return array_map(static fn (self $status): array => ['value' => $status->value, 'label' => $status->label()], self::cases());
    }
}
