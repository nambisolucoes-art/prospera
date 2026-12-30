<?php

declare(strict_types=1);

namespace App\Domains\Institutional\Application\Actions\Profile;

use App\Domains\Audit\Application\Actions\AuditContext;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Institutional\Application\Context\ProfileResolver;
use App\Domains\Institutional\Application\Data\Profile\UpdateProfileSectionData;
use App\Domains\Institutional\Application\Queries\Profile\FindProfileLogoQuery;
use App\Domains\Institutional\Domain\DTOs\Profile\UpdateProfileSectionDTO;
use App\Domains\Institutional\Domain\Enums\ProfileSectionType;
use App\Domains\Institutional\Domain\Exceptions\InvalidProfileSection;
use App\Domains\Institutional\Domain\Models\ProfileSection;
use App\Support\Exceptions\ResourceNotAvailable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Gate;

/**
 * Altera uma seção que o dono já gravou. Seção editorial altera só o valor de trabalho: o publicado espera a publicação
 * explícita. Seção operacional grava os dois pares na mesma transação e vale ao salvar (DA2-16). Sem mudança, nada é
 * gravado nem auditado.
 */
final readonly class UpdateProfileSectionAction
{
    public function __construct(
        private LockProfileOwnerAction $lockOwner,
        private ProfileResolver $resolver,
        private AuditContext $audit,
        private FindProfileLogoQuery $findLogo,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws InvalidProfileSection
     * @throws ModelNotFoundException
     * @throws ResourceNotAvailable
     */
    public function execute(UpdateProfileSectionData $data, ProfileSection $section): ProfileSection
    {
        return AuditLog::transaction(function () use ($data, $section): ProfileSection {
            $owner = $section->owner();

            Gate::authorize('account.institutional.update', $owner->node());

            $this->lockOwner->execute($owner);
            if ($data->section === ProfileSectionType::Logo && isset($data->value['media_id'])) {
                Gate::authorize('account.media.list', $owner->node());
                $this->findLogo->execute($owner, $data->value['media_id']);
            }

            $lockedSection = ProfileSection::where('account_id', $section->account_id)
                ->where('company_id', $section->company_id)
                ->lockForUpdate()
                ->findOrFail($section->id);

            $sectionDTO = new UpdateProfileSectionDTO(
                mode: $data->mode,
                value: $data->value,
            );

            $lockedSection->revise($sectionDTO);

            if ($data->section->isOperational()) {
                $userId = $this->audit->actorId ?? (int) auth()->id();
                $lockedSection->revisePublished($sectionDTO, $userId);
            }

            if ($lockedSection->isDirty()) {
                $lockedSection->saveOrFail();
            }

            $this->resolver->forget($owner);

            return $lockedSection;
        });
    }
}
