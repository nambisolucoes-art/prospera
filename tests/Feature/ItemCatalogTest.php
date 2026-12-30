<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Domain\Models\AuditRecord;
use App\Domains\Items\Domain\Models\Item;
use App\Domains\Items\Domain\Models\ItemFinancialReference;
use App\Domains\Items\Domain\Models\ItemUnit;
use App\Domains\Organization\Domain\Models\Company;
use App\Domains\Platform\Domain\Models\Client;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsCommercialScenario;
use Tests\TestCase;

final class ItemCatalogTest extends TestCase
{
    use BuildsCommercialScenario;
    use RefreshDatabase;

    private Client $tenant;

    private Company $company;

    private User $owner;

    private string $items;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->account();
        $this->company = $this->company($this->tenant, 'Guanambi', '11222333');
        $this->owner = $this->administrator($this->tenant);
        $this->items = $this->url($this->tenant);
        $this->actingAs($this->owner);
        $this->postJson($this->unitsUrl(), ['name' => 'Unidade', 'abbreviation' => 'UN'])
            ->assertOk()
            ->assertJsonPath('unit.label', 'Unidade')
            ->assertJsonPath('unit.value', ItemUnit::where('account_id', $this->tenant->id)->sole()->code);
    }

    public function test_receipt_and_expense_defaults_are_saved_audited_and_removed_independently(): void
    {
        $revenue = $this->reference('plan', 'Receita de consultas');
        $expense = $this->reference('plan', 'Despesa de consultas');
        $service = $this->reference('center', 'Serviços');
        $office = $this->reference('center', 'Administrativo');

        $payload = $this->payload([
            'revenue' => true, 'expense' => true, 'sale_price' => '10,50',
            'revenue_plan_id' => $revenue, 'expense_plan_id' => $expense,
            'revenue_allocation' => [
                ['center_id' => $service, 'percent' => '70.25'], ['center_id' => $office, 'percent' => '29.75'],
            ],
            'expense_allocation' => [['center_id' => $office, 'percent' => '100']],
        ]);
        $this->postJson($this->items, $payload)->assertOk();
        $item = Item::query()->sole();

        $this->getJson($this->items.'/'.$item->id.'/editar')->assertOk()
            ->assertJsonPath('read_only', false)
            ->assertJsonPath('item.sale_price', '10.50')
            ->assertJsonPath('item.revenue_plan_id', $revenue)
            ->assertJsonPath('item.expense_plan_id', $expense)
            ->assertJsonPath('item.revenue_allocation.0.percent', '70.25')
            ->assertJsonPath('item.expense_allocation.0.percent', '100');

        $unit = $this->postJson($this->unitsUrl(), ['name' => 'Caixa', 'abbreviation' => 'CX'])
            ->assertOk()->json('unit.value');
        $this->patchJson($this->items.'/'.$item->id, [
            ...$payload, 'description' => 'Consulta revisada', 'unit' => $unit, 'code' => 'NOVO',
            'sale_price' => '20.50', 'reference_cost' => '15.00', 'active' => false, 'revenue' => false,
        ])->assertOk();

        $this->getJson($this->items.'/'.$item->id.'/visualizar')->assertOk()
            ->assertJsonPath('read_only', true)
            ->assertJsonPath('item.description', 'Consulta revisada')
            ->assertJsonPath('item.unit', $unit)
            ->assertJsonPath('item.code', 'NOVO')
            ->assertJsonPath('item.sale_price', '20.50')
            ->assertJsonPath('item.reference_cost', '15.00')
            ->assertJsonPath('item.active', false)
            ->assertJsonPath('item.revenue_plan_id', null)
            ->assertJsonCount(0, 'item.revenue_allocation')
            ->assertJsonPath('item.expense_plan_id', $expense)
            ->assertJsonCount(1, 'item.expense_allocation');

        $event = AuditRecord::where('entity_type', 'item')->where('event', 'updated')->sole();
        $this->assertSame($this->tenant->id, $event->account_id);
        $this->assertSame($this->owner->id, $event->actor_id);
        $this->assertNull($event->company_id);
        $this->assertNull($event->establishment_id);
        $this->assertSame([], $event->changes['revenue_allocation']['after']);
        $this->assertArrayNotHasKey('expense_allocation', $event->changes);
    }

    public function test_invalid_rates_and_foreign_references_leave_no_item(): void
    {
        $center = $this->reference('center', 'Geral');
        $otherCenter = $this->reference('center', 'Operações');
        $rate = ['center_id' => $center, 'percent' => '50'];
        $payload = $this->payload(['revenue' => true]);

        $this->postJson($this->items, [...$payload, 'revenue_allocation' => [$rate, $rate]])
            ->assertUnprocessable()->assertJsonValidationErrors('revenue_allocation');
        $this->postJson($this->items, [...$payload, 'revenue_allocation' => [$rate]])
            ->assertUnprocessable()->assertJsonValidationErrors('revenue_allocation');
        $this->postJson($this->items, [...$payload, 'revenue_allocation' => [[...$rate, 'percent' => '100.01']]])
            ->assertUnprocessable()->assertJsonValidationErrors('revenue_allocation.0.percent');
        $this->postJson($this->items, [...$payload, 'revenue_allocation' => [
            ['center_id' => $center, 'percent' => '99'], ['center_id' => $otherCenter, 'percent' => '2'],
        ]])->assertUnprocessable()->assertJsonValidationErrors('revenue_allocation');
        $this->postJson($this->items, [...$payload, 'revenue_plan_id' => $center])
            ->assertUnprocessable()->assertJsonValidationErrors('financial');

        $other = $this->account('Outra conta');
        $this->actingAs($this->administrator($other));
        $foreign = $this->reference('plan', 'Plano de outra conta', $this->url($other));
        $this->actingAs($this->owner);
        $this->postJson($this->items, [...$payload, 'revenue_plan_id' => $foreign])
            ->assertUnprocessable()->assertJsonValidationErrors('financial');

        $this->assertDatabaseEmpty('items');
        $this->assertDatabaseMissing('audit_records', ['entity_type' => 'item']);
    }

    public function test_catalog_is_unique_per_account_and_other_accounts_cannot_access_items(): void
    {
        $this->company($this->tenant, 'Brumado', '44555666');
        $this->postJson($this->items, $this->payload(['code' => 'ABC']))->assertOk()
            ->assertJsonMissingPath('page_route');
        $item = Item::query()->sole();
        $this->postJson($this->items, $this->payload(['code' => 'ABC']))
            ->assertUnprocessable()->assertJsonValidationErrors('code');

        $this->get($this->items)->assertOk()->assertViewIs('app');
        $this->get($this->items.'/')->assertOk()->assertViewIs('app');
        $this->get($this->items.'/cadastro')->assertNotFound();
        $this->getJson($this->items.'/')->assertOk()
            ->assertJsonPath('page_route', 'account.items.index')
            ->assertJsonPath('items.total', 1);
        $this->getJson($this->items.'?search=ABC&sort=code-desc&per_page=10')->assertOk()
            ->assertJsonPath('page_route', 'account.items.index')
            ->assertJsonPath('items.total', 1)
            ->assertJsonPath('items.per_page', 10)
            ->assertJsonPath('items.data.0.code', 'ABC')
            ->assertJsonMissingPath('items.data.0.company_id');
        $this->getJson($this->items.'/buscar-compartilhados?search=Consulta')->assertNotFound();
        $this->getJson('/contas/'.$this->tenant->code.'/empresa/'.$this->company->code.'/itens')->assertNotFound();

        $another = $this->account('Conta independente');
        $foreign = $this->url($another);
        $this->actingAs($this->administrator($another));
        $this->getJson($foreign)->assertOk()->assertJsonPath('items.total', 0);
        $this->getJson($foreign.'/cadastrar')->assertOk()->assertJsonPath('units', []);
        $this->getJson($this->items.'/cadastrar')->assertNotFound();
        $this->getJson($foreign.'/'.$item->id.'/visualizar')->assertNotFound();
        $this->patchJson($foreign.'/'.$item->id.'/inativar')->assertNotFound();
        $this->getJson($this->items)->assertNotFound();
    }

    public function test_permissions_separate_tenant_catalog_access_and_status(): void
    {
        $this->postJson($this->items, $this->payload())->assertOk();
        $item = Item::query()->sole();
        $role = $this->role($this->tenant, 'Operador de catálogo', ['account.items.list', 'account.items.update']);
        $this->actingAs($this->operator($this->tenant, [[$role, AccessNode::tenant($this->tenant->id)]]));

        $this->getJson($this->items)->assertOk()
            ->assertJsonPath('items.total', 1)
            ->assertJsonMissingPath('create_form');
        $this->getJson($this->items.'/cadastrar')->assertForbidden();
        $this->getJson($this->items.'/'.$item->id.'/visualizar')->assertForbidden();
        $this->getJson($this->items.'/'.$item->id.'/editar')->assertOk()
            ->assertJsonMissingPath('page_route')
            ->assertJsonPath('can_create_unit', false)
            ->assertJsonPath('can_create_financial_reference', false);
        $this->patchJson($this->items.'/'.$item->id, $this->payload(['description' => 'Descrição nova']))->assertOk();
        $this->patchJson($this->items.'/'.$item->id, $this->payload(['active' => false]))->assertForbidden();
        $this->patchJson($this->items.'/'.$item->id.'/inativar')->assertForbidden();

        $this->actingAs($this->operator($this->tenant, [[
            $role, AccessNode::company($this->tenant->id, $this->company->id),
        ]]))->getJson($this->items)->assertForbidden();

        $this->actingAs($this->owner)->patchJson($this->items.'/'.$item->id.'/inativar')->assertOk();
        $this->getJson($this->items.'?status=active')->assertOk()->assertJsonPath('items.total', 0);
        $this->getJson($this->items.'?status=inactive')->assertOk()->assertJsonPath('items.total', 1);
    }

    public function test_synthetic_entries_group_analytical_entries_and_units_keep_their_identity(): void
    {
        $base = substr($this->items, 0, -strlen('/itens')).'/plano-de-contas';
        $this->postJson($base, ['name' => 'Operações', 'analytical' => false])->assertOk();
        $parent = ItemFinancialReference::where('name', 'Operações')->sole();
        $response = $this->postJson($base, ['name' => 'Consultas', 'analytical' => true, 'parent_id' => $parent->id])
            ->assertOk();
        $response->assertJsonPath('reference', [
            'id' => ItemFinancialReference::where('name', 'Consultas')->sole()->id,
            'name' => 'Consultas', 'kind' => 'plan',
        ]);
        $leaf = ItemFinancialReference::where('name', 'Consultas')->sole();
        $this->getJson($base.'/registros?parent='.$parent->id)->assertOk()->assertJsonPath('data.0.id', $leaf->id);
        $this->patchJson($base.'/'.$parent->id, ['name' => 'Operações', 'analytical' => true])->assertUnprocessable();
        $this->postJson($base, ['name' => 'Indevido', 'analytical' => true, 'parent_id' => $leaf->id])
            ->assertUnprocessable();

        $this->postJson($this->items, $this->payload(['revenue' => true, 'revenue_plan_id' => $parent->id]))
            ->assertUnprocessable();
        $unit = ItemUnit::where('account_id', $this->tenant->id)->sole();

        $this->getJson($this->items)->assertOk()->assertJsonMissingPath('create_form');
        $this->getJson($this->items.'/cadastrar')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonMissingPath('page_route')
            ->assertJsonPath('units.0.value', $unit->code)
            ->assertJsonPath('can_create_unit', true)
            ->assertJsonPath('can_create_financial_reference', true)
            ->assertJsonCount(1, 'references')
            ->assertJsonPath('references.0.id', $leaf->id);
        $this->postJson($this->items, $this->payload([
            'revenue' => true, 'expense' => true, 'revenue_plan_id' => $leaf->id, 'expense_plan_id' => $leaf->id,
        ]))->assertOk();

        $this->patchJson($this->unitsUrl().'/'.$unit->id, ['name' => 'Peça', 'abbreviation' => 'PC'])->assertOk();
        $this->getJson($this->items.'/cadastrar')->assertOk()->assertJsonPath('units.0.label', 'Peça');
        $this->getJson($this->items)->assertOk()->assertJsonPath('items.data.0.unit', 'PC');
        $this->deleteJson($this->unitsUrl().'/'.$unit->id)->assertUnprocessable();
        $this->deleteJson($base.'/'.$leaf->id)->assertUnprocessable();
    }

    /** @param array<string,mixed> $changes
     * @return array<string,mixed>
     */
    private function payload(array $changes = []): array
    {
        return [...[
            'description' => 'Consulta SPC',
            'unit' => ItemUnit::where('account_id', $this->tenant->id)->sole()->code,
            'sale_price' => '10.00',
            'reference_cost' => '5.00',
            'revenue' => false, 'expense' => false, 'active' => true,
        ], ...$changes];
    }

    private function reference(string $kind, string $name, ?string $items = null): int
    {
        $base = substr($items ?? $this->items, 0, -strlen('/itens'));
        $segment = $kind === 'plan' ? 'plano-de-contas' : 'centros-de-custo';
        $this->postJson($base.'/'.$segment, ['name' => $name, 'analytical' => true])->assertOk();

        return ItemFinancialReference::where('name', $name)->sole()->id;
    }

    private function unitsUrl(): string
    {
        return '/contas/'.$this->tenant->code.'/unidades-de-medida';
    }

    private function url(Client $tenant): string
    {
        return '/contas/'.$tenant->code.'/itens';
    }
}
