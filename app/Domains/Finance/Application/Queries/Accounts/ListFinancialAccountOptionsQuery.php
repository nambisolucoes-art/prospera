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
            ->select(['account.id', 'account.name', 'account.active', 'account.allows_negative', 'account.opening_on', 'type.nature'])
            // Percorre o índice por data e para no primeiro movimento que continua valendo.
            ->selectSub(DB::table('financial_movements as movement')->select('movement.effective_on')
                ->whereColumn('movement.financial_account_id', 'account.id')->whereNull('movement.reverses_movement_id')
                ->whereNotExists(fn ($query) => $query->from('financial_movements as reversal')
                    ->whereColumn('reversal.reverses_movement_id', 'movement.id'))
                ->orderBy('movement.effective_on')->orderBy('movement.id')->limit(1), 'first_on')
            ->get()
            ->map(fn ($row): array => [
                'value' => (string) $row->id, 'label' => $row->name.($row->active ? '' : ' (inativa)'),
                'nature' => $row->nature, 'allows_negative' => (bool) $row->allows_negative,
                'opened' => $row->opening_on !== null,
                'first_on' => $row->first_on === null ? null : substr((string) $row->first_on, 0, 10),
            ])->all());
    }
}
