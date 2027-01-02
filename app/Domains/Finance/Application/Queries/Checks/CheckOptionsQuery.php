<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Checks;

use App\Domains\Finance\Application\Queries\Accounts\ListFinancialAccountOptionsQuery;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Illuminate\Support\Facades\DB;

/** Bancos e contas dos seletores do cheque: Caixa guarda o de terceiro, conta em banco emite o próprio e recebe o depósito. */
final readonly class CheckOptionsQuery
{
    public function __construct(private ListFinancialAccountOptionsQuery $accounts) {}

    /** @return array{banks:list<array{value:string,label:string}>,cash_accounts:list<array<string,string>>,bank_accounts:list<array<string,string>>,today:string} */
    public function execute(FinanceContext $context): array
    {
        $accounts = $this->accounts->execute($context);
        $of = static fn (FinancialAccountNature $nature): array => array_values(array_map(
            static fn (array $account): array => ['value' => (string) $account['value'], 'label' => (string) $account['label']],
            array_filter($accounts, static fn (array $account): bool => $account['nature'] === $nature->value),
        ));

        return [
            'banks' => array_values(DB::table('banks')
                ->where(fn ($query) => $query->whereNull('account_id')->orWhere('account_id', $context->accountId))
                ->where('active', true)->orderBy('code')->orderBy('name')->get(['id', 'code', 'name', 'short_name'])
                ->map(static fn (\stdClass $bank): array => [
                    'value' => (string) $bank->id, 'label' => trim($bank->code.' '.($bank->short_name ?? $bank->name)),
                ])->all()),
            'cash_accounts' => $of(FinancialAccountNature::Cash),
            'bank_accounts' => $of(FinancialAccountNature::Institution),
            'today' => $context->today->toDateString(),
        ];
    }
}
