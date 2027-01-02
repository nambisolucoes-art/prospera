<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Checks;

use App\Domains\Finance\Domain\Contracts\FinancialAccountDependency;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use Illuminate\Support\Facades\DB;

/** Caixa que guarda cheque, banco de cheque emitido e banco que espera uma compensação não são inativados nem excluídos. */
final readonly class CheckUsage implements FinancialAccountDependency
{
    public function deactivationBlock(int $financialAccountId): ?string
    {
        $number = DB::table('financial_checks')->where(fn ($query) => $query
            ->where(fn ($own) => $own->where('financial_account_id', $financialAccountId)->whereIn('status', [
                CheckStatus::Registered->value, CheckStatus::InHand->value, CheckStatus::Issued->value,
                CheckStatus::Deposited->value, CheckStatus::Endorsed->value,
            ]))
            ->orWhere(fn ($deposit) => $deposit->where('deposit_account_id', $financialAccountId)
                ->where('status', CheckStatus::Deposited->value)))
            ->orderBy('id')->value('number');

        return $number === null ? null : 'o cheque '.$number.' ainda depende dela, em Controle de cheques';
    }

    public function deletionBlock(int $financialAccountId): ?string
    {
        $used = DB::table('financial_checks')->where('financial_account_id', $financialAccountId)
            ->orWhere('deposit_account_id', $financialAccountId)->exists()
            || DB::table('financial_check_occurrences')->where('from_account_id', $financialAccountId)
                ->orWhere('to_account_id', $financialAccountId)->exists();

        return $used ? 'há cheques no histórico dela. Inative em vez de excluir' : null;
    }
}
