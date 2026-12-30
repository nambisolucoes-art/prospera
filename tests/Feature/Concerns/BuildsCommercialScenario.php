<?php

namespace Tests\Feature\Concerns;

use App\Domains\Access\Domain\Models\Permission;
use App\Domains\Access\Domain\Models\Role;
use App\Domains\Access\Domain\Models\RoleAssignment;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Organization\Application\Actions\Companies\CreateCompanyAction;
use App\Domains\Organization\Application\Actions\Establishments\CreateEstablishmentAction;
use App\Domains\Organization\Application\Data\Companies\CreateCompanyData;
use App\Domains\Organization\Application\Data\Establishments\CreateEstablishmentData;
use App\Domains\Organization\Domain\Models\Company;
use App\Domains\Organization\Domain\Models\Establishment;
use App\Domains\Platform\Domain\Models\Client;
use App\Models\User;

/**
 * Cenário comercial da E07: conta, empresas, unidades, cargos e operadores com atribuições por nó.
 */
trait BuildsCommercialScenario
{
    protected function account(string $name = 'Grupo Gartan'): Client
    {
        return Client::create(['name' => $name, 'active' => true]);
    }

    protected function company(Client $account, string $name, string $root): Company
    {
        $data = CreateCompanyData::fromInput([
            'name' => $name,
            'person_type' => 'company',
            'document' => $root,
        ], $account->id);

        return app(CreateCompanyAction::class)->execute($data, $account->id);
    }

    protected function unit(Company $company, string $name): Establishment
    {
        $data = CreateEstablishmentData::fromInput(['name' => $name, 'classification' => 'unregistered'], $company);

        return app(CreateEstablishmentAction::class)->execute($data, $company);
    }

    /** @param list<string> $slugs */
    protected function role(Client $account, string $name, array $slugs): Role
    {
        $role = Role::create(['name' => $name, 'account_id' => $account->id]);
        $role->permissions()->attach(Permission::whereIn('slug', $slugs)->pluck('id'));

        return $role;
    }

    protected function administrator(Client $account): User
    {
        return User::factory()->asAccountAdministrator($account->id)->create();
    }

    /**
     * Operador com as atribuições informadas, sem a atribuição inicial de conta da fábrica.
     *
     * @param  list<array{0: Role, 1: AccessNode}>  $assignments
     */
    protected function operator(Client $account, array $assignments): User
    {
        $user = User::factory()->forAccount($account->id)->create();
        $membership = $this->membership($user);
        $membership->assignments()->delete();

        foreach ($assignments as [$role, $node]) {
            RoleAssignment::grant($membership, $role, $node, null)->saveOrFail();
        }

        return $user;
    }

    /** @return list<string> */
    protected function commercialSlugs(string $module): array
    {
        return [
            'account.'.$module.'.list',
            'account.'.$module.'.view',
            'account.'.$module.'.create',
            'account.'.$module.'.activate',
            'account.'.$module.'.deactivate',
        ];
    }

    /** @return list<string> */
    protected function peopleSlugs(): array
    {
        return ['account.people.view', 'account.people.create', 'account.people.update'];
    }
}
