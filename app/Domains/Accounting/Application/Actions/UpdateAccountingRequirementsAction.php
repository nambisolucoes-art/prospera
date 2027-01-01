<?php

declare(strict_types=1);

namespace App\Domains\Accounting\Application\Actions;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Accounting\Application\Data\UpdateAccountingRequirementsData;
use App\Domains\Accounting\Application\Queries\FindAccountingAccountQuery;
use App\Domains\Accounting\Domain\DTOs\UpdateAccountingRequirementsDTO;
use App\Domains\Accounting\Domain\Enums\AccountingModule;
use App\Domains\Accounting\Domain\ValueObjects\AccountingRequirements;
use App\Domains\Audit\Application\Actions\AuditLog;
use Illuminate\Support\Facades\Gate;

final readonly class UpdateAccountingRequirementsAction
{
    public function __construct(private FindAccountingAccountQuery $findAccount) {}

    public function execute(UpdateAccountingRequirementsData $data, AccessNode $node, AccountingModule $module): void
    {
        Gate::authorize('account.accounting.update', $node);

        AuditLog::transaction(function () use ($data, $node, $module): void {
            $account = $this->findAccount->execute($node->accountId, lock: true);
            $dto = new UpdateAccountingRequirementsDTO(
                $module,
                AccountingRequirements::from($data->planRequired, $module->hasCostCenter() && $data->costCenterRequired),
            );
            $account->reviseAccountingRequirements($dto);
            if ($account->isDirty('accounting_requirements')) {
                $account->saveOrFail();
            }
        });
    }
}
