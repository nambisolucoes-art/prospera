<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

use App\Domains\Accounting\Domain\Enums\AccountingModule;

/** Lado do lançamento. Receita e despesa usam o mesmo motor; só textos, contraparte, parâmetros e sinal mudam. */
enum EntryDirection: string
{
    case Receivable = 'receivable';
    case Payable = 'payable';

    public function label(): string
    {
        return $this === self::Receivable ? 'Conta a receber' : 'Conta a pagar';
    }

    public function opposite(): self
    {
        return $this === self::Receivable ? self::Payable : self::Receivable;
    }

    public function sign(): int
    {
        return $this === self::Receivable ? 1 : -1;
    }

    /** @return 'revenue'|'expense' */
    public function itemSide(): string
    {
        return $this === self::Receivable ? 'revenue' : 'expense';
    }

    /** @return 'customer_id'|'supplier_id' */
    public function counterpartyColumn(): string
    {
        return $this === self::Receivable ? 'customer_id' : 'supplier_id';
    }

    /** @return 'customers'|'suppliers' */
    public function counterpartyTable(): string
    {
        return $this === self::Receivable ? 'customers' : 'suppliers';
    }

    /** @return 'receipt_behavior'|'payment_behavior' */
    public function behaviorColumn(): string
    {
        return $this === self::Receivable ? 'receipt_behavior' : 'payment_behavior';
    }

    public function module(): AccountingModule
    {
        return $this === self::Receivable ? AccountingModule::Receivables : AccountingModule::Payables;
    }

    public function commercialDiscount(): FinancialParameterKey
    {
        return $this === self::Receivable ? FinancialParameterKey::CommercialDiscountGranted
            : FinancialParameterKey::CommercialDiscountObtained;
    }

    public function financialDiscount(): FinancialParameterKey
    {
        return $this === self::Receivable ? FinancialParameterKey::FinancialDiscountGranted
            : FinancialParameterKey::FinancialDiscountObtained;
    }

    public function interest(): FinancialParameterKey
    {
        return $this === self::Receivable ? FinancialParameterKey::InterestReceived : FinancialParameterKey::InterestPaid;
    }

    public function fine(): FinancialParameterKey
    {
        return $this === self::Receivable ? FinancialParameterKey::FineReceived : FinancialParameterKey::FinePaid;
    }

    /** Escolha do operador na devolução, como aparece no histórico. */
    public function refundOutcome(string $outcome): string
    {
        $sale = $this === self::Receivable ? 'Venda' : 'Compra';

        return match ($outcome) {
            'full' => $sale.' cancelada por inteiro',
            'partial' => $sale.' reduzida em parte',
            default => $this === self::Receivable ? 'O cliente continua devendo' : 'Continuamos devendo',
        };
    }

    public function refund(): FinancialParameterKey
    {
        return $this === self::Receivable ? FinancialParameterKey::CustomerRefund : FinancialParameterKey::SupplierRefund;
    }
}
