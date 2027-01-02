<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Accounts;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Accounting\Domain\Enums\AccountingModule;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Accounts\CreateFinancialAccountData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\Bank;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Finance\Domain\Models\FinancialAccountType;
use App\Domains\Items\Domain\Models\ItemFinancialReference;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CreateFinancialAccountAction
{
    public function __construct(private FindFinanceContextQuery $findContext) {}

    public function execute(CreateFinancialAccountData $data, AccessNode $node): FinancialAccount
    {
        Gate::authorize('account.financial-accounts.create', $node);
        $dto = $data->account;

        try {
            return AuditLog::transaction(function () use ($dto, $node): FinancialAccount {
                $client = Client::query()->lockForUpdate()->findOrFail($node->accountId);
                $context = $this->findContext->require($node->accountId);
                $type = FinancialAccountType::query()->where('account_id', $node->accountId)->find($dto->typeId);
                if ($type === null || (! $type->active)) {
                    throw ValidationException::withMessages(['type_id' => 'Selecione um tipo de conta ativo.']);
                }
                $bankAvailable = $dto->bankId === null || Bank::query()->whereKey($dto->bankId)
                    ->where(fn ($query) => $query->whereNull('account_id')->orWhere('account_id', $node->accountId))
                    ->where(fn ($query) => $query->where('active', true))->exists();
                if (! $bankAvailable) {
                    throw ValidationException::withMessages(['bank_id' => 'Selecione um banco ativo.']);
                }
                $plan = $dto->planId === null ? null : ItemFinancialReference::query()
                    ->where('account_id', $node->accountId)->find($dto->planId);
                $required = $client->accountingRequirements(AccountingModule::FinancialAccounts)->planRequired;
                if ($plan === null && ($required || $dto->planId !== null)) {
                    throw ValidationException::withMessages(['plan_id' => 'Selecione o plano de contas desta conta.']);
                }
                $account = FinancialAccount::register($dto, $type, $plan, $context->companyId);
                $account->ensureDistinctBankData($dto->acknowledged);
                $account->saveOrFail();

                return $account;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe uma conta com este nome.']);
        }
    }
}
