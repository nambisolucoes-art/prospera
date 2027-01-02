<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\FinancialCheck;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\Gate;

/** Só sai o cheque que nunca foi usado. A ocorrência do cadastro sai junto. */
final readonly class DeleteCheckAction
{
    public function __construct(private FindFinanceContextQuery $findContext) {}

    public function execute(AccessNode $node, int $id): void
    {
        Gate::authorize('account.checks.delete', $node);

        AuditLog::transaction(function () use ($node, $id): void {
            Client::query()->sharedLock()->findOrFail($node->accountId);
            $context = $this->findContext->require($node->accountId);
            $check = FinancialCheck::query()->where('company_id', $context->companyId)->lockForUpdate()->findOrFail($id);
            $check->ensureRemovable();
            $check->delete();
        });
    }
}
