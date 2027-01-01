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
        $returns = $this->plan('Devoluções', 'revenue');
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
            'name' => 'Caixa', 'allows_negative' => false,
            'type_id' => DB::table('financial_account_types')->where('technical_key', 'cash')->value('id'),
        ])->assertOk();
        $this->cash = (int) DB::table('financial_accounts')->where('name', 'Caixa')->value('id');
        $this->patchJson($this->url.'/configuracoes/financeiro', [
            'parameters' => ['customer-refund' => ['plan_id' => $returns]],
        ])->assertOk();
    }

    public function test_full_refund_returns_only_received_money_and_is_undone_from_the_original(): void
    {
        $entry = $this->receivable();
        $this->settle($entry, '50.00')->assertOk();
        $this->refund($entry, 'full', '50.00', '10.00')->assertOk();
        $this->assertSame([0, 6000], [$this->balance(), $this->settled($entry)]);
        $this->assertSame(1, $this->getJson($this->url.'/financeiro/contas-a-pagar?status=settled&date_type=settled'
            .'&from=2027-01-10&to=2027-01-10')->assertOk()->json('rows.total'));

        $refund = (int) DB::table('financial_entries')->where('origin', 'refund')->value('id');
        $operation = (int) DB::table('financial_operations')->where('kind', 'refund')->value('id');
        $this->reverse('pagar', $refund, $operation)->assertNotFound();
        $this->assertSame([0, 6000], [$this->balance(), $this->settled($entry)]);

        $this->reverse('receber', $entry, $operation)->assertOk();
        $this->assertSame([5000, 5000], [$this->balance(), $this->settled($entry)]);
        $this->assertNotNull(DB::table('financial_entries')->where('id', $refund)->value('canceled_at'));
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

    public function test_refund_reopens_the_debt_and_protects_the_settlement(): void
    {
        $entry = $this->receivable();
        $this->settle($entry, '60.00')->assertOk();
        $settlement = (int) DB::table('financial_operations')->where('kind', 'settlement')->value('id');
        $this->refund($entry, 'owed', '60.01', '60.01')->assertJsonValidationErrors('payments');
        $this->refund($entry, 'partial', '15.00', '0.00', '20.00')->assertJsonValidationErrors('payments');
        $this->refund($entry, 'owed', '20.00', '20.00')->assertOk();
        $this->assertSame([4000, 4000], [$this->balance(), $this->settled($entry)]);
        $this->reverse('receber', $entry, $settlement, 'baixas')->assertUnprocessable();
        // Cancelado por inteiro, a devolução anterior só sai depois dele.
        $owed = (int) DB::table('financial_operations')->where('kind', 'refund')->value('id');
        $this->refund($entry, 'full', '40.00', '20.00')->assertOk();
        $this->reverse('receber', $entry, $owed)->assertUnprocessable();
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
        $this->refund($entry, 'owed', '10.00', '10.00')->assertForbidden();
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
            'name' => 'Cartão à mão', 'allows_negative' => false,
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
                'refunds' => [], ...$deposit,
                'items' => [['receivable_id' => $receivable, 'account_id' => $bank, 'open' => '300.00', 'expected_fee' => '6.00', 'fee' => '6.00',
                    'refund' => '0.00', 'pending' => '0.00', ...$item]],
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
        $clear('94.00', ['open' => '94.00', 'expected_fee' => '0.00', 'fee' => '0.00'])->assertOk();
        $this->assertSame(29400, $position());

        // No extrato, cada depósito é uma linha com a operadora, e o arquivo sai igual à tela.
        $statement = $this->url."/financeiro/extrato?account={$bank}&from=2027-01-01&to=2027-01-31";
        $line = ['type' => 'Depósito de cartão', 'amount' => '200.00', 'document' => 'DEP'];
        $page = $this->getJson($statement)->assertOk()->assertJsonCount(2, 'rows.data')->assertJsonPath('days.2027-01-10.count', 2);
        $this->assertEquals($line, array_intersect_key($page->json('rows.data.0'), $line));
        $this->assertSame(DB::table('card_clearings')->value('operator_name'), $page->json('rows.data.0.counterparty'));
        $csv = $this->get(str_replace('extrato?', 'extrato/csv?', $statement))->assertOk()->streamedContent();
        $this->assertCount(3, explode("\r\n", trim($csv)));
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
        $this->reverse('receber', $entry, (int) $settlement, 'baixas')->assertUnprocessable();
        $undo()->assertOk();
        $first = DB::table('card_clearings')->min('operation_id');
        $this->postJson($this->url."/financeiro/cartoes-a-receber/depositos/{$first}/estornar", ['submission_key' => 'x', 'reason' => 'Erro de registro'])->assertOk();
        $this->assertSame(0, $position());
        $this->assertNotNull(DB::table('financial_entries')->where('id', $fee->id)->value('canceled_at'));

        // Devolução de 100 a descontar no depósito.
        $refund = fn (array ...$lines): TestResponse => $this->postJson($this->url."/financeiro/contas-a-receber/{$entry}/devolucoes", [
            'outcome' => 'partial', 'effective_on' => '2027-01-10', 'reason' => 'Cliente desistiu', 'total' => number_format(array_sum(array_column($lines, 'amount')), 2, '.', ''),
            'installments' => [], 'payments' => $lines, ...$this->submission($entry),
        ]);
        $sold = (int) DB::table('card_transactions')->value('id');
        $refund(['kind' => 'withhold', 'sale_id' => $sold, 'amount' => '100.00'])->assertOk();
        $opposite = (int) DB::table('financial_entries')->where('origin', 'refund')->max('id');
        $discount = ['refunds' => [['entry_id' => $opposite, 'amount' => '100.00', 'open' => '100.00']]];
        $clear('194.00', ['refund' => '100.00'], $discount)->assertOk();
        $this->assertSame(19400, $position());
        $this->assertSame(10000, $this->settled($opposite));
        $operation = (int) DB::table('financial_operations')->where('kind', 'refund')->max('id');
        $this->reverse('receber', $entry, $operation)->assertUnprocessable();
        $undo()->assertOk();

        // A devolução a descontar também pode ser paga por Pix, dias depois, e nunca antes dela.
        $this->travelTo('2027-01-15 12:00:00');
        $pay = fn (string $on): TestResponse => $this->postJson($this->url."/financeiro/contas-a-pagar/{$opposite}/baixas", ['settlement' => [
            'effective_on' => $on, 'installments' => [['id' => $this->installment($opposite), 'principal' => '40.00']],
            'payments' => [['payment_method_id' => $this->method, 'financial_account_id' => $bank, 'amount' => '40.00']],
        ], ...$this->submission($opposite)]);
        $clear('294.00', deposit: ['effective_on' => '2027-01-11'])->assertOk();
        $pay('2027-01-09')->assertUnprocessable()->assertJsonValidationErrors('settlement.effective_on');
        $pay('2027-01-12')->assertOk();
        $this->assertSame(25400, $position());
        $this->reverse('pagar', $opposite, (int) DB::table('financial_operations')->where('kind', 'settlement')->max('id'), 'baixas')->assertOk();

        // Corrigir o depósito troca o anterior por inteiro.
        $clear('200.00', ['pending' => '94.00', 'nature' => 'partial'], ['effective_on' => '2027-01-11'], replaces: (int) DB::table('card_clearings')->max('operation_id'))->assertOk();
        $this->assertSame(20000, $position());
        $undo()->assertOk();
        $this->reverse('receber', $entry, $operation)->assertOk();

        // Cancelamento na operadora reduz o repasse e a taxa prevista, sem passar pelo banco.
        $refund(['kind' => 'cancel', 'sale_id' => $sold, 'amount' => '400.00', 'receivables' => [['id' => $receivable, 'amount' => '400.00']]])
            ->assertUnprocessable();
        $part = ['kind' => 'cancel', 'sale_id' => $sold, 'amount' => '100.00', 'receivables' => [['id' => $receivable, 'amount' => '100.00']]];
        $refund($part, $part)->assertUnprocessable()->assertJsonValidationErrors('payments.1.amount');
        $refund($part)->assertOk();
        $this->reverse('receber', $entry, (int) $settlement, 'baixas')->assertUnprocessable();
        $clear('196.00', ['open' => '200.00', 'expected_fee' => '4.00', 'fee' => '4.00'])->assertOk();
        $this->assertSame(19600, $position());
        $this->artisan('finance:check')->assertSuccessful();
        $undo()->assertOk();
        $this->reverse('receber', $entry, (int) DB::table('financial_operations')->where('kind', 'refund')->max('id'))->assertOk();
        $this->reverse('receber', $entry, (int) $settlement, 'baixas')->assertOk();
        $this->assertSame(0, $position());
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
                'receivable_id' => $ids[2], 'open' => '100.00', 'expected_fee' => '2.00', 'fee' => '2.00', 'refund' => '0.00', 'pending' => '0.00']]]]])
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
        $this->reverse('receber', $entry, (int) DB::table('financial_operations')->max('id'), 'baixas')->assertOk();
        $this->settle($entry, '60.00')->assertOk();
        $url = fn (string $layout, string $query = ''): string => $this->url."/financeiro/extrato/{$layout}?account={$this->cash}{$query}";
        foreach (['retrato', 'paisagem'] as $layout) {
            $text = $this->pdfText((string) $this->get($url($layout))->assertOk()->getContent());
            foreach (['Os filtros ocultam 2 movimentos', 'O saldo mostrado é o real da conta.', 'Recebimentos em Pix: 110,00', 'Estorno, saídas: 50,00', 'Saldo final em 10/01/2027: 60,00'] as $expected) {
                $this->assertStringContainsString($expected, $text, $layout);
            }
            $text = $this->pdfText((string) $this->get($url($layout, '&reversals=1'))->assertOk()->getContent());
            $this->assertStringContainsString('Estorno de baixa', $text);
            $this->assertStringNotContainsString('Os filtros ocultam', $text);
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

    public function test_corporate_card_bill_moves_money_once_and_is_undone_in_order(): void
    {
        $side = $this->url.'/financeiro';
        $supplier = (int) $this->postJson($side.'/contas-a-pagar/contrapartes', ['document' => '60701190000104', 'name' => 'Banco emissor'])
            ->assertOk()->json('option.value');
        $this->postJson($side.'/formas-de-pagamento/sugestoes', ['names' => ['Cartão de crédito']])->assertOk();
        $method = (int) DB::table('payment_methods')->where('payment_behavior', 'corporate_card')->value('id');
        $this->postJson($side.'/cartoes-da-empresa', [
            'name' => 'Empresa', 'last_digits' => '1234', 'supplier_id' => $supplier, 'closing_day' => 10, 'due_day' => 20,
        ])->assertOk();
        $card = (int) DB::table('corporate_cards')->value('id');
        DB::table('items')->update(['expense' => true, 'expense_plan_id' => $this->plan('Despesas', 'expense')]);
        $entry = $this->receivable('100.00');
        $this->settle($entry, '100.00')->assertOk();
        $payload = [
            'counterparty_id' => $supplier, 'issued_on' => '2027-01-10', 'competence' => '2027-01', 'submission_key' => 'compra',
            'modes' => ['discount' => 'item', 'freight' => 'general', 'other_costs' => 'general', 'other_expenses' => 'general'],
            'freight_mode' => 'none', 'items' => [['item_id' => $this->item, 'quantity' => '1', 'unit_price' => '100.00', 'discount' => '0.00']],
            'installments' => [['key' => 'a', 'due_on' => '2027-01-10', 'amount' => '100.00']],
            'settlement' => [
                'effective_on' => '2027-01-10',
                'installments' => [['key' => 'a', 'principal' => '100.00', 'discount' => '0.00', 'interest' => '0.00', 'fine' => '0.00']],
                'payments' => [['payment_method_id' => $method, 'amount' => '100.00', 'card' => ['corporate_card_id' => $card, 'installments' => 3]]],
            ],
        ];
        $this->postJson($side.'/contas-a-pagar', $payload)->assertOk();
        // No dia do fechamento, a compra vai para a fatura seguinte. Os centavos ficam nas primeiras parcelas.
        $this->assertSame([['2027-02-10', '33.34'], ['2027-03-10', '33.33'], ['2027-04-10', '33.33']],
            DB::table('corporate_card_charges')->orderBy('sequence')->get()
                ->map(fn ($row) => [substr($row->closing_on, 0, 10), number_format((float) $row->amount, 2, '.', '')])->all());
        $this->assertSame(10000, $this->balance());

        $charge = (int) DB::table('corporate_card_charges')->orderBy('sequence')->value('id');
        $close = fn (string $key) => $this->postJson($side.'/cartoes-a-pagar/faturas', [
            'card_id' => $card, 'cycle_on' => '2027-02-10', 'closed_on' => '2027-01-10', 'due_on' => '2027-02-20',
            'reference_month' => '2027-02', 'charges' => [$charge], 'submission_key' => $key,
        ]);
        $bill = (int) $close('fatura')->assertOk()->json('bill_id');
        $close('outra')->assertUnprocessable();
        $purchase = (int) DB::table('financial_entries')->where('direction', 'payable')->value('id');
        $settled = (int) DB::table('financial_settlements')->where('entry_id', $purchase)->value('operation_id');
        $this->reverse('pagar', $purchase, $settled, 'baixas')->assertUnprocessable();

        $pay = fn (string $amount, string $key) => $this->postJson($side.'/cartoes-a-pagar/pagamentos', [
            'financial_account_id' => $this->cash, 'effective_on' => '2027-01-10', 'submission_key' => $key,
            'bills' => [['id' => $bill, 'amount' => $amount]],
        ]);
        $pay('33.35', 'acima')->assertUnprocessable();
        $pay('33.34', 'certo')->assertOk();
        $pay('33.34', 'certo')->assertOk();
        $this->assertSame(6666, $this->balance());
        $this->assertSame(1, DB::table('financial_entries')->where('direction', 'payable')->count());

        $undo = ['reason' => 'Registro errado', 'submission_key' => 'desfazer'];
        $this->postJson("{$side}/cartoes-a-pagar/faturas/{$bill}/desfazer", $undo)->assertUnprocessable();
        foreach (['retrato', 'paisagem'] as $layout) {
            $file = fn (int $account): string => $this->pdfText((string) $this->get("{$side}/extrato/{$layout}?account={$account}")->assertOk()->getContent());
            $this->assertStringContainsString('Fatura 02/2027', $file($this->cash), $layout);
            $position = $file((int) DB::table('corporate_cards')->where('id', $card)->value('financial_account_id'));
            $this->assertStringContainsString('A pagar final em 10/01/2027: 66,66', $position, $layout);
            $this->assertStringNotContainsString('-66,66', $position);
        }
        $payment = (int) DB::table('corporate_card_bill_payments')->value('operation_id');
        $this->postJson("{$side}/cartoes-a-pagar/pagamentos/{$payment}/estornar", ['reason' => 'Registro errado', 'submission_key' => 'estorno'])->assertOk();
        $this->postJson("{$side}/cartoes-a-pagar/faturas/{$bill}/desfazer", $undo)->assertOk();
        $this->assertSame(10000, $this->balance());
        $this->artisan('finance:check')->assertSuccessful();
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
        $this->reverse('receber', $first, $operation, 'baixas')->assertOk();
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
        foreach (['' => 2, 'partial' => 1, 'canceled' => 1, 'partial,canceled' => 2, 'open,overdue,settled' => 0, 'all' => 2,
            'open,overdue,partial,partial_overdue,settled' => 1] as $status => $total) {
            $this->getJson($base.'?status='.$status)->assertOk()->assertJsonPath('rows.total', $total);
        }
        $this->travelTo('2027-02-20');
        $this->getJson($base.'?status=partial')->assertOk()->assertJsonPath('rows.total', 0);
        $this->getJson($base.'?status=partial_overdue')->assertOk()->assertJsonPath('rows.total', 1);
        $this->travelBack();
        $this->getJson($base.'?status=outra')->assertUnprocessable();

        foreach (['retrato', 'paisagem', 'sintetico'] as $layout) {
            $pdf = (string) $this->get($base.'/exportar/'.$layout.'?status=all')->assertOk()
                ->assertHeader('Content-Type', 'application/pdf')->getContent();
            $this->assertStringStartsWith('%PDF-1.4', $pdf);
            $this->assertStringContainsString($layout === 'retrato' ? '[0 0 595 842]' : '[0 0 842 595]', $pdf);
        }
        $this->get($base.'/exportar/retrato?mark=refunded,reversed&status=open,partial_overdue')->assertOk();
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
        $this->refund($second, 'owed', '20.00', '20.00')->assertOk();
        $url = $this->url.'/financeiro/contas-a-receber/lote/estorno';
        $rows = $this->getJson($url.'?parcelas='.$this->installment($first).','.$this->installment($second))->assertOk()->json('rows');
        $this->assertCount(3, $rows);
        $this->assertSame([true, true, false], array_map(static fn (array $row): bool => $row['block'] === null, $rows));
        $reverse = fn (string $key, array $operations) => $this->postJson($url, [
            'operations' => $operations, 'reason' => 'Registro errado', 'submission_key' => $key,
        ]);
        $ids = array_column($rows, 'operation_id');
        $reverse('estorno', $ids)->assertJsonValidationErrors('operations.2');
        $this->assertSame([14000, 10000], [$this->balance(), $this->settled($first)]);
        $reverse('estorno', array_slice($ids, 0, 2))->assertOk()->assertJson(['count' => 2]);
        $reverse('estorno', array_slice($ids, 0, 2))->assertOk();
        $this->assertSame([4000, 0, 4000], [$this->balance(), $this->settled($first), $this->settled($second)]);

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
        $this->assertSame([7000, 3000], [$this->balance(), $this->settled($first)]);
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
        $this->reverse('receber', $undone, (int) DB::table('financial_operations')->max('id'), 'baixas')->assertOk();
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
            'name' => 'Banco', 'allows_negative' => false, 'bank_id' => $bank,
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
            'name' => $name, 'analytical' => true, ...($result === 'asset' ? ['nature' => 'asset'] : ['nature' => 'result', 'result_classification' => $result]),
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

    private function refund(int $entry, string $outcome, string $cash, string $installment, ?string $total = null): TestResponse
    {
        return $this->postJson($this->url."/financeiro/contas-a-receber/{$entry}/devolucoes", [
            'outcome' => $outcome, 'effective_on' => '2027-01-10', 'reason' => 'Cliente desistiu', 'total' => $total ?? $cash,
            'installments' => [['id' => $this->installment($entry), 'amount' => $installment]],
            'payments' => [$this->payment($cash)], ...$this->submission($entry),
        ]);
    }

    private function reverse(string $side, int $entry, int $operation, string $kind = 'devolucoes'): TestResponse
    {
        return $this->postJson($this->url."/financeiro/contas-a-{$side}/{$entry}/{$kind}/{$operation}/estornar", [
            'reason' => 'Erro de registro', ...$this->submission($entry),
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
