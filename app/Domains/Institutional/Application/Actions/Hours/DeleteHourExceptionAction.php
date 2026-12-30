<?php

declare(strict_types=1);

namespace App\Domains\Institutional\Application\Actions\Hours;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Institutional\Application\Actions\Profile\LockProfileOwnerAction;
use App\Domains\Institutional\Domain\Models\HourException;
use App\Support\Exceptions\ResourceNotAvailable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;

/**
 * Exclui uma exceção de horário. A exclusão é auditada com o conteúdo que existia, no nó da exceção, e a unidade volta
 * a seguir o horário semanal.
 */
final readonly class DeleteHourExceptionAction
{
    public function __construct(
        private LockProfileOwnerAction $lockOwner,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ModelNotFoundException
     * @throws ResourceNotAvailable
     */
    public function execute(HourException $exception): void
    {
        AuditLog::transaction(function () use ($exception): void {
            $owner = $exception->owner();

            Gate::authorize('account.institutional.update', $owner->node());

            $this->lockOwner->execute($owner);

            HourException::where('account_id', $exception->account_id)
                ->where('company_id', $exception->company_id)
                ->lockForUpdate()
                ->findOrFail($exception->id)
                ->delete();
        });
    }
}
