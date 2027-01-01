<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Finance\Application\Queries\Cards\CardTerminalRequirementsQuery;
use App\Domains\Finance\Application\Queries\Cards\SettlementDestinationQuery;
use App\Domains\Finance\Domain\DTOs\CardTerminalDTO;
use App\Domains\Finance\Domain\DTOs\FinancialAccountDTO;
use App\Domains\Finance\Domain\DTOs\FinancialAccountTypeDTO;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\Models\CardTerminal;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Finance\Domain\Models\FinancialAccountType;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Items\Domain\Models\ItemFinancialReference;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Confere e grava a maquineta com a conta "Cartões a receber" dela. Interna: quem chama autoriza e trava a conta.
 * O plano de contas fica só na conta financeira.
 */
final readonly class StoreCardTerminalAction
{
    private const TYPE = 'card_receivable';

    public function __construct(private CardTerminalRequirementsQuery $requirements) {}

    public function execute(FinanceContext $context, CardTerminalDTO $data, ?CardTerminal $terminal): CardTerminal
    {
        $plan = $data->planId === null ? null : ItemFinancialReference::query()
            ->where('account_id', $context->accountId)->find($data->planId);
        // A entrada já foi cobrada. Aqui vale a exigência do momento em que a conta está travada.
        $required = $this->requirements->execute($context->accountId);
        $errors = [
            ...($plan === null && ($required['plan'] || $data->planId !== null) ? ['plan_id' => 'Selecione o plano de contas dos recebíveis.'] : []),
            ...$this->settlementAccount($context, $data, $terminal),
            ...($data->feesEnabled ? $this->fee($context, $data, $terminal, $required['center']) : []),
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
        if ($terminal !== null) {
            return in_array($data->settlementAccountId, [null, $terminal->settlement_account_id], true) ? []
                : ['settlement_account_id' => 'Use Alterar conta de depósito, que pede o motivo.'];
        }

        return SettlementDestinationQuery::active($context, (int) $data->settlementAccountId)->exists() ? []
            : ['settlement_account_id' => 'Selecione uma conta de banco ativa.'];
    }

    /**
     * A taxa vira despesa sozinha na compensação: tudo o que ela precisa é definido aqui.
     *
     * @return array<string,string>
     */
    private function fee(FinanceContext $context, CardTerminalDTO $data, ?CardTerminal $terminal, bool $centerRequired): array
    {
        $errors = [];
        $supplier = DB::table('suppliers')->where('company_id', $context->companyId)->where('id', $data->supplierId)
            ->first(['active']);
        if ($supplier === null || (! $supplier->active && $terminal?->supplier_id !== $data->supplierId)) {
            $errors['supplier_id'] = 'Selecione a operadora que cobra a taxa.';
        }
        $reference = static fn (string $kind, ?int $id, ?int $kept): bool => DB::table('item_financial_references')
            ->where('account_id', $context->accountId)->where('kind', $kind)->where('analytical', true)->where('id', $id)
            ->when($kind === 'plan', fn ($query) => $query->where('result_classification', 'expense'))
            ->where(fn ($query) => $query->where('active', true)->orWhere('id', $kept))->exists();
        if (! $reference('plan', $data->feePlanId, $terminal?->fee_plan_id)) {
            $errors['fee_plan_id'] = 'Selecione um plano de contas de despesa.';
        }
        if ($data->feeCenterId === null) {
            // A taxa é uma conta a pagar, e segue a exigência dela.
            if ($centerRequired) {
                $errors['fee_center_id'] = 'Selecione o centro de custos da despesa com taxas.';
            }
        } elseif (! $reference('center', $data->feeCenterId, $terminal?->fee_center_id)) {
            $errors['fee_center_id'] = 'Selecione um centro de custos válido.';
        }

        return $errors;
    }
}
