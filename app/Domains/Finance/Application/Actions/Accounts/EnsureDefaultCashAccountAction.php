<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Accounts;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Domain\DTOs\FinancialAccountDTO;
use App\Domains\Finance\Domain\DTOs\FinancialAccountTypeDTO;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Finance\Domain\Models\FinancialAccountType;
use App\Domains\Items\Domain\Models\ItemFinancialReference;
use App\Domains\Platform\Domain\Models\Client;

/** Fundo Fixo: toda conta nasce com um caixa. Interna e repetível, não duplica nem depois de renomear. */
final readonly class EnsureDefaultCashAccountAction
{
    public function execute(int $accountId, int $companyId): void
    {
        AuditLog::transaction(function () use ($accountId, $companyId): void {
            Client::query()->lockForUpdate()->findOrFail($accountId);
            $type = FinancialAccountType::query()->where('account_id', $accountId)->where('technical_key', 'cash')
                ->first();
            if ($type === null) {
                $type = FinancialAccountType::register(
                    new FinancialAccountTypeDTO('Caixa', FinancialAccountNature::Cash, false, false),
                    $accountId,
                    'cash',
                );
                $type->saveOrFail();
            }

            if (FinancialAccount::query()->where('company_id', $companyId)
                ->where('technical_key', FinancialAccount::DEFAULT_CASH)->exists()) {
                return;
            }

            $plan = ItemFinancialReference::query()->where('account_id', $accountId)->where('purpose', 'cash')
                ->where('active', true)->first();
            $data = new FinancialAccountDTO('Fundo Fixo', $type->id, null, null, null, null, null, $plan?->id, false);
            FinancialAccount::register($data, $type, $plan, $companyId, FinancialAccount::DEFAULT_CASH)->saveOrFail();
        });
    }
}
