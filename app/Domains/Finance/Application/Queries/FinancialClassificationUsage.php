<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries;

use App\Domains\Finance\Domain\Enums\FinancialParameterKey;
use App\Domains\Items\Domain\Contracts\ClassificationUsage;
use Illuminate\Support\Facades\DB;

/** O financeiro como consumidor de plano de contas, centros de custos e unidades. */
final readonly class FinancialClassificationUsage implements ClassificationUsage
{
    public function usesReference(int $accountId, int $referenceId): bool
    {
        return DB::table('financial_parameters')->where('account_id', $accountId)
            ->where('plan_id', $referenceId)->exists()
            || DB::table('financial_parameter_allocations')->where('account_id', $accountId)
                ->where('center_id', $referenceId)->exists()
            || DB::table('financial_accounts')->where('account_id', $accountId)->where('plan_id', $referenceId)->exists()
            || DB::table('financial_movements')->where('account_id', $accountId)->where('plan_id', $referenceId)->exists()
            || DB::table('financial_entry_items')->where('account_id', $accountId)->where(fn ($query) => $query
                ->where('plan_id', $referenceId)->orWhere('discount_plan_id', $referenceId))->exists()
            || DB::table('financial_entry_lines')->where('account_id', $accountId)->where(fn ($query) => $query
                ->where('plan_id', $referenceId)->orWhere('center_id', $referenceId))->exists()
            || DB::table('financial_settlement_apportionments')->where('account_id', $accountId)->where(fn ($query) => $query
                ->where('plan_id', $referenceId)->orWhere('center_id', $referenceId))->exists();
    }

    public function usesUnit(int $accountId, string $unitCode): bool
    {
        return DB::table('financial_entry_items')->where('account_id', $accountId)->where('unit', $unitCode)->exists();
    }

    public function deactivationBlock(int $accountId, int $referenceId): ?string
    {
        $parameter = DB::table('financial_parameters')->where('account_id', $accountId)
            ->where(fn ($query) => $query->where('plan_id', $referenceId)->orWhereIn(
                'id',
                DB::table('financial_parameter_allocations')->where('account_id', $accountId)
                    ->where('center_id', $referenceId)->select('financial_parameter_id'),
            ))->value('parameter');

        if ($parameter !== null) {
            return 'Em uso em Configurações > Financeiro, no parâmetro '
                .FinancialParameterKey::from($parameter)->label().'. Troque lá antes de inativar.';
        }
        $account = DB::table('financial_accounts')->where('account_id', $accountId)->where('plan_id', $referenceId)
            ->where('active', true)->orderBy('name')->value('name');

        return $account === null ? null
            : 'Em uso na conta financeira '.$account.'. Troque a classificação dela antes de inativar.';
    }
}
