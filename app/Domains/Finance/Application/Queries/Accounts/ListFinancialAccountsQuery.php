<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Accounts;

use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Contas financeiras com saldo e movimento no período. Sem a permissão de saldo, nenhum valor sai do servidor. */
final readonly class ListFinancialAccountsQuery
{
    /** O estorno abate o lado que ele desfaz: entrada estornada não vira saída. */
    private const CREDIT = 'inflow - reversal_inflow + reversal_outflow';

    private const DEBIT = 'outflow - reversal_outflow + reversal_inflow';

    /** @return array{accounts:list<array<string,mixed>>,totals:?array<string,string>} */
    public function execute(
        FinanceContext $context,
        CarbonImmutable $from,
        CarbonImmutable $to,
        bool $withInactive,
        bool $balanceVisible,
        ?int $typeId = null,
    ): array {
        $rows = DB::table('financial_accounts as account')
            ->join('financial_account_types as type', 'type.id', '=', 'account.type_id')
            ->leftJoin('banks as bank', 'bank.id', '=', 'account.bank_id')
            ->leftJoin('item_financial_references as plan', 'plan.id', '=', 'account.plan_id')
            ->where('account.company_id', $context->companyId)
            ->when($typeId !== null, fn ($query) => $query->where('account.type_id', $typeId))
            ->when(! $withInactive, fn ($query) => $query->where('account.active', true))
            ->orderBy('account.system_managed')->orderBy('account.name')
            ->get([
                'account.*', 'type.name as type_name', 'type.nature', 'bank.code as bank_code',
                DB::raw('COALESCE(bank.short_name, bank.name) as bank_name'), 'plan.code as plan_code',
                'plan.name as plan_name',
                DB::raw('EXISTS (SELECT 1 FROM financial_movements WHERE financial_movements.financial_account_id = account.id) as moved'),
            ]);
        $moves = ! $balanceVisible ? collect() : DB::table('financial_daily_totals')
            ->where('company_id', $context->companyId)->groupBy('financial_account_id')
            ->selectRaw('financial_account_id, SUM(inflow + outflow) as balance')
            ->selectRaw('SUM(CASE WHEN effective_on <= ? THEN inflow + outflow ELSE 0 END) as closing', [$to->toDateString()])
            ->selectRaw(
                'SUM(CASE WHEN effective_on BETWEEN ? AND ? THEN '.self::CREDIT.' ELSE 0 END) as credits',
                [$from->toDateString(), $to->toDateString()],
            )
            ->selectRaw(
                'SUM(CASE WHEN effective_on BETWEEN ? AND ? THEN '.self::DEBIT.' ELSE 0 END) as debits',
                [$from->toDateString(), $to->toDateString()],
            )
            ->get()->keyBy('financial_account_id');

        $totals = array_fill_keys(array_column(self::groups(), 'key'), Money::zero());
        $accounts = [];
        foreach ($rows as $row) {
            $nature = FinancialAccountNature::from($row->nature);
            $move = $moves->get($row->id);
            $balance = Money::of($move->balance ?? '0');
            $totals[self::groupOf($nature)] = $totals[self::groupOf($nature)]->plus($balance);
            $accounts[] = [
                'id' => $row->id, 'name' => $row->name, 'type' => $row->type_name, 'type_id' => $row->type_id,
                'nature' => $row->nature, 'group' => self::groupOf($nature), 'bank_id' => $row->bank_id,
                'bank' => $row->bank_name === null ? null : trim($row->bank_code.' '.$row->bank_name),
                'branch' => $row->branch, 'branch_digit' => $row->branch_digit, 'number' => $row->number,
                'number_digit' => $row->number_digit, 'plan_id' => $row->plan_id,
                'purpose' => $row->purpose, 'moved' => $row->opening_on !== null || (bool) $row->moved,
                'plan' => $row->plan_id === null ? null : $row->plan_code.' '.$row->plan_name,
                'allows_negative' => (bool) $row->allows_negative, 'system_managed' => (bool) $row->system_managed,
                'default' => $row->technical_key !== null && ! $row->system_managed, 'active' => (bool) $row->active,
                'opening_on' => $row->opening_on === null ? null : substr((string) $row->opening_on, 0, 10),
                'balance_visible' => $balanceVisible,
                'balance' => $balanceVisible ? $balance->decimal() : null,
                'closing' => $balanceVisible ? Money::of($move->closing ?? '0')->decimal() : null,
                'credits' => $balanceVisible ? Money::of($move->credits ?? '0')->decimal() : null,
                'debits' => $balanceVisible ? Money::of($move->debits ?? '0')->decimal() : null,
            ];
        }

        return [
            'accounts' => $accounts,
            'totals' => $balanceVisible
                ? array_map(static fn (Money $total): string => $total->decimal(), $totals) : null,
        ];
    }

    /** @return list<array{key:string,label:string}> Totais separados, nunca somados entre si. */
    public static function groups(): array
    {
        return [
            ['key' => 'available', 'label' => 'Disponível'],
            ['key' => 'investment', 'label' => 'Investimentos'],
            ['key' => 'transit', 'label' => 'Direitos transitórios'],
            ['key' => 'card_receivable', 'label' => 'Cartões a receber'],
            ['key' => 'card_payable', 'label' => 'Cartões a pagar'],
            ['key' => 'check_receivable', 'label' => 'Cheques a receber'],
            ['key' => 'check_payable', 'label' => 'Cheques a pagar'],
        ];
    }

    private static function groupOf(FinancialAccountNature $nature): string
    {
        return $nature->available() ? 'available' : $nature->value;
    }
}
