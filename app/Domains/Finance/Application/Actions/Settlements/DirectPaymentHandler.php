<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Settlements;

use App\Domains\Finance\Domain\Contracts\SettlementPaymentHandler;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Dinheiro, Pix, transferência e boleto: entra ou sai direto de uma conta disponível. */
final readonly class DirectPaymentHandler implements SettlementPaymentHandler
{
    public function supports(EntryDirection $direction, SettlementBehavior $behavior): bool
    {
        return $behavior === SettlementBehavior::Direct;
    }

    public function account(
        FinanceContext $context,
        array $line,
        Money $amount,
        CarbonImmutable $on,
        string $field,
        EntryDirection $flow,
    ): int {
        $id = (int) ($line['financial_account_id'] ?? 0);
        $account = DB::table('financial_accounts')
            ->join('financial_account_types', 'financial_account_types.id', '=', 'financial_accounts.type_id')
            ->where('financial_accounts.company_id', $context->companyId)->where('financial_accounts.id', $id)
            ->where('financial_accounts.active', true)->where('financial_accounts.system_managed', false)
            ->first(['financial_accounts.id', 'financial_account_types.nature']);
        if ($account === null || ! FinancialAccountNature::from($account->nature)->available()) {
            throw ValidationException::withMessages([$field.'.financial_account_id' => 'Selecione um caixa ou banco ativo.']);
        }

        return $id;
    }

    public function registered(FinanceContext $context, int $paymentId, array $line, Money $amount, CarbonImmutable $on): void {}

    public function ensureReversible(int $paymentId): void {}

    public function ensureCorrectable(int $paymentId): void {}

    public function reversed(FinanceContext $context, int $paymentId, int $operationId): void {}
}
