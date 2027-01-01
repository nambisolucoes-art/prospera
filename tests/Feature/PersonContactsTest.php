<?php

namespace Tests\Feature;

use App\Domains\Access\Domain\Models\Permission;
use App\Domains\Access\Domain\Models\Role;
use App\Domains\Audit\Domain\Models\AuditRecord;
use App\Domains\Customers\Domain\Models\Customer;
use App\Domains\Organization\Domain\Models\Company;
use App\Domains\People\Domain\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsCommercialScenario;
use Tests\TestCase;

/**
 * Lista de contatos da Pessoa, editada pela ficha comercial de Clientes (E07).
 */
class PersonContactsTest extends TestCase
{
    use BuildsCommercialScenario;
    use RefreshDatabase;

    /** @var array<int, Company> */
    private array $companies = [];

    private function owner(string $company = 'Empresa de contatos', string $root = '11222333'): User
    {
        $account = $this->account('Conta de contatos');
        $this->companies[$account->id] = $this->company($account, $company, $root);

        return $this->administrator($account);
    }

    private function customers(User $owner): string
    {
        return '/conta/empresa/'.$this->companies[$this->accountId($owner)]->code.'/clientes';
    }

    /**
     * A Pessoa do próprio administrador vira cliente: os contatos centrais nunca alteram o login.
     */
    private function ownerAsCustomer(User $owner): string
    {
        $this->actingAs($owner)
            ->postJson($this->customers($owner), ['person_id' => $this->membership($owner)->person_id])
            ->assertNoContent();

        $relation = Customer::where('person_id', $this->membership($owner)->person_id)->sole();

        return $this->customers($owner).'/'.$relation->id;
    }

    public function test_contacts_are_normalized_exposed_and_audited(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->postJson($this->customers($owner), [
            'name' => 'Contato com lista',
            'contacts' => [
                ['type' => 'billing_whatsapp', 'name' => ' Financeiro ', 'value' => '(71) 99999-1234', 'active' => '1'],
                ['type' => 'email', 'name' => 'Antigo', 'value' => 'antigo@example.test', 'active' => '0'],
                ['type' => 'billing_email', 'name' => 'Cobrança', 'value' => ' Cobranca@Example.Test ', 'active' => '1'],
            ],
        ])->assertNoContent();

        $person = Person::where('name', 'Contato com lista')->sole();
        $expected = [
            ['type' => 'billing_whatsapp', 'name' => 'Financeiro', 'value' => '71999991234', 'active' => true],
            ['type' => 'email', 'name' => 'Antigo', 'value' => 'antigo@example.test', 'active' => false],
            ['type' => 'billing_email', 'name' => 'Cobrança', 'value' => 'cobranca@example.test', 'active' => true],
        ];

        $this->assertSame($expected, $person->contacts);
        $this->assertSame('cobranca@example.test', $person->email, 'A busca usa o primeiro e-mail ativo.');

        $this->getJson($this->customers($owner).'/'.$person->customers()->sole()->id.'/visualizar')
            ->assertOk()
            ->assertJsonPath('contacts', $expected);

        $event = AuditRecord::where('entity_type', 'person')->where('entity_id', $person->id)->sole();

        $this->assertSame($expected, $event->changes['contacts']['after']);
        $this->assertSame($owner->id, $event->actor_id);
        $this->assertSame($this->accountId($owner), $event->account_id);

        $this->getJson('/conta/auditoria/'.$event->id.'/visualizar')->assertOk()->assertJsonFragment([
            'label' => 'Contatos',
            'before' => null,
            'after' => [
                'WhatsApp de cobrança (Financeiro): (71) 99999-1234',
                'E-mail (Antigo): antigo@example.test, inativo',
                'E-mail de cobrança (Cobrança): cobranca@example.test',
            ],
        ]);
    }

    public function test_contacts_can_be_preserved_or_cleared_without_changing_login_or_primary_fields(): void
    {
        $owner = $this->owner();
        $url = $this->ownerAsCustomer($owner);
        $payload = ['contacts' => $this->contacts(phone: '7133334444', email: 'adicional@example.test')];

        $this->patchJson($url, $payload)->assertNoContent();

        $count = AuditRecord::count();

        $this->patchJson($url, $payload)->assertNoContent();

        $this->assertSame($count, AuditRecord::count());

        // A lista ausente no envio mantém os valores atuais.
        $this->patchJson($url, ['website' => 'https://example.test'])->assertNoContent();

        $this->assertSame($payload['contacts'], $this->membership($owner)->person()->firstOrFail()->contacts);

        // A tabela vazia do formulário chega como texto vazio.
        $this->patchJson($url, ['contacts' => ''])->assertNoContent();

        $person = $this->membership($owner)->person()->firstOrFail();

        $this->assertSame([], $person->contacts);
        $this->assertNull($person->email);
        $this->assertSame($owner->email, $owner->fresh()->email);
    }

    public function test_invalid_lists_do_not_change_person_or_audit_and_other_accounts_are_isolated(): void
    {
        $owner = $this->owner();
        $other = $this->owner('Empresa da outra conta', '99888777');
        $otherUrl = $this->ownerAsCustomer($other);
        $url = $this->ownerAsCustomer($owner);
        $count = AuditRecord::count();
        $base = ['name' => 'Nome não deve mudar'];

        $this->patchJson($url, [...$base, 'contacts' => [
            ['type' => 'email', 'name' => 'E-mail', 'value' => 'inválido'],
            ['type' => 'phone', 'name' => 'Telefone', 'value' => '123'],
            ['type' => 'fax', 'name' => '', 'value' => ''],
        ]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'contacts.0.value' => 'Informe um e-mail válido.',
                'contacts.1.value' => 'Informe o número com DDD e 10 ou 11 dígitos.',
                'contacts.2.type' => 'Selecione um tipo de contato válido.',
                'contacts.2.name' => 'O nome é obrigatório.',
                'contacts.2.value' => 'A descrição é obrigatória.',
            ]);
        $this->patchJson($url, [...$base, 'contacts' => 'não é lista'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('contacts');
        $this->patchJson($url, [...$base, 'contacts' => array_fill(0, 51, $this->contacts(phone: '71999991234')[0])])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['contacts' => 'Adicione até 50 contatos.']);

        // A relação de outra conta não é encontrada pela empresa desta conta nem pela dela.
        $relation = Customer::where('account_id', $this->accountId($other))->sole();

        $this->patchJson($this->customers($owner).'/'.$relation->id, ['contacts' => $this->contacts(phone: '71999991234')])
            ->assertNotFound();
        $this->patchJson($otherUrl, ['contacts' => $this->contacts(phone: '71999991234')])->assertNotFound();

        $this->assertSame($count, AuditRecord::count());
        $this->assertSame($owner->name, $this->membership($owner)->person()->firstOrFail()->name);
        $this->assertSame(
            $this->contacts(email: $owner->email),
            $this->membership($owner)->person()->firstOrFail()->contacts,
        );
        $this->assertSame(
            $this->contacts(email: $other->email),
            $this->membership($other)->person()->firstOrFail()->contacts,
        );
    }

    public function test_inspection_keeps_real_actor_for_contacts_and_read_only_blocks_changes(): void
    {
        $owner = $this->owner();
        $url = $this->ownerAsCustomer($owner);
        $platform = User::factory()->create(['is_saas_admin' => true]);

        $this->actingAs($platform)
            ->postJson('/saas/contas/'.$this->accountId($owner).'/inspecao', ['user_id' => $owner->id, 'mode' => 'edit'])
            ->assertOk();

        $this->patchJson($url, ['contacts' => $this->contacts(email: 'inspecao@example.test')])->assertNoContent();

        $event = AuditRecord::where('entity_type', 'person')
            ->where('entity_id', $this->membership($owner)->person_id)
            ->where('event', 'updated')
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($platform->id, $event->actor_id);
        $this->assertSame($owner->id, $event->represented_user_id);
        $this->assertSame($this->accountId($owner), $event->account_id);

        $this->postJson('/inspecao/encerrar')->assertOk();

        $this->actingAs($platform)
            ->postJson('/saas/contas/'.$this->accountId($owner).'/inspecao', ['user_id' => $owner->id, 'mode' => 'read-only'])
            ->assertOk();

        $count = AuditRecord::count();

        $this->patchJson($url, ['contacts' => []])->assertForbidden();

        $this->assertSame('inspecao@example.test', $this->membership($owner)->person()->firstOrFail()->email);
        $this->assertSame($count, AuditRecord::count());
    }

    public function test_empty_contact_lists_do_not_add_empty_changes_to_creation_history(): void
    {
        $owner = $this->owner();

        $this->actingAs($owner)->postJson($this->customers($owner), [
            'name' => 'Sem contatos',
            'contacts' => '',
        ])->assertNoContent();

        $person = Person::where('name', 'Sem contatos')->sole();
        $event = AuditRecord::where('entity_type', 'person')->where('entity_id', $person->id)->sole();

        $this->assertArrayNotHasKey('contacts', $event->changes);
    }

    public function test_people_editor_can_change_contacts_without_user_management_permission(): void
    {
        $owner = $this->owner();
        $url = $this->ownerAsCustomer($owner);
        $role = Role::create(['account_id' => $this->accountId($owner), 'name' => 'Editor de contatos']);
        $role->permissions()->sync(Permission::whereIn('slug', [
            'account.customers.update',
            'account.people.view',
            'account.people.update',
        ])->pluck('id'));
        $editor = User::factory()->forAccount($this->accountId($owner), $role)->create();

        $this->actingAs($editor)->patchJson($url, ['contacts' => $this->contacts(email: 'contato@example.test')])->assertNoContent();

        $this->assertSame($owner->email, $owner->fresh()->email);
        $this->assertSame('contato@example.test', $this->membership($owner)->person()->firstOrFail()->email);
    }
}
