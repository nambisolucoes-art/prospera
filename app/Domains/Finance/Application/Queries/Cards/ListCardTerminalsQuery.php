<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use App\Domains\Finance\Application\Data\ListCatalogData;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final readonly class ListCardTerminalsQuery
{
    public function __construct(private CardTerminalRequirementsQuery $requirements) {}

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
            // Maquineta anterior classifica a taxa pelo item: o plano de contas dele aparece até a próxima gravação.
            ->leftJoin('item_financial_references as fee_plan', 'fee_plan.id', '=', DB::raw('COALESCE(terminal.fee_plan_id, items.expense_plan_id)'))
            ->leftJoin('item_financial_references as fee_center', 'fee_center.id', '=', 'terminal.fee_center_id')
            ->where('terminal.company_id', $context->companyId)
            ->when($filters->search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->whereLike('terminal.name', $filters->needle())->orWhereLike('terminal.number', $filters->needle())
                ->orWhereLike('people.name', $filters->needle())))
            ->when($filters->status !== '', fn ($query) => $query->where('terminal.active', $filters->status === 'active'))
            ->orderBy('terminal.name')->orderBy('terminal.id')
            ->paginate($filters->perPage, [
                'terminal.*', 'settlement.name as settlement_account', 'account.plan_id', 'plan.code as plan_code',
                'plan.name as plan_name', 'people.name as supplier', 'fee_plan.id as charge_plan_id',
                'fee_plan.code as charge_plan_code', 'fee_plan.name as charge_plan_name', 'fee_plan.result_classification as charge_plan_class', 'fee_center.code as center_code',
                'fee_center.name as center_name',
            ])->withQueryString();
        $pending = $detailed ? self::pending(array_values($page->pluck('id')->all()))->pluck('pending', 'terminal_id') : collect();
        $required = $this->requirements->execute($context->accountId);
        $rates = DB::table('card_terminal_rates')->whereIn('terminal_id', $page->pluck('id'))->orderBy('id')->get()
            ->groupBy('terminal_id');

        return $page->through(static fn (\stdClass $row): array => self::present(
            $row,
            $rates->get($row->id, collect()),
            $detailed,
            (int) $pending->get($row->id),
            $detailed ? self::missing($row, $required['plan'], $required['center']) : [],
        ));
    }

    /**
     * @param  Collection<array-key,\stdClass>  $rates
     * @param  list<string>  $missing
     * @return array<string,mixed>
     */
    private static function present(\stdClass $row, Collection $rates, bool $detailed, int $pending, array $missing): array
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
            'fee_plan_id' => $row->charge_plan_class === 'expense' ? $row->charge_plan_id : null,
            'fee_plan' => $row->charge_plan_id === null ? null : $row->charge_plan_code.' '.$row->charge_plan_name,
            'fee_center_id' => $row->fee_center_id,
            'fee_center' => $row->fee_center_id === null ? null : $row->center_code.' '.$row->center_name,
            'pending' => $pending, 'missing' => $missing,
            'debit_rate' => $single('debit'), 'credit_rate' => $single('credit'),
            'rates' => $rates->where('modality', 'installments')->map(static fn (\stdClass $rate): array => [
                'from' => $rate->installments_from, 'to' => $rate->installments_to, 'percent' => $percent($rate),
            ])->values()->all(),
        ];
    }

    /**
     * O que falta nas maquinetas de antes das exigências. Elas continuam funcionando, e a próxima gravação pede.
     *
     * @return list<string>
     */
    private static function missing(\stdClass $row, bool $planRequired, bool $centerRequired): array
    {
        $charging = (bool) $row->fees_enabled;

        return array_keys(array_filter([
            'código de identificação' => $row->number === null,
            'plano de contas dos recebíveis' => $planRequired && $row->plan_id === null,
            'operadora' => $charging && $row->supplier_id === null,
            // O plano herdado do item pode não ser de despesa, e a gravação o recusaria.
            'plano de contas das taxas' => $charging && $row->charge_plan_class !== 'expense',
            'centro de custos das taxas' => $charging && $centerRequired && $row->fee_center_id === null && $row->fee_item_id === null,
        ]));
    }

    /** @param list<int> $terminals */
    public static function pending(array $terminals): Builder
    {
        return DB::table('card_receivables as receivable')->join('card_transactions as sale', 'sale.id', '=', 'receivable.transaction_id')
            ->whereIn('sale.terminal_id', $terminals)->whereNull('sale.reversal_operation_id')
            ->whereRaw('receivable.gross - receivable.cleared_amount > 0')
            ->groupBy('sale.terminal_id')->select('sale.terminal_id')->selectRaw('COUNT(*) as pending');
    }

    /** @return array<string,mixed> Seletores da ficha */
    public function options(FinanceContext $context): array
    {
        $required = $this->requirements->execute($context->accountId);
        $reference = static fn (string $kind): Builder => DB::table('item_financial_references')->where('account_id', $context->accountId)
            ->where('kind', $kind)->where('analytical', true)->where('active', true)->orderBy('code')
            ->select(['id', DB::raw("code || ' ' || name as label")]);
        $option = static fn (\stdClass $row): array => ['value' => (string) $row->id, 'label' => $row->label];

        return [
            'accounts' => DB::table('financial_accounts as account')
                ->join('financial_account_types as type', 'type.id', '=', 'account.type_id')
                ->where('account.company_id', $context->companyId)->where('account.active', true)
                ->where('type.nature', 'institution')->orderBy('account.name')->get(['account.id', 'account.name as label'])
                ->map($option)->all(),
            'plans' => $reference('plan')->where('nature', 'asset')->get()->map($option)->all(),
            'fee_plans' => $reference('plan')->where('result_classification', 'expense')->get()->map($option)->all(),
            'centers' => $reference('center')->get()->map($option)->all(),
            'plan_required' => $required['plan'],
            'center_required' => $required['center'],
        ];
    }
}
