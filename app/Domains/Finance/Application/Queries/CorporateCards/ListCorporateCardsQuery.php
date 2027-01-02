<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Accounting\Domain\Enums\AccountingModule;
use App\Domains\Finance\Application\Data\ListCatalogData;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

final readonly class ListCorporateCardsQuery
{
    /** @return LengthAwarePaginator<array-key,array<string,mixed>> */
    public function execute(FinanceContext $context, ListCatalogData $filters): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<array-key,array<string,mixed>> $rows */
        $rows = DB::table('corporate_cards as card')
            ->join('financial_accounts as account', 'account.id', '=', 'card.financial_account_id')
            ->join('suppliers', 'suppliers.id', '=', 'card.supplier_id')->join('people', 'people.id', '=', 'suppliers.person_id')
            ->leftJoin('card_brands as brand', 'brand.id', '=', 'card.brand_id')
            ->leftJoin('financial_accounts as payment', 'payment.id', '=', 'card.payment_account_id')
            ->leftJoin('items as item', 'item.id', '=', 'card.item_id')
            ->leftJoin('item_financial_references as plan', 'plan.id', '=', 'account.plan_id')
            ->where('card.company_id', $context->companyId)
            ->when($filters->search !== '', fn ($query) => $query->where(fn ($match) => $match
                ->whereLike('card.name', $filters->needle())->orWhere('card.last_digits', $filters->search)
                ->orWhereLike('people.name', $filters->needle())->orWhereLike('brand.name', $filters->needle())))
            ->when($filters->status !== '', fn ($query) => $query->where('card.active', $filters->status === 'active'))
            ->orderBy('card.name')->orderBy('card.id')
            ->paginate($filters->perPage, [
                'card.*', 'people.name as supplier', 'brand.name as brand', 'payment.name as payment_account',
                'item.description as item', 'account.plan_id', 'plan.code as plan_code', 'plan.name as plan_name',
            ])->withQueryString()->through(static fn (\stdClass $row): array => [
                'id' => $row->id, 'name' => $row->name, 'last_digits' => $row->last_digits, 'active' => (bool) $row->active,
                'revision' => CorporateCardRevision::of($row), 'brand_id' => $row->brand_id, 'brand' => $row->brand,
                'supplier' => ['value' => (string) $row->supplier_id, 'label' => $row->supplier],
                'item' => $row->item_id === null ? null : ['value' => (string) $row->item_id, 'label' => $row->item],
                'closing_day' => $row->closing_day, 'due_day' => $row->due_day,
                'payment_account_id' => $row->payment_account_id, 'payment_account' => $row->payment_account,
                'plan_id' => $row->plan_id, 'plan' => $row->plan_id === null ? null : $row->plan_code.' '.$row->plan_name,
                'bill_description' => $row->bill_description,
            ]);

        return $rows;
    }

    /** @return array<string,mixed> Seletores da ficha */
    public function options(FinanceContext $context): array
    {
        $option = static fn (\stdClass $row): array => ['value' => (string) $row->id, 'label' => $row->label];

        return [
            'accounts' => DB::table('financial_accounts as account')
                ->join('financial_account_types as type', 'type.id', '=', 'account.type_id')
                ->where('account.company_id', $context->companyId)->where('account.active', true)
                ->where('account.system_managed', false)->whereIn('type.nature', ['cash', 'institution'])
                ->orderBy('account.name')->get(['account.id', 'account.name as label'])->map($option)->all(),
            'plans' => DB::table('item_financial_references')->where('account_id', $context->accountId)->where('kind', 'plan')
                ->where('analytical', true)->where('active', true)->where('nature', 'liability')->orderBy('code')
                ->get(['id', DB::raw("code || ' ' || name as label")])->map($option)->all(),
            'plan_required' => Client::query()->findOrFail($context->accountId)->accountingRequirements(AccountingModule::CorporateCards)->planRequired,
            'brands' => DB::table('card_brands')->where('account_id', $context->accountId)->where('active', true)
                ->orderBy('name')->get(['id', 'name as label'])->map($option)->all(),
        ];
    }
}
