<?php

declare(strict_types=1);

namespace App\Domains\Access\Application\Actions;

use App\Domains\Access\Domain\Models\AccountMembership;
use App\Domains\Access\Domain\Models\Role;
use App\Domains\Access\Domain\Models\RoleAssignment;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditContext;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\People\Domain\DTOs\People\CreatePersonDTO;
use App\Domains\People\Domain\Models\Person;
use App\Domains\Tags\Domain\Models\Tag;
use App\Models\User;

final readonly class RegisterAccountMembershipAction
{
    public function __construct(private AuditContext $audit) {}

    /** $grantedBy identifica quem concedeu o primeiro cargo quando não é o autor da requisição (aceite de convite). */
    public function execute(
        User $user,
        Role $role,
        AccessNode $node,
        ?Person $person = null,
        ?int $grantedBy = null,
    ): AccountMembership {
        return AuditLog::transaction(function () use ($user, $role, $node, $person, $grantedBy): AccountMembership {
            if ($person === null) {
                $data = new CreatePersonDTO(
                    name: $user->name,
                    email: $user->email,
                    phone: null,
                    personType: 'individual',
                    document: null,
                    tradeName: null,
                    stateRegistration: null,
                    municipalRegistration: null,
                    contactName: null,
                    whatsapp: null,
                    website: null,
                    address: null,
                    additionalPhones: [],
                    additionalEmails: [],
                );
                $person = Person::register($data, $node->accountId);
                $person->saveOrFail();
            }

            $membership = AccountMembership::register($user, $node->accountId, $person->id);
            $membership->saveOrFail();

            $grantor = $grantedBy ?? $this->audit->actorId ?? auth()->user()?->id;
            $assignment = RoleAssignment::grant($membership, $role, $node, $grantor);
            $assignment->saveOrFail();

            Tag::supplierTag($node->accountId);
            Tag::customerTag($node->accountId);
            Tag::employeeTag($node->accountId);
            $tag = Tag::userTag($node->accountId);
            $before = $person->tags()->orderBy('tags.id')->pluck('tags.id')->all();
            $person->tags()->syncWithoutDetaching([$tag->id]);
            $after = $person->tags()->orderBy('tags.id')->pluck('tags.id')->all();
            $person->recordAuditFieldChange('tag_ids', $before, $after, 'Etiquetas');

            return $membership;
        });
    }
}
