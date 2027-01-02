<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

use App\Domains\Finance\Domain\Enums\EntryDirection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Cadastros do cenário financeiro encontrados no banco pelo nome ou código. Só leitura. */
final class FinancialRecords
{
    /** @var array<string,int> */
    private array $ids = [];

    /** @var array<string,array{item_id:int,plan_id:?int,allocation:list<array{center_id:int,percent:string}>}> */
    private array $items = [];

    public function __construct(public readonly int $accountId, public readonly int $companyId) {}

    public function plan(string $code): int
    {
        return $this->id('item_financial_references', ['account_id' => $this->accountId, 'kind' => 'plan', 'code' => $code]);
    }

    public function center(string $code): int
    {
        return $this->id('item_financial_references', ['account_id' => $this->accountId, 'kind' => 'center', 'code' => $code]);
    }

    public function unit(string $abbreviation): string
    {
        $code = DB::table('item_units')->where('account_id', $this->accountId)->where('abbreviation', $abbreviation)->value('code');

        return is_string($code) ? $code : throw new RuntimeException('Unidade de medida ausente: '.$abbreviation.'.');
    }

    public function item(string $description): int
    {
        return $this->id('items', ['account_id' => $this->accountId, 'description' => $description]);
    }

    public function account(string $name): int
    {
        return $this->id('financial_accounts', ['company_id' => $this->companyId, 'name' => $name]);
    }

    public function accountType(string $name): int
    {
        return $this->id('financial_account_types', ['account_id' => $this->accountId, 'name' => $name]);
    }

    public function bank(string $code): int
    {
        return $this->id('banks', ['code' => $code]);
    }

    public function method(string $name): int
    {
        return $this->id('payment_methods', ['account_id' => $this->accountId, 'name' => $name]);
    }

    public function brand(string $name): int
    {
        return $this->id('card_brands', ['account_id' => $this->accountId, 'name' => $name]);
    }

    public function terminal(string $name): int
    {
        return $this->id('card_terminals', ['company_id' => $this->companyId, 'name' => $name]);
    }

    public function card(string $name): int
    {
        return $this->id('corporate_cards', ['company_id' => $this->companyId, 'name' => $name]);
    }

    public function counterparty(EntryDirection $side, string $name): int
    {
        $table = $side->counterpartyTable();

        return $this->ids[$table.$name] ??= (int) (DB::table($table)->join('people', 'people.id', '=', $table.'.person_id')
            ->where($table.'.company_id', $this->companyId)
            ->where(fn ($query) => $query->where('people.trade_name', $name)->orWhere('people.name', $name))
            ->value($table.'.id') ?? throw new RuntimeException('Cadastro ausente em '.$table.': '.$name.'.'));
    }

    /** @return array{item_id:int,plan_id:?int,allocation:list<array{center_id:int,percent:string}>} Classificação do cadastro do item */
    public function classified(EntryDirection $side, string $description): array
    {
        return $this->items[$side->itemSide().$description] ??= (function () use ($side, $description): array {
            $id = $this->item($description);
            $plan = DB::table('items')->where('id', $id)->value($side->itemSide().'_plan_id');

            return [
                'item_id' => $id,
                'plan_id' => $plan === null ? null : (int) $plan,
                'allocation' => array_values(DB::table('item_allocations')->where('item_id', $id)->where('kind', $side->itemSide())
                    ->orderBy('center_id')->get()->map(fn ($row): array => [
                        'center_id' => (int) $row->center_id, 'percent' => number_format($row->basis_points / 100, 2, '.', ''),
                    ])->all()),
            ];
        })();
    }

    /** @param array<string,int|string> $where */
    private function id(string $table, array $where): int
    {
        $key = $table.json_encode($where, JSON_THROW_ON_ERROR);

        return $this->ids[$key] ??= (int) (DB::table($table)->where($where)->value('id')
            ?? throw new RuntimeException('Registro ausente em '.$table.': '.implode(', ', $where).'.'));
    }
}
