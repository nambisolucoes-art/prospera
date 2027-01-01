<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Contas de banco ativas em que uma maquineta pode depositar. */
final readonly class SettlementDestinationQuery
{
    public static function active(FinanceContext $context, int $id): Builder
    {
        return DB::table('financial_accounts as account')
            ->join('financial_account_types as type', 'type.id', '=', 'account.type_id')
            ->where('account.company_id', $context->companyId)->where('account.system_managed', false)->where('account.active', true)
            ->where('type.nature', FinancialAccountNature::Institution->value)->where('account.id', $id);
    }
}
