<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Accounts;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Queries\Checks\CheckUsage;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Contracts\FinancialAccountDependency;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class DeleteFinancialAccountAction
{
    /** @param iterable<FinancialAccountDependency> $dependencies */
    public function __construct(
        private FindFinanceContextQuery $findContext,
        #[Tag('finance.account-dependency')] private iterable $dependencies,
        private CheckUsage $checks,
    ) {}

    public function execute(AccessNode $node, int $id): void
    {
        Gate::authorize('account.financial-accounts.delete', $node);

        AuditLog::transaction(function () use ($node, $id): void {
            Client::query()->lockForUpdate()->findOrFail($node->accountId);
            $context = $this->findContext->require($node->accountId);
            $account = FinancialAccount::query()->where('company_id', $context->companyId)->lockForUpdate()
                ->findOrFail($id);
            if ($account->system_managed || $account->technical_key !== null) {
                throw ValidationException::withMessages(['_form' => 'Esta conta é do sistema e não pode ser excluída.']);
            }
            if ($account->hasMovements()) {
                throw ValidationException::withMessages([
                    '_form' => 'Esta conta já tem movimentos. Inative em vez de excluir.',
                ]);
            }
            foreach ($this->dependencies as $dependency) {
                $reason = $dependency->deactivationBlock($account->id);
                if ($reason !== null) {
                    throw ValidationException::withMessages(['_form' => 'Não é possível excluir: '.$reason.'.']);
                }
            }
            $history = $this->checks->deletionBlock($account->id);
            if ($history !== null) {
                throw ValidationException::withMessages(['_form' => 'Não é possível excluir: '.$history.'.']);
            }
            $account->delete();
        });
    }
}
