<?php

declare(strict_types=1);

namespace App\Domains\Finance\Domain\Contracts;

use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Executa um comportamento de forma na baixa. Registre com a tag `finance.payment-handler`.
 * O movimento na conta devolvida por `account` é sempre feito pelo motor.
 */
interface SettlementPaymentHandler
{
    public function supports(EntryDirection $direction, SettlementBehavior $behavior): bool;

    /**
     * Valida a linha e devolve a conta financeira que recebe o movimento. Recusa com o campo de erro informado.
     *
     * @param  array<string,mixed>  $line
     */
    public function account(FinanceContext $context, array $line, Money $amount, CarbonImmutable $on, string $field): int;

    /**
     * Cria o que nasce da baixa, como recebíveis ou parcelas de cartão.
     *
     * @param  array<string,mixed>  $line
     */
    public function registered(FinanceContext $context, int $paymentId, array $line, Money $amount, CarbonImmutable $on): void;

    /** Recusa a correção dos dados quando algo que nasceu da baixa já seguiu adiante. O estorno nunca é recusado por isso. */
    public function ensureCorrectable(int $paymentId): void;

    /** Desfaz o que nasceu da baixa. O que já seguiu adiante vira ajuste com a operadora ou crédito do emissor. */
    public function reversed(FinanceContext $context, int $paymentId, int $operationId): void;
}
