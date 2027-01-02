<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Domain\Models\FinancialEntryAttachment;
use App\Domains\Organization\Domain\Models\DocumentSettings;
use App\Domains\Organization\Domain\ValueObjects\ReceiptText;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\Feature\Concerns\BuildsCommercialScenario;
use Tests\TestCase;

/** Dinheiro que entra, volta e é estornado. Os fluxos completos são homologados pela interface. */
final class FinancialSettlementTest extends TestCase
{
    use BuildsCommercialScenario;
    use RefreshDatabase;

    private Client $account;

    private string $url;

    private int $customer;

    private int $item;

    private int $plan;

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

        $this->plan = $this->plan('Vendas', 'revenue');
        $this->postJson($this->url.'/unidades-de-medida', ['name' => 'Unidade', 'abbreviation' => 'UN'])->assertOk();
        $this->postJson($this->url.'/itens', [
            'description' => 'Consultoria', 'unit' => DB::table('item_units')->where('account_id', $this->account->id)->value('code'),
            'sale_price' => '60.00', 'reference_cost' => '0.00', 'revenue' => true, 'expense' => false, 'active' => true,
            'revenue_plan_id' => $this->plan,
        ])->assertOk();
        $this->item = (int) DB::table('items')->value('id');
        $person = DB::table('people')->insertGetId([
            'account_id' => $this->account->id, 'name' => 'Ana Cliente', 'document' => '11444777000161',
            'person_type' => 'company', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->customer = DB::table('customers')->insertGetId([
            'account_id' => $this->account->id, 'company_id' => $company->id, 'person_id' => $person, 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson($this->url.'/financeiro/formas-de-pagamento/sugestoes', ['names' => ['Pix']])->assertOk();
        $this->method = (int) DB::table('payment_methods')->where('name', 'Pix')->value('id');
        $this->postJson($this->url.'/financeiro/contas', [
            'name' => 'Caixa', 'allows_negative' => false, 'plan_id' => $this->plan('Disponibilidades', 'asset'),
            'type_id' => DB::table('financial_account_types')->where('technical_key', 'cash')->value('id'),
        ])->assertOk();
        $this->cash = (int) DB::table('financial_accounts')->where('name', 'Caixa')->value('id');
    }

    public function test_financial_account_requires_a_plan_until_accounting_settings_release_it(): void
    {
        $url = $this->url.'/financeiro/contas';
        $type = DB::table('financial_account_types')->where('technical_key', 'cash')->value('id');
        $input = ['name' => 'Cofre', 'allows_negative' => false, 'type_id' => $type];
        $this->getJson($url.'/opcoes')->assertOk()->assertJsonPath('plan_required', true);
        $this->postJson($url, $input)->assertUnprocessable()->assertJsonValidationErrors('plan_id');
        $this->patchJson($url.'/'.$this->cash, [...$input, 'name' => 'Caixa'])->assertUnprocessable()->assertJsonValidationErrors('plan_id');

        $this->patchJson($this->url.'/configuracoes/contabil/financial-accounts', ['plan_required' => false, 'cost_center_required' => true])->assertOk();
        $this->getJson($url.'/opcoes')->assertOk()->assertJsonPath('plan_required', false);
        $this->postJson($url, $input)->assertOk();
        $this->assertDatabaseHas('financial_accounts', ['name' => 'Cofre', 'plan_id' => null]);
    }

    public function test_bank_catalog_loads_once_at_startup_and_never_replaces_a_newer_list(): void
    {
        $this->artisan('banks:sync', ['--if-empty' => true])->assertSuccessful();
        $this->assertDatabaseHas('banks', ['account_id' => null, 'code' => '001', 'active' => true]);
        $codes = array_column((array) $this->getJson($this->url.'/financeiro/contas/opcoes')->json('banks'), 'code');
        $this->assertContains('341', $codes);

        DB::table('banks')->where('code', '001')->update(['name' => 'Nome mais novo']);
        $this->artisan('banks:sync', ['--if-empty' => true])->assertSuccessful();
        $this->assertDatabaseHas('banks', ['code' => '001', 'name' => 'Nome mais novo']);
    }

    /** O motivo é só texto de auditoria: o mesmo estorno serve para engano e para dinheiro devolvido ao cliente. */
    public function test_reversal_is_the_only_way_back_and_the_reason_changes_nothing(): void
    {
        foreach (['Lançado por engano', 'Devolução de dinheiro ao cliente'] as $index => $reason) {
            $entry = $this->receivable(key: 'titulo-'.$index);
            $this->settle($entry, '20.00')->assertOk();
            $this->settle($entry, '40.00')->assertOk();
            $operation = (int) DB::table('financial_operations')->where('kind', 'settlement')->max('id');
            $this->travelTo('2027-02-05 12:00:00');
            $this->reverse('receber', $entry, $operation, '')->assertJsonValidationErrors('reason');
            $this->reverse('receber', $entry, $operation, $reason)->assertOk();
            $this->reverse('receber', $entry, $operation, $reason)->assertUnprocessable();
            $this->travelBack();
            $this->travelTo('2027-01-10 12:00:00');
            $this->assertSame([2000, null], [$this->settled($entry), DB::table('financial_entries')->where('id', $entry)->value('canceled_at')]);
            $reversal = DB::table('financial_operations')->where('reversal_of_id', $operation)->sole();
            $this->assertSame([$reason, '2027-01-10'], [$reversal->reason, substr((string) $reversal->effective_on, 0, 10)]);
            $this->assertNotNull($reversal->user_id);
        }
        $this->assertSame(4000, $this->balance());
        $this->postJson($this->url."/financeiro/contas-a-receber/{$entry}/devolucoes", [])->assertNotFound();
        $this->assertSame([], array_filter(array_keys((array) config('permissions.abilities')), static fn (string $name): bool => str_ends_with($name, '.refund')));
        $this->artisan('finance:check')->assertSuccessful();
    }

    public function test_payments_on_different_dates_become_one_settlement_per_date(): void
    {
        $entry = $this->receivable();
        $installment = (int) DB::table('financial_installments')->where('entry_id', $entry)->value('id');
        $payment = fn (string $on, string $amount): array => [
            'payment_method_id' => $this->method, 'financial_account_id' => $this->cash, 'amount' => $amount, 'effective_on' => $on,
        ];
        $send = fn (array $payments) => $this->postJson($this->url.'/financeiro/contas-a-receber/'.$entry.'/baixas', [
            'version' => DB::table('financial_entries')->where('id', $entry)->value('version'), 'submission_key' => 'datas-'.(++$this->keys),
            'acknowledged' => true, 'settlement' => [
                'effective_on' => '2027-01-08', 'installments' => [['id' => $installment, 'principal' => '60.00']], 'payments' => $payments,
            ],
        ]);
        $send([$payment('2027-01-10', '35.00'), $payment('2027-01-08', '20.00')])->assertJsonValidationErrors('settlement.payments');
        $send([$payment('2027-01-10', '35.00'), $payment('2027-01-11', '25.00')])->assertUnprocessable();
        $this->assertSame([0, 0], [$this->balance(), $this->settled($entry)]);

        $send([$payment('2027-01-10', '35.00'), $payment('2027-01-08', '20.00'), $payment('2027-01-08', '5.00')])->assertOk();
        $this->assertSame([6000, 6000], [$this->balance(), $this->settled($entry)]);
        $this->assertEquals([['2027-01-08', 25], ['2027-01-10', 35]], DB::table('financial_settlements')->orderBy('effective_on')
            ->join('financial_settlement_installments as part', 'part.settlement_id', '=', 'financial_settlements.id')
            ->get(['effective_on', 'principal'])->map(fn ($row): array => [substr((string) $row->effective_on, 0, 10), (float) $row->principal])->all());
        $this->artisan('finance:check')->assertSuccessful();
    }

    public function test_repeated_and_stale_submissions_never_post_twice(): void
    {
        $entry = $this->receivable();
        $this->settle($entry, '10.00', 'mesma')->assertOk();
        $this->settle($entry, '10.00', 'mesma', 1)->assertOk();
        $this->settle($entry, '10.00', 'outra', 1)->assertConflict();
        $this->assertSame([1000, 1000], [$this->balance(), $this->settled($entry)]);
    }

    public function test_reading_does_not_allow_moving_money(): void
    {
        $entry = $this->receivable();
        $this->settle($entry, '50.00')->assertOk();
        $role = $this->role($this->account, 'Consulta', ['account.receivables.list', 'account.receivables.view']);
        $this->actingAs($this->operator($this->account, [[$role, AccessNode::tenant($this->account->id)]]));
        $this->settle($entry, '10.00')->assertForbidden();
        $this->reverse('receber', $entry, (int) DB::table('financial_operations')->max('id'))->assertForbidden();
        $this->assertSame(5000, $this->balance());
    }

    public function test_check_finds_a_daily_total_that_left_the_movements(): void
    {
        $this->settle($this->receivable(), '20.00')->assertOk();
        $this->artisan('finance:check')->assertSuccessful();

        DB::table('financial_daily_totals')->where('financial_account_id', $this->cash)->increment('inflow', 1);
        $this->artisan('finance:check')->assertFailed();
    }

    public function test_switch_hides_the_module_and_keeps_everything(): void
    {
        $entry = $this->receivable();
        config(['finance.enabled' => false]);

        $this->getJson($this->url.'/financeiro/contas-a-receber')->assertNotFound();
        $this->getJson($this->url.'/configuracoes/financeiro')->assertNotFound();
        $slugs = $this->getJson($this->url.'/itens')->assertOk()->json('auth.permissions');
        $this->assertNotContains('account.receivables.list', $slugs);
        $this->assertContains('account.items.list', $slugs);

        config(['finance.enabled' => true]);
        $this->getJson($this->url.'/financeiro/contas-a-receber/'.$entry)->assertOk();
    }

    public function test_attachments_are_private_checked_by_content_and_kept_after_removal(): void
    {
        Storage::fake(FinancialEntryAttachment::DISK);
        $entry = $this->receivable();
        $path = $this->url."/financeiro/contas-a-receber/{$entry}/anexos";
        $pdf = fn (string $extra = ''): UploadedFile => UploadedFile::fake()->createWithContent('../../nota.exe', "%PDF-1.4\n{$extra}%%EOF");

        $this->post($path, ['file' => UploadedFile::fake()->createWithContent('falso.pdf', '<script></script>')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $id = $this->post($path, ['file' => $pdf()])->assertOk()->assertJsonPath('attachments.0.name', 'nota.exe.pdf')
            ->json('attachments.0.id');
        $this->post($path, ['file' => $pdf()], ['Accept' => 'application/json'])->assertJsonValidationErrors('file');
        Storage::disk(FinancialEntryAttachment::DISK)->assertCount('/', 1, true);

        $this->get("{$path}/{$id}")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        // O mesmo arquivo não sai por outro lançamento nem pelo outro lado.
        $other = $this->receivable(key: 'outro');
        $this->getJson($this->url."/financeiro/contas-a-receber/{$other}/anexos/{$id}")->assertNotFound();
        $this->getJson($this->url."/financeiro/contas-a-pagar/{$entry}/anexos/{$id}")->assertNotFound();

        $this->deleteJson("{$path}/{$id}")->assertOk()->assertJsonPath('attachments', []);
        $this->getJson("{$path}/{$id}")->assertNotFound();
        Storage::disk(FinancialEntryAttachment::DISK)->assertCount('/', 1, true);
        $this->assertDatabaseHas('audit_records', ['entity_type' => 'financial-attachment', 'entity_id' => $id, 'event' => 'updated']);
    }

    public function test_sale_keeps_the_terminal_balance_equal_to_the_schedule_until_reversed(): void
    {
        $terminal = $this->terminal();
        $entry = $this->receivable();
        $installment = $this->installment($entry);
        $method = (int) DB::table('payment_methods')->where('name', 'Cartão de crédito')->value('id');
        $sale = fn (array $card, string $key): array => [
            'submission_key' => $key, 'version' => DB::table('financial_entries')->where('id', $entry)->value('version'),
            'settlement' => [
                'effective_on' => '2027-01-10', 'installments' => [['id' => $installment, 'principal' => '30.00']],
                'payments' => [['payment_method_id' => $method, 'amount' => '30.00', 'reference' => '0',
                    'card' => ['terminal_id' => $terminal, 'modality' => 'installments', 'installments' => 2, ...$card]]],
            ],
        ];
        $settle = $this->url.'/financeiro/contas-a-receber/'.$entry.'/baixas';

        $this->postJson($settle, $sale(['schedule' => [
            ['due_on' => '2027-02-10', 'amount' => '10.00'], ['due_on' => '2027-03-10', 'amount' => '19.00'],
        ]], 'a'))->assertUnprocessable()->assertJsonValidationErrors('settlement.payments.0.card.schedule');
        $this->postJson($settle, $sale(['first_on' => '2027-01-09'], 'b'))
            ->assertUnprocessable()->assertJsonValidationErrors('settlement.payments.0.card.first_on');
        $this->assertDatabaseCount('card_transactions', 0);
        $this->postJson($this->url.'/financeiro/cartoes-a-receber/simular', [
            'amount' => '0.01', 'sold_on' => '2027-01-10', 'card' => ['terminal_id' => $terminal, 'modality' => 'installments', 'installments' => 2],
        ])->assertUnprocessable()->assertJsonValidationErrors('card.installments');
        $this->postJson($this->url.'/financeiro/contas', [
            'name' => 'Cartão à mão', 'allows_negative' => false, 'plan_id' => $this->plan('Recebíveis', 'asset'),
            'type_id' => DB::table('financial_account_types')->where('technical_key', 'card_receivable')->value('id'),
        ])->assertUnprocessable()->assertJsonValidationErrors('type_id');

        $this->postJson($settle, $sale(['schedule' => [
            ['due_on' => '2027-02-10', 'amount' => '10.00'], ['due_on' => '2027-03-10', 'amount' => '20.00'],
        ]], 'c'))->assertOk();
        $this->assertDatabaseCount('card_receivables', 2);
        $this->assertSame(1, DB::table('financial_installments')->where('entry_id', $entry)->count());
        $this->assertSame(30.0, (float) DB::table('financial_movements')->sum('amount'));
        $this->artisan('finance:check')->assertSuccessful();

        // Forma só crédito recusa débito, e a ficha aberta antes de outra edição não sobrescreve.
        $this->postJson($settle, $sale(['modality' => 'debit', 'installments' => 1], 'e'))
            ->assertUnprocessable()->assertJsonValidationErrors('settlement.payments.0.card.modality');
        $this->patchJson($this->url.'/financeiro/maquinetas/'.$terminal, [
            'name' => 'Balcão', 'number' => 'POS-1', 'plan_id' => DB::table('item_financial_references')->where('nature', 'asset')->where('analytical', true)->value('id'),
            'debit_days' => 1, 'first_unit' => 'days', 'first_count' => 30, 'next_unit' => 'months', 'fees_enabled' => false,
            'revision' => 'antiga',
        ])->assertConflict();

        $ids = DB::table('card_receivables')->orderBy('sequence')->pluck('id');
        $agenda = fn (string $second, int $version): TestResponse => $this->postJson($this->url.'/financeiro/cartoes-a-receber/'
            .DB::table('card_transactions')->value('id').'/agenda', ['version' => $version, 'reason' => 'Operadora mudou', 'schedule' => [
                ['id' => $ids[0], 'due_on' => '2027-02-15', 'amount' => '12.00'],
                ['id' => $ids[1], 'due_on' => '2027-03-10', 'amount' => $second],
            ]]);
        $agenda('19.00', 1)->assertUnprocessable()->assertJsonValidationErrors('schedule');
        $agenda('18.00', 1)->assertOk();
        $agenda('18.00', 1)->assertConflict();
        $this->assertDatabaseCount('card_receivable_revisions', 1);

        $operation = DB::table('financial_operations')->value('id');
        $reverse = ['submission_key' => 'd', 'reason' => 'Lançado errado',
            'version' => DB::table('financial_entries')->where('id', $entry)->value('version')];
        $this->postJson($settle.'/'.$operation.'/estornar', $reverse)->assertOk();
        $this->assertNotNull(DB::table('card_transactions')->value('reversal_operation_id'));
        $this->artisan('finance:check')->assertSuccessful();
    }

    /** Exemplos do plano 005, 8.4 e 6.10: a diferença nunca vira taxa, e desfazer volta ao início. */
    public function test_deposit_clears_only_what_was_informed_and_reverses_whole(): void
    {
        $terminal = $this->terminal(fees: true);
        $entry = $this->receivable('300.00');
        $sale = fn (array $card = []): array => ['effective_on' => '2027-01-10',
            'installments' => [['id' => $this->installment($entry), 'principal' => '300.00']],
            'payments' => [['payment_method_id' => DB::table('payment_methods')->where('receipt_behavior', 'acquirer')->value('id'),
                'amount' => '300.00', 'card' => ['terminal_id' => $terminal, 'modality' => 'credit']]]];
        $this->postJson($this->url."/financeiro/contas-a-receber/{$entry}/baixas", ['settlement' => $sale(), ...$this->submission($entry)])->assertOk();
        $receivable = (int) DB::table('card_receivables')->value('id');
        $bank = (int) DB::table('financial_accounts')->where('name', 'Banco')->value('id');
        $position = fn (): int => (int) round(100 * (float) DB::table('financial_movements')->where('financial_account_id', $bank)->sum('amount'));
        $clear = fn (string $amount, array $item = [], array $deposit = [], ?string $key = null, ?int $replaces = null): TestResponse => $this->postJson(
            $this->url.'/financeiro/cartoes-a-receber/depositos',
            ['replaces_id' => $replaces, 'replace_reason' => $replaces === null ? null : 'Valor trocado', 'submission_key' => $key ?? 'deposito-'.(++$this->keys), 'deposits' => [[
                'financial_account_id' => 999, 'effective_on' => '2027-01-10', 'reference' => 'DEP', 'amount' => $amount,
                'adjustments' => [], ...$deposit,
                'items' => [['receivable_id' => $receivable, 'account_id' => $bank, 'open' => '300.00', 'expected_fee' => '6.00', 'fee' => '6.00',
                    'pending' => '0.00', ...$item]],
            ]]],
        );
        $undo = fn (): TestResponse => $this->postJson($this->url.'/financeiro/cartoes-a-receber/depositos/'
            .DB::table('card_clearings')->max('operation_id').'/estornar', ['submission_key' => 'estorno-'.(++$this->keys), 'reason' => 'Erro de registro']);

        // Depósito menor: recusa sem explicação, e com ela só compensa a parte explicada.
        $clear('200.00')->assertUnprocessable()->assertJsonValidationErrors('deposits.0.amount');
        $clear('200.00', ['pending' => '94.00'])->assertUnprocessable()->assertJsonValidationErrors('deposits.0.items.0.nature');
        $clear('295.00')->assertUnprocessable();
        $clear('200.00', ['pending' => '94.00', 'nature' => 'partial'], key: 'uma')->assertOk();
        $clear('200.00', ['pending' => '94.00', 'nature' => 'partial'], key: 'uma')->assertOk();
        $clear('294.00')->assertConflict();
        $this->assertSame(20000, $position());
        $fee = DB::table('financial_entries')->where('origin', 'card_fee')->sole();
        $this->assertSame('6.00', number_format((float) $fee->net_amount, 2));
        $this->artisan('finance:check')->assertSuccessful();
        // A taxa sai com o depósito: o estorno em lote avisa, em vez de falhar sem explicação.
        $batch = $this->url.'/financeiro/contas-a-pagar/lote/estorno';
        $paid = $this->getJson($batch.'?parcelas='.$this->installment($fee->id))->assertOk()->json('rows.0');
        $this->assertStringContainsString('Desfaça a compensação', (string) $paid['block']);
        $this->postJson($batch, ['operations' => [$paid['operation_id']], 'reason' => 'Taxa errada', 'submission_key' => 'taxa'])
            ->assertJsonValidationErrors('operations.0');
        $clear('94.00', ['open' => '94.00', 'expected_fee' => '0.00', 'fee' => '0.00'])->assertOk();
        $this->assertSame(29400, $position());

        // No extrato, cada depósito é uma linha com a operadora, e o arquivo sai igual à tela.
        $statement = $this->url."/financeiro/extrato?account={$bank}&from=2027-01-01&to=2027-01-31";
        $line = ['type' => 'Depósito de cartão', 'amount' => '200.00', 'document' => 'DEP'];
        $page = $this->getJson($statement)->assertOk()->assertJsonCount(2, 'rows.data')->assertJsonPath('days.2027-01-10.count', 2);
        $this->assertEquals($line, array_intersect_key($page->json('rows.data.0'), $line));
        $this->assertSame(DB::table('card_clearings')->value('operator_name'), $page->json('rows.data.0.counterparty'));
        $csv = $this->get(str_replace('extrato?', 'extrato/csv?', $statement))->assertOk()->streamedContent();
        // Cabeçalho, duas movimentações e as duas vendas que compõem o depósito.
        $this->assertCount(5, explode("\r\n", trim($csv)));
        $this->assertStringContainsString(';94,00;;294,00;', $csv);
        foreach (['retrato', 'paisagem'] as $layout) {
            $pdf = $this->get(str_replace('extrato?', "extrato/{$layout}?", $statement))->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $text = $this->pdfText((string) $pdf->getContent());
            foreach (['Saldo anterior em 31/12/2026', 'Saldo final em 31/01/2027', '294,00', 'Ana Cliente, 1/1', 'Bruto 206,00; taxa 6,00', 'Depósito de cartão, entradas:'] as $expected) {
                $this->assertStringContainsString($expected, $text, $layout);
            }
        }
        $limited = $this->operator($this->account, [[$this->role($this->account, 'Extrato', ['account.financial-statements.view',
            'account.financial-statements.export', 'account.financial-balances.view']), AccessNode::tenant($this->account->id)]]);
        $administrator = auth()->user();
        $hidden = $this->actingAs($limited)->get(str_replace('extrato?', 'extrato/retrato?', $statement))->assertOk();
        $this->assertStringNotContainsString('Bruto', $this->pdfText((string) $hidden->getContent()));
        $this->actingAs($administrator);
        $settlement = DB::table('financial_operations')->where('kind', 'settlement')->value('id');
        $undo()->assertOk();
        $first = DB::table('card_clearings')->min('operation_id');
        $this->postJson($this->url."/financeiro/cartoes-a-receber/depositos/{$first}/estornar", ['submission_key' => 'x', 'reason' => 'Erro de registro'])->assertOk();
        $this->assertSame(0, $position());
        $this->assertNotNull(DB::table('financial_entries')->where('id', $fee->id)->value('canceled_at'));

        // Prazo olha só o que falta receber, e vencido não é situação.
        $receivables = fn (string $query) => $this->getJson($this->url.'/financeiro/cartoes-a-receber?'.$query);
        $receivables('due=upcoming')->assertOk()->assertJsonPath('rows.total', 1);
        $receivables('due=overdue')->assertOk()->assertJsonPath('rows.total', 0);
        $receivables('status=overdue')->assertUnprocessable();

        // Corrigir o depósito troca o anterior por inteiro.
        $clear('294.00')->assertOk();
        $clear('200.00', ['pending' => '94.00', 'nature' => 'partial'], replaces: (int) DB::table('card_clearings')->max('operation_id'))->assertOk();
        $this->assertSame(20000, $position());

        // A venda já depositada pode ser estornada: o que a operadora pagou fica a descontar, e o banco não muda.
        $this->reverse('receber', $entry, (int) $settlement)->assertOk();
        $this->assertSame([20000, 0], [$position(), $this->settled($entry)]);
        $this->reverse('receber', $entry, (int) $settlement)->assertUnprocessable();
        $this->getJson($this->url.'/financeiro/cartoes-a-receber?status=adjustment')->assertOk()->assertJsonPath('rows.total', 1)
            ->assertJsonPath('rows.data.0.adjustment', '206.00')->assertJsonPath('rows.data.0.status', 'reversed');
        $clear('94.00', ['open' => '94.00', 'expected_fee' => '0.00', 'fee' => '0.00'])->assertUnprocessable();
        $this->artisan('finance:check')->assertSuccessful();

        // O depósito seguinte desconta o estorno, e não mais do que ele.
        $returned = $receivable;
        $paid = (int) DB::table('card_clearings')->max('operation_id');
        $entry = $this->receivable('300.00', 'outra-venda');
        $this->postJson($this->url."/financeiro/contas-a-receber/{$entry}/baixas", ['settlement' => [...$sale(), 'installments' => [['id' => $this->installment($entry), 'principal' => '300.00']]],
            ...$this->submission($entry)])->assertOk();
        $next = ['receivable_id' => (int) DB::table('card_receivables')->max('id')];
        $discount = static fn (string $amount, string $open = '206.00'): array => ['adjustments' => [['receivable_id' => $returned, 'amount' => $amount, 'open' => $open]]];
        $clear('87.00', $next, $discount('207.00'))->assertUnprocessable()->assertJsonValidationErrors('deposits.0.adjustments');
        $clear('88.00', $next, $discount('206.00', '300.00'))->assertConflict();
        $clear('88.00', $next, $discount('206.00'))->assertOk();
        $this->assertSame(28800, $position());
        $this->getJson($this->url.'/financeiro/cartoes-a-receber?status=adjustment')->assertOk()->assertJsonPath('rows.total', 0);
        $shown = $this->getJson($this->url.'/financeiro/cartoes-a-receber/depositos/'.DB::table('card_clearings')->max('operation_id'))->assertOk();
        $this->assertEquals([206, $returned, 206], [$shown->json('adjustments_total'), $shown->json('adjustments.0.receivable_id'), $shown->json('adjustments.0.amount')]);
        $this->artisan('finance:check')->assertSuccessful();

        // O depósito que pagou a venda estornada só sai depois do que a descontou.
        $this->postJson($this->url."/financeiro/cartoes-a-receber/depositos/{$paid}/estornar", ['submission_key' => 'preso', 'reason' => 'Erro de registro'])
            ->assertUnprocessable()->assertJsonValidationErrors('_form');
        $undo()->assertOk();
        $this->assertSame(20000, $position());
        $this->postJson($this->url."/financeiro/cartoes-a-receber/depositos/{$paid}/estornar", ['submission_key' => 'solto', 'reason' => 'Erro de registro'])->assertOk();
        $this->assertSame(0, $position());
        $this->artisan('finance:check')->assertSuccessful();
    }

    /** A compensação só recebe a data: conta, taxa e líquido vêm do cadastro, e cada maquineta é um depósito. */
    public function test_compensation_follows_the_terminal_and_keeps_history(): void
    {
        $terminal = $this->terminal(fees: true);
        $entry = $this->receivable('300.00');
        $this->postJson($this->url."/financeiro/contas-a-receber/{$entry}/baixas", ['settlement' => ['effective_on' => '2027-01-10',
            'installments' => [['id' => $this->installment($entry), 'principal' => '300.00']],
            'payments' => [['payment_method_id' => DB::table('payment_methods')->where('receipt_behavior', 'acquirer')->value('id'),
                'amount' => '300.00', 'card' => ['terminal_id' => $terminal, 'modality' => 'installments', 'installments' => 3]]]],
            ...$this->submission($entry)])->assertOk();
        $ids = DB::table('card_receivables')->orderBy('sequence')->pluck('id')->all();
        $shown = (int) DB::table('card_terminals')->value('settlement_account_id');
        $row = function (int $id, string $fee = '2.00') use (&$shown): array {
            return ['id' => $id, 'open' => '100.00', 'fee' => $fee, 'account_id' => $shown];
        };
        $compensate = fn (array $rows, string $key): TestResponse => $this->postJson($this->url.'/financeiro/cartoes-a-receber/compensar',
            ['effective_on' => '2027-01-10', 'receivables' => $rows, 'submission_key' => $key, 'financial_account_id' => 999]);
        $compensate([$row($ids[0], '1.00')], 'a')->assertConflict();
        $compensate([$row($ids[0]), $row($ids[1])], 'b')->assertOk();
        $compensate([$row($ids[0]), $row($ids[1])], 'b')->assertOk();
        $compensate([$row($ids[1]), $row($ids[2])], 'c')->assertUnprocessable();
        $this->assertDatabaseCount('card_clearings', 1);
        $this->assertSame('196.00', number_format((float) DB::table('card_clearings')->value('deposited'), 2));
        $this->assertDatabaseHas('financial_entry_items', ['item_id' => null, 'plan_name' => 'Taxas', 'net_amount' => '4.00']);
        $listed = fn (): array => $this->getJson($this->url.'/financeiro/cartoes-a-receber')->assertOk()->json('rows.data.*.id');
        $this->assertSame($ids, $listed());

        // A edição não troca a conta. A ação própria pede motivo e só vale para o que está pendente.
        $old = (int) DB::table('card_terminals')->value('settlement_account_id');
        $new = (int) DB::table('financial_accounts')->insertGetId([...(array) DB::table('financial_accounts')->find($old), 'id' => null, 'name' => 'Banco 2', 'normalized_name' => 'banco 2']);
        $page = $this->getJson($this->url.'/financeiro/maquinetas')->assertOk()->assertJsonPath('rows.data.0.pending', 1)->assertJsonPath('rows.data.0.missing', []);
        $change = ['settlement_account_id' => $new, 'revision' => $page->json('rows.data.0.revision')];
        $url = $this->url.'/financeiro/maquinetas/'.$terminal;
        $this->patchJson($url, [...$change, 'name' => 'Balcão', 'number' => 'POS-1', 'plan_id' => $page->json('rows.data.0.plan_id'), 'debit_days' => 1,
            'first_unit' => 'days', 'first_count' => 30, 'next_unit' => 'months', 'fees_enabled' => false])->assertUnprocessable()->assertJsonValidationErrors('settlement_account_id');
        $this->postJson($url.'/conta-de-deposito', $change)->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($url.'/conta-de-deposito', [...$change, 'reason' => 'Trocou de banco'])->assertOk();
        // A janela aberta antes da troca mostrava a conta antiga.
        $compensate([$row($ids[2])], 'velha')->assertConflict();
        $shown = $new;
        // A correção não recebe o que não estava no depósito.
        $this->postJson($this->url.'/financeiro/cartoes-a-receber/depositos', ['replaces_id' => DB::table('card_clearings')->value('operation_id'),
            'replace_reason' => 'Trocar recebível', 'submission_key' => 'alheio', 'deposits' => [['effective_on' => '2027-01-10', 'amount' => '98.00', 'items' => [[
                'receivable_id' => $ids[2], 'open' => '100.00', 'expected_fee' => '2.00', 'fee' => '2.00', 'pending' => '0.00']]]]])
            ->assertUnprocessable()->assertJsonValidationErrors('_form');
        $compensate([$row($ids[2])], 'd')->assertOk();
        $this->assertSame([$old, $new], DB::table('card_clearings')->orderBy('id')->pluck('financial_account_id')->map(intval(...))->all());
        $this->assertSame($ids, $listed());
        $this->artisan('finance:check')->assertSuccessful();

        // Taxa vazia é configuração que falta, e zero é uma taxa.
        $form = ['name' => 'Link', 'number' => 'LINK', 'plan_id' => $page->json('rows.data.0.plan_id'), 'settlement_account_id' => $new, 'debit_days' => 1,
            'first_unit' => 'days', 'first_count' => 30, 'next_unit' => 'months', 'fees_enabled' => true, 'credit_rate' => '0', 'rates' => [['to' => 12, 'percent' => '0']],
            'supplier_id' => DB::table('card_terminals')->value('supplier_id'), 'fee_plan_id' => DB::table('card_terminals')->value('fee_plan_id')];
        $this->postJson($this->url.'/financeiro/maquinetas', [...$form, 'plan_id' => null, 'debit_rate' => '0'])->assertUnprocessable()->assertJsonValidationErrors('plan_id');
        $this->postJson($this->url.'/financeiro/maquinetas', [...$form, 'number' => ''])->assertUnprocessable()->assertJsonValidationErrors(['number', 'debit_rate', 'fixed_fee']);
        $this->postJson($this->url.'/financeiro/maquinetas', [...$form, 'debit_rate' => '0', 'fixed_fee' => '0'])->assertOk();
    }

    public function test_statement_files_keep_the_real_balance_and_respect_permission(): void
    {
        $entry = $this->receivable();
        $this->settle($entry, '50.00')->assertOk();
        $this->reverse('receber', $entry, (int) DB::table('financial_operations')->max('id'))->assertOk();
        $this->settle($entry, '60.00')->assertOk();
        $url = fn (string $layout, string $query = ''): string => $this->url."/financeiro/extrato/{$layout}?account={$this->cash}{$query}";
        $page = $this->getJson($url(''))->assertOk()->assertJsonPath('rows.data.0.method', 'Pix');
        $id = $page->json('rows.data.0.id');
        // Com o estorno escondido, o que está à mostra fecha: crédito de 60 e saldo de 60. Exibido, entram os dois lados.
        $this->assertEquals([60, 0, 60, 60], [$page->json('summary.credits'), $page->json('summary.debits'),
            $page->json('rows.data.0.balance'), $page->json('days.2027-01-10.closing')]);
        $shown = $this->getJson($url('', '&reversals=1'))->assertOk();
        $this->assertEquals([110, -50, [50, 0, 60]], [$shown->json('summary.credits'), $shown->json('summary.debits'),
            array_map(floatval(...), array_column($shown->json('rows.data'), 'balance'))]);
        $this->getJson(str_replace("account={$this->cash}", 'account=', $url('')))->assertOk()->assertJsonPath('rows.total', 0);
        $this->assertSame([$id, $id], [$page->json('days.2027-01-10.first'), $page->json('days.2027-01-10.last')]);
        $complete = $page->json('rows.data.0.tax_document');
        $this->assertMatchesRegularExpression('/^[\d.\/-]{14,18}$/', $complete);
        $administrator = auth()->user();
        $reader = $this->operator($this->account, [[$this->role($this->account, 'Leitura', ['account.financial-statements.view', 'account.financial-balances.view']), AccessNode::tenant($this->account->id)]]);
        $this->assertStringContainsString('**', $this->actingAs($reader)->getJson($url(''))->assertOk()->json('rows.data.0.tax_document'));
        $this->actingAs($administrator);
        foreach (['retrato', 'paisagem'] as $layout) {
            $text = $this->pdfText((string) $this->get($url($layout))->assertOk()->getContent());
            foreach (['2 movimentos de baixas estornadas não aparecem', ' - Pix', 'Recebimentos em Pix: 60,00', 'Total de créditos: 60,00', 'Saldo final em 10/01/2027: 60,00'] as $expected) {
                $this->assertStringContainsString($expected, $text, $layout);
            }
            $text = $this->pdfText((string) $this->get($url($layout, '&reversals=1'))->assertOk()->getContent());
            $this->assertStringContainsString('Estorno de baixa', $text);
            $this->assertStringContainsString('Total de créditos: 110,00', $text);
            $this->assertStringNotContainsString('não aparecem', $text);
            $empty = $this->pdfText((string) $this->get($url($layout, '&from=2026-01-01&to=2026-01-31'))->assertOk()->getContent());
            $this->assertStringContainsString('Nenhum movimento no período.', $empty);
        }
        $this->getJson($url('pdf'))->assertNotFound();
        $this->getJson($url('outro'))->assertNotFound();

        foreach (['account.financial-statements.export', 'account.financial-balances.view'] as $only) {
            $operator = $this->operator($this->account, [[$this->role($this->account, $only, ['account.financial-statements.view', $only]), AccessNode::tenant($this->account->id)]]);
            foreach (['retrato', 'paisagem', 'csv'] as $layout) {
                $this->actingAs($operator)->getJson($url($layout))->assertForbidden();
            }
        }
    }

    public function test_billing_a_card_creates_one_settled_payable_and_is_undone_with_it(): void
    {
        [$card, $supplier, $credit] = $this->corporateCard();
        $side = $this->url.'/financeiro';
        $list = $side.'/cartoes-a-pagar';
        $this->settle($this->receivable('100.00'), '100.00')->assertOk();
        $purchase = $this->purchase($card, $supplier, $credit, '100.00', 3);
        $this->purchase($card, $supplier, $credit, '60.00', 1);
        // No dia do fechamento, a compra vai para a fatura seguinte. Os centavos ficam nas primeiras parcelas.
        $this->assertSame([['2027-02-10', '33.34'], ['2027-02-10', '60.00'], ['2027-03-10', '33.33'], ['2027-04-10', '33.33']],
            DB::table('corporate_card_charges')->orderBy('closing_on')->orderBy('id')->get()
                ->map(fn ($row) => [substr($row->closing_on, 0, 10), number_format((float) $row->amount, 2, '.', '')])->all());
        $charges = DB::table('corporate_card_charges')->orderBy('closing_on')->orderBy('id')->pluck('id')->map(intval(...))->all();
        $february = [$charges[0], $charges[1]];
        $this->getJson($side.'/contas-a-pagar')->assertOk()->assertJsonPath('totals.paid', '160.00');

        // Sem item no cadastro, o cartão não fatura. A seleção vale para uma fatura só.
        DB::table('corporate_cards')->update(['item_id' => null]);
        $this->postJson($list.'/preparar', ['card' => $card, 'charges' => $february])->assertJsonValidationErrors('charges');
        DB::table('corporate_cards')->update(['item_id' => $this->item]);
        $this->postJson($list.'/preparar', ['card' => $card])->assertJsonValidationErrors('charges');
        $draft = $this->postJson($list.'/preparar', ['card' => $card, 'charges' => $february])->assertOk()
            ->assertJsonPath('total', '93.34')->assertJsonPath('due_on', '2027-02-20')->assertJsonPath('issued_on', '2027-01-10')
            ->assertJsonPath('supplier.value', (string) $supplier)->assertJsonPath('item.value', (string) $this->item)->json();
        $this->assertSame(0, DB::table('corporate_card_bills')->count());

        $safe = $this->safe();
        $form = $this->billing($draft, [[$this->cash, '50.00'], [$safe, '43.34']]);
        $store = fn (array $changes, string $key): TestResponse => $this->postJson($list.'/faturas', [...array_replace_recursive($form, $changes), 'submission_key' => $key]);
        // O que vem do cartão e das parcelas é conferido no servidor.
        $store(['counterparty_id' => $supplier + 1], 'e1')->assertJsonValidationErrors('counterparty_id');
        $store(['items' => [['item_id' => $this->item + 1]]], 'e2')->assertJsonValidationErrors('items.0.item_id');
        $store(['items' => [['unit_price' => '93.00']]], 'e3')->assertJsonValidationErrors('items.0.unit_price');
        $store(['installments' => [['due_on' => '2027-03-20']]], 'e4')->assertJsonValidationErrors('installments.0.due_on');
        $store(['settlement' => ['payments' => [['amount' => '40.00']]]], 'e5')->assertJsonValidationErrors('settlement.payments');
        $store(['settlement' => ['payments' => [['amount' => '50.01']]]], 'e6')->assertJsonValidationErrors('settlement.payments');
        $store(['settlement' => ['payments' => [['payment_method_id' => $credit]]]], 'e7')->assertJsonValidationErrors('settlement.payments.0.payment_method_id');
        $this->postJson($list.'/faturas', [...$form, 'settlement' => null, 'submission_key' => 'e8'])->assertJsonValidationErrors('settlement');
        $this->assertSame([0, 2, 10000], [DB::table('corporate_card_bills')->count(),
            DB::table('financial_entries')->where('direction', 'payable')->count(), $this->balance()]);

        $saved = $store([], 'fatura')->assertOk()->json();
        $this->assertSame($saved, $store([], 'fatura')->assertOk()->json());
        $store([], 'de-novo')->assertJsonValidationErrors('charges');
        $this->assertSame(5000, $this->balance());
        $this->artisan('finance:check')->assertSuccessful();
        $line = (int) DB::table('corporate_card_bills')->value('installment_id');
        $this->assertSame(['card_bill', 'settled'], [DB::table('financial_entry_items')->where('entry_id', $saved['entry_id'])->value('nature'),
            $this->getJson($side.'/contas-a-pagar/'.$saved['entry_id'])->assertOk()->json('status')]);

        // O arquivo traz só o que a tela filtrou: a fatura de março não leva as compras de fevereiro nem de abril.
        $file = $this->get("{$list}/exportar/csv?card={$card}&reference=2027-03")->assertOk();
        $file = (string) ($file->baseResponse instanceof StreamedResponse ? $file->streamedContent() : $file->getContent());
        $this->assertSame([1, 0, 0], [substr_count($file, '20/03/2027'), substr_count($file, '20/02/2027'), substr_count($file, '20/04/2027')]);
        $text = $this->pdfText((string) $this->get("{$list}/exportar/pdf?card={$card}&reference=2027-03")->assertOk()->getContent());
        $this->assertSame([true, false, false], array_map(fn (string $due): bool => str_contains($text, $due), ['20/03/2027', '20/02/2027', '20/04/2027']));

        // O título aparece na listagem, e os totais continuam sendo os das compras.
        $page = $this->getJson($side.'/contas-a-pagar')->assertOk()->assertJsonPath('totals.paid', '160.00')->assertJsonPath('totals.forecast', '160.00');
        $this->assertSame(['93.34', true], array_values(array_intersect_key(collect($page->json('rows.data'))->firstWhere('id', $line), ['amount' => 1, 'billed' => 1])));
        $csv = (string) $this->get($side.'/contas-a-pagar/exportar/csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('Fatura de cartão', $csv);
        $report = $this->pdfText((string) $this->get($side.'/contas-a-pagar/exportar/retrato')->assertOk()->getContent());
        $this->assertStringContainsString('fora dos totais', $report);
        $this->assertStringNotContainsString('253,34', $report);

        // Cada conta mostra a própria saída, com as compras discriminadas.
        foreach ([$this->cash => ['-50.00', '-43.34'], $safe => ['-43.34', '-50.00']] as $account => [$out, $other]) {
            $statement = $this->getJson("{$side}/extrato?account={$account}")->assertOk();
            $movement = collect($statement->json('rows.data'))->firstWhere('kind', 'card_bill_payment');
            $this->assertSame([$out, $line], [$movement['amount'], $movement['origin']['installment_id']]);
            $this->assertEqualsCanonicalizing(['33.34', '60.00', $other], array_column($statement->json('parts.'.$movement['id']), 'amount'));
            $text = $this->pdfText((string) $this->get("{$side}/extrato/retrato?account={$account}")->assertOk()->getContent());
            $this->assertStringContainsString('Pago por outra conta ou forma', $text);
        }
        $position = (int) DB::table('corporate_cards')->value('financial_account_id');
        $this->assertSame(-6666, (int) round(100 * (float) DB::table('financial_movements')->where('financial_account_id', $position)->sum('amount')));

        // Só o faturamento desfaz o próprio pagamento. O título é cancelado e as parcelas voltam.
        $operation = (int) DB::table('financial_operations')->where('kind', 'card_bill_payment')->value('id');
        $this->reverse('pagar', $saved['entry_id'], $operation)->assertJsonValidationErrors('_form');
        $undo = fn (string $reason, string $key): TestResponse => $this->postJson("{$list}/faturas/{$saved['bill_id']}/desfazer", ['reason' => $reason, 'submission_key' => $key]);
        $undo('', 'sem-motivo')->assertJsonValidationErrors('reason');
        $undo('Registro errado', 'desfazer')->assertOk();
        $undo('Registro errado', 'outra-vez')->assertUnprocessable();
        $this->assertSame([10000, 'Registro errado'], [$this->balance(), DB::table('financial_entries')->where('id', $saved['entry_id'])->value('cancel_reason')]);
        $this->getJson("{$list}?card={$card}")->assertOk()->assertJsonPath('open_count', 4);
        $this->artisan('finance:check')->assertSuccessful();

        // Faturada de novo, a compra estornada devolve a parcela paga como crédito, que abate a próxima.
        $store([], 'segunda')->assertOk();
        $settled = (int) DB::table('financial_settlements')->where('entry_id', $purchase)->value('operation_id');
        $this->reverse('pagar', $purchase, $settled)->assertOk();
        $this->assertSame('33.34', number_format((float) DB::table('corporate_card_charges')->where('direction', 'credit')->sole()->amount, 2));
        $this->postJson($list.'/preparar', ['card' => $card])->assertJsonValidationErrors('charges');
        $this->artisan('finance:check')->assertSuccessful();

        $operator = $this->operator($this->account, [[$this->role($this->account, 'Cartões', ['account.card-bills.list', 'account.card-bills.close']), AccessNode::tenant($this->account->id)]]);
        $this->actingAs($operator)->getJson("{$list}/exportar/csv?card={$card}")->assertForbidden();
        $this->getJson("{$list}?card={$card}")->assertOk()->assertJsonPath('bills.0.open', null)->assertJsonPath('abilities.close', false);
        $store([], 'sem-permissao')->assertForbidden();
    }

    public function test_a_billed_payable_accepts_new_items_without_touching_the_bill(): void
    {
        [$card, $supplier, $credit] = $this->corporateCard();
        $side = $this->url.'/financeiro';
        $this->settle($this->receivable('100.00'), '100.00')->assertOk();
        $this->purchase($card, $supplier, $credit, '50.00', 1);
        $draft = $this->postJson($side.'/cartoes-a-pagar/preparar', ['card' => $card])->assertOk()->json();
        $saved = $this->postJson($side.'/cartoes-a-pagar/faturas', [...$this->billing($draft, [[$this->cash, '50.00']]), 'submission_key' => 'fatura'])->assertOk()->json();
        $entry = $saved['entry_id'];
        $billed = (array) DB::table('financial_entry_items')->where('entry_id', $entry)->sole();
        $line = (int) DB::table('financial_installments')->where('entry_id', $entry)->value('id');
        $item = ['id' => $billed['id'], 'item_id' => $this->item, 'quantity' => '1', 'unit_price' => '50.00', 'plan_id' => $billed['plan_id']];
        $this->postJson($this->url.'/centros-de-custo', ['name' => 'Loja', 'analytical' => true])->assertOk();
        $center = (int) DB::table('item_financial_references')->where('name', 'Loja')->value('id');
        $extra = ['item_id' => $this->item, 'quantity' => '1', 'unit_price' => '20.00', 'plan_id' => $billed['plan_id'],
            'allocation' => [['center_id' => $center, 'percent' => '100']]];
        $paid = ['id' => $line, 'due_on' => '2027-02-20', 'amount' => '50.00'];
        $edit = fn (array $items, array $installments, array $more = []): TestResponse => $this->patchJson("{$side}/contas-a-pagar/{$entry}", [
            'counterparty_id' => $supplier, 'description' => 'Fatura', 'issued_on' => '2027-01-10', 'competence' => '2027-01',
            'items' => $items, 'installments' => $installments, ...$this->submission($entry), ...$more,
        ]);

        $edit([$item], [$paid], ['issued_on' => '2027-01-09'])->assertJsonValidationErrors('issued_on');
        $edit([$item], [$paid], ['competence' => '2027-05'])->assertJsonValidationErrors('competence');
        $edit([$extra], [$paid])->assertJsonValidationErrors('items');
        $edit([[...$item, 'unit_price' => '40.00']], [[...$paid, 'amount' => '40.00']])->assertJsonValidationErrors('items.0.item_id');
        $edit([[...$item, 'discount' => '5.00']], [$paid])->assertJsonValidationErrors('items.0.item_id');
        $edit([$item, $extra], [[...$paid, 'amount' => '70.00']])->assertJsonValidationErrors('installments.0.amount');
        $edit([$item, $extra], [$paid, ['key' => 'nova', 'due_on' => '2027-03-05', 'amount' => '20.00']])->assertOk();

        // O item novo é despesa comum e soma. O faturado continua fora.
        $this->assertSame(['card_bill', 'regular'], DB::table('financial_entry_items')->where('entry_id', $entry)->orderBy('position')->pluck('nature')->all());
        $this->getJson($side.'/contas-a-pagar')->assertOk()->assertJsonPath('totals.paid', '50.00')->assertJsonPath('totals.open', '20.00');
        $this->assertSame($billed, (array) DB::table('financial_entry_items')->where('id', $billed['id'])->sole());
        $this->artisan('finance:check')->assertSuccessful();

        // A parcela nova é paga e estornada como qualquer outra, e a baixa apropria só o item dela.
        $bill = "{$side}/cartoes-a-pagar/faturas/{$saved['bill_id']}";
        $new = (int) DB::table('financial_installments')->where('entry_id', $entry)->where('id', '<>', $line)->value('id');
        $this->patchJson($this->url.'/configuracoes/financeiro', ['parameters' => ['interest-paid' => ['plan_id' => $this->plan('Juros pagos', 'expense')]]])->assertOk();
        $this->postJson("{$side}/contas-a-pagar/{$entry}/baixas", [...$this->submission($entry), 'settlement' => ['effective_on' => '2027-01-10',
            'installments' => [['id' => $new, 'principal' => '20.00', 'interest' => '7.00']], 'payments' => [$this->payment('27.00')]]])->assertOk();
        $operation = (int) DB::table('financial_operations')->where('kind', 'settlement')->max('id');
        $shares = DB::table('financial_settlement_apportionments as part')->join('financial_settlements as settlement', 'settlement.id', '=', 'part.settlement_id')
            ->where('settlement.operation_id', $operation)->pluck('part.entry_item_id')->all();
        $this->assertNotContains($billed['id'], $shares);
        // Os juros são do item novo, no centro de custos dele. O faturado não muda nem com a parcela nova paga.
        $interest = DB::table('financial_settlement_apportionments')->where('component', 'interest')->sole();
        $this->assertSame([$center, 7.0], [(int) $interest->center_id, (float) $interest->amount]);
        $positions = DB::table('financial_entry_items')->where('entry_id', $entry)->orderBy('position')->pluck('id')->all();
        $edit([[...$item, 'complement' => 'Alterado'], [...$extra, 'id' => $positions[1]]],
            [$paid, ['id' => $new, 'due_on' => '2027-03-05', 'amount' => '20.00']])->assertOk();
        $this->assertNull(DB::table('financial_entry_items')->where('id', $billed['id'])->value('complement'));
        $this->postJson($bill.'/desfazer', ['reason' => 'Registro errado', 'submission_key' => 'presa', 'extras' => '20.00'])->assertJsonValidationErrors('_form');
        $this->reverse('pagar', $entry, $operation)->assertOk();

        // Desfazer cancela também o item novo, e por isso pede o valor que a pessoa viu.
        $this->getJson($bill)->assertOk()->assertJsonPath('entry.extras', '20.00');
        $this->postJson($bill.'/desfazer', ['reason' => 'Registro errado', 'submission_key' => 'cega'])->assertJsonValidationErrors('_form');
        $this->postJson($bill.'/desfazer', ['reason' => 'Registro errado', 'submission_key' => 'certa', 'extras' => '20.00'])->assertOk();
        $this->assertSame(10000, $this->balance());
        $this->artisan('finance:check')->assertSuccessful();
    }

    /** @return array{int,int,int} Cartão, fornecedor e forma que compra no cartão */
    private function corporateCard(): array
    {
        $side = $this->url.'/financeiro';
        $supplier = (int) $this->postJson($side.'/contas-a-pagar/contrapartes', ['document' => '60701190000104', 'name' => 'Banco emissor'])
            ->assertOk()->json('option.value');
        $this->postJson($side.'/formas-de-pagamento/sugestoes', ['names' => ['Cartão de crédito']])->assertOk();
        DB::table('items')->update(['expense' => true, 'expense_plan_id' => $this->plan('Despesas', 'expense')]);
        $card = ['name' => 'Empresa', 'last_digits' => '1234', 'supplier_id' => $supplier, 'closing_day' => 10, 'due_day' => 20,
            'plan_id' => $this->plan('Cartões a pagar', 'liability')];
        $this->postJson($side.'/cartoes-de-credito', $card)->assertJsonValidationErrors('item_id');
        $this->postJson($side.'/cartoes-de-credito', [...$card, 'item_id' => $this->item])->assertOk();

        return [(int) DB::table('corporate_cards')->value('id'), $supplier, (int) DB::table('payment_methods')->where('payment_behavior', 'corporate_card')->value('id')];
    }

    private function purchase(int $card, int $supplier, int $method, string $amount, int $installments): int
    {
        return (int) $this->postJson($this->url.'/financeiro/contas-a-pagar', [
            'counterparty_id' => $supplier, 'issued_on' => '2027-01-10', 'competence' => '2027-01', 'submission_key' => 'compra-'.(++$this->keys),
            'items' => [['item_id' => $this->item, 'quantity' => '1', 'unit_price' => $amount, 'plan_id' => DB::table('items')->value('expense_plan_id')]],
            'installments' => [['key' => 'a', 'due_on' => '2027-01-10', 'amount' => $amount]],
            'settlement' => ['effective_on' => '2027-01-10', 'installments' => [['key' => 'a', 'principal' => $amount]],
                'payments' => [['payment_method_id' => $method, 'amount' => $amount, 'card' => ['corporate_card_id' => $card, 'installments' => $installments]]]],
        ])->assertOk()->json('entry_id');
    }

    /** Outra conta de onde sai dinheiro. */
    private function safe(): int
    {
        $this->postJson($this->url.'/financeiro/contas', [
            'name' => 'Cofre', 'allows_negative' => true, 'plan_id' => DB::table('financial_accounts')->where('id', $this->cash)->value('plan_id'),
            'type_id' => DB::table('financial_account_types')->where('technical_key', 'cash')->value('id'),
        ])->assertOk();

        return (int) DB::table('financial_accounts')->where('name', 'Cofre')->value('id');
    }

    /**
     * A ficha como a tela envia, a partir do que o servidor preparou.
     *
     * @param  array<string,mixed>  $draft
     * @param  list<array{int,string}>  $payments
     * @return array<string,mixed>
     */
    private function billing(array $draft, array $payments): array
    {
        return [
            'card_id' => $draft['card_id'], 'charges' => $draft['charges'], 'counterparty_id' => (int) $draft['supplier']['value'],
            'description' => $draft['description'], 'issued_on' => $draft['issued_on'], 'competence' => substr($draft['issued_on'], 0, 7),
            'items' => [['item_id' => (int) $draft['item']['value'], 'quantity' => '1', 'unit_price' => $draft['total']]],
            'installments' => [['key' => 'a', 'due_on' => $draft['due_on'], 'amount' => $draft['total']]],
            'settlement' => ['effective_on' => '2027-01-10', 'installments' => [['key' => 'a', 'principal' => $draft['total']]],
                'payments' => array_map(fn (array $row): array => ['payment_method_id' => $this->method, 'financial_account_id' => $row[0], 'amount' => $row[1]], $payments)],
        ];
    }

    public function test_editing_the_due_date_is_not_a_renegotiation(): void
    {
        $base = $this->url.'/financeiro/contas-a-receber';
        $entry = $this->receivable();
        $id = $this->installment($entry);
        $edit = fn (string $due): TestResponse => $this->patchJson("{$base}/{$entry}", [
            'counterparty_id' => $this->customer, 'issued_on' => '2027-01-10', 'competence' => '2027-01',
            'items' => [['id' => (int) DB::table('financial_entry_items')->where('entry_id', $entry)->value('id'),
                'item_id' => $this->item, 'quantity' => '1', 'unit_price' => '60.00', 'plan_id' => $this->plan]],
            'installments' => [['id' => $id, 'due_on' => $due, 'amount' => '60.00']], ...$this->submission($entry),
        ]);
        $dates = fn (): array => array_map(static fn ($value): string => substr((string) $value, 0, 10),
            (array) DB::table('financial_installments')->where('id', $id)->first(['due_on', 'original_due_on']));
        $marked = fn (): int => $this->getJson($base.'?status=all&mark=generated')->assertOk()->json('rows.total');

        $edit('2027-01-11')->assertOk();
        $edit('2027-01-09')->assertJsonValidationErrors('installments.0.due_on');
        // Parcial: a data ainda muda, e o histórico guarda cada uma.
        $this->settle($entry, '20.00')->assertOk();
        $edit('2027-02-12')->assertOk();
        $this->assertSame(['due_on' => '2027-02-12', 'original_due_on' => '2027-01-20'], $dates());
        $this->assertSame([['2027-01-20', '2027-01-11'], ['2027-01-11', '2027-02-12']], array_map(
            static fn (array $change): array => [$change['from'], $change['to']],
            $this->getJson("{$base}/{$entry}")->assertOk()->json('installments.0.changes'),
        ));
        $this->assertSame(0, $marked());

        $this->settle($entry, '40.00')->assertOk();
        $edit('2027-02-20')->assertJsonValidationErrors('installments.0.due_on');
        $this->artisan('finance:check')->assertSuccessful();
    }

    public function test_last_changed_entry_comes_first_and_the_list_shows_its_description(): void
    {
        $base = $this->url.'/financeiro/contas-a-receber';
        $order = fn (): array => $this->getJson($base.'?status=all')->assertOk()->json('rows.data.*.entry_id');
        $first = $this->receivable('60.00', 'primeira');
        $this->travel(1)->minutes();
        $second = $this->receivable('35.00', 'segunda');
        $this->assertSame([$second, $first], $order());

        $this->travel(1)->minutes();
        $this->settle($first, '20.00')->assertOk();
        $this->assertSame([$first, $second], $order());

        $this->travel(1)->minutes();
        $this->postJson($base."/{$second}/cancelar", ['reason' => 'Lançada errada', ...$this->submission($second)])->assertOk();
        $this->assertSame([$second, $first], $order());

        $this->travel(1)->minutes();
        $operation = (int) DB::table('financial_settlements')->where('entry_id', $first)->value('operation_id');
        $this->reverse('receber', $first, $operation)->assertOk();
        $this->assertSame([$first, $second], $order());

        // Sem descrição própria, vale o nome do item. A busca encontra os dois.
        DB::table('financial_entries')->where('id', $second)->update(['description' => 'Aluguel de janeiro']);
        $this->getJson($base.'?status=all&search=aluguel')->assertOk()->assertJsonCount(1, 'rows.data')
            ->assertJsonPath('rows.data.0.title', 'Aluguel de janeiro');
        $this->getJson($base.'?status=all&search=consultoria')->assertOk()->assertJsonCount(2, 'rows.data')
            ->assertJsonPath('rows.data.0.title', 'Consultoria');
    }

    public function test_export_follows_the_screen_filters_and_its_own_permission(): void
    {
        $paid = $this->receivable('60.00', 'paga');
        $this->settle($paid, '20.00')->assertOk();
        $canceled = $this->receivable('35.00', 'cancelada');
        $this->postJson($this->url."/financeiro/contas-a-receber/{$canceled}/cancelar", [
            'reason' => 'Lançada errada', ...$this->submission($canceled),
        ])->assertOk();
        $base = $this->url.'/financeiro/contas-a-receber';
        $csv = fn (string $query): string => $this->get($base.'/exportar/csv?'.$query)->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="contas-a-receber.csv"')->streamedContent();

        $lines = explode("\r\n", trim($csv('status=all')));
        $this->assertCount(3, $lines);
        $this->assertStringContainsString('"Ana Cliente";11.444.777/0001-61;', $lines[1]);
        $this->assertStringContainsString(';Consultoria;', $lines[1]);
        $this->assertStringContainsString(';10/01/2027;Caixa;;60,00;0,00;0,00;20,00;0,00;40,00;Parcial', $lines[1]);
        $this->assertStringEndsWith(';35,00;0,00;0,00;0,00;0,00;0,00;Cancelada', $lines[2]);

        // Cada filtro novo encontra e exclui, na tela e no arquivo.
        $found = fn (string $query): int => $this->getJson($base.'?status=all&'.$query)->assertOk()->json('rows.total');
        foreach ([
            'counterparty='.$this->customer => 2, 'counterparty=999' => 0, 'counterparty_status=inactive' => 0,
            'counterparty_status=active' => 2, 'description=consul' => 2, 'description=outra' => 0, 'item='.$this->item => 2,
            'item=999' => 0, 'seller=999' => 0, 'tag=999' => 0, 'paid_method='.$this->method => 1, 'account='.$this->cash => 1,
            'account='.$this->cash.'&paid_method=999' => 0, 'value_from=40&value_to=60' => 1,
            'value_type=balance&value_from=40&value_to=40' => 1, 'value_type=paid&value_from=20' => 1, 'value_type=paid&value_to=19.99' => 1,
            'date_type=canceled&from=2027-01-10&to=2027-01-10' => 1, 'date_type=canceled&from=2027-01-11' => 0,
            'date_type=renegotiated&from=2027-01-01' => 0,
        ] as $query => $total) {
            $this->assertSame($total, $found($query), $query);
            $this->assertCount($total + 1, explode("\r\n", trim($csv('status=all&'.$query))), $query);
        }
        $this->getJson($base.'?status=open,partial')->assertOk()->assertJsonPath('rows.total', 1);
        $this->getJson($base.'?status=all&item='.$this->item)->assertJsonPath('selected.item.label', 'Consultoria');
        // Sem digitar nada, a busca já traz a lista, com o documento completo para quem consulta clientes.
        $this->getJson($base.'/contrapartes')->assertOk()->assertJsonPath('more', false)
            ->assertJsonPath('options.0.document', '11.444.777/0001-61');
        $this->getJson($base.'/contrapartes?page=2')->assertOk()->assertJsonCount(0, 'options');
        $this->getJson($base.'/itens')->assertOk()->assertJsonPath('options.0.label', 'Consultoria');
        $this->getJson($base.'/filtros/contrapartes?q=Ana')->assertOk()->assertJsonPath('options.0.value', (string) $this->customer);

        // Situações somam entre si. Sem nenhuma, vêm todas, inclusive a cancelada.
        foreach (['' => 2, 'partial' => 1, 'canceled' => 1, 'partial,canceled' => 2, 'open,settled' => 0, 'all' => 2,
            'open,partial,settled' => 1] as $status => $total) {
            $this->getJson($base.'?status='.$status)->assertOk()->assertJsonPath('rows.total', $total);
        }
        $this->travelTo('2027-02-20');
        // Vencer não muda a situação: a parcela segue parcial e só o prazo a separa.
        $this->getJson($base.'?status=partial&due=overdue')->assertOk()->assertJsonPath('rows.total', 1)
            ->assertJsonPath('rows.data.0.status', 'partial')->assertJsonPath('rows.data.0.overdue', true);
        $this->getJson($base.'?due=upcoming')->assertOk()->assertJsonPath('rows.total', 0);
        $this->travelBack();
        $this->getJson($base.'?status=outra')->assertUnprocessable();

        foreach (['retrato', 'paisagem', 'sintetico'] as $layout) {
            $pdf = (string) $this->get($base.'/exportar/'.$layout.'?status=all')->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')->getContent();
            $this->assertStringStartsWith('%PDF-1.4', $pdf);
            $this->assertStringContainsString($layout === 'retrato' ? '[0 0 595 842]' : '[0 0 842 595]', $pdf);
        }
        $this->get($base.'/exportar/retrato?mark=reversed&status=open,partial&due=overdue')->assertOk();
        $this->get($base.'/exportar/xls')->assertNotFound();

        $role = $this->role($this->account, 'Consulta', ['account.receivables.list']);
        $this->actingAs($this->operator($this->account, [[$role, AccessNode::tenant($this->account->id)]]));
        $this->getJson($base)->assertOk()->assertJsonPath('abilities.export', false);
        $this->getJson($base.'/exportar/csv')->assertForbidden();

        // Quem lança sem consultar clientes vê o documento mascarado.
        $role = $this->role($this->account, 'Lançador', ['account.receivables.list', 'account.receivables.create']);
        $this->actingAs($this->operator($this->account, [[$role, AccessNode::tenant($this->account->id)]]));
        $masked = (string) $this->getJson($base.'/contrapartes')->assertOk()->json('options.0.document');
        $this->assertSame('11.444.777/****-**', $masked);
    }

    public function test_quick_batch_settles_each_installment_on_its_own_or_none(): void
    {
        [$first, $second] = [$this->receivable('100.00', 'lote-1'), $this->receivable('250.00', 'lote-2')];
        $batch = fn (string $key, array $balances) => $this->postJson($this->url.'/financeiro/contas-a-receber/lote/quitacao', [
            'installments' => array_map(fn (int $entry, string $balance): array => ['id' => $this->installment($entry), 'balance' => $balance],
                array_keys($balances), $balances),
            'effective_on' => '2027-01-10', 'payment_method_id' => $this->method, 'financial_account_id' => $this->cash, 'submission_key' => $key,
        ]);
        $this->settle($second, '50.00')->assertOk();
        $batch('lote', [$first => '100.00', $second => '250.00'])->assertJsonValidationErrors('installments.1');
        $this->assertSame([5000, 0], [$this->balance(), $this->settled($first)]);

        $batch('lote', [$first => '100.00', $second => '200.00'])->assertOk()->assertJson(['count' => 2, 'total' => '300.00']);
        $batch('lote', [$first => '100.00', $second => '200.00'])->assertOk()->assertJson(['count' => 2]);
        $batch('outro', [$first => '100.00'])->assertJsonValidationErrors('installments.0');
        $this->assertSame([35000, 10000, 25000], [$this->balance(), $this->settled($first), $this->settled($second)]);
        $this->assertSame([10000, 20000], DB::table('financial_movements')->orderByDesc('id')->limit(2)->pluck('amount')
            ->map(fn ($amount): int => (int) round(100 * (float) $amount))->sort()->values()->all());
        $this->artisan('finance:check')->assertSuccessful();
    }

    public function test_batch_reversal_shows_what_blocks_it_and_undoes_all_or_none(): void
    {
        [$first, $second] = [$this->receivable('100.00', 'lote-1'), $this->receivable('60.00', 'lote-2')];
        $this->settle($first, '40.00')->assertOk();
        $this->settle($first, '60.00')->assertOk();
        $this->settle($second, '60.00')->assertOk();
        $url = $this->url.'/financeiro/contas-a-receber/lote/estorno';
        $rows = $this->getJson($url.'?parcelas='.$this->installment($first).','.$this->installment($second))->assertOk()->json('rows');
        $this->assertCount(3, $rows);
        $this->assertSame([null, null, null], array_column($rows, 'block'));
        $reverse = fn (string $key, array $operations) => $this->postJson($url, [
            'operations' => $operations, 'reason' => 'Registro errado', 'submission_key' => $key,
        ]);
        $ids = array_column($rows, 'operation_id');
        $this->reverse('receber', $second, $ids[2])->assertOk();
        $reverse('estorno', $ids)->assertUnprocessable();
        $this->assertSame([10000, 10000], [$this->balance(), $this->settled($first)]);
        $reverse('estorno', array_slice($ids, 0, 2))->assertOk()->assertJson(['count' => 2]);
        $reverse('estorno', array_slice($ids, 0, 2))->assertOk();
        $this->assertSame([0, 0, 0], [$this->balance(), $this->settled($first), $this->settled($second)]);

        $this->settle($first, '30.00')->assertOk();
        $this->travelTo('2027-02-10 12:00:00');
        $this->postJson($this->url.'/configuracoes/financeiro/bloqueio', ['locked_through' => '2027-01-31', 'reason' => 'Mês conferido'])->assertOk();
        $row = $this->getJson($url.'?parcelas='.$this->installment($first))->assertOk()->json('rows.0');
        $this->assertSame('O financeiro está bloqueado até 31/01/2027.', $row['block']);
        $reverse('fechado', [$row['operation_id']])->assertUnprocessable();
        $role = $this->role($this->account, 'Recebimento', ['account.receivables.list', 'account.receivables.view', 'account.receivables.settle']);
        $this->actingAs($this->operator($this->account, [[$role, AccessNode::tenant($this->account->id)]]));
        $this->getJson($url.'?parcelas='.$this->installment($first))->assertForbidden();
        $reverse('sem-permissao', [$row['operation_id']])->assertForbidden();
        $this->assertSame([3000, 3000], [$this->balance(), $this->settled($first)]);
        $this->artisan('finance:check')->assertSuccessful();
    }

    public function test_closed_period_only_lets_the_due_date_move(): void
    {
        $entry = $this->receivable();
        $base = $this->url.'/financeiro/contas-a-receber/'.$entry;
        $this->travelTo('2027-02-10 12:00:00');
        $this->postJson($this->url.'/configuracoes/financeiro/bloqueio', ['locked_through' => '2027-01-31', 'reason' => 'Mês conferido'])->assertOk();
        $edit = fn (string $due, string $price = '60.00', bool $restricted = true): TestResponse => $this->patchJson($base, [
            'restricted' => $restricted, 'counterparty_id' => $this->customer, 'issued_on' => '2027-01-10', 'competence' => '2027-01',
            'items' => [['id' => (int) DB::table('financial_entry_items')->where('entry_id', $entry)->value('id'),
                'item_id' => $this->item, 'quantity' => '1', 'unit_price' => $price, 'plan_id' => $this->plan]],
            'installments' => [['id' => $this->installment($entry), 'due_on' => $due, 'amount' => $price]], ...$this->submission($entry),
        ]);
        // Ficha aberta antes do fechamento: nada do que foi digitado some em silêncio.
        $edit('2027-02-20', '90.00', false)->assertJsonValidationErrors('_form');
        $edit('2027-02-20', '90.00');
        $this->assertEquals(60, $this->getJson($base)->json('net'));
        $edit('2027-02-25')->assertOk();
        $details = $this->getJson($base)->assertOk();
        $this->assertEquals(['60', '2027-01-10', '2027-01', '2027-02-25'], [$details->json('net'), $details->json('issued_on'),
            $details->json('competence'), $details->json('installments.0.due_on')]);
        $this->assertSame('2027-02-25', $details->json('installments.0.changes.'.(count($details->json('installments.0.changes')) - 1).'.to'));
        $this->postJson($base.'/cancelar', ['reason' => 'Erro de registro', ...$this->submission($entry)])->assertUnprocessable();
    }

    public function test_receipts_only_declare_money_received_and_follow_the_account_settings(): void
    {
        Storage::fake(DocumentSettings::DISK);
        [$partial, $open, $undone] = [$this->receivable('100.00', 'um'), $this->receivable('60.00', 'dois'), $this->receivable('30.00', 'tres')];
        $this->settle($partial, '40.00')->assertOk();
        $this->settle($undone, '30.00')->assertOk();
        $this->reverse('receber', $undone, (int) DB::table('financial_operations')->max('id'))->assertOk();
        $print = fn (string $document, int ...$entries): TestResponse => $this->getJson($this->url."/financeiro/contas-a-receber/imprimir/{$document}?parcelas="
            .implode(',', array_map($this->installment(...), $entries)));

        $receipt = $this->pdfText($print('recibo', $partial)->assertOk()->getContent());
        $this->assertStringContainsString('quarenta reais (R$ 40,00)', $receipt);
        $this->assertStringContainsString('Guanambi', $receipt);
        $print('recibo', $open)->assertUnprocessable();
        $print('recibo', $partial, $undone)->assertUnprocessable();
        DB::table('people')->update(['address' => json_encode(['street' => 'Rua Secreta'])]);
        $both = $print('demonstrativo-duas-vias', $partial, $open)->assertOk()->getContent();
        $this->assertStringContainsString('/Count 2', (string) $both);
        $this->assertSame(2, substr_count($this->pdfText($both), '2ª via'));
        $this->assertStringContainsString('mediante comprovante de pagamento', $this->pdfText($both));
        $this->assertStringContainsString('Rua Secreta', $this->pdfText($both));

        $settings = $this->url.'/configuracoes/documentos';
        $this->patchJson($settings, ['header' => 'Loja da Ana', 'receipt_text' => 'Recebi {valor} de {cliente}'])->assertJsonValidationErrors('receipt_text');
        $this->patchJson($settings, ['header' => 'Loja da Ana', 'receipt_text' => 'Recebi {valor} de {contraparte}.'])->assertOk();
        $this->post($settings.'/logo', ['file' => UploadedFile::fake()->createWithContent('logo.png', '<svg/>')], ['Accept' => 'application/json'])
            ->assertJsonValidationErrors('file');
        $this->post($settings.'/logo', ['file' => UploadedFile::fake()->image('logo.jpg', 900, 300)])->assertOk();
        $this->post($settings.'/logo', ['file' => UploadedFile::fake()->image('novo.png', 300, 200)])->assertOk();
        $receipt = $this->pdfText($print('recibo', $partial)->assertOk()->getContent());
        $this->assertStringContainsString('Recebi R$ 40,00 de Ana Cliente.', $receipt);
        $this->assertStringContainsString('Loja da Ana', $receipt);

        $this->patchJson($settings, ['header' => '', 'receipt_text' => ReceiptText::DEFAULT])->assertOk();
        $this->deleteJson($settings.'/logo')->assertOk();
        $this->getJson($settings)->assertOk()->assertJson(['header' => null, 'receipt_text' => null, 'logo' => null]);

        $role = $this->role($this->account, 'Consulta', ['account.receivables.list', 'account.receivables.view']);
        $this->actingAs($this->operator($this->account, [[$role, AccessNode::tenant($this->account->id)]]));
        $this->assertStringNotContainsString('11.444.777/0001-61', $this->pdfText($print('recibo', $partial)->assertOk()->getContent()));
        $statement = $this->pdfText($print('demonstrativo', $partial)->assertOk()->getContent());
        $this->assertStringNotContainsString('Rua Secreta', $statement);
        $this->getJson($settings)->assertForbidden();
        $this->deleteJson($settings.'/logo')->assertForbidden();
        $other = $this->account();
        $this->actingAs($this->administrator($other));
        $this->getJson('/contas/'.$other->code.'/configuracoes/documentos')->assertOk()->assertJson(['header' => null]);
        $this->getJson($settings)->assertStatus(404);
    }

    /** Texto das páginas, uma linha por trecho desenhado. */
    private function pdfText(string|false $pdf): string
    {
        $text = '';
        preg_match_all('/Length (\d+)>>\nstream\n/', (string) $pdf, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as $index => $match) {
            $stream = @gzuncompress(substr((string) $pdf, $match[1] + strlen($match[0]), (int) $matches[1][$index][0]));
            preg_match_all('/\((.*)\) Tj/', $stream === false ? '' : $stream, $parts);
            $text .= implode(' ', array_map(static fn (string $part): string => (string) preg_replace('/\\\\(.)/', '$1', $part), $parts[1]))."\n";
        }

        return mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
    }

    private function terminal(bool $fees = false): int
    {
        $this->postJson($this->url.'/financeiro/formas-de-pagamento/sugestoes', ['names' => ['Cartão de crédito', 'Retido pela operadora']])->assertOk();
        $this->postJson($this->url.'/financeiro/tipos-de-conta/sugestoes', ['names' => ['Carteira digital']])->assertOk();
        $bank = DB::table('banks')->insertGetId([
            'account_id' => $this->account->id, 'name' => 'Banco', 'source' => 'own', 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson($this->url.'/financeiro/contas', [
            'name' => 'Banco', 'allows_negative' => false, 'bank_id' => $bank, 'plan_id' => $this->plan('Bancos', 'asset'),
            'type_id' => DB::table('financial_account_types')->where('name', 'Carteira digital')->value('id'),
        ])->assertOk();
        $this->postJson($this->url.'/financeiro/maquinetas', [
            'name' => 'Balcão', 'number' => 'POS-1', 'plan_id' => $this->plan('Cartões', 'asset'),
            'settlement_account_id' => DB::table('financial_accounts')->where('name', 'Banco')->value('id'),
            'debit_days' => 1, 'first_unit' => 'days', 'first_count' => 30, 'next_unit' => 'months', 'fees_enabled' => false,
            ...($fees ? $this->fees() : []),
        ])->assertOk();

        return (int) DB::table('card_terminals')->value('id');
    }

    /** @return array<string,mixed> Taxa de 2% cobrada pela operadora */
    private function fees(): array
    {
        $customer = DB::table('customers')->find($this->customer);
        $person = DB::table('people')->insertGetId([
            'account_id' => $this->account->id, 'name' => 'Operadora', 'document' => '11222333000181',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [
            'fees_enabled' => true, 'debit_rate' => '0', 'credit_rate' => '2', 'fixed_fee' => '0', 'rates' => [['to' => 12, 'percent' => '2']],
            'supplier_id' => DB::table('suppliers')->insertGetId([
                'account_id' => $this->account->id, 'company_id' => $customer->company_id, 'person_id' => $person, 'active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]),
            'fee_plan_id' => $this->plan('Taxas', 'expense'),
        ];
    }

    private function plan(string $name, string $result): int
    {
        $this->postJson($this->url.'/plano-de-contas', [
            'name' => $name, 'analytical' => true, ...(in_array($result, ['asset', 'liability'], true) ? ['nature' => $result] : ['nature' => 'result', 'result_classification' => $result]),
        ])->assertOk();

        return (int) DB::table('item_financial_references')->where('name', $name)->value('id');
    }

    private function receivable(string $amount = '60.00', string $key = 'criar'): int
    {
        $this->postJson($this->url.'/financeiro/contas-a-receber', [
            'counterparty_id' => $this->customer, 'issued_on' => '2027-01-10', 'competence' => '2027-01',
            'items' => [['item_id' => $this->item, 'quantity' => '1', 'unit_price' => $amount, 'plan_id' => $this->plan]],
            'installments' => [['key' => 'a', 'due_on' => '2027-01-20', 'amount' => $amount]],
            'submission_key' => $key,
        ])->assertOk();

        return (int) DB::table('financial_entries')->max('id');
    }

    private function settle(int $entry, string $amount, ?string $key = null, ?int $version = null): TestResponse
    {
        return $this->postJson($this->url."/financeiro/contas-a-receber/{$entry}/baixas", [
            'settlement' => [
                'effective_on' => '2027-01-10', 'installments' => [['id' => $this->installment($entry), 'principal' => $amount]],
                'payments' => [$this->payment($amount)],
            ],
            ...$this->submission($entry, $key, $version),
        ]);
    }

    private function reverse(string $side, int $entry, int $operation, string $reason = 'Erro de registro'): TestResponse
    {
        return $this->postJson($this->url."/financeiro/contas-a-{$side}/{$entry}/baixas/{$operation}/estornar", [
            'reason' => $reason, ...$this->submission($entry),
        ]);
    }

    /** @return array<string,mixed> */
    private function submission(int $entry, ?string $key = null, ?int $version = null): array
    {
        return [
            'version' => $version ?? (int) DB::table('financial_entries')->where('id', $entry)->value('version'),
            'submission_key' => $key ?? 'envio-'.(++$this->keys),
        ];
    }

    /** @return array<string,mixed> */
    private function payment(string $amount): array
    {
        return ['payment_method_id' => $this->method, 'financial_account_id' => $this->cash, 'amount' => $amount];
    }

    private function installment(int $entry): int
    {
        return (int) DB::table('financial_installments')->where('entry_id', $entry)->value('id');
    }

    private function settled(int $entry): int
    {
        return (int) round(100 * (float) DB::table('financial_installments')->where('entry_id', $entry)->value('settled_amount'));
    }

    private function balance(): int
    {
        return (int) round(100 * (float) DB::table('financial_movements')->where('financial_account_id', $this->cash)->sum('amount'));
    }
}
