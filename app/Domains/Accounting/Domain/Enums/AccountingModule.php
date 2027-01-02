<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Domain\Enums;

enum AccountingModule: string
{
    case Items = 'items';
    case Receivables = 'receivables';
    case Payables = 'payables';
    case FinancialAccounts = 'financial-accounts';
    case CardTerminals = 'card-terminals';
    case CorporateCards = 'corporate-cards';

    public function label(): string
    {
        return match ($this) {
            self::Items => 'Itens',
            self::Receivables => 'Contas a receber',
            self::Payables => 'Contas a pagar',
            self::FinancialAccounts => 'Contas financeiras',
            self::CardTerminals => 'Maquinetas',
            self::CorporateCards => 'Cartões da empresa',
        };
    }

    /**
     * Conta financeira, maquineta e cartão da empresa classificam um saldo patrimonial, que não tem centro de custos. A taxa da
     * maquineta é uma conta a pagar e segue a exigência de lá.
     */
    public function hasCostCenter(): bool
    {
        return ! in_array($this, [self::FinancialAccounts, self::CardTerminals, self::CorporateCards], true);
    }

    /** Vale enquanto a conta não escolhe. */
    public function planRequiredByDefault(): bool
    {
        return in_array($this, [self::FinancialAccounts, self::CardTerminals], true);
    }
}
