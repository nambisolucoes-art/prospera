<?php

declare(strict_types=1);

namespace App\Domains\Organization\Application\Actions\Companies;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Organization\Domain\Contracts\PrimaryCompanyUsage;
use App\Domains\Organization\Domain\Models\Company;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Define ou troca a empresa principal da conta, responsável pelo financeiro (plano 005, seção 2.2). */
final readonly class PromotePrimaryCompanyAction
{
    /** @param iterable<PrimaryCompanyUsage> $usages */
    public function __construct(#[Tag('primary-company.usage')] private iterable $usages) {}

    /** @throws ValidationException */
    public function execute(int $accountId, int $companyId): void
    {
        Gate::authorize('account.companies.promote', AccessNode::tenant($accountId));

        AuditLog::transaction(function () use ($accountId, $companyId): void {
            Client::whereKey($accountId)->lockForUpdate()->firstOrFail();
            $lockedTarget = Company::where('account_id', $accountId)->lockForUpdate()->findOrFail($companyId);

            if ($lockedTarget->is_primary) {
                return;
            }

            if (! $lockedTarget->active) {
                throw ValidationException::withMessages([
                    'company' => 'Ative a empresa antes de torná-la principal.',
                ]);
            }

            $lockedCurrent = Company::where('account_id', $accountId)
                ->where('is_primary', true)
                ->lockForUpdate()
                ->first();

            if ($lockedCurrent !== null) {
                foreach ($this->usages as $usage) {
                    $usage->ensureReplaceable($lockedCurrent);
                }
                $lockedCurrent->unmarkAsPrimary();
                $lockedCurrent->saveOrFail();
            }

            $lockedTarget->markAsPrimary();
            $lockedTarget->saveOrFail();

            foreach ($this->usages as $usage) {
                $usage->primaryChanged($lockedCurrent, $lockedTarget);
            }
        });
    }
}
