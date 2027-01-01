<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Accounts;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Contracts\FinancialAccountDependency;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Platform\Domain\Models\Client;
use App\Support\Money;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class ChangeFinancialAccountStatusAction
{
    /** @param iterable<FinancialAccountDependency> $dependencies */
    public function __construct(
        private FindFinanceContextQuery $findContext,
        #[Tag('finance.account-dependency')] private iterable $dependencies,
    ) {}

    public function execute(AccessNode $node, int $id, bool $active): void
    {
        if ($active) {
            Gate::authorize('account.financial-accounts.activate', $node);
        } else {
            Gate::authorize('account.financial-accounts.deactivate', $node);
        }

        AuditLog::transaction(function () use ($node, $id, $active): void {
            Client::query()->lockForUpdate()->findOrFail($node->accountId);
            $context = $this->findContext->require($node->accountId);
            $account = FinancialAccount::query()->where('company_id', $context->companyId)->lockForUpdate()
                ->findOrFail($id);
            if ($account->system_managed) {
                throw ValidationException::withMessages(['_form' => 'Esta conta é do sistema e não é editada aqui.']);
            }
            if ($account->active === $active) {
                return;
            }

            if (! $active) {
                $pending = [];
                $balance = DB::table('financial_daily_totals')->where('financial_account_id', $account->id)
                    ->sum(DB::raw('inflow + outflow'));
                if (! Money::of($balance)->isZero()) {
                    $pending[] = 'o saldo precisa estar zerado';
                }
                foreach ($this->dependencies as $dependency) {
                    $reason = $dependency->deactivationBlock($account->id);
                    if ($reason !== null) {
                        $pending[] = $reason;
                    }
                }
                if ($pending !== []) {
                    throw ValidationException::withMessages([
                        '_form' => 'Não é possível inativar: '.implode('; ', $pending).'.',
                    ]);
                }
            }

            $account->active = $active;
            $account->saveOrFail();
        });
    }
}
