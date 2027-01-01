<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Periods;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Periods\ChangePeriodLockData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\FinancialPeriodLock;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Avança o bloqueio (fechar) ou recua e remove (reabrir), cada um com a sua permissão. */
final readonly class ChangePeriodLockAction
{
    public function __construct(private FindFinanceContextQuery $findContext) {}

    public function execute(ChangePeriodLockData $data, AccessNode $node): void
    {
        Gate::authorize('account.financial-periods.view', $node);

        AuditLog::transaction(function () use ($data, $node): void {
            Client::query()->lockForUpdate()->findOrFail($node->accountId);
            $context = $this->findContext->require($node->accountId);
            $current = DB::table('financial_period_locks')->where('company_id', $context->companyId)
                ->orderByDesc('id')->value('locked_through');
            $current = $current === null ? null : substr((string) $current, 0, 10);
            $next = $data->lockedThrough?->toDateString();

            if ($next === null && ! $data->clear) {
                throw ValidationException::withMessages(['locked_through' => 'Informe a data do bloqueio.']);
            }
            if ($next === $current) {
                throw ValidationException::withMessages(['locked_through' => 'Informe uma data diferente da atual.']);
            }
            if ($next !== null && $next > $context->today->toDateString()) {
                throw ValidationException::withMessages(['locked_through' => 'A data não pode ser futura.']);
            }
            if ($next !== null && ($current === null || $next > $current)) {
                Gate::authorize('account.financial-periods.close', $node);
            } else {
                Gate::authorize('account.financial-periods.reopen', $node);
            }

            $lock = new FinancialPeriodLock([
                'account_id' => $context->accountId, 'company_id' => $context->companyId, 'locked_through' => $next,
                'reason' => $data->reason, 'user_id' => Auth::id(), 'created_at' => now(),
            ]);
            $lock->saveOrFail();
        });
    }
}
