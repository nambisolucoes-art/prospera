<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use App\Domains\Finance\Application\Data\ListCatalogData;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class ListCardTerminalsQuery
{
    /** @return LengthAwarePaginator<array-key,array<string,mixed>> */
    public function execute(FinanceContext $context, ListCatalogData $filters, bool $detailed): LengthAwarePaginator
    {
        $page = DB::table('card_terminals as terminal')
            ->join('financial_accounts as settlement', 'settlement.id', '=', 'terminal.settlement_account_id')
            ->join('financial_accounts as account', 'account.id', '=', 'terminal.financial_account_id')
            ->leftJoin('item_financial_references as plan', 'plan.id', '=', 'account.plan_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'terminal.supplier_id')
            ->leftJoin('people', 'people.id', '=', 'suppliers.person_id')
            ->leftJoin('items', 'items.id', '=', 'terminal.fee_item_id')
            ->leftJoin('payment_methods as method', 'method.id', '=', 'terminal.fee_method_id')
            ->where('terminal.company_id', $context->companyId)
            ->when($filters->search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->whereLike('terminal.name', $filters->needle())->orWhereLike('terminal.number', $filters->needle())
                ->orWhereLike('people.name', $filters->needle())))
            ->when($filters->status !== '', fn ($query) => $query->where('terminal.active', $filters->status === 'active'))
            ->orderBy('terminal.name')->orderBy('terminal.id')
            ->paginate($filters->perPage, [
                'terminal.*', 'settlement.name as settlement_account', 'account.plan_id', 'plan.code as plan_code',
                'plan.name as plan_name', 'people.name as supplier', 'items.description as fee_item', 'method.name as fee_method',
            ])->withQueryString();
        $rates = DB::table('card_terminal_rates')->whereIn('terminal_id', $page->pluck('id'))->orderBy('id')->get()
            ->groupBy('terminal_id');

        return $page->through(static fn (\stdClass $row): array => self::present($row, $rates->get($row->id, collect()), $detailed));
    }

    /**
     * @param  Collection<array-key,\stdClass>  $rates
     * @return array<string,mixed>
     */
    private static function present(\stdClass $row, Collection $rates, bool $detailed): array
    {
        $base = [
            'id' => $row->id, 'name' => $row->name, 'number' => $row->number, 'active' => (bool) $row->active,
            'settlement_account' => $row->settlement_account,
        ];
        if (! $detailed) {
            return $base;
        }
        $percent = static fn (\stdClass $rate): string => Money::cents((int) $rate->basis_points)->decimal();
        $single = static fn (string $modality): string => $percent(
            $rates->firstWhere('modality', $modality) ?? (object) ['basis_points' => 0],
        );

        return [...$base, 'revision' => CardTerminalRevision::of($row, $rates),
            'settlement_account_id' => $row->settlement_account_id, 'debit_days' => $row->debit_days,
            'first_unit' => $row->first_unit, 'first_count' => $row->first_count, 'next_unit' => $row->next_unit,
            'next_count' => $row->next_count, 'fees_enabled' => (bool) $row->fees_enabled, 'fixed_fee' => $row->fixed_fee,
            'plan_id' => $row->plan_id, 'plan' => $row->plan_id === null ? null : $row->plan_code.' '.$row->plan_name,
            'supplier' => $row->supplier_id === null ? null : ['value' => (string) $row->supplier_id, 'label' => $row->supplier],
            'fee_item' => $row->fee_item_id === null ? null : ['value' => (string) $row->fee_item_id, 'label' => $row->fee_item],
            'fee_method_id' => $row->fee_method_id, 'fee_method' => $row->fee_method,
            'debit_rate' => $single('debit'), 'credit_rate' => $single('credit'),
            'rates' => $rates->where('modality', 'installments')->map(static fn (\stdClass $rate): array => [
                'from' => $rate->installments_from, 'to' => $rate->installments_to, 'percent' => $percent($rate),
            ])->values()->all(),
        ];
    }

    /** @return array<string,mixed> Seletores da ficha */
    public function options(FinanceContext $context): array
    {
        $option = static fn (\stdClass $row): array => ['value' => (string) $row->id, 'label' => $row->label];

        return [
            'accounts' => DB::table('financial_accounts as account')
                ->join('financial_account_types as type', 'type.id', '=', 'account.type_id')
                ->where('account.company_id', $context->companyId)->where('account.active', true)
                ->where('type.nature', 'institution')->orderBy('account.name')->get(['account.id', 'account.name as label'])
                ->map($option)->all(),
            'plans' => DB::table('item_financial_references')->where('account_id', $context->accountId)->where('kind', 'plan')
                ->where('analytical', true)->where('active', true)->where('nature', 'asset')->orderBy('code')
                ->get(['id', DB::raw("code || ' ' || name as label")])->map($option)->all(),
            'methods' => DB::table('payment_methods')->where('account_id', $context->accountId)->where('active', true)
                ->where('payment_behavior', 'withheld')->orderBy('name')->get(['id', 'name as label'])->map($option)->all(),
        ];
    }
}
