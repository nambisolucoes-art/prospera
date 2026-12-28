<?php

declare(strict_types=1);

namespace App\Domains\Acessos\Application\Context;

use App\Domains\Acessos\Application\Queries\Memberships\ListIdentitySelfSlugsQuery;
use App\Domains\Acessos\Application\Queries\Memberships\ListMembershipRoleAssignmentsQuery;
use App\Domains\Acessos\Application\Queries\Memberships\ListRolesPermissionSlugsQuery;
use App\Domains\Acessos\Application\Queries\Permissions\ListGlobalPermissionSlugsQuery;
use App\Domains\Acessos\Domain\Models\RoleAssignment;
use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Acessos\Domain\ValueObjects\AuthorizedNodes;
use App\Models\User;

final class EffectivePermissions
{
    /** @var array<string, array<string, AuthorizedNodes>> */
    private array $permissions = [];

    /** @var array<string,bool> */
    private array $checks = [];

    /** @var array<string, AuthorizedNodes> */
    private array $navigable = [];

    public function __construct(
        private readonly AccountContext $accounts,
        private readonly ListGlobalPermissionSlugsQuery $listGlobalPermissionSlugs,
        private readonly ListIdentitySelfSlugsQuery $listIdentitySelfSlugs,
        private readonly ListMembershipRoleAssignmentsQuery $listMembershipRoleAssignments,
        private readonly ListRolesPermissionSlugsQuery $listRolesPermissionSlugs,
    ) {}

    public function allows(User $user, string $ability, ?AccessNode $node = null): bool
    {
        $nodes = $this->nodesFor($user, $ability);

        if ($node === null) {
            // Autorizações sem alvo explícito continuam reservadas às atribuições de conta.
            return $nodes->tenant;
        }

        if ($node->accountId !== $this->accounts->linkedId($user)) {
            return false;
        }

        if (! $user->access_enabled) {
            return false;
        }

        $key = implode(':', [
            $user->id,
            $node->accountId,
            $node->type,
            $node->companyId,
            $node->establishmentId,
            $ability,
        ]);
        $targets = config('permissions.targets', [])[$ability] ?? [];

        return $this->checks[$key] ??= in_array($node->type, $targets, true) && $nodes->covers($node);
    }

    public function canDelegate(User $user, string $ability, AccessNode $node): bool
    {
        return $node->accountId === $this->accounts->linkedId($user)
            && $this->nodesFor($user, $ability)->covers($node)
            && $node->acceptsPermission($ability);
    }

    public function nodesFor(User $user, string $ability): AuthorizedNodes
    {
        return $this->indexFor($user)[$ability] ?? new AuthorizedNodes;
    }

    /** @return list<string> */
    public function slugsFor(User $user): array
    {
        return array_keys(array_filter(
            $this->indexFor($user),
            fn (AuthorizedNodes $nodes): bool => $nodes->tenant,
        ));
    }

    /** @return list<string> */
    public function visibleSlugsFor(User $user): array
    {
        $slugs = $this->slugsFor($user);

        foreach ([
            'account.audit.list',
            'account.employees.list',
            'account.employees.view',
            'account.employees.assign',
            'account.institutional.view',
            'account.institutional.update',
            'account.institutional.publish',
            'account.media.list',
            'account.media.create',
            'account.media.update',
            'account.media.delete',
            'account.companies.list',
            'account.establishments.list',
            'account.users.list',
            'account.users.create',
            'account.people.view',
            'account.people.create',
            'account.people.update',
            'account.roles.list',
            'account.roles.view',
            'account.tags.list',
            'account.tags.view',
        ] as $ability) {
            if (! $this->nodesFor($user, $ability)->isEmpty()) {
                $slugs[] = $ability;
            }
        }

        // Alvo company (E07): atribuição de estabelecimento não cobre a relação comercial.
        foreach ([
            'account.customers.list',
            'account.customers.view',
            'account.customers.create',
            'account.customers.update',
            'account.customers.activate',
            'account.customers.deactivate',
            'account.suppliers.list',
            'account.suppliers.view',
            'account.suppliers.create',
            'account.suppliers.update',
            'account.suppliers.activate',
            'account.suppliers.deactivate',
            'account.employees.create',
            'account.employees.update',
            'account.employees.activate',
            'account.employees.deactivate',
            'account.items.list',
            'account.financial-registry.list',
            'account.departments.list',
            'account.departments.view',
            'account.departments.create',
            'account.departments.update',
            'account.departments.activate',
            'account.departments.deactivate',
            'account.job-titles.list',
            'account.job-titles.view',
            'account.job-titles.create',
            'account.job-titles.update',
            'account.job-titles.activate',
            'account.job-titles.deactivate',
        ] as $ability) {
            $nodes = $this->nodesFor($user, $ability);

            if ($nodes->tenant || $nodes->companies !== []) {
                $slugs[] = $ability;
            }
        }

        return array_values(array_unique($slugs));
    }

    /**
     * Nós cobertos por alguma atribuição válida do vínculo ativo: é o acesso ao contexto (E06).
     * Não concede permissão de operação; usa as atribuições já carregadas, sem consulta extra.
     */
    public function navigableNodes(User $user): AuthorizedNodes
    {
        $this->indexFor($user);

        return $this->navigable[$this->keyFor($user)] ?? new AuthorizedNodes;
    }

    public function forget(): void
    {
        $this->permissions = [];
        $this->checks = [];
        $this->navigable = [];
    }

    private function keyFor(User $user): string
    {
        return implode(':', [$user->id, $this->accounts->linkedId($user), (int) $user->is_saas_admin]);
    }

    /** @return array<string, AuthorizedNodes> */
    private function indexFor(User $user): array
    {
        if (! $user->access_enabled) {
            return [];
        }

        $accountId = $this->accounts->linkedId($user);
        $key = $this->keyFor($user);

        return $this->permissions[$key] ??= match (true) {
            $user->is_saas_admin => array_fill_keys($this->listGlobalPermissionSlugs->execute(['platform', 'self']), new AuthorizedNodes(true)),
            $accountId === null => array_fill_keys($this->identitySlugs($user->id), new AuthorizedNodes(true)),
            default => $this->resolveMembership($key, $user->id, $accountId),
        };
    }

    /**
     * Fora de uma conta (perfil, segurança, ajuda), valem as permissões self concedidas pelos vínculos
     * ativos da identidade, sem escolher uma conta. Uma identidade sem vínculo mantém as permissões self.
     *
     * @return list<string>
     */
    private function identitySlugs(int $userId): array
    {
        return $this->listIdentitySelfSlugs->execute($userId) ?? array_values($this->listGlobalPermissionSlugs->execute(['self']));
    }

    /** @return array<string, AuthorizedNodes> */
    private function resolveMembership(string $key, int $userId, int $accountId): array
    {
        $assignments = $this->listMembershipRoleAssignments->execute($userId, $accountId);
        $roles = array_values($assignments
            ->map(fn (RoleAssignment $assignment): int => $assignment->role_id)
            ->unique()
            ->all());
        $permissions = $this->listRolesPermissionSlugs->execute($roles, $accountId);
        $coverage = [];
        $navigable = ['tenant' => false, 'companies' => [], 'establishments' => []];

        foreach ($assignments as $assignment) {
            if ($assignment->scope === 'tenant') {
                $navigable['tenant'] = true;
            } elseif ($assignment->company_id !== null && $assignment->scope === 'company') {
                $navigable['companies'][$assignment->company_id] = $assignment->company_id;
            } elseif ($assignment->establishment_id !== null) {
                $navigable['establishments'][$assignment->establishment_id] = $assignment->establishment_id;
            }

            foreach ($permissions[$assignment->role_id] ?? [] as $slug => $_) {
                if ($assignment->scope === 'tenant' || str_starts_with($slug, 'self.')) {
                    $coverage[$slug]['tenant'] = true;
                } elseif ($assignment->company_id !== null && $assignment->scope === 'company') {
                    $coverage[$slug]['companies'][$assignment->company_id] = $assignment->company_id;
                } elseif ($assignment->establishment_id !== null) {
                    $coverage[$slug]['establishments'][$assignment->establishment_id] = $assignment->establishment_id;
                }
            }
        }

        $this->navigable[$key] = new AuthorizedNodes(
            tenant: $navigable['tenant'],
            companies: array_values($navigable['companies']),
            establishments: array_values($navigable['establishments']),
        );

        $index = [];

        foreach ($coverage as $slug => $nodes) {
            $index[$slug] = new AuthorizedNodes(
                tenant: $nodes['tenant'] ?? false,
                companies: array_values($nodes['companies'] ?? []),
                establishments: array_values($nodes['establishments'] ?? []),
            );
        }

        return $index;
    }
}
