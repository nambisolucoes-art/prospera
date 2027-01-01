<?php

declare(strict_types=1);

namespace App\Domains\Items\Application\Queries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Accounting\Application\Queries\FindAccountingAccountQuery;
use App\Domains\Accounting\Domain\Enums\AccountingModule;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final readonly class ListItemFormOptionsQuery
{
    public function __construct(private FindAccountingAccountQuery $findAccount) {}

    /** @return array<string,mixed> */
    public function execute(AccessNode $node): array
    {
        return [
            'accounting_requirements' => $this->findAccount->execute($node->accountId)
                ->accountingRequirements(AccountingModule::Items)->toArray(),
            'units' => DB::table('item_units')->where('account_id', $node->accountId)->orderBy('name')
                ->get(['code as value', 'name as label'])->all(),
            'references' => DB::table('item_financial_references')
                ->where('account_id', $node->accountId)->where('analytical', true)
                ->where('active', true)
                ->where(fn (Builder $query) => $query->where('kind', 'center')->orWhere(
                    fn (Builder $plans) => $plans->where('kind', 'plan')->where('nature', 'result')
                        ->whereIn('result_classification', ['revenue', 'expense', 'cost']),
                ))
                ->orderBy('name')->orderBy('id')
                ->get(['id', 'name', 'kind', 'code', 'result_classification', 'active'])->all(),
        ];
    }
}
