<?php

declare(strict_types=1);

namespace App\Domains\Itens\Application\Queries;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use Illuminate\Support\Facades\DB;

final readonly class ListItemFormOptionsQuery
{
    /** @return array<string,mixed> */
    public function execute(AccessNode $node): array
    {
        $scope = ['account_id' => $node->accountId, 'company_id' => $node->companyId];

        return [
            'units' => DB::table('item_units')->where('account_id', $node->accountId)->orderBy('name')
                ->get(['code as value', 'name as label'])->all(),
            'references' => DB::table('item_financial_references')
                ->where($scope)->where('analytical', true)->orderBy('name')->orderBy('id')->get(['id', 'name', 'kind'])->all(),
            'establishments' => DB::table('establishments')
                ->where($scope)->orderBy('name')->orderBy('id')->get(['id', 'name', 'active'])->all(),
        ];
    }
}
