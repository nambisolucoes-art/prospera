<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries;

use App\Domains\Finance\Domain\Contracts\CatalogUsage;
use Illuminate\Support\Facades\DB;

final readonly class FinanceCatalogUsage implements CatalogUsage
{
    public function usesPaymentMethod(int $accountId, int $methodId, string $side): bool
    {
        $direction = str_starts_with($side, 'receipt') ? 'receivable' : 'payable';

        return DB::table('financial_installments')->where('account_id', $accountId)->where('payment_method_id', $methodId)
            ->where('direction', $direction)->exists()
            || DB::table('financial_settlement_payments as payment')
                ->join('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
                ->where('payment.account_id', $accountId)->where('payment.payment_method_id', $methodId)
                ->where('settlement.direction', $direction)->exists()
            || ($direction === 'payable' && (DB::table('card_terminals')->where('account_id', $accountId)->where('fee_method_id', $methodId)->exists()
                || DB::table('card_transactions')->where('account_id', $accountId)->where('fee_method_id', $methodId)->exists()));
    }

    public function usesBank(int $accountId, int $bankId): bool
    {
        return DB::table('financial_accounts')->where('account_id', $accountId)->where('bank_id', $bankId)->exists()
            || DB::table('financial_checks')->where('account_id', $accountId)->where('bank_id', $bankId)->exists();
    }

    public function usesAccountType(int $accountId, int $typeId): bool
    {
        return DB::table('financial_accounts')->where('account_id', $accountId)->where('type_id', $typeId)->exists();
    }
}
