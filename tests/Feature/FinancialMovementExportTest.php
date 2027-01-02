<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\BuildsCommercialScenario;
use Tests\TestCase;

/** Filtros e arquivos das movimentações entre contas. */
final class FinancialMovementExportTest extends TestCase
{
    use BuildsCommercialScenario;
    use RefreshDatabase;

    private Client $account;

    private string $url;

    /** @var array<string,int> */
    private array $accounts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-10 12:00:00');
        $this->account = $this->account();
        $this->company($this->account, 'Guanambi', '11222333');
        $this->actingAs($this->administrator($this->account));
        $this->url = '/contas/'.$this->account->code.'/financeiro';
        $this->postJson('/contas/'.$this->account->code.'/plano-de-contas', ['name' => 'Disponibilidades', 'analytical' => true, 'nature' => 'asset'])->assertOk();
        $plan = DB::table('item_financial_references')->where('name', 'Disponibilidades')->value('id');
        foreach (['Caixa', 'Cofre', 'Reserva'] as $name) {
            $this->postJson($this->url.'/contas', [
                'name' => $name, 'allows_negative' => true, 'plan_id' => $plan,
                'type_id' => DB::table('financial_account_types')->where('technical_key', 'cash')->value('id'),
            ])->assertOk();
            $this->accounts[$name] = (int) DB::table('financial_accounts')->where('name', $name)->value('id');
        }
        $this->postJson($this->url.'/movimentacoes/lancamentos', [
            'financial_account_id' => $this->accounts['Caixa'], 'amount' => '500.00', 'direction' => 'credit',
            'effective_on' => '2027-01-01', 'document_number' => 'AB', 'description' => 'Abertura', 'submission_key' => 'abertura',
        ])->assertOk();
        $this->transfer('Caixa', 'Cofre', '120.00', '2027-01-05', 'Malote');
        $this->transfer('Cofre', 'Reserva', '30.00', '2027-01-06', '=Troco');
        $undone = $this->transfer('Caixa', 'Cofre', '77.00', '2027-01-07', 'Engano');
        $this->postJson($this->url."/movimentacoes/{$undone}/estornar", ['reason' => 'Valor errado', 'submission_key' => 'estorno'])->assertOk();
    }

    public function test_filters_show_everything_until_the_person_hides_it(): void
    {
        $count = fn (string $query): int => $this->getJson($this->url.'/movimentacoes?'.$query)->assertOk()->json('rows.total');

        $this->assertSame(4, $count(''));
        $this->assertSame(3, $count('reversals=0'));
        $this->assertSame(4, $count("account={$this->accounts['Caixa']},{$this->accounts['Reserva']}"));
        $this->assertSame(1, $count("account={$this->accounts['Reserva']}"));
        $this->assertSame(0, $count('account=999999'));
        DB::table('financial_accounts')->where('id', $this->accounts['Caixa'])->update(['active' => false]);
        $this->assertSame(4, $count(''));
        // A transferência com a conta ativa do outro lado continua.
        $this->assertSame(3, $count('inactive=0'));
        $this->assertSame(0, $count("inactive=0&account={$this->accounts['Caixa']}"));
    }

    public function test_balance_entry_credits_or_debits_one_account(): void
    {
        $entry = fn (array $values): TestResponse => $this->postJson($this->url.'/movimentacoes/lancamentos', [
            'financial_account_id' => $this->accounts['Reserva'], 'amount' => '10.00', 'direction' => 'debit', 'effective_on' => '2027-01-08',
            'document_number' => 'SG-1', 'description' => 'Sangria', 'submission_key' => 'sangria', ...$values,
        ]);
        $balance = fn (): string => number_format((float) DB::table('financial_movements')->where('financial_account_id', $this->accounts['Reserva'])->sum('amount'), 2);

        $entry(['document_number' => '', 'description' => '', 'direction' => '', 'financial_account_id' => ''])
            ->assertJsonValidationErrors(['document_number', 'description', 'direction', 'financial_account_id']);
        $entry(['amount' => '0.00'])->assertJsonValidationErrors('amount');
        $entry([])->assertOk();
        $entry([])->assertOk();
        $this->assertSame('20.00', $balance());
        $sangria = (int) DB::table('financial_operations')->max('id');
        $entry(['direction' => 'credit', 'submission_key' => 'certo', 'replaces_id' => $sangria, 'replace_reason' => 'Era suprimento'])->assertOk();
        $this->assertSame('40.00', $balance());
        DB::table('financial_accounts')->where('id', $this->accounts['Reserva'])->update(['allows_negative' => false]);
        $entry(['amount' => '41.00', 'submission_key' => 'demais'])->assertJsonValidationErrors('amount');
        $this->assertSame(3, $this->getJson($this->url.'/movimentacoes?kind=balance_entry')->assertOk()->json('rows.total'));
        $this->artisan('finance:check')->assertSuccessful();

        $teller = $this->operator($this->account, [[$this->role($this->account, 'Caixa', ['account.financial-transfers.list', 'account.financial-transfers.create']), AccessNode::tenant($this->account->id)]]);
        $this->actingAs($teller)->postJson($this->url.'/movimentacoes/lancamentos', [
            'financial_account_id' => $this->accounts['Reserva'], 'amount' => '1.00', 'direction' => 'credit', 'effective_on' => '2027-01-08',
            'document_number' => 'X', 'description' => 'X', 'submission_key' => 'sem-permissao',
        ])->assertForbidden();
    }

    public function test_files_follow_the_filters_and_the_real_balance(): void
    {
        $csv = $this->file('csv', 'reversals=0');
        $this->assertStringContainsString('05/01/2027;Transferência;2;Caixa;Cofre;DOC;Malote;;120,00;Registrada;;', $csv);
        $this->assertStringContainsString("'=Troco", $csv);
        $this->assertStringNotContainsString('Engano', $csv);

        foreach (['padrao' => 'Movimentação de Conta', 'analitico' => 'Movimentação de Conta Analítico', 'sintetico' => 'Movimentação de Conta Sintético'] as $layout => $title) {
            $text = $this->file($layout, 'from=2027-01-05&account='.$this->accounts['Cofre']);
            foreach ([$title, 'Contas: Cofre', 'Saldo anterior em 04/01/2027', 'Saldo final em 10/01/2027', 'SALDO ANTERIOR', 'Estorno de transferência', '-77,00', '90,00'] as $expected) {
                $this->assertStringContainsString($expected, $text, $layout);
            }
            $this->assertStringNotContainsString('movimentos que não estão', $text);
            $this->assertStringNotContainsString('OUTROS MOVIMENTOS', $text);
        }
        // A busca esconde linhas, e o saldo continua o real.
        $text = $this->file('padrao', 'search=Malote');
        $this->assertStringContainsString('inclui 5 movimentos que não estão', $text);
        $this->assertStringNotContainsString('Troco', $text);
        // A diferença aparece numa linha, e a conta fecha no papel.
        $this->assertStringContainsString('OUTROS MOVIMENTOS DA CONTA', $text);
        $this->assertStringContainsString('Nenhuma movimentação encontrada.', $this->file('sintetico', 'search=inexistente'));
        $this->getJson($this->url.'/movimentacoes/exportar/outro')->assertNotFound();

        // Acima do limite a emissão é recusada, sem cortar linhas.
        $model = (array) DB::table('financial_operations')->where('kind', 'transfer')->first();
        $rows = array_map(static fn (int $number): array => [...$model, 'id' => 10_000 + $number, 'number' => 10_000 + $number, 'submission_id' => null], range(1, 2500));
        foreach (array_chunk($rows, 50) as $chunk) {
            DB::table('financial_operations')->insert($chunk);
        }
        $this->getJson($this->url.'/movimentacoes/exportar/csv')->assertJsonValidationErrors('from');
        $this->getJson($this->url.'/movimentacoes/exportar/padrao')->assertJsonValidationErrors('from');
    }

    public function test_export_respects_permission_balance_and_account(): void
    {
        $url = $this->url.'/movimentacoes/exportar/';
        $operator = fn (string $name, string ...$slugs) => $this->operator($this->account, [
            [$this->role($this->account, $name, ['account.financial-transfers.list', ...$slugs]), AccessNode::tenant($this->account->id)],
        ]);
        $this->actingAs($operator('Lista'))->getJson($url.'csv')->assertForbidden();
        $this->getJson($this->url.'/movimentacoes')->assertOk()->assertJsonPath('can_export', false);

        $this->actingAs($operator('Exporta', 'account.financial-transfers.export'));
        foreach (['padrao', 'analitico', 'sintetico', 'csv'] as $layout) {
            $text = $this->file($layout, '');
            $this->assertStringContainsString('120,00', $text);
            $this->assertDoesNotMatchRegularExpression('/saldo|500,00|380,00/i', $text, $layout);
        }

        $other = $this->account('Outra conta');
        $this->actingAs($this->administrator($other))->getJson($url.'csv')->assertNotFound();
    }

    public function test_accounts_file_follows_the_type_period_and_permissions(): void
    {
        $url = $this->url.'/contas/exportar/';
        $cash = DB::table('financial_accounts')->where('name', 'Caixa')->value('type_id');
        $csv = (string) $this->get($url.'csv?from=2027-01-05&to=2027-01-05&type='.$cash)->assertOk()->getContent();
        $this->assertStringContainsString('"Saldo em 05/01/2027";"Saldo atual"', $csv);
        $this->assertStringContainsString('Disponível;Caixa;Caixa;;', $csv);
        $this->assertStringContainsString(';Ativa;0,00;120,00;380,00;380,00', $csv);
        $this->assertStringNotContainsString('Cofre', (string) $this->get($url.'csv?type=999999')->assertOk()->getContent());
        $text = $this->text((string) $this->get($url.'pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent());
        foreach (['Contas Financeiras', 'Tipo: todos', 'Disponível', 'Cofre', '380,00', '500,00'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }

        $operator = fn (string $name, string ...$slugs) => $this->operator($this->account, [
            [$this->role($this->account, $name, ['account.financial-accounts.list', ...$slugs]), AccessNode::tenant($this->account->id)],
        ]);
        $this->actingAs($operator('Lista contas'))->getJson($url.'csv')->assertForbidden();
        $this->actingAs($operator('Exporta contas', 'account.financial-accounts.export'));
        foreach (['csv', 'pdf'] as $format) {
            $content = (string) $this->get($url.$format)->assertOk()->getContent();
            $content = $format === 'pdf' ? $this->text($content) : $content;
            $this->assertStringContainsString('Cofre', $content);
            $this->assertDoesNotMatchRegularExpression('/saldo|380,00|500,00/i', $content);
        }
        $this->actingAs($this->administrator($this->account('Conta alheia')))->getJson($url.'csv')->assertNotFound();
    }

    private function transfer(string $source, string $target, string $amount, string $date, string $description): int
    {
        $this->postJson($this->url.'/movimentacoes/transferencias', [
            'source_id' => $this->accounts[$source], 'target_id' => $this->accounts[$target], 'amount' => $amount,
            'effective_on' => $date, 'document_number' => 'DOC', 'description' => $description, 'submission_key' => $description, 'acknowledged' => true,
        ])->assertOk();

        return (int) DB::table('financial_operations')->max('id');
    }

    /** Conteúdo do CSV ou texto desenhado no PDF. */
    private function file(string $layout, string $query): string
    {
        $response = $this->get($this->url.'/movimentacoes/exportar/'.$layout.'?'.$query)->assertOk();
        if ($layout === 'csv') {
            return $response->streamedContent();
        }
        $response->assertHeader('Content-Type', 'application/pdf');

        return $this->text((string) $response->getContent());
    }

    private function text(string $pdf): string
    {
        $text = '';
        preg_match_all('/Length (\d+)>>\nstream\n/', $pdf, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as $index => $match) {
            $stream = @gzuncompress(substr($pdf, $match[1] + strlen($match[0]), (int) $matches[1][$index][0]));
            preg_match_all('/\((.*)\) Tj/', $stream === false ? '' : $stream, $parts);
            $text .= implode(' ', $parts[1])."\n";
        }

        return mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }
}
