<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Domains\Finance\Application\Actions\Cards\PrepareCardSaleAction;
use App\Domains\Finance\Application\Queries\Accounts\ListFinancialAccountOptionsQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\FinancialParameterKey;
use App\Domains\Finance\Domain\Models\CorporateCard;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\DB;

final readonly class EntryFormOptionsQuery
{
    public function __construct(
        private ListFinancialAccountOptionsQuery $accounts,
        private EntryClassificationsQuery $classifications,
    ) {}

    /** @return array<string,mixed> */
    public function execute(FinanceContext $context, EntryDirection $direction): array
    {
        $accountId = $context->accountId;
        $classifications = $direction === EntryDirection::Receivable ? ['revenue'] : ['expense', 'cost'];
        $configured = fn (FinancialParameterKey $key): bool => $this->classifications->parameter($accountId, $key) !== null;
        $behavior = $direction->behaviorColumn();

        return [
            'requirements' => Client::query()->findOrFail($accountId)->accountingRequirements($direction->module())->toArray(),
            'methods' => DB::table('payment_methods')->where('account_id', $accountId)->where('active', true)
                ->whereNotNull($behavior)->where($behavior, '<>', 'withheld')->orderBy('name')
                ->get(['id', 'name', $behavior.' as behavior', 'card_kind'])->map(static fn ($row): array => [
                    'value' => (string) $row->id, 'label' => $row->name, 'behavior' => $row->behavior, 'card_kind' => $row->card_kind,
                ])->all(),
            // A devolução sai pelo lado contrário do lançamento.
            'refund_methods' => DB::table('payment_methods')->where('account_id', $accountId)->where('active', true)
                ->where($direction->opposite()->behaviorColumn(), 'direct')->orderBy('name')->get(['id', 'name'])
                ->map(static fn ($row): array => ['value' => (string) $row->id, 'label' => $row->name])->all(),
            'accounts' => array_values(array_filter(
                $this->accounts->execute($context),
                static fn (array $account): bool => in_array($account['nature'], ['cash', 'institution'], true),
            )),
            // Só o nome e o limite de parcelas: prazo e taxa aparecem na simulação.
            'terminals' => $direction !== EntryDirection::Receivable ? [] : DB::table('card_terminals')
                ->where('company_id', $context->companyId)->where('active', true)->orderBy('name')
                ->get(['id', 'name', 'fees_enabled'])->map(static fn ($row): array => [
                    'value' => (string) $row->id, 'label' => $row->name, 'limit' => PrepareCardSaleAction::limit($row),
                ])->all(),
            'corporate_cards' => $direction !== EntryDirection::Payable ? [] : DB::table('corporate_cards')
                ->where('company_id', $context->companyId)->where('active', true)->orderBy('name')->orderBy('id')
                ->get(['id', 'name', 'last_digits', 'closing_day', 'due_day'])->map(static fn ($row): array => [
                    'value' => (string) $row->id, 'label' => CorporateCard::title($row->name, $row->last_digits),
                    'closing_day' => $row->closing_day, 'due_day' => $row->due_day,
                ])->all(),
            'references' => DB::table('item_financial_references')->where('account_id', $accountId)
                ->where('analytical', true)->where('active', true)
                ->where(fn ($query) => $query->where('kind', 'center')->orWhere(fn ($plans) => $plans->where('kind', 'plan')
                    ->where('nature', 'result')->where('pass_through', false)->whereIn('result_classification', $classifications)))
                ->orderBy('code')->get(['id', 'name', 'kind', 'code', 'result_classification', 'active'])->all(),
            'sellers' => DB::table('employees')->join('people', 'people.id', '=', 'employees.person_id')
                ->where('employees.company_id', $context->companyId)->where('employees.active', true)->orderBy('people.name')
                ->get(['employees.id', 'people.name'])->map(static fn ($row): array => [
                    'value' => (string) $row->id, 'label' => $row->name,
                ])->all(),
            'tags' => DB::table('tags')->where('account_id', $accountId)->where('module', $direction->counterpartyTable())
                ->orderBy('name')->get(['id', 'name'])->map(static fn ($row): array => [
                    'value' => (string) $row->id, 'label' => $row->name,
                ])->all(),
            'configured' => [
                'commercial_discount' => $configured($direction->commercialDiscount()),
                'discount' => $configured($direction->financialDiscount()), 'interest' => $configured($direction->interest()),
                'fine' => $configured($direction->fine()), 'refund' => $configured($direction->refund()),
            ],
            'today' => $context->today->toDateString(),
        ];
    }
}
