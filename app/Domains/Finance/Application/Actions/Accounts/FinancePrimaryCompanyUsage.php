<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Accounts;

use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Organization\Domain\Contracts\PrimaryCompanyUsage;
use App\Domains\Organization\Domain\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** O financeiro acompanha a empresa principal enquanto não houver nada registrado além do Fundo Fixo. */
final readonly class FinancePrimaryCompanyUsage implements PrimaryCompanyUsage
{
    public function __construct(private EnsureDefaultCashAccountAction $ensureDefaultCash) {}

    public function ensureReplaceable(Company $current): void
    {
        $used = DB::table('financial_operations')->where('company_id', $current->id)->exists()
            || DB::table('financial_entries')->where('company_id', $current->id)->exists()
            || DB::table('financial_period_locks')->where('company_id', $current->id)->exists()
            || DB::table('financial_accounts')->where('company_id', $current->id)->whereNull('technical_key')->exists();

        if ($used) {
            throw ValidationException::withMessages([
                'company' => 'O financeiro já tem registros em '.$current->name.'. A empresa principal não pode mudar.',
            ]);
        }
    }

    public function primaryChanged(?Company $previous, Company $current): void
    {
        if ($previous !== null) {
            $cash = FinancialAccount::query()->where('company_id', $previous->id)
                ->where('technical_key', FinancialAccount::DEFAULT_CASH)->lockForUpdate()->first();
            if ($cash !== null) {
                $cash->company_id = $current->id;
                $cash->saveOrFail();
            }
        }
        $this->ensureDefaultCash->execute($current->account_id, $current->id);
    }
}
