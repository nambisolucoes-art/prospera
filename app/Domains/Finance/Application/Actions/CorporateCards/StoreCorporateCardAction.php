<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Accounting\Domain\Enums\AccountingModule;
use App\Domains\Finance\Domain\DTOs\CorporateCardDTO;
use App\Domains\Finance\Domain\DTOs\FinancialAccountDTO;
use App\Domains\Finance\Domain\DTOs\FinancialAccountTypeDTO;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\Models\CorporateCard;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Finance\Domain\Models\FinancialAccountType;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Items\Domain\Models\ItemFinancialReference;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Confere e grava o cartão com a conta "Cartões a pagar" dele. Interna: quem chama autoriza e trava a conta.
 * O plano de contas fica só na conta financeira.
 */
final readonly class StoreCorporateCardAction
{
    private const TYPE = 'card_payable';

    public function execute(FinanceContext $context, CorporateCardDTO $data, ?CorporateCard $card): CorporateCard
    {
        $plan = $data->planId === null ? null : ItemFinancialReference::query()
            ->where('account_id', $context->accountId)->find($data->planId);
        $required = Client::query()->findOrFail($context->accountId)->accountingRequirements(AccountingModule::CorporateCards)->planRequired;
        $errors = [
            ...($plan === null && ($required || $data->planId !== null) ? ['plan_id' => 'Selecione o plano de contas da dívida com o cartão.'] : []),
            ...$this->references($context, $data, $card),
        ];
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $account = $card === null ? null
            : FinancialAccount::query()->with('type')->lockForUpdate()->findOrFail($card->financial_account_id);
        $type = $account === null ? $this->type($context->accountId) : $account->type;
        $dto = new FinancialAccountDTO(
            CorporateCard::title($data->name, $data->lastDigits), $type->id, null, null, null, null, null, $plan?->id, false,
        );
        if ($account === null) {
            $account = FinancialAccount::register($dto, $type, $plan, $context->companyId, systemManaged: true);
        } else {
            $account->revise($dto, $type, $plan);
        }
        if ($account->isDirty()) {
            $account->saveOrFail();
        }
        if ($card === null) {
            $card = CorporateCard::register($data, $account);
        } else {
            $card->revise($data);
        }
        if ($card->isDirty()) {
            $card->saveOrFail();
        }

        return $card;
    }

    private function type(int $accountId): FinancialAccountType
    {
        $type = FinancialAccountType::query()->where('account_id', $accountId)->where('technical_key', self::TYPE)->first();
        if ($type === null) {
            $taken = FinancialAccountType::query()->where('account_id', $accountId)
                ->where('normalized_name', 'cartões a pagar')->exists();
            $type = FinancialAccountType::register(
                new FinancialAccountTypeDTO(
                    $taken ? 'Cartões a pagar (sistema)' : 'Cartões a pagar',
                    FinancialAccountNature::CardPayable,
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
    private function references(FinanceContext $context, CorporateCardDTO $data, ?CorporateCard $card): array
    {
        $errors = [];
        $supplier = DB::table('suppliers')->where('company_id', $context->companyId)->where('id', $data->supplierId)->first(['active']);
        if ($supplier === null || (! $supplier->active && $card?->supplier_id !== $data->supplierId)) {
            $errors['supplier_id'] = 'Selecione um fornecedor ativo.';
        }
        $item = DB::table('items')->where('account_id', $context->accountId)->where('id', $data->itemId)->first(['active', 'expense']);
        if ($item === null || ((! $item->active || ! $item->expense) && $card?->item_id !== $data->itemId)) {
            $errors['item_id'] = 'Selecione um item ativo, habilitado para despesa.';
        }
        if ($data->brandId !== null) {
            $brand = DB::table('card_brands')->where('account_id', $context->accountId)->where('id', $data->brandId)->first(['active']);
            if ($brand === null || (! $brand->active && $card?->brand_id !== $data->brandId)) {
                $errors['brand_id'] = 'Selecione uma bandeira ativa.';
            }
        }
        if ($data->paymentAccountId !== null) {
            $account = DB::table('financial_accounts as account')
                ->join('financial_account_types as type', 'type.id', '=', 'account.type_id')
                ->where('account.company_id', $context->companyId)->where('account.system_managed', false)
                ->whereIn('type.nature', [FinancialAccountNature::Institution->value, FinancialAccountNature::Cash->value])
                ->where('account.id', $data->paymentAccountId)->first(['account.active']);
            if ($account === null || (! $account->active && $card?->payment_account_id !== $data->paymentAccountId)) {
                $errors['payment_account_id'] = 'Selecione um caixa ou banco ativo.';
            }
        }

        return $errors;
    }
}
