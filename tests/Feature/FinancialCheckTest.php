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

/** Controle de cheques (plano 008): o cheque quita o título sem virar dinheiro no banco antes da compensação. */
final class FinancialCheckTest extends TestCase
{
    use BuildsCommercialScenario;
    use RefreshDatabase;

    private Client $account;

    private string $url;

    private int $item;

    private int $plan;

    private int $expense;

    private int $pix;

    private int $method;

    private int $cash;

    private int $safe;

    private int $bankAccount;

    private int $bank;

    private int $keys = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-10 12:00:00');
        $this->account = $this->account();
        $company = $this->company($this->account, 'Guanambi', '11222333');
        $this->actingAs($this->administrator($this->account));
        $this->url = '/contas/'.$this->account->code;

        foreach (['Vendas' => 'revenue', 'Compras' => 'expense'] as $name => $result) {
            $this->postJson($this->url.'/plano-de-contas', [
                'name' => $name, 'analytical' => true, 'nature' => 'result', 'result_classification' => $result,
            ])->assertOk();
        }
        $plan = static fn (string $name): int => (int) DB::table('item_financial_references')->where('name', $name)->value('id');
        [$this->plan, $this->expense] = [$plan('Vendas'), $plan('Compras')];
        $this->postJson($this->url.'/unidades-de-medida', ['name' => 'Unidade', 'abbreviation' => 'UN'])->assertOk();
        $this->postJson($this->url.'/itens', [
            'description' => 'Produto', 'unit' => DB::table('item_units')->where('account_id', $this->account->id)->value('code'),
            'sale_price' => '1.00', 'reference_cost' => '0.00', 'revenue' => true, 'expense' => true, 'active' => true,
            'revenue_plan_id' => $this->plan, 'expense_plan_id' => $this->expense,
        ])->assertOk();
        $this->item = (int) DB::table('items')->value('id');
        $person = DB::table('people')->insertGetId([
            'account_id' => $this->account->id, 'name' => 'Ana Cliente', 'document' => '11444777000161',
            'person_type' => 'company', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['customers', 'suppliers'] as $table) {
            DB::table($table)->insert([
                'account_id' => $this->account->id, 'company_id' => $company->id, 'person_id' => $person, 'active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $this->postJson($this->url.'/financeiro/formas-de-pagamento/sugestoes', ['names' => ['Pix']])->assertOk();
        $this->postJson($this->url.'/financeiro/formas-de-pagamento', [
            'name' => 'Cheque da loja', 'receipt_behavior' => 'instrument', 'payment_behavior' => 'instrument',
        ])->assertOk();
        $this->pix = (int) DB::table('payment_methods')->where('name', 'Pix')->value('id');
        $this->method = (int) DB::table('payment_methods')->where('name', 'Cheque da loja')->value('id');
        $this->postJson($this->url.'/plano-de-contas', ['name' => 'Disponibilidades', 'analytical' => true, 'nature' => 'asset'])->assertOk();
        $this->postJson($this->url.'/financeiro/tipos-de-conta/sugestoes', ['names' => ['Carteira digital']])->assertOk();
        $this->bank = (int) DB::table('banks')->insertGetId([
            'account_id' => $this->account->id, 'code' => '999', 'name' => 'Banco Teste', 'source' => 'account', 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['Caixa' => 'Caixa', 'Cofre' => 'Caixa', 'Banco' => 'Carteira digital'] as $name => $type) {
            $typeId = $type === 'Caixa' ? DB::table('financial_account_types')->where('technical_key', 'cash')->value('id')
                : DB::table('financial_account_types')->where('name', $type)->value('id');
            $this->postJson($this->url.'/financeiro/contas', [
                'name' => $name, 'allows_negative' => $name !== 'Cofre', 'plan_id' => $plan('Disponibilidades'), 'type_id' => $typeId,
                'bank_id' => $type === 'Caixa' ? null : $this->bank,
            ])->assertOk();
        }
        $find = static fn (string $name): int => (int) DB::table('financial_accounts')->where('name', $name)->value('id');
        [$this->cash, $this->safe, $this->bankAccount] = [$find('Caixa'), $find('Cofre'), $find('Banco')];
    }

    public function test_registering_moves_no_money_and_validates_every_field(): void
    {
        $own = $this->check(['kind' => 'own']);
        $third = $this->check(['number' => '000.123-4']);
        $this->assertSame([0, 0, 2], [$this->rows('financial_operations'), $this->rows('financial_movements'), $this->rows('financial_check_occurrences')]);
        $this->assertSame(0, DB::table('financial_accounts')->where('system_managed', true)->count());
        $this->assertNull(DB::table('financial_checks')->where('id', $own)->value('bank_id'));

        $this->postJson($this->url.'/financeiro/cheques', ['kind' => 'third_party'])->assertJsonValidationErrors([
            'registered_on', 'good_on', 'financial_account_id', 'number', 'bank_id', 'branch', 'account_number', 'holder', 'amount',
        ]);
        $this->store(['amount' => '0.00', 'number' => '9'])->assertJsonValidationErrors('amount');
        $this->store(['amount' => '-5.00', 'number' => '9'])->assertJsonValidationErrors('amount');
        $this->store(['registered_on' => '2027-01-11', 'number' => '9'])->assertJsonValidationErrors('registered_on');
        $this->store(['financial_account_id' => $this->bankAccount, 'number' => '9'])->assertJsonValidationErrors('financial_account_id');
        $this->store(['kind' => 'own', 'financial_account_id' => $this->cash, 'number' => '9'])->assertJsonValidationErrors('financial_account_id');
        // Pontuação e zeros à esquerda não criam outro cheque.
        $this->store(['number' => '1234'])->assertJsonValidationErrors('number');
        $this->store(['number' => '1234', 'branch' => '0002'])->assertOk();

        $edit = [...$this->fields(['number' => '77']), 'version' => 1];
        $this->patchJson($this->url.'/financeiro/cheques/'.$third, $edit)->assertOk();
        $this->patchJson($this->url.'/financeiro/cheques/'.$third, $edit)->assertConflict();
        $this->deleteJson($this->url.'/financeiro/cheques/'.$third)->assertOk();
        $this->assertSame(0, DB::table('financial_check_occurrences')->where('check_id', $third)->count());
        $this->clean();
    }

    public function test_received_check_reaches_the_bank_only_when_cleared(): void
    {
        $check = $this->check();
        $entry = $this->entry('receber', '100.00');
        $this->settle('receber', $entry, [$this->by($check)])->assertOk();
        $this->assertSame('in_hand', $this->situation($check));
        $this->assertSame([10000, 0, 0], [$this->balance('check_portfolio'), $this->balance('check_deposit'), $this->balance('Banco')]);
        $this->assertSame('100.00', number_format((float) DB::table('financial_installments')->where('entry_id', $entry)->value('settled_amount'), 2, '.', ''));
        $this->clean();

        $this->send('transferir', [$check], ['financial_account_id' => $this->safe, 'effective_on' => '2027-01-10'])->assertOk();
        $this->send('transferir', [$check], ['financial_account_id' => $this->safe, 'effective_on' => '2027-01-10'])->assertJsonValidationErrors('checks.0');
        $this->assertSame(1, $this->rows('financial_operations'));

        $this->send('compensar', [$check], ['effective_on' => '2027-01-10'])->assertJsonValidationErrors('checks.0');
        $this->send('depositar', [$check], ['financial_account_id' => $this->cash, 'effective_on' => '2027-01-10'])->assertJsonValidationErrors('financial_account_id');
        $this->send('depositar', [$check], ['financial_account_id' => $this->bankAccount, 'effective_on' => '2027-01-09'])->assertJsonValidationErrors('effective_on');
        $this->send('depositar', [$check], ['financial_account_id' => $this->bankAccount, 'effective_on' => '2027-01-10'])->assertOk();
        $this->assertSame([0, 10000, 0], [$this->balance('check_portfolio'), $this->balance('check_deposit'), $this->balance('Banco')]);
        $this->clean();

        $this->send('compensar', [$check], ['effective_on' => '2027-01-10'])->assertOk();
        $this->assertSame([0, 0, 10000], [$this->balance('check_portfolio'), $this->balance('check_deposit'), $this->balance('Banco')]);
        $this->assertSame('cleared', $this->situation($check));
        // O título só recebe um estorno direto depois que o cheque volta.
        $this->undo('receber', $entry)->assertJsonValidationErrors('_form');
        $this->assertSame(1, $this->rows('financial_settlements'));
        $this->clean();

        $this->send('estornar', [$check], ['reason' => 'Lançado errado'])->assertOk();
        $this->assertSame(['deposited', 0], [$this->situation($check), $this->balance('Banco')]);
        $this->send('estornar', [$check], ['reason' => 'Lançado errado'])->assertOk();
        $this->assertSame('in_hand', $this->situation($check));
        $this->send('estornar', [$check], ['reason' => 'Lançado errado'])->assertJsonValidationErrors('checks.0');
        $this->undo('receber', $entry)->assertOk();
        $this->assertSame(['registered', 0], [$this->situation($check), $this->balance('check_portfolio')]);
        $this->clean();
    }

    public function test_mixed_receipt_creates_one_settlement_per_check_and_new_checks_in_it(): void
    {
        $check = $this->check();
        $entry = $this->entry('receber', '180.00');
        $new = [...$this->by(0, '50.00'), 'check' => ['new' => $this->fields(['number' => '555'], false)]];
        // Uma recusa em qualquer forma não deixa cheque nem baixa.
        $this->settle('receber', $entry, [$new, $this->by($check, '99.00'), $this->money('31.00')])->assertJsonValidationErrors('settlement.payments.1.amount');
        $this->settle('receber', $entry, [[...$new, 'check' => ['new' => []]], $this->by($check), $this->money('30.00')])->assertUnprocessable();
        $this->assertSame([1, 0], [$this->rows('financial_checks'), $this->rows('financial_settlements')]);

        $this->settle('receber', $entry, [$this->money('30.00'), $this->by($check), $new])->assertOk();
        $this->assertSame([2, 3], [$this->rows('financial_checks'), $this->rows('financial_settlements')]);
        $this->assertSame([15000, 3000], [$this->balance('check_portfolio'), $this->balance('Caixa')]);
        $created = (int) DB::table('financial_checks')->where('number', '555')->value('id');
        $this->assertSame(['in_hand', 5000], [$this->situation($created), (int) round(100 * (float) DB::table('financial_checks')->where('id', $created)->value('amount'))]);
        $this->clean();

        // A devolução de um reabre só a parte dele.
        $this->send('devolver', [$created], ['effective_on' => '2027-01-10', 'reason' => 'Sem fundos', 'outcome' => 'reopen'])->assertOk();
        $this->assertSame(['returned', 'in_hand', 13000], [$this->situation($created), $this->situation($check), $this->settled($entry)]);
        $this->clean();
    }

    public function test_title_registered_already_settled_creates_the_check_with_it(): void
    {
        $body = fn (string $number): array => [
            'counterparty_id' => (int) DB::table('customers')->value('id'), 'issued_on' => '2027-01-10', 'competence' => '2027-01',
            'items' => [['item_id' => $this->item, 'quantity' => '1', 'unit_price' => '100.00', 'plan_id' => $this->plan]],
            'installments' => [['due_on' => '2027-01-20', 'amount' => '100.00', 'key' => 'p1']],
            'settlement' => [
                'effective_on' => '2027-01-10', 'installments' => [['key' => 'p1', 'principal' => '100.00']],
                'payments' => [[...$this->by(0), 'check' => ['new' => $this->fields(['number' => $number], false)]]],
            ],
            'submission_key' => 'criar-'.(++$this->keys),
        ];
        $this->postJson($this->url.'/financeiro/contas-a-receber', $body('700'))->assertOk();
        $this->assertSame(['in_hand', 10000], [$this->situation((int) DB::table('financial_checks')->value('id')), $this->balance('check_portfolio')]);
        // O cheque repetido desfaz também o título.
        $this->postJson($this->url.'/financeiro/contas-a-receber', $body('0700'))->assertJsonValidationErrors('settlement.payments.0.check.new.number');
        $this->assertSame([1, 1], [$this->rows('financial_entries'), $this->rows('financial_checks')]);
        $this->clean();
    }

    public function test_wrong_method_for_a_check_is_refused(): void
    {
        $check = $this->check();
        $entry = $this->entry('receber', '100.00');
        $this->settle('receber', $entry, [[...$this->by($check), 'payment_method_id' => $this->pix]])->assertUnprocessable();
        $this->settle('receber', $entry, [[...$this->money('100.00'), 'payment_method_id' => $this->method]])
            ->assertJsonValidationErrors('settlement.payments.0.check');
        $this->settle('receber', $entry, [$this->by(99999)])->assertNotFound();
        $this->assertSame(0, $this->rows('financial_settlements'));
    }

    public function test_same_check_is_never_used_twice(): void
    {
        $check = $this->check();
        $entry = $this->entry('receber', '200.00');
        $this->settle('receber', $entry, [$this->by($check), $this->by($check)])->assertUnprocessable();
        $this->assertSame(['registered', 0], [$this->situation($check), $this->rows('financial_settlements')]);
        $body = ['settlement' => $this->settlement($entry, [$this->by($check)]), ...$this->submission($entry, 'repetido')];
        $this->postJson($this->url."/financeiro/contas-a-receber/{$entry}/baixas", $body)->assertOk();
        $this->postJson($this->url."/financeiro/contas-a-receber/{$entry}/baixas", $body)->assertOk();
        $this->assertSame(1, $this->rows('financial_settlements'));
        $this->settle('receber', $entry, [$this->by($check)])->assertJsonValidationErrors('settlement.payments.0.check');
        $this->send('depositar', [$check, $check], ['financial_account_id' => $this->bankAccount, 'effective_on' => '2027-01-10'])
            ->assertUnprocessable();
        $this->patchJson($this->url.'/financeiro/cheques/'.$check, [...$this->fields(), 'version' => 2])->assertUnprocessable();
        $this->deleteJson($this->url.'/financeiro/cheques/'.$check)->assertUnprocessable();
        $this->clean();
    }

    public function test_own_check_pays_the_title_and_leaves_the_bank_once(): void
    {
        $check = $this->check(['kind' => 'own']);
        $entry = $this->entry('pagar', '100.00');
        $receivable = $this->entry('receber', '100.00');
        $this->settle('receber', $receivable, [$this->by($check)])->assertJsonValidationErrors('settlement.payments.0.check');
        $this->settle('pagar', $entry, [$this->by($check)])->assertOk();
        $this->assertSame(['issued', -10000, 0], [$this->situation($check), $this->balance('check_issued'), $this->balance('Banco')]);
        $this->clean();
        $this->send('devolver', [$check], ['effective_on' => '2027-01-10', 'reason' => 'Sem fundos', 'outcome' => 'portfolio'])
            ->assertJsonValidationErrors('checks.0');
        $this->send('compensar', [$check], ['effective_on' => '2027-01-10'])->assertOk();
        $this->assertSame([0, -10000], [$this->balance('check_issued'), $this->balance('Banco')]);
        $this->clean();

        $this->send('devolver', [$check], ['effective_on' => '2027-01-10', 'reason' => 'Assinatura errada', 'outcome' => 'reopen'])->assertOk();
        $this->assertSame(['returned', 0, 0, 0], [$this->situation($check), $this->balance('check_issued'), $this->balance('Banco'), $this->settled($entry)]);
        $this->clean();

        $other = [...$this->by(0), 'check' => ['new' => $this->fields(['kind' => 'own', 'number' => '321'], false)]];
        $this->settle('pagar', $entry, [$other])->assertOk();
        $this->undo('pagar', $entry)->assertOk();
        $this->assertSame('registered', $this->situation((int) DB::table('financial_checks')->where('number', '321')->value('id')));
        $this->clean();
    }

    public function test_third_party_check_pays_a_supplier_and_comes_back(): void
    {
        $check = $this->check();
        $receipt = $this->entry('receber', '100.00');
        $payment = $this->entry('pagar', '100.00');
        $this->settle('pagar', $payment, [$this->by($check)])->assertJsonValidationErrors('settlement.payments.0.check');
        $this->settle('receber', $receipt, [$this->by($check)])->assertOk();
        $this->settle('pagar', $payment, [$this->by($check)])->assertOk();
        $this->assertSame(['endorsed', 0], [$this->situation($check), $this->balance('check_portfolio')]);
        $this->clean();
        $this->send('depositar', [$check], ['financial_account_id' => $this->bankAccount, 'effective_on' => '2027-01-10'])
            ->assertJsonValidationErrors('checks.0');
        $this->undo('receber', $receipt)->assertJsonValidationErrors('_form');

        $this->undo('pagar', $payment)->assertOk();
        $this->assertSame(['in_hand', 10000], [$this->situation($check), $this->balance('check_portfolio')]);
        $this->clean();

        $this->settle('pagar', $payment, [$this->by($check)])->assertOk();
        $this->send('devolver', [$check], ['effective_on' => '2027-01-10', 'reason' => 'Sem fundos', 'outcome' => 'reopen'])->assertOk();
        $this->assertSame(['returned', 0, 0, 0], [$this->situation($check), $this->settled($receipt), $this->settled($payment), $this->balance('check_portfolio')]);
        $this->clean();
    }

    public function test_return_to_the_portfolio_keeps_the_title_settled(): void
    {
        $check = $this->check();
        $entry = $this->entry('receber', '100.00');
        $this->settle('receber', $entry, [$this->by($check)])->assertOk();
        $this->deposit([$check]);
        $this->send('compensar', [$check], ['effective_on' => '2027-01-10'])->assertOk();
        $this->send('devolver', [$check], ['effective_on' => '2027-01-10', 'reason' => 'x', 'outcome' => 'portfolio'])->assertJsonValidationErrors('reason');
        $this->send('devolver', [$check], ['effective_on' => '2027-01-10', 'reason' => 'Sem fundos', 'outcome' => 'portfolio'])->assertOk();
        $this->assertSame(['in_hand', 10000, 0, 10000], [$this->situation($check), $this->balance('check_portfolio'), $this->balance('Banco'), $this->settled($entry)]);
        $this->deposit([$check]);
        $this->send('devolver', [$check], ['effective_on' => '2027-01-10', 'reason' => 'Sem fundos', 'outcome' => 'reopen'])->assertOk();
        $this->assertSame(['returned', 0, 0], [$this->situation($check), $this->balance('check_deposit'), $this->settled($entry)]);
        $this->send('estornar', [$check], ['reason' => 'Vai reapresentar'])->assertOk();
        $this->assertSame('registered', $this->situation($check));
        $this->clean();
    }

    public function test_lost_check_reopens_the_title_and_demands_a_reason(): void
    {
        $check = $this->check();
        $entry = $this->entry('receber', '100.00');
        $this->settle('receber', $entry, [$this->by($check)])->assertOk();
        $this->send('extraviar', [$check], ['effective_on' => '2027-01-10'])->assertJsonValidationErrors('reason');
        $this->send('extraviar', [$check], ['effective_on' => '2027-01-10', 'reason' => 'Sumiu na mudança'])->assertOk();
        $this->assertSame(['lost', 0, 0], [$this->situation($check), $this->balance('check_portfolio'), $this->settled($entry)]);
        $this->settle('receber', $entry, [$this->by($check)])->assertJsonValidationErrors('settlement.payments.0.check');
        $this->clean();
    }

    public function test_batch_is_all_or_none_and_reports_each_refusal(): void
    {
        $checks = [$this->check(), $this->check(['number' => '2']), $this->check(['number' => '3'])];
        foreach (array_slice($checks, 0, 2) as $check) {
            $this->settle('receber', $this->entry('receber', '100.00'), [$this->by($check)])->assertOk();
        }
        $target = ['financial_account_id' => $this->bankAccount, 'effective_on' => '2027-01-10'];
        $this->send('depositar', $checks, $target)->assertJsonValidationErrors('checks.2')->assertJsonMissingValidationErrors('checks.0');
        $this->assertSame(['in_hand', 'in_hand', 0], [$this->situation($checks[0]), $this->situation($checks[1]), $this->balance('check_deposit')]);
        $this->deposit(array_slice($checks, 0, 2));
        $this->send('compensar', array_slice($checks, 0, 2), ['effective_on' => '2027-01-10'])->assertOk();
        $this->assertSame(20000, $this->balance('Banco'));
        $this->clean();
    }

    public function test_bank_without_negative_balance_refuses_the_clearing(): void
    {
        DB::table('financial_accounts')->where('id', $this->bankAccount)->update(['allows_negative' => false]);
        $check = $this->check(['kind' => 'own']);
        $this->settle('pagar', $this->entry('pagar', '100.00'), [$this->by($check)])->assertOk();
        $this->send('compensar', [$check], ['effective_on' => '2027-01-10'])->assertUnprocessable();
        $this->assertSame(['issued', 0], [$this->situation($check), $this->balance('Banco')]);
        $this->clean();
    }

    public function test_locked_period_blocks_every_operation_and_its_reversal(): void
    {
        $check = $this->check();
        $entry = $this->entry('receber', '100.00');
        $this->settle('receber', $entry, [$this->by($check)])->assertOk();
        $this->deposit([$check]);
        $this->travelTo('2027-02-10 12:00:00');
        $this->postJson($this->url.'/configuracoes/financeiro/bloqueio', ['locked_through' => '2027-01-31', 'reason' => 'Mês conferido'])->assertOk();
        $this->send('compensar', [$check], ['effective_on' => '2027-01-20'])->assertUnprocessable();
        foreach (['portfolio', 'reopen'] as $outcome) {
            $this->send('devolver', [$check], ['effective_on' => '2027-02-10', 'reason' => 'Sem fundos', 'outcome' => $outcome])->assertUnprocessable();
        }
        $this->send('estornar', [$check], ['reason' => 'Lançado errado'])->assertUnprocessable();
        $loose = $this->check(['number' => '101']);
        $past = ['effective_on' => '2027-01-31', 'reason' => 'Rasurado', 'outcome' => 'reopen'];
        $this->send('devolver', [$loose], $past)->assertJsonValidationErrors('effective_on');
        $this->send('extraviar', [$loose], $past)->assertJsonValidationErrors('effective_on');
        $this->send('transferir', [$loose], ['effective_on' => '2027-01-31', 'financial_account_id' => $this->safe])
            ->assertJsonValidationErrors('effective_on');
        $this->assertSame(['deposited', 10000], [$this->situation($check), $this->balance('check_deposit')]);
        $this->send('compensar', [$check], ['effective_on' => '2027-02-10'])->assertOk();
        $this->clean();
    }

    public function test_account_in_use_by_a_check_is_kept(): void
    {
        $check = $this->check();
        $this->patchJson($this->url."/financeiro/contas/{$this->cash}/inativar")->assertUnprocessable();
        $this->deleteJson($this->url."/financeiro/contas/{$this->cash}")->assertUnprocessable();
        $this->deleteJson($this->url.'/financeiro/cheques/'.$check)->assertOk();
        $this->deleteJson($this->url."/financeiro/contas/{$this->cash}")->assertOk();
    }

    public function test_used_check_keeps_what_is_written_on_it(): void
    {
        $check = $this->check();
        $entry = $this->entry('receber', '100.00');
        $this->settle('receber', $entry, [$this->by($check)])->assertOk();
        $this->undo('receber', $entry)->assertOk();
        $revise = fn (array $changes): TestResponse => $this->patchJson($this->url.'/financeiro/cheques/'.$check, [
            ...$this->fields($changes), 'version' => (int) DB::table('financial_checks')->where('id', $check)->value('version'),
        ]);
        $revise(['number' => '777', 'holder' => 'Outro', 'amount' => '250.00'])
            ->assertJsonValidationErrors(['number', 'holder', 'amount']);
        $revise(['good_on' => '2027-03-10'])->assertOk();
        $this->clean();
    }

    public function test_occurrence_is_never_older_than_the_check(): void
    {
        $check = $this->check();
        $body = ['effective_on' => '2027-01-09', 'reason' => 'Rasurado', 'outcome' => 'reopen'];
        $this->send('devolver', [$check], $body)->assertUnprocessable();
        $this->send('extraviar', [$check], $body)->assertUnprocessable();
        $this->send('transferir', [$check], ['effective_on' => '2027-01-09', 'financial_account_id' => $this->safe])->assertUnprocessable();
        $this->patchJson($this->url.'/financeiro/cheques/'.$check, [...$this->fields(['registered_on' => '2027-01-02']), 'version' => 1])->assertOk();
        $this->send('transferir', [$check], ['effective_on' => '2027-01-09', 'financial_account_id' => $this->safe])->assertOk();
        $this->patchJson($this->url.'/financeiro/cheques/'.$check, [
            ...$this->fields(['number' => '200', 'registered_on' => '2027-01-02', 'financial_account_id' => $this->safe]), 'version' => 3,
        ])->assertOk();
        $this->assertSame('registered', $this->situation($check));
    }

    public function test_cash_of_a_deposited_check_stays_active(): void
    {
        $check = $this->check();
        $this->settle('receber', $this->entry('receber', '100.00'), [$this->by($check)])->assertOk();
        $this->deposit([$check]);
        $this->patchJson($this->url."/financeiro/contas/{$this->cash}/inativar")->assertUnprocessable();
        $this->send('compensar', [$check], ['effective_on' => '2027-01-10'])->assertOk();
        $this->patchJson($this->url."/financeiro/contas/{$this->cash}/inativar")->assertOk();
        $this->send('devolver', [$check], ['effective_on' => '2027-01-10', 'reason' => 'Sem fundos', 'outcome' => 'portfolio'])
            ->assertUnprocessable();
        $this->assertSame('cleared', $this->situation($check));
    }

    public function test_other_tenant_and_missing_permission_never_reach_a_check(): void
    {
        $check = $this->check();
        $admin = auth()->user();
        $other = $this->account('Outro grupo');
        $this->company($other, 'Outra', '44555666');
        $this->actingAs($this->administrator($other));
        $foreign = '/contas/'.$other->code.'/financeiro/cheques';
        $this->patchJson($foreign.'/'.$check, [...$this->fields(), 'version' => 1])->assertNotFound();
        $this->deleteJson($foreign.'/'.$check)->assertNotFound();
        foreach ([
            'depositar' => ['financial_account_id' => $this->bankAccount, 'effective_on' => '2027-01-10'],
            'compensar' => ['effective_on' => '2027-01-10'],
            'transferir' => ['financial_account_id' => $this->safe, 'effective_on' => '2027-01-10'],
            'devolver' => ['effective_on' => '2027-01-10', 'reason' => 'Sem fundos', 'outcome' => 'reopen'],
            'extraviar' => ['effective_on' => '2027-01-10', 'reason' => 'Sumiu na mudança'],
            'estornar' => ['reason' => 'Lançado errado'],
        ] as $action => $body) {
            $this->postJson($foreign.'/'.$action, ['checks' => [$check], 'submission_key' => 'fora-'.$action, ...$body])->assertNotFound();
        }
        $this->postJson($foreign, $this->fields(['number' => '8']))->assertJsonValidationErrors('financial_account_id');

        $reader = $this->operator($this->account, [[$this->role($this->account, 'Consulta', ['account.checks.view']), AccessNode::tenant($this->account->id)]]);
        $this->actingAs($reader);
        $this->store(['number' => '8'])->assertForbidden();
        $this->send('extraviar', [$check], ['effective_on' => '2027-01-10', 'reason' => 'Sumiu na mudança'])->assertForbidden();
        $this->assertNotNull($admin);
        $this->actingAs($admin);
        $this->assertSame('registered', $this->situation($check));
    }

    public function test_reopening_demands_the_title_reversal_permission(): void
    {
        $check = $this->check();
        $entry = $this->entry('receber', '100.00');
        $this->settle('receber', $entry, [$this->by($check)])->assertOk();
        $role = $this->role($this->account, 'Cheques', ['account.checks.view', 'account.checks.return', 'account.checks.deposit']);
        $this->actingAs($this->operator($this->account, [[$role, AccessNode::tenant($this->account->id)]]));
        $this->deposit([$check]);
        $body = ['effective_on' => '2027-01-10', 'reason' => 'Sem fundos'];
        $this->send('devolver', [$check], [...$body, 'outcome' => 'reopen'])->assertForbidden();
        $this->assertSame(['deposited', 10000], [$this->situation($check), $this->settled($entry)]);
        $this->send('devolver', [$check], [...$body, 'outcome' => 'portfolio'])->assertOk();
    }

    /**
     * @param  array<string,mixed>  $changes
     * @return array<string,mixed>
     */
    private function fields(array $changes = [], bool $amount = true): array
    {
        $own = ($changes['kind'] ?? '') === 'own';

        return [
            'kind' => 'third_party', 'registered_on' => '2027-01-10', 'good_on' => '2027-02-10', 'number' => '100',
            'financial_account_id' => $own ? $this->bankAccount : $this->cash, 'holder' => 'Ana Cliente',
            ...($own ? [] : ['bank_id' => $this->bank, 'branch' => '0001', 'account_number' => '12345-6']),
            ...($amount ? ['amount' => '100.00'] : []), ...$changes,
        ];
    }

    /** @param array<string,mixed> $changes */
    private function store(array $changes = []): TestResponse
    {
        return $this->postJson($this->url.'/financeiro/cheques', $this->fields($changes));
    }

    /** @param array<string,mixed> $changes */
    private function check(array $changes = []): int
    {
        return (int) $this->store($changes)->assertOk()->json('id');
    }

    /**
     * @param  list<int>  $checks
     * @param  array<string,mixed>  $body
     */
    private function send(string $action, array $checks, array $body): TestResponse
    {
        return $this->postJson($this->url.'/financeiro/cheques/'.$action, [
            'checks' => $checks, 'submission_key' => 'envio-'.(++$this->keys), ...$body,
        ]);
    }

    /** @param list<int> $checks */
    private function deposit(array $checks): void
    {
        $this->send('depositar', $checks, ['financial_account_id' => $this->bankAccount, 'effective_on' => '2027-01-10'])->assertOk();
    }

    private function entry(string $side, string $amount): int
    {
        $receiving = $side === 'receber';

        return (int) $this->postJson($this->url.'/financeiro/contas-a-'.$side, [
            'counterparty_id' => (int) DB::table($receiving ? 'customers' : 'suppliers')->where('account_id', $this->account->id)->value('id'),
            'issued_on' => '2027-01-10', 'competence' => '2027-01', 'submission_key' => 'criar-'.(++$this->keys),
            'items' => [['item_id' => $this->item, 'quantity' => '1', 'unit_price' => $amount, 'plan_id' => $receiving ? $this->plan : $this->expense]],
            'installments' => [['due_on' => '2027-01-20', 'amount' => $amount]],
        ])->assertOk()->json('entry_id');
    }

    /** @return array<string,mixed> */
    private function by(int $check, string $amount = '100.00'): array
    {
        return ['payment_method_id' => $this->method, 'amount' => $amount, 'check' => ['id' => $check]];
    }

    /** @return array<string,mixed> */
    private function money(string $amount): array
    {
        return ['payment_method_id' => $this->pix, 'financial_account_id' => $this->cash, 'amount' => $amount];
    }

    /** @param list<array<string,mixed>> $payments */
    private function settle(string $side, int $entry, array $payments): TestResponse
    {
        return $this->postJson($this->url."/financeiro/contas-a-{$side}/{$entry}/baixas", [
            'settlement' => $this->settlement($entry, $payments), ...$this->submission($entry),
        ]);
    }

    /**
     * @param  list<array<string,mixed>>  $payments
     * @return array<string,mixed>
     */
    private function settlement(int $entry, array $payments): array
    {
        return [
            'effective_on' => '2027-01-10', 'payments' => $payments,
            'installments' => [[
                'id' => (int) DB::table('financial_installments')->where('entry_id', $entry)->value('id'),
                'principal' => number_format(array_sum(array_map(floatval(...), array_column($payments, 'amount'))), 2, '.', ''),
            ]],
        ];
    }

    private function undo(string $side, int $entry): TestResponse
    {
        $operation = (int) DB::table('financial_settlements')->where('entry_id', $entry)->max('operation_id');

        return $this->postJson($this->url."/financeiro/contas-a-{$side}/{$entry}/baixas/{$operation}/estornar", [
            'reason' => 'Erro de registro', ...$this->submission($entry),
        ]);
    }

    /** @return array<string,mixed> */
    private function submission(int $entry, ?string $key = null): array
    {
        return [
            'version' => (int) DB::table('financial_entries')->where('id', $entry)->value('version'),
            'submission_key' => $key ?? 'envio-'.(++$this->keys),
        ];
    }

    private function situation(int $check): string
    {
        return (string) DB::table('financial_checks')->where('id', $check)->value('status');
    }

    /** Em centavos. Conta do sistema pela chave técnica, as outras pelo nome. */
    private function balance(string $account): int
    {
        return (int) round(100 * (float) DB::table('financial_movements as movement')
            ->join('financial_accounts as account', 'account.id', '=', 'movement.financial_account_id')
            ->where(fn ($query) => $query->where('account.technical_key', $account)->orWhere('account.name', $account))->sum('movement.amount'));
    }

    private function settled(int $entry): int
    {
        return (int) round(100 * (float) DB::table('financial_installments')->where('entry_id', $entry)->sum('settled_amount'));
    }

    private function rows(string $table): int
    {
        return DB::table($table)->count();
    }

    private function clean(): void
    {
        $this->artisan('finance:check')->assertSuccessful();
    }
}
