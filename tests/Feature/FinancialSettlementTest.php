<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Domain\Models\FinancialEntryAttachment;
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
            'name' => 'Balcão', 'settlement_account_id' => DB::table('card_terminals')->value('settlement_account_id'),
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
                'financial_account_id' => $bank, 'effective_on' => '2027-01-10', 'reference' => 'DEP', 'amount' => $amount,
                'refunds' => [], ...$deposit,
                'items' => [['receivable_id' => $receivable, 'open' => '300.00', 'expected_fee' => '6.00', 'fee' => '6.00',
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

        // Repasse anterior ao sistema: agenda e saldo, sem receita.
        $entries = DB::table('financial_entries')->count();
        $this->postJson($this->url.'/financeiro/cartoes-a-receber/cargas', [
            'terminal_id' => $terminal, 'effective_on' => '2027-01-10', 'modality' => 'credit', 'submission_key' => 'carga',
            'rows' => [['description' => 'Dezembro', 'sold_on' => '2026-12-20', 'due_on' => '2027-01-20', 'gross' => '80.00', 'fee' => '1.60']],
        ])->assertOk();
        $this->assertDatabaseCount('financial_entries', $entries);
        $this->getJson($this->url.'/financeiro/cartoes-a-receber', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $this->artisan('finance:check')->assertSuccessful();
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
        $payment = (int) DB::table('corporate_card_bill_payments')->value('operation_id');
        $this->postJson("{$side}/cartoes-a-pagar/pagamentos/{$payment}/estornar", ['reason' => 'Registro errado', 'submission_key' => 'estorno'])->assertOk();
        $this->postJson("{$side}/cartoes-a-pagar/faturas/{$bill}/desfazer", $undo)->assertOk();
        $this->assertSame(10000, $this->balance());
        $this->artisan('finance:check')->assertSuccessful();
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
            'name' => 'Balcão', 'settlement_account_id' => DB::table('financial_accounts')->where('name', 'Banco')->value('id'),
            'debit_days' => 1, 'first_unit' => 'days', 'first_count' => 30, 'next_unit' => 'months', 'fees_enabled' => false,
            ...($fees ? $this->fees() : []),
        ])->assertOk();

        return (int) DB::table('card_terminals')->value('id');
    }

    /** @return array<string,mixed> Taxa de 2% cobrada pela operadora */
    private function fees(): array
    {
        $this->postJson($this->url.'/itens', [
            'description' => 'Taxa de cartão', 'unit' => DB::table('item_units')->where('account_id', $this->account->id)->value('code'),
            'sale_price' => '0.00', 'reference_cost' => '0.00', 'revenue' => false, 'expense' => true, 'active' => true,
            'expense_plan_id' => $this->plan('Taxas', 'expense'),
        ])->assertOk();
        $customer = DB::table('customers')->find($this->customer);
        $person = DB::table('people')->insertGetId([
            'account_id' => $this->account->id, 'name' => 'Operadora', 'document' => '11222333000181',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [
            'fees_enabled' => true, 'credit_rate' => '2', 'rates' => [['to' => 12, 'percent' => '2']],
            'supplier_id' => DB::table('suppliers')->insertGetId([
                'account_id' => $this->account->id, 'company_id' => $customer->company_id, 'person_id' => $person, 'active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]),
            'fee_item_id' => DB::table('items')->where('description', 'Taxa de cartão')->value('id'),
            'fee_method_id' => DB::table('payment_methods')->where('payment_behavior', 'withheld')->value('id'),
        ];
    }

    private function plan(string $name, string $result): int
    {
        $this->postJson($this->url.'/plano-de-contas', [
            'name' => $name, 'analytical' => true, 'nature' => 'result', 'result_classification' => $result,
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
