<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Checks;

use App\Domains\Finance\Domain\Enums\CheckAccount;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Illuminate\Support\Facades\DB;

/** Contas do sistema dos cheques que já existem na empresa. */
final readonly class CheckAccountsQuery
{
    /** @return array<string,int> Chave técnica => conta financeira */
    public function execute(FinanceContext $context): array
    {
        return DB::table('financial_accounts')->where('company_id', $context->companyId)
            ->whereIn('technical_key', array_column(CheckAccount::cases(), 'value'))
            ->pluck('id', 'technical_key')->map(static fn (mixed $id): int => (int) $id)->all();
    }
}
