<?php

declare(strict_types=1);

namespace App\Domains\Users\Application\Actions;

use App\Domains\Access\Application\Actions\AssertRoleAssignableAction;
use App\Domains\Access\Application\Actions\DefaultRolesAction;
use App\Domains\Access\Application\Actions\RegisterAccountMembershipAction;
use App\Domains\Access\Application\Context\EffectivePermissions;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\People\Domain\Models\Person;
use App\Domains\Platform\Domain\Models\Client;
use App\Domains\Users\Application\Data\CreateUserData;
use App\Domains\Users\Application\Queries\UserEmailExistsQuery;
use App\Domains\Users\Domain\DTOs\UserIdentityDTO;
use App\Domains\Users\Domain\Enums\PasswordSetup;
use App\Domains\Users\Domain\Enums\UserRole;
use App\Domains\Users\Domain\Exceptions\IdentityCreationUnavailable;
use App\Models\User;
use App\Support\Exceptions\OperationNotAllowed;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final readonly class CreateUserAction
{
    public function __construct(
        private UserEmailExistsQuery $emailExists,
        private AssertRoleAssignableAction $assertAssignable,
        private DefaultRolesAction $defaultRoles,
        private RegisterAccountMembershipAction $registerMembership,
        private EffectivePermissions $permissions,
    ) {}

    public function execute(
        #[\SensitiveParameter] CreateUserData $data,
        UserRole $role,
        ?Client $account = null,
        ?Person $person = null,
        ?int $roleId = null,
        ?AccessNode $node = null,
    ): User {
        return AuditLog::transaction(function () use ($data, $role, $account, $person, $roleId, $node): User {
            if ($role->requiresAccount() !== ($account !== null) || ($node === null) !== ($roleId === null)) {
                throw new InvalidArgumentException('O contexto da conta não corresponde ao papel do usuário.');
            }

            $assignedRole = null;

            if ($node !== null) {
                if (! ($account?->id === $node->accountId && $roleId !== null)) {
                    throw new OperationNotAllowed;
                }
                Client::whereKey($node->accountId)->lockForUpdate()->firstOrFail();
                $this->permissions->forget();
                Gate::authorize('account.users.create', $node);
                $assignedRole = $this->assertAssignable->execute($node->accountId, $roleId, $node);
            }

            if ($this->emailExists->execute($data->email)) {
                if ($node !== null) {
                    throw new IdentityCreationUnavailable;
                }

                throw ValidationException::withMessages([
                    'email' => 'Não foi possível criar o acesso com os dados informados.',
                ]);
            }

            $password = $data->setup === PasswordSetup::Invite ? Str::random(48) : $data->password;

            if ($password === null || $password === '') {
                throw ValidationException::withMessages(['password' => 'Informe a senha inicial.']);
            }

            $identityDTO = new UserIdentityDTO(
                name: $data->name,
                email: $data->email,
            );

            $user = new User(['password' => $password]);
            $user->applyIdentity($identityDTO);
            $user->provisionFor($account?->id);

            if ($person !== null && ($person->account_id !== $account?->id || $person->user()->exists())) {
                throw ValidationException::withMessages(['person_id' => 'Pessoa indisponível para este acesso.']);
            }

            $user->forceFill([
                'is_saas_admin' => $role === UserRole::PlatformAdministrator,
                'email_verified_at' => now(),
                'password_setup_pending' => $data->setup === PasswordSetup::Invite,
            ]);

            try {
                $user->saveOrFail();
            } catch (UniqueConstraintViolationException) {
                if ($node !== null) {
                    throw new IdentityCreationUnavailable;
                }

                throw ValidationException::withMessages([
                    'email' => 'Não foi possível criar o acesso com os dados informados.',
                ]);
            }

            if ($account !== null) {
                if ($assignedRole === null) {
                    [$administrator, $member] = $this->defaultRoles->execute($account->id);
                    $assignedRole = $role === UserRole::AccountAdministrator ? $administrator : $member;
                }

                $this->registerMembership->execute(
                    $user,
                    $assignedRole,
                    $node ?? AccessNode::tenant($account->id),
                    $person,
                );
            }

            return $user;
        });
    }
}
