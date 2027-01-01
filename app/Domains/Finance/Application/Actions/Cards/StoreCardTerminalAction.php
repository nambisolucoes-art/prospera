<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Accounting\Domain\Enums\AccountingModule;
use App\Domains\Finance\Domain\DTOs\CardTerminalDTO;
use App\Domains\Finance\Domain\DTOs\FinancialAccountDTO;
use App\Domains\Finance\Domain\DTOs\FinancialAccountTypeDTO;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Domains\Finance\Domain\Models\CardTerminal;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Finance\Domain\Models\FinancialAccountType;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Items\Domain\Models\ItemFinancialReference;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Confere e grava a maquineta com a conta "Cartões a receber" dela. Interna: quem chama autoriza e trava a conta.
 * O plano de contas fica só na conta financeira.
 */
final readonly class StoreCardTerminalAction
{
    private const TYPE = 'card_receivable';

    public function execute(FinanceContext $context, CardTerminalDTO $data, ?CardTerminal $terminal): CardTerminal
    {
        $plan = $data->planId === null ? null : ItemFinancialReference::query()
            ->where('account_id', $context->accountId)->find($data->planId);
        $errors = [
            ...($data->planId !== null && $plan === null ? ['plan_id' => 'Selecione um plano de contas válido.'] : []),
            ...$this->settlementAccount($context, $data, $terminal), ...$this->fee($context, $data, $terminal),
        ];
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $account = $terminal === null ? null
            : FinancialAccount::query()->with('type')->lockForUpdate()->findOrFail($terminal->financial_account_id);
        $type = $account === null ? $this->type($context->accountId) : $account->type;
        $dto = new FinancialAccountDTO(
            'Cartões a receber '.$data->name, $type->id, null, null, null, null, null, $plan?->id, false,
        );
        if ($account === null) {
            $account = FinancialAccount::register($dto, $type, $plan, $context->companyId, systemManaged: true);
        } else {
            $account->revise($dto, $type, $plan);
        }
        if ($account->isDirty()) {
            $account->saveOrFail();
        }
        if ($terminal === null) {
            $terminal = CardTerminal::register($data, $account);
        } else {
            $terminal->revise($data);
        }
        if ($terminal->isDirty()) {
            $terminal->saveOrFail();
        }
        $terminal->syncRates($data->rates);

        return $terminal;
    }

    private function type(int $accountId): FinancialAccountType
    {
        $type = FinancialAccountType::query()->where('account_id', $accountId)->where('technical_key', self::TYPE)->first();
        if ($type === null) {
            $taken = FinancialAccountType::query()->where('account_id', $accountId)
                ->where('normalized_name', 'cartões a receber')->exists();
            $type = FinancialAccountType::register(
                new FinancialAccountTypeDTO(
                    $taken ? 'Cartões a receber (sistema)' : 'Cartões a receber',
                    FinancialAccountNature::CardReceivable,
                    false,
                    false,
                ),
                $accountId,
                self::TYPE,
            );
            $type->saveOrFail();
        }

        return $type;
    }

    /** @return array<string,string> */
    private function settlementAccount(FinanceContext $context, CardTerminalDTO $data, ?CardTerminal $terminal): array
    {
        $account = DB::table('financial_accounts as account')
            ->join('financial_account_types as type', 'type.id', '=', 'account.type_id')
            ->where('account.company_id', $context->companyId)->where('account.system_managed', false)
            ->where('account.id', $data->settlementAccountId)->where('type.nature', FinancialAccountNature::Institution->value)
            ->first(['account.id', 'account.active']);
        $kept = $terminal?->settlement_account_id === $data->settlementAccountId;

        return $account !== null && ($account->active || $kept) ? []
            : ['settlement_account_id' => 'Selecione uma conta de banco ativa.'];
    }

    /**
     * Taxa maior que zero vira despesa na compensação: precisa dizer de quem, com qual item e por qual forma.
     *
     * @return array<string,string>
     */
    private function fee(FinanceContext $context, CardTerminalDTO $data, ?CardTerminal $terminal): array
    {
        if (! $data->hasFee()) {
            return [];
        }
        $errors = [];
        $supplier = DB::table('suppliers')->where('company_id', $context->companyId)->where('id', $data->supplierId)
            ->first(['active']);
        if ($supplier === null || (! $supplier->active && $terminal?->supplier_id !== $data->supplierId)) {
            $errors['supplier_id'] = 'Selecione a operadora que cobra a taxa.';
        }
        $method = DB::table('payment_methods')->where('account_id', $context->accountId)->where('id', $data->feeMethodId)
            ->where('payment_behavior', SettlementBehavior::Withheld->value)->first(['active']);
        if ($method === null || (! $method->active && $terminal?->fee_method_id !== $data->feeMethodId)) {
            $errors['fee_method_id'] = 'Selecione uma forma que seja retida no repasse do cartão.';
        }

        $item = DB::table('items')
            ->leftJoin('item_financial_references as plan', fn ($join) => $join->on('plan.id', '=', 'items.expense_plan_id')
                ->where('plan.active', true))
            ->where('items.account_id', $context->accountId)->where('items.id', $data->feeItemId)
            ->where('items.expense', true)->first(['items.id', 'items.active', 'plan.id as plan_id']);
        if ($item === null || (! $item->active && $terminal?->fee_item_id !== $data->feeItemId)) {
            $errors['fee_item_id'] = 'Selecione o item de despesa da taxa.';
        } elseif ($item->plan_id === null) {
            $errors['fee_item_id'] = 'Este item não tem plano de contas de despesa ativo. Complete o cadastro dele.';
        } elseif (Client::query()->findOrFail($context->accountId)
            ->accountingRequirements(AccountingModule::Payables)->costCenterRequired && $this->unallocated((int) $item->id)) {
            $errors['fee_item_id'] = 'Este item não tem centro de custos de despesa ativo, que a conta exige.';
        }

        return $errors;
    }

    private function unallocated(int $itemId): bool
    {
        $centers = DB::table('item_allocations')->where('item_id', $itemId)->where('kind', 'expense')
            ->join('item_financial_references as center', 'center.id', '=', 'item_allocations.center_id')->pluck('center.active');

        return $centers->isEmpty() || $centers->contains(static fn ($active): bool => ! $active);
    }
}
