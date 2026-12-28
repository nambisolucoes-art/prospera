<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Acessos\Domain\ValueObjects\AccessNode;
use App\Domains\Auditoria\Domain\Models\AuditRecord;
use App\Domains\Itens\Domain\Models\CatalogItem;
use App\Domains\Itens\Domain\Models\CompanyItem;
use App\Domains\Itens\Domain\Models\ItemFinancialReference;
use App\Domains\Itens\Domain\Models\ItemUnit;
use App\Domains\Organizacao\Domain\Models\Company;
use App\Domains\Plataforma\Domain\Models\Client;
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
        $this->items = $this->url($this->tenant, $this->company);
        $this->actingAs($this->owner);
        $this->postJson($this->unitsUrl(), ['name' => 'Unidade', 'abbreviation' => 'UN'])->assertOk();
    }

    public function test_receipt_and_expense_defaults_are_saved_audited_and_removed_independently(): void
    {
        $revenue = $this->reference('plan', 'Receita de consultas');
        $expense = $this->reference('plan', 'Despesa de consultas');
        $service = $this->reference('center', 'Serviços');
        $office = $this->reference('center', 'Administrativo');
        $unit = $this->company->primaryEstablishment()->sole();

        $payload = $this->payload([
            'revenue' => true, 'expense' => true, 'controls_stock' => true, 'sale_price' => '10,50',
            'revenue_plan_id' => $revenue, 'expense_plan_id' => $expense,
            'revenue_allocation' => [
                ['center_id' => $service, 'percent' => '70.25'], ['center_id' => $office, 'percent' => '29.75'],
            ],
            'expense_allocation' => [['center_id' => $office, 'percent' => '100']],
            'establishment_ids' => [$unit->id],
        ]);
        $this->postJson($this->items, $payload)->assertOk();
        $item = CompanyItem::query()->sole();

        $this->getJson($this->items.'/'.$item->id.'/editar')->assertOk()
            ->assertJsonPath('item.sale_price', '10.50')
            ->assertJsonPath('item.revenue_plan_id', $revenue)
            ->assertJsonPath('item.expense_plan_id', $expense)
            ->assertJsonPath('item.revenue_allocation.0.percent', '70.25')
            ->assertJsonPath('item.expense_allocation.0.percent', '100')
            ->assertJsonPath('item.establishment_ids.0', $unit->id);

        $this->patchJson($this->items.'/'.$item->id, [...$payload, 'revenue' => false])->assertOk();
        $this->getJson($this->items.'/'.$item->id.'/visualizar')->assertOk()
            ->assertJsonPath('item.revenue_plan_id', null)
            ->assertJsonCount(0, 'item.revenue_allocation')
            ->assertJsonPath('item.expense_plan_id', $expense)
            ->assertJsonCount(1, 'item.expense_allocation');

        $event = AuditRecord::where('entity_type', 'company_item')->where('event', 'updated')->sole();
        $this->assertSame($this->company->id, $event->company_id);
        $this->assertSame([], $event->changes['revenue_allocation']['after']);
        $this->assertArrayNotHasKey('expense_allocation', $event->changes);
    }

    public function test_invalid_rates_and_foreign_references_leave_no_item(): void
    {
        $center = $this->reference('center', 'Geral');
        $rate = ['center_id' => $center, 'percent' => '50'];
        $payload = $this->payload(['revenue' => true]);

        $this->postJson($this->items, [...$payload, 'revenue_allocation' => [$rate, $rate]])
            ->assertUnprocessable()->assertJsonValidationErrors('revenue_allocation');
        $this->postJson($this->items, [...$payload, 'revenue_allocation' => [$rate]])
            ->assertUnprocessable()->assertJsonValidationErrors('revenue_allocation');
        $this->postJson($this->items, [...$payload, 'revenue_allocation' => [[...$rate, 'percent' => '100.01']]])
            ->assertUnprocessable()->assertJsonValidationErrors('revenue_allocation.0.percent');
        $this->postJson($this->items, [...$payload, 'revenue_plan_id' => $center])
            ->assertUnprocessable()->assertJsonValidationErrors('financial');

        $other = $this->company($this->tenant, 'Brumado', '44555666');
        $foreign = $this->reference('plan', 'Plano de Brumado', $this->url($this->tenant, $other));
        $this->postJson($this->items, [...$payload, 'revenue_plan_id' => $foreign])
            ->assertUnprocessable()->assertJsonValidationErrors('financial');
        $this->postJson($this->items, [
            ...$payload, 'controls_stock' => true, 'establishment_ids' => [$other->primaryEstablishment()->sole()->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('establishment_ids');

        $this->assertDatabaseEmpty('catalog_items');
        $this->assertDatabaseEmpty('company_items');
        $this->assertDatabaseMissing('audit_records', ['entity_type' => 'company_item']);
    }

    public function test_the_same_item_can_link_two_companies_and_stays_isolated_from_other_accounts(): void
    {
        $otherCompany = $this->company($this->tenant, 'Brumado', '44555666');
        $otherItems = $this->url($this->tenant, $otherCompany);

        $this->postJson($this->items, $this->payload(['code' => 'GUANAMBI']))->assertOk();
        $this->getJson($otherItems.'?search=Consulta')->assertOk()->assertJsonPath('items.total', 0);
        $catalog = CatalogItem::query()->sole();
        $this->getJson($otherItems.'/buscar-compartilhados?search=Consulta')
            ->assertOk()->assertJsonPath('matches.0.id', $catalog->id);
        $this->postJson($otherItems, $this->payload(['catalog_item_id' => $catalog->id, 'code' => 'BRUMADO']))->assertOk();
        $this->assertDatabaseCount('catalog_items', 1);
        $this->getJson($otherItems.'?search=BRUMADO&sort=code-desc&per_page=10')->assertOk()
            ->assertJsonPath('items.total', 1)->assertJsonPath('items.per_page', 10)->assertJsonPath('items.data.0.code', 'BRUMADO');
        $this->getJson($this->items.'?search=BRUMADO')->assertOk()->assertJsonPath('items.total', 0);

        $anotherAccount = $this->account('Grupo Independente');
        $foreign = $this->company($anotherAccount, 'Outra empresa', '77666555');
        $foreignItems = $this->url($anotherAccount, $foreign);
        $this->actingAs($this->administrator($anotherAccount));
        $this->getJson($foreignItems.'/buscar-compartilhados?search=Consulta')->assertOk()->assertJsonCount(0, 'matches');
        $this->postJson($foreignItems, $this->payload(['catalog_item_id' => $catalog->id]))->assertNotFound();
        $this->getJson($this->items)->assertNotFound();
    }

    public function test_permissions_separate_list_view_edit_shared_data_and_status(): void
    {
        $this->postJson($this->items, $this->payload())->assertOk();
        $item = CompanyItem::query()->sole();
        $role = $this->role($this->tenant, 'Operador de catálogo', [
            'account.items.list', 'account.items.update', 'account.items.update-shared',
        ]);
        $this->actingAs($this->operator($this->tenant, [[
            $role, AccessNode::company($this->tenant->id, $this->company->id),
        ]]));

        $this->getJson($this->items)->assertOk()->assertJsonPath('items.total', 1);
        $this->getJson($this->items.'/'.$item->id.'/visualizar')->assertForbidden();
        $this->getJson($this->items.'/'.$item->id.'/editar')->assertOk()->assertJsonPath('can_edit_shared', false);
        $this->patchJson($this->items.'/'.$item->id, $this->payload(['code' => 'ALTERADO']))->assertOk();
        $this->patchJson($this->items.'/'.$item->id, $this->payload(['description' => 'Descrição compartilhada']))
            ->assertForbidden();
        $this->patchJson($this->items.'/'.$item->id.'/inativar')->assertForbidden();

        $this->actingAs($this->owner)->patchJson($this->items.'/'.$item->id.'/inativar')->assertOk();
        $this->getJson($this->items.'?status=active')->assertOk()->assertJsonPath('items.total', 0);
        $this->getJson($this->items.'?status=inactive')->assertOk()->assertJsonPath('items.total', 1);
    }

    public function test_workspace_filters_adhesions_by_selected_companies(): void
    {
        $branch = $this->unit($this->company, 'Anexo');
        $other = $this->company($this->tenant, 'Brumado', '44555666');
        $outside = $this->company($this->tenant, 'Outra empresa', '77666555');
        $otherUnit = $other->primaryEstablishment()->sole();
        $account = '/contas/'.$this->tenant->code.'/estabelecimento/';

        $this->postJson($this->items, $this->payload(['additional_companies' => [$other->code]]))->assertOk();
        $this->assertDatabaseCount('catalog_items', 1);
        $this->getJson($account.$branch->code.'/itens')->assertOk()->assertJsonPath('items.total', 1);
        $this->getJson($account.'todos/itens?unidades='.$branch->code.','.$otherUnit->code)
            ->assertOk()->assertJsonPath('items.total', 2);
        $this->getJson($account.$outside->primaryEstablishment()->sole()->code.'/itens')
            ->assertOk()->assertJsonPath('items.total', 0);

        $role = $this->role($this->tenant, 'Cadastro local', ['account.items.create', 'account.items.list']);
        $user = $this->operator($this->tenant, [[$role, AccessNode::company($this->tenant->id, $this->company->id)]]);
        $this->actingAs($user)->postJson($this->items, $this->payload(['additional_companies' => [$outside->code]]))
            ->assertForbidden();
        $this->assertDatabaseCount('catalog_items', 1);
    }

    public function test_synthetic_entries_group_analytical_entries_and_units_keep_their_identity(): void
    {
        $base = substr($this->items, 0, -strlen('/itens')).'/plano-de-contas';
        $this->postJson($base, ['name' => 'Operações', 'analytical' => false])->assertOk();
        $parent = ItemFinancialReference::where('name', 'Operações')->sole();
        $this->postJson($base, ['name' => 'Consultas', 'analytical' => true, 'parent_id' => $parent->id])->assertOk();
        $leaf = ItemFinancialReference::where('name', 'Consultas')->sole();
        $this->getJson($base.'?parent='.$parent->id)->assertOk()->assertJsonPath('data.0.id', $leaf->id);
        $this->patchJson($base.'/'.$parent->id, ['name' => 'Operações', 'analytical' => true])->assertUnprocessable();
        $this->postJson($base, ['name' => 'Indevido', 'analytical' => true, 'parent_id' => $leaf->id])
            ->assertUnprocessable();

        $this->postJson($this->items, $this->payload(['revenue' => true, 'revenue_plan_id' => $parent->id]))
            ->assertUnprocessable();
        $this->getJson($this->items.'/cadastro')->assertOk()->assertJsonCount(1, 'references');
        $this->postJson($this->items, $this->payload([
            'revenue' => true, 'expense' => true, 'revenue_plan_id' => $leaf->id, 'expense_plan_id' => $leaf->id,
        ]))->assertOk();

        $unit = ItemUnit::where('account_id', $this->tenant->id)->sole();
        $this->patchJson($this->unitsUrl().'/'.$unit->id, ['name' => 'Peça', 'abbreviation' => 'PC'])->assertOk();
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
            'description' => 'Consulta SPC', 'unit' => ItemUnit::where('account_id', $this->tenant->id)->sole()->code, 'sale_price' => '10.00', 'reference_cost' => '5.00',
            'revenue' => false, 'expense' => false, 'controls_stock' => false, 'active' => true,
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

    private function url(Client $tenant, Company $company): string
    {
        return '/contas/'.$tenant->code.'/empresa/'.$company->code.'/itens';
    }
}
