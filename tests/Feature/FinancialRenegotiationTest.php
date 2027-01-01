<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Domain\Contracts\InstallmentLockSource;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Concerns\BuildsCommercialScenario;
use Tests\TestCase;

/** Renegociação das parcelas escolhidas (plano 005, seção 6.8): saldo que muda de título sem virar dinheiro nem receita nova. */
final class FinancialRenegotiationTest extends TestCase
{
    use BuildsCommercialScenario;
    use RefreshDatabase;

    private Client $account;

    private string $url;

    private int $customer;

    /** @var array<string,int> */
    private array $plans = [];

    /** @var array<string,int> */
    private array $centers = [];

    /** @var array<string,int> */
    private array $items = [];

    private int $method;

    private int $cash;

    private int $keys = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-10 12:00:00');
        $this->account = $this->account();
        $company = $this->company($this->account, 'Guanambi', '11222333');
        $this->actingAs($this->administrator($this->account));
        $this->url = '/contas/'.$this->account->code;

        foreach (['Mensalidades' => 'revenue', 'Cursos' => 'revenue', 'Juros' => 'revenue', 'Multas' => 'revenue', 'Descontos' => 'expense', 'Compras' => 'expense', 'Juros pagos' => 'expense'] as $name => $result) {
            $this->postJson($this->url.'/plano-de-contas', [
                'name' => $name, 'analytical' => true, 'nature' => 'result', 'result_classification' => $result,
            ])->assertOk();
            $this->plans[$name] = (int) DB::table('item_financial_references')->where('name', $name)->value('id');
        }
        foreach (['Centro A', 'Centro B'] as $name) {
            $this->postJson($this->url.'/centros-de-custo', ['name' => $name, 'analytical' => true])->assertOk();
            $this->centers[$name] = (int) DB::table('item_financial_references')->where('name', $name)->value('id');
        }
        $this->postJson($this->url.'/unidades-de-medida', ['name' => 'Unidade', 'abbreviation' => 'UN'])->assertOk();
        foreach (['Mensalidade' => 'Mensalidades', 'Curso' => 'Cursos'] as $name => $plan) {
            $this->postJson($this->url.'/itens', [
                'description' => $name, 'unit' => DB::table('item_units')->where('account_id', $this->account->id)->value('code'),
                'sale_price' => '1.00', 'reference_cost' => '0.00', 'revenue' => true, 'expense' => true, 'active' => true,
                'revenue_plan_id' => $this->plans[$plan], 'expense_plan_id' => $this->plans['Compras'],
            ])->assertOk();
            $this->items[$name] = (int) DB::table('items')->where('description', $name)->value('id');
        }
        $person = DB::table('people')->insertGetId([
            'account_id' => $this->account->id, 'name' => 'Ana Cliente', 'document' => '11444777000161',
            'person_type' => 'company', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['customers', 'suppliers'] as $table) {
            $this->customer = DB::table($table)->insertGetId([
                'account_id' => $this->account->id, 'company_id' => $company->id, 'person_id' => $person, 'active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->postJson($this->url.'/financeiro/formas-de-pagamento/sugestoes', ['names' => ['Pix']])->assertOk();
        $this->method = (int) DB::table('payment_methods')->where('name', 'Pix')->value('id');
        $this->postJson($this->url.'/financeiro/contas', [
            'name' => 'Caixa', 'allows_negative' => true,
            'type_id' => DB::table('financial_account_types')->where('technical_key', 'cash')->value('id'),
        ])->assertOk();
        $this->cash = (int) DB::table('financial_accounts')->where('name', 'Caixa')->value('id');
        $this->patchJson($this->url.'/configuracoes/financeiro', ['parameters' => [
            'interest-received' => ['plan_id' => $this->plans['Juros']], 'fine-received' => ['plan_id' => $this->plans['Multas']],
            'financial-discount-granted' => ['plan_id' => $this->plans['Descontos']],
            'financial-discount-obtained' => ['plan_id' => $this->plans['Juros']], 'customer-refund' => ['plan_id' => $this->plans['Descontos']],
            'interest-paid' => ['plan_id' => $this->plans['Juros pagos']],
        ]])->assertOk();
    }

    public function test_balance_moves_to_a_new_title_without_money_nor_new_revenue(): void
    {
        $entry = $this->entry();
        $this->settle($entry, ['200.00'])->assertOk();
        $before = [$this->rows('financial_operations'), $this->rows('financial_movements'), $this->rows('financial_settlements')];
        $totals = $this->totals();

        $new = $this->renegotiate($entry, '460.00', ['interest' => '20.00', 'discount' => '10.00', 'items' => [$this->newItem('50.00')]]);

        $this->assertSame($before, [$this->rows('financial_operations'), $this->rows('financial_movements'), $this->rows('financial_settlements')]);
        $original = $this->details($entry);
        $this->assertSame(['renegotiated', '600.00'], [$original['status'], $original['net']]);
        $this->assertSame([['settled', '200.00', '0.00', '0.00'], ['renegotiated', '0.00', '200.00', '0.00'], ['renegotiated', '0.00', '200.00', '0.00']],
            array_map(static fn (array $row): array => [$row['status'], $row['settled'], $row['renegotiated'], $row['balance']], $original['installments']));
        $generated = $this->details($new);
        $this->assertSame(['open', 'renegotiated', '460.00', '2027-01'], [$generated['status'], $generated['origin'], $generated['net'], $generated['competence']]);
        $deal = $generated['renegotiations'][0];
        $this->assertSame(['200.00', '400.00', '20.00', '10.00', '50.00', '460.00'],
            [$deal['settled'], $deal['carried'], $deal['interest'], $deal['discount'], $deal['items'], $deal['total']]);
        $this->assertSame([$entry, $new], [$original['renegotiations'][0]['original']['id'], $original['renegotiations'][0]['generated']['id']]);

        // Só os ajustes e o item novo mudam os totais: o saldo não é contado duas vezes.
        $after = $this->totals();
        $this->assertSame(['600.00', '660.00'], [$totals['forecast'], $after['forecast']]);
        $this->assertSame(['400.00', '460.00'], [$totals['open'], $after['open']]);
        $this->assertSame($totals['paid'], $after['paid']);
        $this->assertSame(66000, $this->revenue());

        $this->settle($new, ['460.00'])->assertOk();
        $this->assertSame(66000, $this->cashTotal());
        $this->artisan('finance:check')->assertSuccessful();
    }

    public function test_each_plan_and_center_carries_exactly_what_was_missing(): void
    {
        $entry = $this->entry([
            ['Mensalidade', '100.00', ['Centro A' => '33.33', 'Centro B' => '66.67']], ['Curso', '50.01', ['Centro B' => '100.00']],
        ], ['150.01']);
        $this->settle($entry, ['70.00'])->assertOk();
        $paid = $this->classified("SELECT part.plan_id, part.center_id, SUM(part.amount) AS total FROM financial_settlement_apportionments part
            JOIN financial_settlements settlement ON settlement.id = part.settlement_id WHERE settlement.entry_id = {$entry} GROUP BY 1, 2");
        $new = $this->renegotiate($entry, '82.01', ['correction_mode' => 'percent', 'correction' => '2.50']);
        $this->assertSame('2.00', $this->details($new)['renegotiations'][0]['correction']);

        $line = "SELECT plan_id, center_id, SUM(net_amount) AS total FROM financial_entry_lines WHERE entry_id = %d AND type = 'item' GROUP BY 1, 2";
        $whole = $this->classified(sprintf($line, $entry));
        $carried = $this->classified(sprintf($line, $new));
        foreach ($whole as $key => $cents) {
            $this->assertSame($cents, $paid[$key] + $carried[$key], $key);
        }
        $this->assertSame($this->plans['Juros'], (int) DB::table('financial_entry_lines')->where('entry_id', $new)->where('type', 'correction')->value('plan_id'));
        $this->assertSame(['carried'], DB::table('financial_entry_items')->where('entry_id', $new)->distinct()->pluck('nature')->all());
        $this->artisan('finance:check')->assertSuccessful();
    }

    public function test_renegotiated_title_is_frozen_and_the_new_one_keeps_its_composition(): void
    {
        $entry = $this->entry();
        $this->settle($entry, ['200.00'])->assertOk();
        $this->settle($entry, ['0.00', '50.00'])->assertOk();
        $operation = (int) DB::table('financial_settlements')->max('operation_id');
        $new = $this->renegotiate($entry, '350.00');
        $blocked = fn (TestResponse $response) => $this->assertStringContainsString('no lançamento',
            (string) $response->assertJsonValidationErrors('_form')->json('errors._form.0'));

        $blocked($this->settle($entry, ['0.00', '10.00']));
        $blocked($this->send($entry, "baixas/{$operation}/estornar", ['reason' => 'Erro de registro']));
        $blocked($this->send($entry, 'cancelar', ['reason' => 'Lançada errada']));
        $blocked($this->send($entry, 'devolucoes', ['outcome' => 'owed', 'effective_on' => '2027-01-10', 'reason' => 'Cliente desistiu', 'total' => '10.00',
            'installments' => [['id' => $this->installments($entry)[0], 'amount' => '10.00']], 'payments' => [$this->payment('10.00')]]));
        $blocked($this->send($entry, 'renegociacao', $this->deal('350.00')));
        $this->getJson($this->path($entry).'/renegociacao?parcelas='.$this->installments($entry)[1])->assertJsonValidationErrors('_form');
        $this->getJson($this->path($entry).'/renegociacao')->assertNotFound();
        $this->send($new, 'cancelar', ['reason' => 'Lançada errada'])->assertJsonValidationErrors('_form');

        // No novo, só cabeçalho leve e parcelas mudam. Os itens enviados não são lidos.
        $this->patchJson($this->path($new), [
            'counterparty_id' => $this->customer, 'issued_on' => '2027-01-10', 'competence' => '2027-01', 'description' => 'Acordo da Ana',
            'items' => array_map(fn (array $row): array => ['id' => $row['id'], 'item_id' => $row['item_id'], 'quantity' => '9', 'unit_price' => '1.00'], $this->details($new)['items']),
            'installments' => [['due_on' => '2027-02-10', 'amount' => '150.00'], ['due_on' => '2027-03-10', 'amount' => '200.00']],
            ...$this->submission($new),
        ])->assertOk();
        $details = $this->details($new);
        $this->assertSame(['Acordo da Ana', '350.00', 2], [$details['description'], $details['net'], count($details['installments'])]);
        $this->artisan('finance:check')->assertSuccessful();
    }

    public function test_one_installment_is_renegotiated_and_the_rest_goes_on(): void
    {
        $entry = $this->entry([['Mensalidade', '100.01', ['Centro A' => '33.33', 'Centro B' => '66.67']], ['Curso', '199.99', []]], ['100.00', '100.00', '100.00']);
        [$first, $second, $third] = $this->installments($entry);
        $page = $this->getJson($this->path($entry).'/renegociacao?parcelas='.$second)->assertOk();
        $this->assertSame([[$second], 10000], [$page->json('installment_ids'), (int) round(100 * array_sum(array_column($page->json('carried'), 'amount')))]);
        $new = $this->renegotiate($entry, '110.00', ['installment_ids' => [$second], 'interest' => '10.00']);
        $states = fn (): array => array_column($this->details($entry)['installments'], 'status');
        $this->assertSame([['open', 'renegotiated', 'open'], 'open', true], [$states(), $this->details($entry)['status'], $this->details($entry)['renegotiated']]);

        // As outras seguem recebendo, mudando de vencimento e sendo renegociadas. A renegociada não.
        $this->settle($entry, ['0.00', '10.00'])->assertJsonValidationErrors(['_form' => 'A parcela 2 foi renegociada']);
        $save = function (array $changes) use ($entry): TestResponse {
            $details = $this->details($entry);
            $rows = array_map(static fn (array $row): array => [
                'id' => $row['id'], 'due_on' => $changes[$row['id']] ?? $row['due_on'], 'amount' => $row['amount'],
            ], $details['installments']);

            return $this->patchJson($this->path($entry), [
                'counterparty_id' => $this->customer, 'issued_on' => '2027-01-10', 'competence' => '2027-01',
                'items' => array_map(static fn (array $row): array => ['id' => $row['id'], 'item_id' => $row['item_id'], 'quantity' => '1', 'unit_price' => '1.00'], $details['items']),
                'installments' => $rows, ...$this->submission($entry),
            ]);
        };
        // Antecipada, a terceira passa à frente, e o número da renegociada continua o mesmo.
        $save([$third => '2027-01-15'])->assertOk();
        $this->assertSame([$first, $second, $third], $this->installments($entry));
        $this->settle($entry, ['60.00'])->assertOk();
        $save([$second => '2027-05-20'])->assertJsonValidationErrors('installments.1.due_on');
        $this->send($entry, 'cancelar', ['reason' => 'Lançada errada'])->assertJsonValidationErrors('_form');
        $last = $this->renegotiate($entry, '100.00', ['installment_ids' => [$third]]);
        $this->settle($entry, ['40.00'])->assertOk();
        $this->assertSame(['settled', 'renegotiated', 'renegotiated'], $states());

        // Cada linha do título fecha: o que foi recebido mais o que saiu em cada acordo.
        $parts = $this->classified('SELECT plan_id, center_id, SUM(total) AS total FROM (
            SELECT line.plan_id, line.center_id, part.amount AS total FROM financial_renegotiation_apportionments part
            JOIN financial_entry_lines line ON line.entry_item_id = part.entry_item_id AND line.type = part.type AND COALESCE(line.center_id, 0) = COALESCE(part.center_id, 0)
            UNION ALL SELECT part.plan_id, part.center_id, part.amount FROM financial_settlement_apportionments part) parts GROUP BY 1, 2');
        $this->assertSame($this->classified("SELECT plan_id, center_id, SUM(net_amount) AS total FROM financial_entry_lines WHERE entry_id = {$entry} GROUP BY 1, 2"), $parts);
        $this->assertSame(31000, $this->revenue());

        // Cada acordo é estornado por si, e a listagem diz qual vale para a parcela.
        $deals = array_column($this->details($entry)['renegotiations'], 'id');
        $listed = collect($this->getJson($this->url.'/financeiro/contas-a-receber')->json('rows.data'));
        $this->assertSame([null, ...$deals], $listed->where('entry_id', $entry)->sortBy('sequence')->pluck('deal_id')->all());
        $this->assertSame([$deals[0]], $listed->where('entry_id', $new)->pluck('deal_id')->all());
        $this->send($entry, "renegociacao/{$deals[0]}/estornar", ['reason' => 'Acordo desfeito'])->assertOk();
        $this->assertSame([['settled', 'open', 'renegotiated'], 'canceled', 'open'], [$states(), $this->details($new)['status'], $this->details($last)['status']]);
        $this->settle($entry, ['0.00', '100.00'])->assertOk();
        $this->assertSame('renegotiated', $this->details($entry)['status']);
        $this->artisan('finance:check')->assertSuccessful();
    }

    public function test_successive_deals_are_undone_from_the_last_one(): void
    {
        $first = $this->entry();
        $this->settle($first, ['200.00'])->assertOk();
        $second = $this->renegotiate($first, '420.00', ['interest' => '20.00']);
        $this->settle($second, ['42.00'])->assertOk();
        $third = $this->renegotiate($second, '378.00');

        $chain = $this->details($second)['renegotiations'];
        $this->assertSame([[$first, $second], [$second, $third]], array_map(static fn (array $row): array => [$row['original']['id'], $row['generated']['id']], $chain));
        // Os juros do primeiro acordo seguem no plano deles, e nada do segundo vira receita.
        $this->assertSame(1800, $this->classified("SELECT plan_id, NULL AS center_id, SUM(net_amount) AS total FROM financial_entry_lines WHERE entry_id = {$third} GROUP BY 1, 2")[$this->plans['Juros'].'|']);
        $this->assertSame(62000, $this->revenue());
        $this->assertSame(['620.00', '378.00'], [$this->totals()['forecast'], $this->totals()['open']]);

        $undo = fn (int $original, int $deal, ?string $key = null): TestResponse => $this->send($original, "renegociacao/{$deal}/estornar", ['reason' => 'Acordo desfeito'], $key);
        $this->assertStringContainsString('já foi renegociado', (string) $undo($first, $chain[0]['id'])->assertJsonValidationErrors('_form')->json('errors._form.0'));
        $undo($second, $chain[0]['id'])->assertNotFound();
        $undo($second, $chain[1]['id'])->assertOk();
        $this->assertSame(['canceled', 'partial'], [$this->details($third)['status'], $this->details($second)['status']]);

        $this->assertStringContainsString('tem recebimento registrado', (string) $undo($first, $chain[0]['id'])->assertJsonValidationErrors('_form')->json('errors._form.0'));
        $operation = (int) DB::table('financial_settlements')->where('entry_id', $second)->value('operation_id');
        $this->send($second, "baixas/{$operation}/estornar", ['reason' => 'Erro de registro'])->assertOk();
        $undo($first, $chain[0]['id'])->assertOk();
        $undo($first, $chain[0]['id'])->assertJsonValidationErrors('_form');

        $details = $this->details($first);
        $this->assertSame(['partial', '0.00', '200.00', '200.00'], [$details['status'], ...array_column($details['installments'], 'balance')]);
        $this->assertSame(20000, $this->cashTotal());
        $this->assertTrue($details['counterparty_locked']);
        // Desfeito, o título pode ser renegociado de novo, e a história inteira continua.
        $this->renegotiate($first, '400.00');
        $this->assertCount(3, $this->details($first)['renegotiations']);
        $this->artisan('finance:check')->assertSuccessful();
    }

    public function test_invalid_deals_change_nothing(): void
    {
        $entry = $this->entry();
        $attempt = fn (array $changes, string $total = '600.00'): TestResponse => $this->send($entry, 'renegociacao', [...$this->deal($total), ...$changes]);
        $attempt(['reason' => ''])->assertJsonValidationErrors('reason');
        $attempt(['confirmed' => false])->assertJsonValidationErrors('confirmed');
        $attempt(['discount' => '600.01'])->assertJsonValidationErrors('discount');
        $attempt(['discount' => '600.00'])->assertJsonValidationErrors('discount');
        $attempt(['discount_mode' => 'percent', 'discount' => '100.01'])->assertJsonValidationErrors('discount');
        $attempt(['renegotiated_on' => '2027-01-11'])->assertJsonValidationErrors('renegotiated_on');
        $attempt(['renegotiated_on' => '2027-01-09'])->assertJsonValidationErrors('renegotiated_on');
        $attempt(['installments' => [['due_on' => '2027-02-10', 'amount' => '599.99']]])->assertJsonValidationErrors('installments');
        $attempt(['items' => [[...$this->newItem('5.00'), 'item_id' => 999]]])->assertJsonValidationErrors('items.0.item_id');
        $attempt(['installment_ids' => []])->assertJsonValidationErrors('installment_ids');
        $attempt(['installment_ids' => [999]])->assertNotFound();
        $attempt(['version' => 99])->assertConflict();
        $this->assertSame([1, 0], [$this->rows('financial_entries'), $this->rows('financial_renegotiations')]);

        $this->app->instance('bloqueio', new class implements InstallmentLockSource
        {
            public function reasons(array $installmentIds): array
            {
                return array_fill_keys($installmentIds, 'Há um boleto ativo. Baixe o boleto antes.');
            }
        });
        $this->app->tag(['bloqueio'], 'finance.installment-lock');
        $attempt([])->assertJsonValidationErrors(['_form' => 'boleto']);
    }

    public function test_repeated_submission_creates_one_title_and_permissions_are_separate(): void
    {
        $entry = $this->entry();
        $body = [...$this->deal('600.00'), ...$this->submission($entry, 'mesma'), 'installment_ids' => $this->installments($entry)];
        $first = $this->postJson($this->path($entry).'/renegociacao', $body)->assertOk()->json('entry_id');
        $this->assertSame($first, $this->postJson($this->path($entry).'/renegociacao', $body)->assertOk()->json('entry_id'));
        $this->assertSame(2, $this->rows('financial_entries'));

        $other = $this->entry();
        $node = AccessNode::tenant($this->account->id);
        $role = $this->role($this->account, 'Consulta', ['account.receivables.list', 'account.receivables.view', 'account.receivables.settle']);
        $this->actingAs($this->operator($this->account, [[$role, $node]]));
        $this->getJson($this->path($other).'/renegociacao')->assertForbidden();
        $this->send($other, 'renegociacao', $this->deal('600.00'))->assertForbidden();
        $role = $this->role($this->account, 'Acordos', ['account.receivables.list', 'account.receivables.view', 'account.receivables.reschedule']);
        $this->actingAs($this->operator($this->account, [[$role, $node]]));
        $this->send($other, 'renegociacao', [...$this->deal('610.00'), 'interest' => '10.00'])->assertForbidden();
        $this->send($other, 'renegociacao', [...$this->deal('650.00'), 'items' => [$this->newItem('50.00')]])->assertForbidden();
        $this->send($other, 'renegociacao', $this->deal('600.00'))->assertOk();
    }

    public function test_listing_filters_and_reports_follow_the_deal(): void
    {
        $entry = $this->entry();
        $this->settle($entry, ['200.00'])->assertOk();
        $new = $this->renegotiate($entry, '400.00');
        $base = $this->url.'/financeiro/contas-a-receber';
        foreach (['status=renegotiated' => 2, 'status=settled' => 1, 'status=open' => 1, 'mark=generated' => 1, 'status=renegotiated,settled,open' => 4,
            'date_type=renegotiated&from=2027-01-10&to=2027-01-10' => 2, 'date_type=renegotiated&from=2027-01-11' => 0] as $query => $total) {
            $this->getJson($base.'?'.$query)->assertOk()->assertJsonPath('rows.total', $total);
        }
        $rows = collect($this->getJson($base)->json('rows.data'));
        $this->assertSame([true], $rows->where('entry_id', $new)->pluck('renegotiable')->all());
        $this->assertSame([false], $rows->where('entry_id', $entry)->pluck('renegotiable')->unique()->all());
        $csv = $this->get($base.'/exportar/csv?status=renegotiated')->assertOk()->streamedContent();
        $this->assertStringContainsString(';200,00;0,00;0,00;0,00;200,00;0,00;Renegociada', $csv);
        foreach (['retrato', 'paisagem', 'sintetico'] as $layout) {
            $this->get($base.'/exportar/'.$layout)->assertOk();
        }
        $this->travelTo('2027-06-01');
        $this->assertSame('400.00', $this->totals()['overdue']);
    }

    public function test_uneven_cents_and_repeated_deals_keep_the_title_balanced(): void
    {
        $entry = $this->entry([['Mensalidade', '100.00', []], ['Curso', '100.00', []], ['Mensalidade', '100.00', []]], ['300.00']);
        $this->settle($entry, ['0.01'])->assertOk();
        $this->send($entry, 'devolucoes', ['outcome' => 'owed', 'effective_on' => '2027-01-10', 'reason' => 'Cliente desistiu', 'total' => '0.01',
            'installments' => [['id' => $this->installments($entry)[0], 'amount' => '0.01']], 'payments' => [$this->payment('0.01')]])->assertOk();
        $refund = (int) DB::table('financial_operations')->where('kind', 'refund')->value('id');
        $this->settle($entry, ['299.98'])->assertOk();
        $this->send($entry, "devolucoes/{$refund}/estornar", ['reason' => 'Erro de registro'])->assertOk();
        $new = $this->renegotiate($entry, '0.01');
        $this->assertSame(1, $this->cents("SELECT SUM(gross_amount) AS total FROM financial_entry_items WHERE entry_id = {$new}"));

        // Os ajustes de cada acordo se juntam: a quantidade de itens não se multiplica.
        $title = $this->entry([['Mensalidade', '100.00', ['Centro A' => '50.00', 'Centro B' => '50.00']], ['Curso', '100.00', []]], ['200.00']);
        $total = 200;
        foreach (range(1, 5) as $round) {
            $total += 21;
            $title = $this->renegotiate($title, $total.'.00', ['correction' => '9.00', 'interest' => '7.00', 'fine' => '5.00']);
            $this->assertSame($round === 1 ? 2 : 5, DB::table('financial_entry_items')->where('entry_id', $title)->count());
        }
        $this->assertSame(30500, $this->revenue() - 30000);
        $details = $this->details($title);
        $this->patchJson($this->path($title), [
            'counterparty_id' => $this->customer, 'issued_on' => '2027-01-10', 'competence' => '2027-01',
            'items' => array_map(static fn (array $row): array => ['id' => $row['id'], 'item_id' => $row['item_id'], 'quantity' => '1', 'unit_price' => '1.00'], $details['items']),
            'installments' => [['id' => $details['installments'][0]['id'], 'due_on' => '2027-04-10', 'amount' => '305.00']], ...$this->submission($title),
        ])->assertOk();
        $this->artisan('finance:check')->assertSuccessful();
    }

    public function test_closed_period_other_account_and_ineligible_titles_are_refused(): void
    {
        $entry = $this->entry();
        $new = $this->renegotiate($entry, '600.00');
        $deal = $this->details($entry)['renegotiations'][0]['id'];
        $other = $this->entry();
        $canceled = $this->entry();
        $this->send($canceled, 'cancelar', ['reason' => 'Lançada errada'])->assertOk();
        $this->send($canceled, 'renegociacao', $this->deal('600.00'))->assertJsonValidationErrors('_form');
        $this->settle($canceled = $this->entry(), ['200.00', '200.00', '200.00'])->assertOk();
        $this->send($canceled, 'renegociacao', $this->deal('0.01'))->assertJsonValidationErrors('_form');

        DB::table('financial_period_locks')->insert([
            'account_id' => $this->account->id, 'company_id' => DB::table('financial_entries')->value('company_id'), 'locked_through' => '2027-01-10',
            'reason' => 'Mês conferido', 'user_id' => DB::table('users')->value('id'), 'created_at' => now(),
        ]);
        $this->send($other, 'renegociacao', $this->deal('600.00'))->assertJsonValidationErrors(['renegotiated_on' => 'bloqueado']);
        $this->send($entry, "renegociacao/{$deal}/estornar", ['reason' => 'Acordo desfeito'])->assertJsonValidationErrors(['_form' => 'bloqueado']);
        $this->assertSame('open', $this->details($new)['status']);

        $stranger = $this->account();
        $this->company($stranger, 'Outra', '44555666');
        $this->actingAs($this->administrator($stranger));
        $foreign = '/contas/'.$stranger->code.'/financeiro/contas-a-receber/'.$other;
        $this->postJson($foreign.'/renegociacao', [...$this->deal('600.00'), ...$this->submission($other), 'installment_ids' => $this->installments($other)])->assertStatus(404);
        $this->getJson($foreign.'/renegociacao')->assertStatus(404);
    }

    public function test_payables_and_refund_guards_use_the_same_rules(): void
    {
        $base = $this->url.'/financeiro/contas-a-pagar';
        $supplier = (int) DB::table('suppliers')->value('id');
        $this->postJson($base, [
            'counterparty_id' => $supplier, 'issued_on' => '2027-01-10', 'competence' => '2027-01', 'totals' => ['other_costs' => '30.00'],
            'modes' => ['other_costs' => 'general'],
            'items' => [['item_id' => $this->items['Curso'], 'quantity' => '1', 'unit_price' => '70.00', 'plan_id' => $this->plans['Compras']]],
            'installments' => [['due_on' => '2027-01-20', 'amount' => '100.00']], 'submission_key' => 'compra',
        ])->assertOk();
        $entry = (int) DB::table('financial_entries')->max('id');
        $new = (int) $this->postJson("{$base}/{$entry}/renegociacao", [...$this->deal('105.00'), 'interest' => '5.00', ...$this->submission($entry), 'installment_ids' => $this->installments($entry)])->assertOk()->json('entry_id');
        $this->assertSame(['Saldo: Curso', 'Saldo de outros custos: Curso'], DB::table('financial_entry_items')->where('entry_id', $new)->orderBy('position')->pluck('description')->all());
        $this->getJson($base)->assertOk()->assertJsonPath('totals.open', '105.00');

        // Devolução com a dívida mantida: o saldo que voltou também é renegociado, e ela fica presa ao acordo.
        $sale = $this->entry();
        $this->settle($sale, ['200.00'])->assertOk();
        $this->send($sale, 'devolucoes', ['outcome' => 'owed', 'effective_on' => '2027-01-10', 'reason' => 'Cliente desistiu', 'total' => '50.00',
            'installments' => [['id' => $this->installments($sale)[0], 'amount' => '50.00']], 'payments' => [$this->payment('50.00')]])->assertOk();
        $refund = (int) DB::table('financial_operations')->where('kind', 'refund')->value('id');
        $this->renegotiate($sale, '450.00');
        $this->send($sale, "devolucoes/{$refund}/estornar", ['reason' => 'Erro de registro'])->assertJsonValidationErrors('_form');
        $this->artisan('finance:check')->assertSuccessful();
    }

    /**
     * @param  list<array{string,string,array<string,string>}>  $items
     * @param  list<string>  $installments
     */
    private function entry(array $items = [['Mensalidade', '600.00', []]], array $installments = ['200.00', '200.00', '200.00']): int
    {
        return (int) $this->postJson($this->url.'/financeiro/contas-a-receber', [
            'counterparty_id' => (int) DB::table('customers')->value('id'), 'issued_on' => '2027-01-10', 'competence' => '2027-01',
            'items' => array_map(fn (array $item): array => [
                'item_id' => $this->items[$item[0]], 'quantity' => '1', 'unit_price' => $item[1],
                'plan_id' => $this->plans[$item[0] === 'Curso' ? 'Cursos' : 'Mensalidades'],
                'allocation' => array_map(fn (string $center, string $percent): array => ['center_id' => $this->centers[$center], 'percent' => $percent], array_keys($item[2]), $item[2]),
            ], $items),
            'installments' => array_map(static fn (string $amount, int $index): array => ['due_on' => '2027-0'.($index + 1).'-20', 'amount' => $amount], $installments, array_keys($installments)),
            'submission_key' => 'criar-'.(++$this->keys),
        ])->assertOk()->json('entry_id');
    }

    /** @return array<string,mixed> */
    private function deal(string $total): array
    {
        return [
            'renegotiated_on' => '2027-01-10', 'competence' => '2027-01', 'reason' => 'Acordo por telefone', 'confirmed' => true,
            'installments' => [['due_on' => '2027-02-10', 'amount' => $total]],
        ];
    }

    /** @param array<string,mixed> $changes */
    private function renegotiate(int $entry, string $total, array $changes = []): int
    {
        return (int) $this->send($entry, 'renegociacao', [...$this->deal($total), ...$changes])->assertOk()->json('entry_id');
    }

    /** @return array<string,mixed> */
    private function newItem(string $price): array
    {
        return ['item_id' => $this->items['Curso'], 'quantity' => '1', 'unit_price' => $price, 'plan_id' => $this->plans['Cursos']];
    }

    /** @param array<string,mixed> $body */
    private function send(int $entry, string $action, array $body, ?string $key = null): TestResponse
    {
        // Sem escolha, renegocia tudo o que tem saldo.
        $open = $action !== 'renegociacao' ? [] : ['installment_ids' => DB::table('financial_installments')->where('entry_id', $entry)
            ->whereRaw('ROUND(amount - settled_amount - renegotiated_amount, 2) > 0')->pluck('id')->all() ?: $this->installments($entry)];

        return $this->postJson($this->path($entry).'/'.$action, [...$this->submission($entry, $key), ...$open, ...$body]);
    }

    /** @param list<string> $amounts Uma por parcela, na ordem */
    private function settle(int $entry, array $amounts): TestResponse
    {
        $ids = $this->installments($entry);
        $amounts = array_filter($amounts, static fn (string $amount): bool => $amount !== '0.00');

        return $this->send($entry, 'baixas', ['settlement' => [
            'effective_on' => '2027-01-10', 'payments' => array_values(array_map($this->payment(...), $amounts)),
            'installments' => array_map(static fn (string $amount, int $index): array => ['id' => $ids[$index], 'principal' => $amount], $amounts, array_keys($amounts)),
        ]]);
    }

    /** @return array<string,mixed> */
    private function payment(string $amount): array
    {
        return ['payment_method_id' => $this->method, 'financial_account_id' => $this->cash, 'amount' => $amount];
    }

    /** @return array<string,mixed> */
    private function submission(int $entry, ?string $key = null): array
    {
        return ['version' => (int) DB::table('financial_entries')->where('id', $entry)->value('version'), 'submission_key' => $key ?? 'envio-'.(++$this->keys)];
    }

    /** @return list<int> */
    private function installments(int $entry): array
    {
        return array_values(DB::table('financial_installments')->where('entry_id', $entry)->orderBy('sequence')->pluck('id')->map(intval(...))->all());
    }

    private function path(int $entry): string
    {
        return $this->url.'/financeiro/contas-a-receber/'.$entry;
    }

    /** @return array<string,mixed> */
    private function details(int $entry): array
    {
        $details = (array) $this->getJson($this->path($entry))->assertOk()->json();

        // O SQLite devolve número onde o PostgreSQL devolve texto decimal.
        return [...$details, 'net' => number_format((float) $details['net'], 2, '.', '')];
    }

    /** @return array<string,string> */
    private function totals(): array
    {
        return (array) $this->getJson($this->url.'/financeiro/contas-a-receber')->assertOk()->json('totals');
    }

    private function rows(string $table): int
    {
        return DB::table($table)->count();
    }

    /** Receita por competência como a seção 12 do 005 define: o bruto transportado fica de fora. */
    private function revenue(): int
    {
        return (int) round(100 * (float) DB::table('financial_entry_items as item')->join('financial_entries as entry', 'entry.id', '=', 'item.entry_id')
            ->whereNull('entry.canceled_at')
            ->selectRaw("SUM(CASE WHEN item.nature = 'carried' THEN item.net_amount - item.gross_amount ELSE item.net_amount END) as total")->value('total'));
    }

    private function cents(string $sql): int
    {
        return (int) round(100 * (float) DB::selectOne($sql)?->total);
    }

    private function cashTotal(): int
    {
        return (int) round(100 * (float) DB::table('financial_movements')->sum('amount'));
    }

    /** @return array<string,int> */
    private function classified(string $sql): array
    {
        $rows = [];
        foreach (DB::select($sql) as $row) {
            $rows[$row->plan_id.'|'.$row->center_id] = (int) round(100 * (float) $row->total);
        }

        return $rows;
    }
}
