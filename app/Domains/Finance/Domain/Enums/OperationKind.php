<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

enum OperationKind: string
{
    case Settlement = 'settlement';
    case Transfer = 'transfer';
    case BalanceEntry = 'balance_entry';
    // Registros antigos, de quando saldo inicial e ajuste por contagem eram operações próprias. Só histórico e estorno.
    case OpeningBalance = 'opening_balance';
    case Adjustment = 'adjustment';
    case CardClearing = 'card_clearing';
    case CardOpening = 'card_opening';
    case CardBillPayment = 'card_bill_payment';
    case CardCreditRefund = 'card_credit_refund';
    case CheckDeposit = 'check_deposit';
    case CheckClearing = 'check_clearing';
    case Reversal = 'reversal';

    public function label(): string
    {
        return match ($this) {
            self::Settlement => 'Baixa',
            self::Transfer => 'Transferência',
            self::BalanceEntry, self::OpeningBalance, self::Adjustment => 'Lançamento para saldo',
            self::CardClearing => 'Depósito de cartão',
            self::CardOpening => 'Carga inicial de cartão',
            self::CardBillPayment => 'Pagamento de fatura',
            self::CardCreditRefund => 'Reembolso do emissor',
            self::CheckDeposit => 'Depósito de cheque',
            self::CheckClearing => 'Compensação de cheque',
            self::Reversal => 'Estorno',
        };
    }

    /** @return list<string> Operações da tela Movimentações entre contas. */
    public static function betweenAccounts(): array
    {
        return [self::Transfer->value, ...self::balanceEntries()];
    }

    /** @return list<string> Lançamentos para saldo, com os antigos. */
    public static function balanceEntries(): array
    {
        return [self::BalanceEntry->value, self::OpeningBalance->value, self::Adjustment->value];
    }
}
