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
use Illuminate\Support\Facades\DB;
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
        $expense = $this->reference('plan', 'Despesa de consultas', classification: 'expense');
        $service = $this->reference('center', 'Serviços');
        $office = $this->reference('center', 'Administrativo');
        $this->postJson($this->items, $this->payload(['revenue' => true, 'revenue_plan_id' => $expense]))
            ->assertUnprocessable()->assertJsonValidationErrors('revenue_plan_id');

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
            ->assertUnprocessable()->assertJsonValidationErrors('revenue_plan_id');

        $other = $this->account('Outra conta');
        $this->actingAs($this->administrator($other));
        $foreign = $this->reference('plan', 'Plano de outra conta', $this->url($other));
        $foreignCenter = $this->reference('center', 'Centro de outra conta', $this->url($other));
        $this->actingAs($this->owner);
        $this->postJson($this->items, [...$payload, 'revenue_allocation' => [
            ['center_id' => $foreignCenter, 'percent' => '100'],
        ]])->assertUnprocessable()->assertJsonValidationErrors('revenue_allocation');
        $this->postJson($this->items, [...$payload, 'revenue_plan_id' => $foreign])
            ->assertUnprocessable()->assertJsonValidationErrors('revenue_plan_id');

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

    public function test_accounting_requirements_are_saved_per_account_and_audited(): void
    {
        $settings = '/contas/'.$this->tenant->code.'/configuracoes/contabil';
        $fields = ['plan_required' => true, 'cost_center_required' => false];

        $this->getJson($settings)->assertOk()
            ->assertJsonPath('page_route', 'account.accounting.show')
            ->assertJsonPath('requirements.0.plan_required', false)
            ->assertJsonPath('requirements.0.cost_center_required', false);
        $this->getJson('/contas/'.$this->tenant->code.'/ajuda/configuracao-contabil')->assertOk();
        $this->patchJson($settings.'/items', $fields)->assertOk();
        $this->patchJson($settings.'/items', $fields)->assertOk();
        $this->patchJson($settings.'/desconhecido', $fields)->assertNotFound();
        $this->patchJson($settings.'/items', ['plan_required' => 'sim'])->assertUnprocessable()
            ->assertJsonValidationErrors(['plan_required', 'cost_center_required']);

        $event = AuditRecord::where('entity_type', 'account')->where('event', 'updated')->sole();
        $this->assertSame($this->tenant->id, $event->account_id);
        $this->assertSame($this->owner->id, $event->actor_id);
        $this->assertNull($event->company_id);
        $this->assertNull($event->establishment_id);
        $this->assertTrue($event->changes['accounting_requirements.items.plan_required']['after']);

        $role = $this->role($this->tenant, 'Consulta contábil', ['account.accounting.view']);
        $node = AccessNode::tenant($this->tenant->id);
        $this->actingAs($this->operator($this->tenant, [[$role, $node]]));
        $this->getJson($settings)->assertOk()->assertJsonPath('can_update', false);
        $this->patchJson($settings.'/items', $fields)->assertForbidden();

        $other = $this->account('Outra conta contábil');
        $this->actingAs($this->administrator($other));
        $this->getJson($settings)->assertNotFound();
        $this->patchJson($settings.'/items', $fields)->assertNotFound();
        $this->getJson('/contas/'.$other->code.'/configuracoes/contabil')->assertOk()
            ->assertJsonPath('requirements.0.plan_required', false)
            ->assertJsonPath('requirements.0.cost_center_required', false);
    }

    public function test_accounting_requirements_enforce_each_enabled_side_independently_on_item_writes(): void
    {
        $settings = '/contas/'.$this->tenant->code.'/configuracoes/contabil/items';
        $plan = $this->reference('plan', 'Plano contábil', classification: 'expense');
        $center = $this->reference('center', 'Centro obrigatório');
        $rate = [['center_id' => $center, 'percent' => '100']];

        $this->postJson($this->items, $this->payload())->assertOk();
        $item = $this->items.'/'.Item::query()->sole()->id;

        $this->patchJson($settings, ['plan_required' => true, 'cost_center_required' => false])->assertOk();
        $this->getJson($this->items.'/cadastrar')->assertOk()
            ->assertJsonPath('accounting_requirements.plan_required', true)
            ->assertJsonPath('accounting_requirements.cost_center_required', false);
        $this->patchJson($item, $this->payload())->assertOk();
        $this->postJson($this->items, $this->payload(['expense' => true]))
            ->assertUnprocessable()->assertJsonValidationErrors('expense_plan_id');
        $this->patchJson($item, $this->payload(['expense' => true, 'expense_plan_id' => $plan]))->assertOk();

        $this->patchJson($settings, ['plan_required' => false, 'cost_center_required' => true])->assertOk();
        $this->getJson($item.'/editar')->assertOk()
            ->assertJsonPath('accounting_requirements.plan_required', false)
            ->assertJsonPath('accounting_requirements.cost_center_required', true);
        $this->patchJson($item, $this->payload(['revenue_allocation' => $rate]))->assertOk();
        $this->patchJson($item, $this->payload(['revenue' => true, 'expense' => true, 'revenue_allocation' => $rate]))
            ->assertUnprocessable()->assertJsonValidationErrors('expense_allocation');
        $this->postJson($this->items, $this->payload([
            'code' => 'CENTRO',
            'revenue' => true,
            'revenue_allocation' => $rate,
        ]))->assertOk();

        $this->patchJson($settings, ['plan_required' => false, 'cost_center_required' => false])->assertOk();
        $this->patchJson($item, $this->payload())->assertOk();
    }

    public function test_item_validation_combines_required_fields_from_general_and_enabled_accounting_sections(): void
    {
        $settings = '/contas/'.$this->tenant->code.'/configuracoes/contabil/items';
        $this->patchJson($settings, ['plan_required' => true, 'cost_center_required' => true])->assertOk();

        $this->postJson($this->items, $this->payload())->assertOk();
        $item = $this->items.'/'.Item::query()->sole()->id;
        $payload = $this->payload(['description' => '', 'unit' => '', 'revenue' => '1']);

        $this->postJson($this->items, $payload)->assertUnprocessable()
            ->assertJsonValidationErrors(['description', 'unit', 'revenue_plan_id', 'revenue_allocation'])
            ->assertJsonMissingValidationErrors(['expense_plan_id', 'expense_allocation']);
        $this->patchJson($item, [...$payload, 'expense' => true])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'description', 'unit', 'revenue_plan_id', 'revenue_allocation', 'expense_plan_id', 'expense_allocation',
            ]);

        $this->patchJson($item, $this->payload())->assertOk();
        $this->assertFalse(Item::query()->sole()->revenue);
    }

    public function test_synthetic_entries_group_analytical_entries_and_units_keep_their_identity(): void
    {
        $base = substr($this->items, 0, -strlen('/itens')).'/plano-de-contas';
        $this->postJson($base, ['name' => 'Operações', 'analytical' => false, 'nature' => 'result'])->assertOk();
        $parent = ItemFinancialReference::where('name', 'Operações')->sole();
        $response = $this->postJson($base, [
            'name' => 'Consultas', 'analytical' => true, 'parent_id' => $parent->id,
            'result_classification' => 'revenue',
        ])
            ->assertOk();
        $response->assertJsonPath('reference.name', 'Consultas')
            ->assertJsonPath('reference.kind', 'plan')
            ->assertJsonPath('reference.code', '1.1')
            ->assertJsonPath('reference.result_classification', 'revenue');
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
        ]))->assertUnprocessable()->assertJsonValidationErrors('expense_plan_id');
        $this->postJson($this->items, $this->payload(['revenue' => true, 'revenue_plan_id' => $leaf->id]))->assertOk();

        $this->patchJson($this->unitsUrl().'/'.$unit->id, ['name' => 'Peça', 'abbreviation' => 'PC'])->assertOk();
        $this->getJson($this->items.'/cadastrar')->assertOk()->assertJsonPath('units.0.label', 'Peça');
        $this->getJson($this->items)->assertOk()->assertJsonPath('items.data.0.unit', 'PC');
        $this->deleteJson($this->unitsUrl().'/'.$unit->id)->assertUnprocessable();
        $this->deleteJson($base.'/'.$leaf->id)->assertUnprocessable();
    }

    public function test_plan_hierarchy_inherits_nature_and_rejects_inapplicable_classification(): void
    {
        $base = '/contas/'.$this->tenant->code.'/plano-de-contas';
        $root = $this->postJson($base, ['name' => 'Ativo', 'analytical' => false, 'nature' => 'asset'])
            ->assertOk()->json('reference.id');
        $center = $this->reference('center', 'Centro fora da árvore do plano');
        $this->postJson($base, ['name' => 'Inválida', 'analytical' => true, 'parent_id' => $center])->assertNotFound();
        $parent = $root;
        foreach (['Circulante', 'Disponível', 'Caixa'] as $name) {
            $parent = $this->postJson($base, ['name' => $name, 'analytical' => false, 'parent_id' => $parent])
                ->assertOk()->json('reference.id');
        }
        $leaf = ['name' => 'Fundo fixo', 'analytical' => true, 'parent_id' => $parent];
        $this->postJson($base, [...$leaf, 'nature' => 'liability'])->assertJsonValidationErrors('nature');
        $this->postJson($base, [...$leaf, 'result_classification' => 'revenue'])
            ->assertJsonValidationErrors('result_classification');
        $id = $this->postJson($base, [...$leaf, 'transitory' => true, 'pass_through' => true])
            ->assertOk()->assertJsonPath('reference.code', '1.1.1.1.1')->json('reference.id');
        $this->getJson($base.'/registros?parent='.$parent)->assertOk()
            ->assertJsonPath('data.0.level', 5)->assertJsonPath('data.0.nature', 'asset');
        $this->assertDatabaseHas('item_financial_references', [
            'id' => $id, 'transitory' => true, 'pass_through' => true,
        ]);
        $this->patchJson($base.'/'.$root, ['name' => 'Ativo', 'analytical' => false, 'nature' => 'result'])
            ->assertJsonValidationErrors('nature');
        $this->assertDatabaseHas('item_financial_references', ['id' => $root, 'nature' => 'asset']);
        $this->patchJson($base.'/'.$root, ['name' => 'Passivo', 'analytical' => false, 'nature' => 'liability'])
            ->assertOk();
        $this->assertDatabaseHas('item_financial_references', ['id' => $id, 'nature' => 'liability']);
        $this->patchJson($base.'/'.$root, ['name' => 'Ativo', 'analytical' => false, 'parent_id' => $parent])
            ->assertJsonValidationErrors('parent_id');
        $this->deleteJson($base.'/'.$root)->assertUnprocessable();

        $this->postJson($base, ['name' => 'Resultado', 'analytical' => true, 'nature' => 'result'])
            ->assertJsonValidationErrors('result_classification');
        $cost = $this->reference('plan', 'Custos diretos', classification: 'cost');
        $this->getJson($this->items.'/cadastrar')->assertJsonCount(2, 'references');
        $this->postJson($this->items, $this->payload(['revenue' => true, 'revenue_plan_id' => $cost]))
            ->assertJsonValidationErrors('revenue_plan_id');
        $this->postJson($this->items, $this->payload(['expense' => true, 'expense_plan_id' => $cost]))
            ->assertJsonMissingValidationErrors('expense_plan_id');
    }

    public function test_inactive_references_keep_existing_bindings_and_are_unavailable_for_new_bindings(): void
    {
        $base = '/contas/'.$this->tenant->code;
        $plan = $this->reference('plan', 'Despesas', classification: 'expense');
        $center = $this->reference('center', 'Operações');
        $settings = [
            'expense' => true, 'expense_plan_id' => $plan,
            'expense_allocation' => [['center_id' => $center, 'percent' => '100']],
        ];
        $this->postJson($this->items, $this->payload($settings))->assertOk();
        $item = $this->items.'/'.Item::query()->sole()->id;
        $this->patchJson($base.'/plano-de-contas/'.$plan, [
            'name' => 'Despesas', 'nature' => 'result', 'analytical' => false,
        ])->assertJsonValidationErrors('analytical');
        $this->patchJson($base.'/plano-de-contas/'.$plan, [
            'name' => 'Despesas', 'nature' => 'result', 'result_classification' => 'revenue', 'analytical' => true,
        ])->assertJsonValidationErrors('result_classification');
        $this->patchJson($base.'/plano-de-contas/'.$plan, [
            'name' => 'Despesas', 'nature' => 'result', 'result_classification' => 'expense',
            'analytical' => true, 'active' => false,
        ])->assertOk();
        $this->patchJson($base.'/centros-de-custo/'.$center, [
            'name' => 'Operações', 'analytical' => true, 'active' => false,
        ])->assertOk();

        $this->getJson($this->items.'/cadastrar')->assertJsonCount(0, 'references');
        $this->getJson($item.'/editar')->assertJsonCount(2, 'item.linked_references');
        $this->patchJson($item, $this->payload($settings))->assertOk();
        $this->postJson($this->items, $this->payload($settings))
            ->assertJsonValidationErrors(['expense_plan_id', 'expense_allocation']);
        $this->deleteJson($base.'/centros-de-custo/'.$center)->assertUnprocessable();
        $role = $this->role($this->tenant, 'Editor contábil', ['account.financial-registry.update']);
        $this->actingAs($this->operator($this->tenant, [[$role, AccessNode::tenant($this->tenant->id)]]));
        $this->patchJson($base.'/centros-de-custo/'.$center, [
            'name' => 'Operações', 'analytical' => true, 'active' => true,
        ])->assertForbidden();
        $this->patchJson($base.'/centros-de-custo/'.$center, ['name' => 'Operações internas', 'analytical' => true])
            ->assertOk();
        $this->assertDatabaseHas('item_financial_references', ['id' => $center, 'active' => false]);
        $entry = AuditRecord::where('entity_type', 'financial_reference')->where('event', 'updated')->firstOrFail();
        $this->assertSame($this->tenant->id, $entry->account_id);
    }

    public function test_moving_and_renumbering_a_subtree_preserves_item_bindings_and_audits_children(): void
    {
        $base = '/contas/'.$this->tenant->code.'/plano-de-contas';
        $group = ['name' => 'Resultado', 'analytical' => false, 'nature' => 'result'];
        $root = $this->postJson($base, [...$group, 'code' => '4'])->assertOk()->json('reference.id');
        $target = $this->postJson($base, [...$group, 'code' => '4.1', 'parent_id' => $root])
            ->assertOk()->json('reference.id');
        $source = $this->postJson($base, [...$group, 'code' => '5'])->assertOk()->json('reference.id');
        $leaf = $this->postJson($base, [
            'name' => 'Mensalidades', 'analytical' => true, 'parent_id' => $source, 'result_classification' => 'revenue',
        ])->assertOk()->json('reference.id');
        $this->postJson($this->items, $this->payload(['revenue' => true, 'revenue_plan_id' => $leaf]))->assertOk();

        $this->getJson($base.'/'.$source.'/editar')->assertOk()->assertJsonCount(2, 'parents');
        $this->patchJson($base.'/'.$source, [...$group, 'code' => '4'])->assertJsonValidationErrors('code');
        $this->patchJson($base.'/'.$source, [...$group, 'parent_id' => $source])->assertJsonValidationErrors('parent_id');
        $this->patchJson($base.'/'.$source, [
            ...$group, 'name' => 'Contribuições', 'parent_id' => $target, 'code' => '4.1.9',
        ])->assertOk();
        $this->assertDatabaseHas('item_financial_references', [
            'id' => $source, 'name' => 'Contribuições', 'level' => 3, 'parent_id' => $target, 'code' => '4.1.9',
        ]);
        $this->assertDatabaseHas('item_financial_references', [
            'id' => $leaf, 'level' => 4, 'parent_id' => $source, 'code' => '4.1.9.1',
        ]);
        $this->assertDatabaseHas('items', ['revenue_plan_id' => $leaf]);
        $this->assertDatabaseHas('audit_records', [
            'entity_type' => 'financial_reference', 'entity_id' => $leaf, 'event' => 'updated',
            'account_id' => $this->tenant->id,
        ]);
        $this->patchJson($base.'/'.$source, [...$group, 'parent_id' => null, 'code' => '7'])->assertOk();
        $this->assertDatabaseHas('item_financial_references', ['id' => $leaf, 'level' => 2, 'code' => '7.1']);
        $this->patchJson($base.'/'.$root, [...$group, 'parent_id' => $target])->assertJsonValidationErrors('parent_id');
        $this->patchJson($base.'/'.$target, [
            'name' => 'Uso analítico', 'analytical' => true, 'result_classification' => 'cost',
        ])->assertOk();

        $other = $this->account('Outra conta para hierarquia');
        $this->actingAs($this->administrator($other));
        $foreign = $this->postJson('/contas/'.$other->code.'/plano-de-contas', $group)
            ->assertOk()->json('reference.id');
        $this->getJson($base.'/'.$source.'/editar')->assertNotFound();
        $this->actingAs($this->owner);
        $this->patchJson($base.'/'.$source, [...$group, 'parent_id' => $foreign])->assertNotFound();
    }

    public function test_optional_templates_are_idempotent_and_leave_other_accounts_and_existing_trees_alone(): void
    {
        $args = ['account' => $this->tenant->code, '--actor' => $this->owner->email];
        foreach (['plan' => 35, 'center' => 11] as $kind => $count) {
            $this->artisan('accounting:apply-template', [...$args, 'kind' => $kind])->assertSuccessful();
            $this->assertSame($count, ItemFinancialReference::where('account_id', $this->tenant->id)
                ->where('kind', $kind)->count());
            $this->artisan('accounting:apply-template', [...$args, 'kind' => $kind])
                ->expectsOutput('O cadastro já contém registros.')->assertSuccessful();
        }
        $this->assertDatabaseHas('item_financial_references', [
            'account_id' => $this->tenant->id, 'kind' => 'plan', 'code' => '4.1.1.1',
            'name' => 'Mensalidades de Associados', 'nature' => 'result', 'result_classification' => 'revenue',
        ]);
        $this->assertDatabaseHas('item_financial_references', [
            'account_id' => $this->tenant->id, 'kind' => 'center', 'code' => '1.2.2',
            'name' => 'Relacionamento com Associados', 'analytical' => true,
        ]);

        $other = $this->account('Outra conta para modelo');
        $operator = $this->administrator($other);
        $this->actingAs($operator);
        $id = $this->reference('center', 'Centro personalizado', $this->url($other));
        $this->artisan('accounting:apply-template', [
            'account' => $other->code, 'kind' => 'center', '--actor' => $operator->email,
        ])->expectsOutput('O cadastro já contém registros.')->assertSuccessful();
        $this->assertSame($id, ItemFinancialReference::where('account_id', $other->id)->sole()->id);
        $this->artisan('accounting:apply-template', [
            'account' => $other->code, 'kind' => 'plan', '--actor' => $this->owner->email,
        ])->assertFailed();
    }

    public function test_code_identifies_the_parent_and_inherits_its_result_classification(): void
    {
        $base = '/contas/'.$this->tenant->code.'/plano-de-contas';
        $child = ['name' => 'Mensalidades', 'analytical' => true, 'code' => '8.1.2'];
        $this->postJson($base, $child)->assertUnprocessable()
            ->assertJsonPath('errors.code.0', 'Cadastre primeiro o código superior 8.1.');

        $root = $this->postJson($base, [
            'name' => 'Resultado', 'analytical' => false, 'code' => '8', 'nature' => 'result',
        ])->assertOk()->json('reference.id');
        $group = ['name' => 'Receitas recorrentes', 'analytical' => false, 'result_classification' => 'revenue'];
        $parent = $this->postJson($base, [...$group, 'code' => '8.1'])->assertOk()->json('reference.id');

        $this->getJson($base.'/cadastrar?parent='.$parent)->assertOk()->assertJsonPath('suggested_code', '8.1.1');
        $leaf = $this->postJson($base, $child)->assertOk()
            ->assertJsonPath('reference.result_classification', 'revenue')->json('reference.id');
        $this->postJson($base, $child)->assertJsonValidationErrors('code');
        $this->postJson($base, [...$child, 'code' => '8.1.2.1'])->assertJsonValidationErrors('parent_id');
        $this->postJson($base, [...$child, 'code' => '8.1.3', 'result_classification' => 'expense'])
            ->assertJsonValidationErrors('result_classification');
        $this->assertDatabaseHas('item_financial_references', [
            'id' => $leaf, 'parent_id' => $parent, 'nature' => 'result', 'level' => 3,
        ]);

        $childGroup = $this->postJson($base, ['name' => 'Convênios', 'analytical' => false, 'code' => '8.1.3'])
            ->assertOk()->assertJsonPath('reference.result_classification', 'revenue')->json('reference.id');
        $this->getJson($base.'/cadastrar?parent='.$childGroup)->assertJsonPath('suggested_code', '8.1.3.1');
        $this->getJson($base.'/'.$parent.'/editar')->assertJsonPath('subtree_classifications.revenue', 2);

        $this->postJson($this->items, $this->payload(['revenue' => true, 'revenue_plan_id' => $leaf]))->assertOk();
        $this->patchJson($base.'/'.$parent, [...$group, 'result_classification' => 'expense'])
            ->assertJsonValidationErrors('result_classification');
        $this->assertDatabaseHas('item_financial_references', ['id' => $parent, 'result_classification' => 'revenue']);
        $this->patchJson($this->items.'/'.Item::query()->sole()->id, $this->payload())->assertOk();
        $this->patchJson($base.'/'.$parent, [...$group, 'result_classification' => 'expense'])->assertOk();
        $this->assertDatabaseHas('item_financial_references', ['id' => $leaf, 'result_classification' => 'expense']);
        $this->assertDatabaseHas('item_financial_references', ['id' => $childGroup, 'result_classification' => 'expense']);

        $this->patchJson($base.'/'.$parent, [...$group, 'parent_id' => $root, 'active' => false])->assertOk();
        $this->postJson($base, [...$child, 'code' => '8.1.4'])->assertJsonValidationErrors('parent_id');

        $other = $this->account('Outra conta com código independente');
        $this->actingAs($this->administrator($other));
        $this->postJson('/contas/'.$other->code.'/plano-de-contas', $child)->assertJsonValidationErrors('code');
    }

    public function test_sync_restores_status_permissions_to_existing_account_administrators(): void
    {
        $base = '/contas/'.$this->tenant->code.'/centros-de-custo';
        $center = $this->reference('center', 'Eventos');
        DB::table('permissions')->whereIn('slug', [
            'account.financial-registry.activate', 'account.financial-registry.deactivate',
        ])->delete();

        $payload = ['name' => 'Eventos', 'analytical' => true, 'active' => false];
        $this->patchJson($base.'/'.$center, $payload)->assertForbidden();
        $this->artisan('permissions:sync')->assertSuccessful();
        $this->patchJson($base.'/'.$center, $payload)->assertOk();
        $this->patchJson($base.'/'.$center, [...$payload, 'active' => true])->assertOk();
        $this->assertDatabaseHas('item_financial_references', ['id' => $center, 'active' => true]);
    }

    public function test_standard_roots_are_protected_and_children_keep_the_selected_prefix(): void
    {
        $tenant = '/contas/'.$this->tenant->code;
        $plan = $tenant.'/plano-de-contas';
        $args = ['account' => $this->tenant->code, '--actor' => $this->owner->email];
        $this->artisan('accounting:apply-template', [...$args, 'kind' => 'plan'])->assertSuccessful();
        $this->artisan('accounting:apply-template', [...$args, 'kind' => 'center'])->assertSuccessful();
        $this->actingAs($this->owner);

        $result = ItemFinancialReference::where('account_id', $this->tenant->id)
            ->where('kind', 'plan')->where('code', '4')->sole();
        $this->deleteJson($plan.'/'.$result->id)->assertJsonValidationErrors('_form');
        $this->patchJson($plan.'/'.$result->id, ['name' => 'Resultado', 'analytical' => false, 'code' => '5'])
            ->assertJsonValidationErrors('code');
        $this->patchJson($plan.'/'.$result->id, [
            'name' => 'Resultado', 'analytical' => false, 'nature' => 'asset',
        ])->assertJsonValidationErrors('nature');
        $this->patchJson($plan.'/'.$result->id, [
            'name' => 'Resultado', 'analytical' => false, 'result_classification' => 'revenue',
        ])->assertJsonValidationErrors('result_classification');
        $this->postJson($plan, ['name' => 'Nova raiz', 'analytical' => false, 'code' => '5', 'nature' => 'asset'])
            ->assertJsonValidationErrors('code');
        $this->patchJson($plan.'/'.$result->id, ['name' => 'Resultado do período', 'analytical' => false])->assertOk();
        $this->postJson($plan, ['name' => 'Grupo', 'analytical' => false, 'parent_id' => $result->id])
            ->assertJsonValidationErrors('result_classification');

        $patrimony = ItemFinancialReference::where('account_id', $this->tenant->id)
            ->where('kind', 'plan')->where('code', '3.1')->sole();
        $this->getJson($plan.'/cadastrar?parent='.$patrimony->id)->assertJsonPath('suggested_code', '3.1.2');
        $this->getJson($plan.'/'.$patrimony->id.'/codigo-filho/1')->assertJsonPath('exists', true);
        $this->getJson($plan.'/'.$patrimony->id.'/codigo-filho/2')->assertJsonPath('exists', false);
        $this->getJson($plan.'/'.$patrimony->id.'/codigo-filho/8.0')->assertNotFound();
        $child = ['name' => 'Reserva', 'analytical' => true, 'parent_id' => $patrimony->id];
        foreach (['8.0', '4.2', '3.2', '3.1.1'] as $invalid) {
            $this->postJson($plan, [...$child, 'code' => $invalid])->assertJsonValidationErrors('code');
        }
        $this->postJson($plan, [...$child, 'code' => '3.1.2', 'nature' => 'asset'])->assertJsonValidationErrors('nature');
        $this->postJson($plan, [...$child, 'code' => '3.1.2'])->assertOk()->assertJsonPath('reference.code', '3.1.2');
        $this->assertDatabaseHas('item_financial_references', ['code' => '3.1.2', 'nature' => 'equity']);

        $emptyGroup = $this->account('Plano personalizado de teste');
        $this->actingAs($this->administrator($emptyGroup));
        $custom = '/contas/'.$emptyGroup->code.'/plano-de-contas';
        $this->postJson($custom, [
            'name' => 'Patrimônio', 'analytical' => false, 'code' => '3', 'nature' => 'equity',
        ])->assertOk();
        $customParent = $this->postJson($custom, [
            'name' => 'Patrimônio Social', 'analytical' => false, 'code' => '3.1',
        ])->assertOk()->json('reference.id');
        $this->getJson($custom.'/cadastrar?parent='.$customParent)->assertJsonPath('suggested_code', '3.1.1');
        $this->postJson($custom, [
            'name' => 'Patrimônio inicial', 'analytical' => true, 'parent_id' => $customParent, 'code' => '3.1.1',
        ])->assertOk()->assertJsonPath('reference.code', '3.1.1');
        $this->actingAs($this->owner);

        $centers = $tenant.'/centros-de-custo';
        $admin = ItemFinancialReference::where('account_id', $this->tenant->id)
            ->where('kind', 'center')->where('code', '1.1')->sole();
        $this->getJson($centers.'/cadastrar?parent='.$admin->id)->assertJsonPath('suggested_code', '1.1.3');
        $this->getJson($centers.'/'.$admin->id.'/codigo-filho/2')->assertJsonPath('exists', true);
        $this->postJson($centers, [
            'name' => 'Suporte', 'analytical' => true, 'parent_id' => $admin->id, 'code' => '2.1',
        ])->assertJsonValidationErrors('code');
        $this->postJson($centers, [
            'name' => 'Suporte', 'analytical' => true, 'parent_id' => $admin->id, 'code' => '1.1.3',
        ])->assertOk()->assertJsonPath('reference.code', '1.1.3');
        foreach (['4.1' => 'revenue', '4.2' => 'expense', '4.3' => 'cost'] as $group => $classification) {
            $this->postJson($plan, ['name' => 'Analítica herdada', 'analytical' => true, 'code' => $group.'.2'])
                ->assertOk()->assertJsonPath('reference.result_classification', $classification);
        }
    }

    public function test_editor_in_a_browser_tab_checks_the_account_kind_and_update_permission(): void
    {
        $base = '/contas/'.$this->tenant->code;
        $id = $this->reference('plan', 'Receitas');
        $this->getJson($base.'/plano-de-contas?editar='.$id)->assertOk()
            ->assertJsonPath('edit_entry.id', $id)->assertJsonPath('edit_entry.name', 'Receitas');
        $this->getJson($base.'/centros-de-custo?editar='.$id)->assertNotFound();

        $other = $this->account('Conta sem vínculo com o registro');
        $this->actingAs($this->administrator($other));
        $this->getJson('/contas/'.$other->code.'/plano-de-contas?editar='.$id)->assertNotFound();

        $role = $this->role($this->tenant, 'Consulta contábil', ['account.financial-registry.list']);
        $this->actingAs($this->operator($this->tenant, [[$role, AccessNode::tenant($this->tenant->id)]]));
        $this->getJson($base.'/plano-de-contas?editar='.$id)->assertForbidden();
    }

    public function test_financial_search_finds_nested_codes_and_names_within_the_account_and_registry(): void
    {
        $base = '/contas/'.$this->tenant->code;
        $plan = $base.'/plano-de-contas';
        $this->postJson($plan, [
            'name' => 'Resultado', 'analytical' => false, 'code' => '4', 'nature' => 'result',
        ])->assertOk();
        $group = $this->postJson($plan, [
            'name' => 'Receitas', 'analytical' => false, 'code' => '4.11',
        ])->assertOk()->json('reference.id');
        $leaf = $this->postJson($plan, [
            'name' => 'Mensalidades dos Associados', 'analytical' => true, 'code' => '4.11.1',
            'result_classification' => 'revenue',
        ])->assertOk()->json('reference.id');
        $center = $this->reference('center', 'Mensalidades e eventos');

        $other = $this->account('Outra conta com mensalidades');
        $this->actingAs($this->administrator($other));
        $this->reference('plan', 'Mensalidades de outra conta', $this->url($other));
        $this->actingAs($this->owner);

        $this->getJson($plan.'/registros?search=4.11.1')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $leaf)->assertJsonPath('data.0.parent_id', $group)
            ->assertJsonCount(2, 'ancestors')->assertJsonPath('ancestors.0.code', '4')
            ->assertJsonPath('ancestors.1.id', $group);
        $this->getJson($plan.'/registros?search=4.11')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.id', $group)->assertJsonPath('data.1.id', $leaf);
        $this->getJson($plan.'/registros?search=MENSALIDADES')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $leaf);
        $this->getJson($base.'/centros-de-custo/registros?search=mensalidades')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $center);
        $this->getJson($plan.'/registros?search=%25')->assertOk()->assertJsonPath('total', 0);
        $this->getJson($plan.'/registros')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.name', 'Resultado');
    }

    public function test_migration_preserves_legacy_tree_and_item_links_until_review(): void
    {
        $migration = require database_path('migrations/2026_12_31_000001_classify_item_financial_references.php');
        $this->postJson($this->items, $this->payload())->assertOk();
        $item = Item::query()->sole();
        $migration->down();
        $parent = DB::table('item_financial_references')->insertGetId([
            'account_id' => $this->tenant->id, 'kind' => 'plan', 'name' => 'Grupo antigo', 'analytical' => false,
        ]);
        $leaf = DB::table('item_financial_references')->insertGetId([
            'account_id' => $this->tenant->id, 'kind' => 'plan', 'name' => 'Conta antiga', 'parent_id' => $parent,
        ]);
        DB::table('items')->where('id', $item->id)->update([
            'revenue' => true, 'expense' => true, 'revenue_plan_id' => $leaf, 'expense_plan_id' => $leaf,
        ]);
        $migration->up();

        $this->assertDatabaseHas('item_financial_references', [
            'id' => $leaf, 'parent_id' => $parent, 'code' => '1.1', 'level' => 2, 'nature' => null,
        ]);
        $link = $this->items.'/'.$item->id;
        $this->getJson($link.'/editar')->assertOk()->assertJsonPath('item.revenue_plan_id', $leaf)
            ->assertJsonPath('item.expense_plan_id', $leaf)->assertJsonCount(0, 'references');
        $this->patchJson($link, $this->payload([
            'revenue' => true, 'expense' => true, 'revenue_plan_id' => $leaf, 'expense_plan_id' => $leaf,
        ]))->assertJsonValidationErrors(['revenue_plan_id', 'expense_plan_id']);
        $this->assertDatabaseHas('items', ['id' => $item->id, 'revenue_plan_id' => $leaf, 'expense_plan_id' => $leaf]);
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

    private function reference(
        string $kind,
        string $name,
        ?string $items = null,
        string $classification = 'revenue',
    ): int {
        $base = substr($items ?? $this->items, 0, -strlen('/itens'));
        $segment = $kind === 'plan' ? 'plano-de-contas' : 'centros-de-custo';
        $data = ['name' => $name, 'analytical' => true];
        if ($kind === 'plan') {
            $data += ['nature' => 'result', 'result_classification' => $classification];
        }
        $this->postJson($base.'/'.$segment, $data)->assertOk();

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
