<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\ValueObjects;

use App\Domains\Finance\Domain\DTOs\FinancialAccountTypeDTO;
use App\Domains\Finance\Domain\DTOs\PaymentMethodDTO;
use App\Domains\Finance\Domain\Enums\CardKind;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;

/** Sugestões de cadastro. Viram registros comuns, editáveis e excluíveis. */
final class CatalogSuggestions
{
    /** @return list<PaymentMethodDTO> */
    public static function paymentMethods(): array
    {
        $direct = SettlementBehavior::Direct;

        return [
            new PaymentMethodDTO('Dinheiro', $direct, $direct),
            new PaymentMethodDTO('Pix', $direct, $direct),
            new PaymentMethodDTO('Transferência bancária', $direct, $direct),
            new PaymentMethodDTO('Boleto', $direct, $direct),
            new PaymentMethodDTO('Débito automático', null, $direct),
            new PaymentMethodDTO('Cartão de débito', SettlementBehavior::Acquirer, $direct, CardKind::Debit),
            new PaymentMethodDTO('Cartão de crédito', SettlementBehavior::Acquirer, SettlementBehavior::CorporateCard, CardKind::Credit),
            new PaymentMethodDTO('Cheque', SettlementBehavior::Instrument, SettlementBehavior::Instrument),
            new PaymentMethodDTO('Retido pela operadora', null, SettlementBehavior::Withheld),
        ];
    }

    /** @return list<FinancialAccountTypeDTO> */
    public static function accountTypes(): array
    {
        return [
            new FinancialAccountTypeDTO('Conta corrente', FinancialAccountNature::Institution, true, true),
            new FinancialAccountTypeDTO('Conta poupança', FinancialAccountNature::Institution, true, true),
            new FinancialAccountTypeDTO('Carteira digital', FinancialAccountNature::Institution, false, false),
            new FinancialAccountTypeDTO('Aplicação', FinancialAccountNature::Investment, false, false),
            new FinancialAccountTypeDTO('Valores a identificar', FinancialAccountNature::Transit, false, false),
        ];
    }

    /** @return list<string> */
    public static function cardBrands(): array
    {
        return ['Visa', 'Mastercard', 'Elo', 'American Express', 'Hipercard', 'Cabal'];
    }
}
