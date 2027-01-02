<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

/** Contas do sistema que guardam o valor dos cheques, pela chave técnica (plano 008, seção 1.1). */
enum CheckAccount: string
{
    case Portfolio = 'check_portfolio';
    case Deposit = 'check_deposit';
    case Issued = 'check_issued';

    public function label(): string
    {
        return match ($this) {
            self::Portfolio => 'Cheques em carteira',
            self::Deposit => 'Cheques depositados',
            self::Issued => 'Cheques emitidos a compensar',
        };
    }

    public function nature(): FinancialAccountNature
    {
        return $this === self::Issued ? FinancialAccountNature::CheckPayable : FinancialAccountNature::CheckReceivable;
    }

    /** Situação dos cheques que somam o saldo da conta. */
    public function status(): CheckStatus
    {
        return match ($this) {
            self::Portfolio => CheckStatus::InHand,
            self::Deposit => CheckStatus::Deposited,
            self::Issued => CheckStatus::Issued,
        };
    }
}
