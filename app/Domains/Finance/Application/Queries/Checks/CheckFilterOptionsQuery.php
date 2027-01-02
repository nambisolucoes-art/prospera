<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Checks;

use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Illuminate\Support\Facades\DB;

/** Bancos e contas dos filtros: só os que algum cheque usa, inclusive inativos. */
final readonly class CheckFilterOptionsQuery
{
    public function __construct(private CheckSourceQuery $source) {}

    /** @return array{banks:list<array{value:string,label:string}>,accounts:list<array{value:string,label:string}>} */
    public function execute(FinanceContext $context): array
    {
        $banks = $this->source->execute($context->companyId)->whereNotNull('bank.id')->distinct()
            ->orderBy('code')->orderBy('name')->get(['bank.id', 'bank.code as code', DB::raw('COALESCE(bank.short_name, bank.name) as name')]);
        $accounts = $this->source->execute($context->companyId)->distinct()->orderBy('name')->get(['account.id', 'account.name as name']);
        $option = static fn (\stdClass $row): array => ['value' => (string) $row->id, 'label' => trim(($row->code ?? '').' '.$row->name)];

        return ['banks' => array_values($banks->map($option)->all()), 'accounts' => array_values($accounts->map($option)->all())];
    }
}
