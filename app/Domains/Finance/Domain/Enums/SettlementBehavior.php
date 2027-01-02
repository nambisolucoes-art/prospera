<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

/** O que acontece ao quitar. O nome da forma é livre; só o comportamento decide o efeito (plano 005, seção 5). */
enum SettlementBehavior: string
{
    case Direct = 'direct';
    case Acquirer = 'acquirer';
    case Withheld = 'withheld';
    case CorporateCard = 'corporate_card';
    case Offset = 'offset';
    case Credit = 'credit';
    case Instrument = 'instrument';

    public function label(): string
    {
        return match ($this) {
            self::Direct => 'Entra ou sai direto de caixa ou banco',
            self::Acquirer => 'Passa pela maquineta',
            self::Withheld => 'Retida no repasse do cartão',
            self::CorporateCard => 'Entra na fatura do cartão de crédito',
            self::Offset => 'Encontro de contas',
            self::Credit => 'Usa crédito ou adiantamento',
            self::Instrument => 'Cheque',
        };
    }

    /** Há código que execute a baixa nesta versão. */
    public function settles(): bool
    {
        return in_array($this, [self::Direct, self::Acquirer, self::Withheld, self::CorporateCard, self::Instrument], true);
    }

    /** @return list<self> */
    public static function forReceipt(): array
    {
        return [self::Direct, self::Acquirer, self::Offset, self::Credit, self::Instrument];
    }

    /** @return list<self> */
    public static function forPayment(): array
    {
        return [self::Direct, self::CorporateCard, self::Withheld, self::Offset, self::Credit, self::Instrument];
    }
}
