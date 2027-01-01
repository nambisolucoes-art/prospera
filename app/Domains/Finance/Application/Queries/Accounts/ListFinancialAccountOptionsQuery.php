<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Accounts;

use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Illuminate\Support\Facades\DB;

/** Seletores de conta: só o nome, para todos. Contas do sistema não aparecem. */
final readonly class ListFinancialAccountOptionsQuery
{
    /** @return list<array<string,mixed>> */
    public function execute(FinanceContext $context, bool $withInactive = false, bool $withSystem = false): array
    {
        return array_values(DB::table('financial_accounts as account')
            ->join('financial_account_types as type', 'type.id', '=', 'account.type_id')
            ->where('account.company_id', $context->companyId)
            ->when(! $withSystem, fn ($query) => $query->where('account.system_managed', false))
            ->when(! $withInactive, fn ($query) => $query->where('account.active', true))
            ->orderBy('account.system_managed')->orderBy('account.name')
            ->select(['account.id', 'account.name', 'account.active', 'account.allows_negative', 'type.nature'])
            ->get()
            ->map(fn ($row): array => [
                'value' => (string) $row->id, 'label' => $row->name.($row->active ? '' : ' (inativa)'),
                'nature' => $row->nature, 'allows_negative' => (bool) $row->allows_negative,
            ])->all());
    }
}
