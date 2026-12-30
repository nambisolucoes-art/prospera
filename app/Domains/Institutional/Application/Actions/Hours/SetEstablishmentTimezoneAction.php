<?php

declare(strict_types=1);

namespace App\Domains\Institutional\Application\Actions\Hours;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Institutional\Application\Actions\Profile\LockProfileOwnerAction;
use App\Domains\Institutional\Application\Data\Hours\SetEstablishmentTimezoneData;
use App\Domains\Institutional\Domain\ValueObjects\ProfileOwner;
use App\Domains\Organization\Domain\Exceptions\InvalidTimezone;
use App\Domains\Organization\Domain\Models\Establishment;
use App\Support\Exceptions\ResourceNotAvailable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

/**
 * Define o fuso IANA do estabelecimento (PD2-08). Autoriza pela permissão de edição do perfil institucional sobre o
 * próprio nó da unidade. Mesmo fuso não grava nem audita.
 */
final readonly class SetEstablishmentTimezoneAction
{
    public function __construct(
        private LockProfileOwnerAction $lockOwner,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws InvalidTimezone
     * @throws ResourceNotAvailable
     */
    public function execute(SetEstablishmentTimezoneData $data, ProfileOwner $owner): Establishment
    {
        return AuditLog::transaction(function () use ($data, $owner): Establishment {
            if (! $owner->isEstablishment()) {
                throw new ResourceNotAvailable;
            }

            Gate::authorize('account.institutional.update', $owner->node());

            $lockedEstablishment = $this->lockOwner->execute($owner);

            $lockedEstablishment->useTimezone($data->timezone);

            if ($lockedEstablishment->isDirty('timezone')) {
                $lockedEstablishment->saveOrFail();
            }

            return $lockedEstablishment;
        });
    }
}
