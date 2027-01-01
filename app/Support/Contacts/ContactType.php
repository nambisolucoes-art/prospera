<?php

declare(strict_types=1);

namespace App\Support\Contacts;

/** Tipos de contato aceitos nas listas de Pessoas, contas e estabelecimentos. */
enum ContactType: string
{
    case CellPhone = 'cell_phone';
    case Phone = 'phone';
    case BillingPhone = 'billing_phone';
    case Whatsapp = 'whatsapp';
    case BillingWhatsapp = 'billing_whatsapp';
    case Email = 'email';
    case BillingEmail = 'billing_email';

    public function label(): string
    {
        return match ($this) {
            self::CellPhone => 'Celular',
            self::Phone => 'Telefone',
            self::BillingPhone => 'Telefone de cobrança',
            self::Whatsapp => 'WhatsApp',
            self::BillingWhatsapp => 'WhatsApp de cobrança',
            self::Email => 'E-mail',
            self::BillingEmail => 'E-mail de cobrança',
        };
    }

    public function isEmail(): bool
    {
        return $this === self::Email || $this === self::BillingEmail;
    }
}
