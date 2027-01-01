<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

enum OperationKind: string
{
    case Settlement = 'settlement';
    case Transfer = 'transfer';
    case OpeningBalance = 'opening_balance';
    case Adjustment = 'adjustment';
    case Refund = 'refund';
    case CardClearing = 'card_clearing';
    case CardOpening = 'card_opening';
    case CardBillPayment = 'card_bill_payment';
    case CardCreditRefund = 'card_credit_refund';
    case Reversal = 'reversal';

    public function label(): string
    {
        return match ($this) {
            self::Settlement => 'Baixa',
            self::Transfer => 'Transferência',
            self::OpeningBalance => 'Saldo inicial',
            self::Adjustment => 'Ajuste de saldo',
            self::Refund => 'Devolução',
            self::CardClearing => 'Depósito de cartão',
            self::CardOpening => 'Carga inicial de cartão',
            self::CardBillPayment => 'Pagamento de fatura',
            self::CardCreditRefund => 'Reembolso do emissor',
            self::Reversal => 'Estorno',
        };
    }

    /** @return list<string> Operações da tela Movimentações entre contas. */
    public static function betweenAccounts(): array
    {
        return [self::Transfer->value, self::OpeningBalance->value, self::Adjustment->value];
    }
}
