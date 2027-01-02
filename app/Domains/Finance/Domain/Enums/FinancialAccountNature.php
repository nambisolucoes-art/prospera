<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Enums;

/** Natureza técnica da conta financeira. Define em que total ela entra e o que a ficha exige. */
enum FinancialAccountNature: string
{
    case Cash = 'cash';
    case Institution = 'institution';
    case Investment = 'investment';
    case Transit = 'transit';
    case CardReceivable = 'card_receivable';
    case CardPayable = 'card_payable';
    case CheckReceivable = 'check_receivable';
    case CheckPayable = 'check_payable';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Caixa',
            self::Institution => 'Banco ou instituição',
            self::Investment => 'Investimento',
            self::Transit => 'Transitória',
            self::CardReceivable => 'Cartões a receber',
            self::CardPayable => 'Cartões a pagar',
            self::CheckReceivable => 'Cheques a receber',
            self::CheckPayable => 'Cheques a pagar',
        };
    }

    /** @return array{string,string,string} Rótulos do extrato: entradas, saídas e saldo */
    public function statementWords(): array
    {
        return match ($this) {
            self::CardReceivable => ['Vendido', 'Compensado', 'A receber'],
            self::CardPayable => ['Pagamentos e créditos', 'Compras e reembolsos', 'A pagar'],
            self::CheckReceivable => ['Entradas', 'Saídas', 'A compensar'],
            self::CheckPayable => ['Compensados', 'Emitidos', 'A compensar'],
            default => ['Créditos', 'Débitos', 'Saldo'],
        };
    }

    /** @return array{string,string} O que uma baixa representa na conta: entrada e saída. No cartão de crédito, a saída é a compra */
    public function settlementWords(): array
    {
        return match ($this) {
            self::CardReceivable => ['Vendas', 'Estornos'],
            self::CardPayable => ['Créditos', 'Compras'],
            default => ['Recebimentos', 'Pagamentos'],
        };
    }

    public function usesBank(): bool
    {
        return $this === self::Institution || $this === self::Investment;
    }

    /** Dinheiro que pode ser usado agora. */
    public function available(): bool
    {
        return $this === self::Cash || $this === self::Institution;
    }

    /** @return list<self> Naturezas que o usuário pode escolher. As de cartão e de cheque só o sistema cria. */
    public static function selectable(): array
    {
        return [self::Cash, self::Institution, self::Investment, self::Transit];
    }
}
