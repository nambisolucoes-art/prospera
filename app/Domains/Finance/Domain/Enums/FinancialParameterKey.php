<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

/** Onde classificar valores que nascem fora dos itens do lançamento (plano 005, seção 6.5). */
enum FinancialParameterKey: string
{
    case CommercialDiscountGranted = 'commercial-discount-granted';
    case FinancialDiscountGranted = 'financial-discount-granted';
    case InterestReceived = 'interest-received';
    case FineReceived = 'fine-received';
    case CustomerRefund = 'customer-refund';
    case CommercialDiscountObtained = 'commercial-discount-obtained';
    case FinancialDiscountObtained = 'financial-discount-obtained';
    case InterestPaid = 'interest-paid';
    case FinePaid = 'fine-paid';
    case SupplierRefund = 'supplier-refund';
    case Freight = 'freight';
    case OtherCosts = 'other-costs';
    case OtherExpenses = 'other-expenses';

    public function label(): string
    {
        return match ($this) {
            self::CommercialDiscountGranted => 'Desconto comercial concedido',
            self::FinancialDiscountGranted => 'Desconto financeiro concedido',
            self::InterestReceived => 'Juros recebidos',
            self::FineReceived => 'Multas recebidas',
            self::CustomerRefund => 'Devoluções a clientes',
            self::CommercialDiscountObtained => 'Desconto comercial obtido',
            self::FinancialDiscountObtained => 'Desconto financeiro obtido',
            self::InterestPaid => 'Juros pagos',
            self::FinePaid => 'Multas pagas',
            self::SupplierRefund => 'Devoluções de fornecedores',
            self::Freight => 'Frete',
            self::OtherCosts => 'Outros custos',
            self::OtherExpenses => 'Outras despesas',
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::CommercialDiscountGranted, self::FinancialDiscountGranted, self::InterestReceived,
            self::FineReceived, self::CustomerRefund => 'receivable',
            self::Freight, self::OtherCosts, self::OtherExpenses => 'charges',
            default => 'payable',
        };
    }

    /** @return list<string> Classificações de resultado aceitas. */
    public function classifications(): array
    {
        return match ($this) {
            self::CommercialDiscountGranted, self::FinancialDiscountGranted => ['revenue', 'expense'],
            self::InterestReceived, self::FineReceived => ['revenue'],
            self::CommercialDiscountObtained, self::FinancialDiscountObtained,
            self::CustomerRefund, self::SupplierRefund => ['revenue', 'expense', 'cost'],
            default => ['expense', 'cost'],
        };
    }

    /** O desconto comercial segue sempre o rateio do próprio item. */
    public function acceptsOwnAllocation(): bool
    {
        return $this !== self::CommercialDiscountGranted && $this !== self::CommercialDiscountObtained;
    }
}
