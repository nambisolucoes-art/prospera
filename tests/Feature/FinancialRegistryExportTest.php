<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Concerns\BuildsCommercialScenario;
use Tests\TestCase;

final class FinancialRegistryExportTest extends TestCase
{
    use BuildsCommercialScenario;
    use RefreshDatabase;

    private Client $tenant;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->account();
        $this->base = '/contas/'.$this->tenant->code;
        $this->actingAs($this->administrator($this->tenant));
    }

    public function test_csv_follows_the_code_order_and_neutralizes_formulas(): void
    {
        $this->center('Geral', '1', false);
        $this->center('=SOMA(A1)', '1.10');
        $this->center('Vendas; "externas"', '1.2');

        $response = $this->get($this->base.'/centros-de-custo/exportar/csv')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="centros-de-custo.csv"');

        $this->assertSame(
            "\xEF\xBB\xBFCódigo;Descrição;Nível;Tipo;Situação\r\n"
            ."1;Geral;1;Sintético;Ativa\r\n"
            ."1.2;\"Vendas; \"\"externas\"\"\";2;Analítico;Ativa\r\n"
            ."1.10;'=SOMA(A1);2;Analítico;Ativa\r\n",
            $response->getContent(),
        );
    }

    public function test_search_exports_only_matches_and_their_ancestors(): void
    {
        $this->center('Geral', '1', false);
        $this->center('Vendas', '1.1');
        $this->center('Suporte', '1.2');

        $csv = (string) $this->get($this->base.'/centros-de-custo/exportar/csv?search=supor')->assertOk()->getContent();

        $this->assertStringContainsString('1;Geral', $csv);
        $this->assertStringContainsString('1.2;Suporte', $csv);
        $this->assertStringNotContainsString('Vendas', $csv);
    }

    public function test_pdf_is_generated_for_filled_and_empty_registries(): void
    {
        $this->center('Geral', '1', false);
        $this->center('Vendas', '1.1');

        foreach (['centros-de-custo', 'plano-de-contas'] as $registry) {
            $response = $this->get($this->base.'/'.$registry.'/exportar/pdf')->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')
                ->assertHeader('Content-Disposition', 'inline; filename="'.$registry.'.pdf"');
            $this->assertStringStartsWith('%PDF-1.4', (string) $response->getContent());
        }
        $this->get($this->base.'/plano-de-contas/exportar/xml')->assertNotFound();
    }

    public function test_export_respects_permission_and_account(): void
    {
        $this->center('Sigiloso', '1');

        $other = $this->account('Outra conta');
        $administrator = $this->administrator($other);
        $this->actingAs($administrator)->getJson($this->base.'/centros-de-custo/exportar/csv')->assertNotFound();
        $csv = $this->get('/contas/'.$other->code.'/centros-de-custo/exportar/csv')->assertOk()->getContent();
        $this->assertStringNotContainsString('Sigiloso', (string) $csv);

        $role = $this->role($this->tenant, 'Etiquetas', ['account.tags.list']);
        $operator = $this->operator($this->tenant, [[$role, AccessNode::tenant($this->tenant->id)]]);
        $this->actingAs($operator)->getJson($this->base.'/centros-de-custo/exportar/pdf')->assertForbidden();
    }

    private function center(string $name, string $code, bool $analytical = true): void
    {
        $this->postJson($this->base.'/centros-de-custo', [
            'name' => $name, 'code' => $code, 'analytical' => $analytical,
        ])->assertOk();
    }
}
