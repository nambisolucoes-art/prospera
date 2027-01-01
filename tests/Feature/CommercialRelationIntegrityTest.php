<?php

namespace Tests\Feature;

use App\Domains\Audit\Domain\Models\AuditRecord;
use App\Domains\Customers\Domain\Models\Customer;
use App\Domains\Organization\Domain\Models\Company;
use App\Domains\People\Domain\Models\Person;
use App\Domains\Platform\Domain\Models\Client;
use App\Domains\Suppliers\Domain\Models\Supplier;
use App\Domains\Tags\Domain\Models\Tag;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Feature\Concerns\BuildsCommercialScenario;
use Tests\TestCase;

/**
 * E07: Pessoa central da conta e relações comerciais independentes por empresa (itens 1 a 11 e migração).
 */
final class CommercialRelationIntegrityTest extends TestCase
{
    use BuildsCommercialScenario;
    use RefreshDatabase;

    private Client $gartan;

    private Company $roupas;

    private Company $express;

    private Company $gartan3;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gartan = $this->account();
        $this->roupas = $this->company($this->gartan, 'Gartan Roupas', '11222333');
        $this->express = $this->company($this->gartan, 'Gartan Express', '44555666');
        $this->gartan3 = $this->company($this->gartan, 'Gartan 3', '77888999');
        $this->owner = $this->administrator($this->gartan);
    }

    /**
     * Cadastra João pela entrada de Clientes ou Fornecedores (E07), opcionalmente em várias empresas.
     *
     * @param  list<Company>  $others
     */
    private function registerJoao(string $segment, Company $company, array $others = [], ?Person $person = null): Person
    {
        $payload = $person === null
            ? ['name' => 'João da Silva', 'person_type' => 'individual', 'document' => '52998224725']
            : ['person_id' => $person->id];

        $this->actingAs($this->owner)
            ->postJson('/conta/empresa/'.$company->code.'/'.$segment, [
                ...$payload,
                'add_companies' => array_map(fn (Company $other): string => $other->code, $others),
            ])
            ->assertNoContent();

        return $person ?? Person::where('document', '52998224725')->sole();
    }

    private function changeStatus(string $segment, Company $company, int $relationId, string $action): TestResponse
    {
        return $this->actingAs($this->owner)
            ->patchJson('/conta/empresa/'.$company->code.'/'.$segment.'/'.$relationId.'/'.$action);
    }

    public function test_one_central_person_holds_independent_relations_with_each_company(): void
    {
        // Itens 1 a 5: cliente em duas empresas e fornecedor em uma, sempre sobre a mesma Pessoa.
        $joao = $this->registerJoao('clientes', $this->roupas, [$this->express]);
        $this->registerJoao('fornecedores', $this->roupas, person: $joao);

        $this->assertSame(1, Person::where('account_id', $this->gartan->id)->where('document', '52998224725')->count());
        $this->assertSame(
            [$this->roupas->id, $this->express->id],
            $joao->customers()->orderBy('company_id')->pluck('company_id')->all(),
        );
        $this->assertSame([$this->roupas->id], $joao->suppliers()->pluck('company_id')->all());
        $this->assertDatabaseMissing('customers', ['company_id' => $this->gartan3->id]);
        $this->assertDatabaseMissing('suppliers', ['company_id' => $this->express->id]);

        // Cada ficha comercial mostra a mesma identificação central, só na empresa da relação.
        $roupasCustomer = $joao->customers()->where('company_id', $this->roupas->id)->sole();
        $expressCustomer = $joao->customers()->where('company_id', $this->express->id)->sole();

        foreach ([[$this->roupas, $roupasCustomer], [$this->express, $expressCustomer]] as [$company, $relation]) {
            $this->getJson('/conta/empresa/'.$company->code.'/clientes/'.$relation->id.'/visualizar')
                ->assertOk()
                ->assertJsonPath('name', 'João da Silva')
                ->assertJsonPath('document', '52998224725')
                ->assertJsonPath('tags.0.name', 'Cliente');
        }

        $this->getJson('/conta/empresa/'.$this->roupas->code.'/clientes/'.$expressCustomer->id.'/visualizar')
            ->assertNotFound();
    }

    public function test_database_rejects_duplicate_and_cross_tenant_relations(): void
    {
        // Itens 6 e 7: o banco garante a unicidade e o mesmo tenant, independentemente da aplicação.
        $joao = $this->registerJoao('clientes', $this->roupas);
        $customer = Customer::sole();

        try {
            DB::table('customers')->insert([
                'account_id' => $this->gartan->id,
                'company_id' => $this->roupas->id,
                'person_id' => $joao->id,
                'active' => true,
            ]);
            $this->fail('A relação repetida deveria ser recusada.');
        } catch (UniqueConstraintViolationException) {
            $this->assertDatabaseCount('customers', 1);
        }

        $other = $this->account('Outra conta');
        $foreign = $this->company($other, 'Empresa de fora', '12312312');

        foreach ([
            ['company_id' => $foreign->id, 'person_id' => $joao->id, 'account_id' => $this->gartan->id],
            ['company_id' => $foreign->id, 'person_id' => $joao->id, 'account_id' => $other->id],
            ['company_id' => $this->express->id, 'person_id' => $joao->id, 'account_id' => $other->id],
        ] as $row) {
            try {
                DB::table('suppliers')->insert([...$row, 'active' => true]);
                $this->fail('A relação entre tenants diferentes deveria ser recusada.');
            } catch (QueryException) {
                $this->assertDatabaseCount('suppliers', 0);
            }
        }

        // Pela aplicação, repetir o vínculo é recusado e reativar uma relação ativa não gera evento.
        $count = AuditRecord::count();

        $this->actingAs($this->owner)
            ->postJson('/conta/empresa/'.$this->roupas->code.'/clientes', ['person_id' => $joao->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('person_id');

        $this->changeStatus('clientes', $this->roupas, $customer->id, 'ativar')->assertNoContent();

        $this->assertSame($count, AuditRecord::count());
        $this->assertSame($customer->id, Customer::sole()->id);
    }

    public function test_inactivation_and_reactivation_are_independent_per_company_and_role(): void
    {
        // Itens 9 a 11: a relação muda sozinha; pessoa, outras relações, login e vínculo ficam intactos.
        $member = User::factory()->forAccount($this->gartan->id)->create();
        $person = $this->membership($member)->person;
        $identity = $member->only(['email', 'password', 'access_enabled']);

        $this->registerJoao('clientes', $this->roupas, [$this->express], $person);
        $this->registerJoao('fornecedores', $this->roupas, person: $person);

        $roupasCustomer = Customer::where('company_id', $this->roupas->id)->sole();
        $expressCustomer = Customer::where('company_id', $this->express->id)->sole();
        $supplier = Supplier::where('company_id', $this->roupas->id)->sole();

        $this->changeStatus('fornecedores', $this->roupas, $supplier->id, 'inativar')->assertNoContent();
        $this->assertFalse($supplier->fresh()->active);
        $this->assertTrue($roupasCustomer->fresh()->active);
        $this->assertTrue($expressCustomer->fresh()->active);

        $this->changeStatus('clientes', $this->roupas, $roupasCustomer->id, 'inativar')->assertNoContent();
        $this->assertFalse($roupasCustomer->fresh()->active);
        $this->assertTrue($expressCustomer->fresh()->active);

        $this->changeStatus('clientes', $this->roupas, $roupasCustomer->id, 'ativar')->assertNoContent();
        $this->assertTrue($roupasCustomer->fresh()->active);
        $this->assertFalse($supplier->fresh()->active);
        $this->assertDatabaseCount('customers', 2);

        $this->assertSame($identity, $member->fresh()->only(['email', 'password', 'access_enabled']));
        $this->assertSame('active', $this->membership($member)->status);
        $this->assertSame($person->id, $this->membership($member)->person_id);
    }

    public function test_inactive_company_keeps_relations_but_refuses_changes(): void
    {
        $this->registerJoao('clientes', $this->express);
        $customer = Customer::sole();
        $this->express->forceFill(['active' => false])->saveOrFail();

        $count = AuditRecord::count();

        $this->changeStatus('clientes', $this->express, $customer->id, 'inativar')->assertForbidden();

        $this->actingAs($this->owner)
            ->patchJson('/conta/empresa/'.$this->express->code.'/clientes/'.$customer->id, ['active' => '0'])
            ->assertForbidden();

        $this->assertTrue($customer->fresh()->active);
        $this->assertSame($count, AuditRecord::count());

        // Empresa inativa não abre rotas operacionais (E06); a relação fica preservada e volta com a empresa.
        $this->getJson('/conta/empresa/'.$this->express->code.'/clientes/'.$customer->id.'/visualizar')
            ->assertForbidden();

        $this->express->forceFill(['active' => true])->saveOrFail();

        $this->getJson('/conta/empresa/'.$this->express->code.'/clientes/'.$customer->id.'/visualizar')
            ->assertOk()
            ->assertJsonPath('name', 'João da Silva');
        $this->assertTrue($customer->fresh()->active);
    }

    public function test_migration_assigns_the_single_company_and_derives_commercial_tags(): void
    {
        // Remova a referência da etapa posterior à migração histórica exercitada neste teste.
        (require database_path('migrations/2027_01_02_000011_create_corporate_cards.php'))->down();
        (require database_path('migrations/2027_01_02_000010_create_card_clearings.php'))->down();
        (require database_path('migrations/2027_01_02_000008_create_card_terminals_and_receivables.php'))->down();
        (require database_path('migrations/2027_01_02_000005_create_financial_entries.php'))->down();
        (require database_path('migrations/2026_11_21_000002_add_commercial_tags.php'))->down();
        $migration = require database_path('migrations/2026_11_21_000001_add_company_to_commercial_relations.php');
        $account = $this->account('Conta de uma empresa');
        $company = $this->company($account, 'Empresa única', '13131313');
        $this->administrator($account);
        $person = Person::create(['account_id' => $account->id, 'name' => 'Cliente antigo']);
        Customer::create([
            'account_id' => $account->id,
            'company_id' => $company->id,
            'person_id' => $person->id,
            'active' => true,
        ]);
        Supplier::create([
            'account_id' => $account->id,
            'company_id' => $company->id,
            'person_id' => $person->id,
            'active' => false,
        ]);

        // A reversão sem perda regrava a etiqueta da relação ativa e volta ao modelo de uma relação por pessoa.
        $migration->down();
        $this->assertDatabaseHas('person_tag', [
            'person_id' => $person->id,
            'tag_id' => Tag::customerTag($account->id)->id,
        ]);
        $this->assertDatabaseMissing('person_tag', [
            'person_id' => $person->id,
            'tag_id' => Tag::supplierTag($account->id)->id,
        ]);
        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('customers', 'company_id'));

        $migration->up();
        $this->assertSame($company->id, (int) DB::table('customers')->where('person_id', $person->id)->value('company_id'));
        $this->assertSame($company->id, (int) DB::table('suppliers')->where('person_id', $person->id)->value('company_id'));
        $this->assertFalse((bool) DB::table('suppliers')->where('person_id', $person->id)->value('active'));
        $this->assertDatabaseMissing('person_tag', ['person_id' => $person->id]);
        (require database_path('migrations/2026_11_21_000002_add_commercial_tags.php'))->up();
        (require database_path('migrations/2027_01_02_000005_create_financial_entries.php'))->up();
        (require database_path('migrations/2027_01_02_000008_create_card_terminals_and_receivables.php'))->up();
        (require database_path('migrations/2027_01_02_000010_create_card_clearings.php'))->up();
        (require database_path('migrations/2027_01_02_000011_create_corporate_cards.php'))->up();
        $this->artisan('audit:check')->assertSuccessful();
    }

    public function test_migration_never_guesses_a_company_and_down_refuses_to_lose_relations(): void
    {
        // Remova a referência da etapa posterior à migração histórica exercitada neste teste.
        (require database_path('migrations/2027_01_02_000011_create_corporate_cards.php'))->down();
        (require database_path('migrations/2027_01_02_000010_create_card_clearings.php'))->down();
        (require database_path('migrations/2027_01_02_000008_create_card_terminals_and_receivables.php'))->down();
        (require database_path('migrations/2027_01_02_000005_create_financial_entries.php'))->down();
        (require database_path('migrations/2026_11_21_000002_add_commercial_tags.php'))->down();
        $migration = require database_path('migrations/2026_11_21_000001_add_company_to_commercial_relations.php');
        $joao = $this->registerJoao('clientes', $this->roupas, [$this->express]);

        try {
            $migration->down();
            $this->fail('A reversão deveria recusar uma pessoa com relações em duas empresas.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('restaure o backup', $exception->getMessage());
        }

        $this->assertDatabaseCount('customers', 2);

        // Sem a relação repetida, a reversão é aceita; com várias empresas, a reaplicação não escolhe uma delas.
        DB::table('customers')->where('company_id', $this->express->id)->delete();
        $migration->down();

        try {
            $migration->up();
            $this->fail('A migração deveria parar numa conta com várias empresas.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString((string) $this->gartan->id, $exception->getMessage());
            $this->assertStringContainsString('Nenhuma empresa é escolhida automaticamente', $exception->getMessage());
        }

        $this->assertFalse(DB::getSchemaBuilder()->hasColumn('customers', 'company_id'));
        $this->assertSame(1, DB::table('customers')->where('person_id', $joao->id)->count());
    }

    public function test_migration_stops_when_a_commercial_tag_has_no_active_relation(): void
    {
        // Remova a referência da etapa posterior à migração histórica exercitada neste teste.
        (require database_path('migrations/2027_01_02_000011_create_corporate_cards.php'))->down();
        (require database_path('migrations/2027_01_02_000010_create_card_clearings.php'))->down();
        (require database_path('migrations/2027_01_02_000008_create_card_terminals_and_receivables.php'))->down();
        (require database_path('migrations/2027_01_02_000005_create_financial_entries.php'))->down();
        (require database_path('migrations/2026_11_21_000002_add_commercial_tags.php'))->down();
        $migration = require database_path('migrations/2026_11_21_000001_add_company_to_commercial_relations.php');
        $account = $this->account('Conta incoerente');
        $this->company($account, 'Empresa', '14141414');
        $this->administrator($account);
        $migration->down();
        $person = Person::create(['account_id' => $account->id, 'name' => 'Etiqueta sem relação']);
        DB::table('person_tag')->insert([
            'person_id' => $person->id,
            'tag_id' => Tag::supplierTag($account->id)->id,
        ]);

        try {
            $migration->up();
            $this->fail('A etiqueta sem relação deveria interromper a migração.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString((string) $person->id, $exception->getMessage());
        }

        $this->assertDatabaseHas('person_tag', ['person_id' => $person->id]);
    }
}
