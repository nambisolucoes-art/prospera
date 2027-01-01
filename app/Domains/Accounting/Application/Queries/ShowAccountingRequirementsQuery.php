<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Application\Queries;

use App\Domains\Accounting\Domain\Enums\AccountingModule;

final readonly class ShowAccountingRequirementsQuery
{
    public function __construct(private FindAccountingAccountQuery $findAccount) {}

    /** @return list<array{module: string, label: string, has_cost_center: bool, plan_required: bool, cost_center_required: bool}> */
    public function execute(int $accountId): array
    {
        $account = $this->findAccount->execute($accountId);

        return array_map(
            fn (AccountingModule $module) => [
                'module' => $module->value,
                'label' => $module->label(),
                'has_cost_center' => $module->hasCostCenter(),
                ...$account->accountingRequirements($module)->toArray(),
            ],
            AccountingModule::cases(),
        );
    }
}
