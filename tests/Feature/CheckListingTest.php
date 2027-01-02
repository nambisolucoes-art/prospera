<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\BuildsCommercialScenario;
use Tests\TestCase;

/** Consulta do Controle de cheques: filtros, totais, ficha, escolhas da baixa, arquivos e escopo. */
final class CheckListingTest extends TestCase
{
    use BuildsCommercialScenario;
    use RefreshDatabase;

    private Client $account;

    private string $url;

    private int $company;

    private int $user;

    private int $cash;

    private int $checking;

    private int $bank;

    /** @var array<string,int> */
    private array $checks = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-10 12:00:00');
        $this->account = $this->account();
        $this->company = $this->company($this->account, 'Guanambi', '11222333')->id;
        $administrator = $this->administrator($this->account);
        $this->user = $administrator->id;
        $this->actingAs($administrator);
        $this->url = '/contas/'.$this->account->code.'/financeiro';
        $this->bank = DB::table('banks')->insertGetId([
            'account_id' => null, 'code' => '001', 'name' => 'Banco do Brasil', 'source' => 'manual', 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->patchJson('/contas/'.$this->account->code.'/configuracoes/contabil/financial-accounts', ['plan_required' => false, 'cost_center_required' => false])->assertOk();
        $this->cash = $this->financialAccount('Caixa', 'cash');
        $this->postJson($this->url.'/tipos-de-conta/sugestoes', ['names' => ['Carteira digital']])->assertOk();
        $this->checking = $this->financialAccount('Banco Movimento', 'Carteira digital', ['bank_id' => $this->bank, 'branch' => '1234', 'number' => '5678', 'number_digit' => '9']);
        foreach ([
            'livre' => ['third_party', 'registered', '100.00', '2027-02-01'],
            'carteira' => ['third_party', 'in_hand', '200.00', '2027-01-05'],
            'depositado' => ['third_party', 'deposited', '300.00', '2027-01-08'],
            'repassado' => ['third_party', 'endorsed', '50.00', '2027-01-20'],
            'proprio' => ['own', 'registered', '60.00', '2027-03-01'],
            'emitido' => ['own', 'issued', '400.00', '2027-01-30'],
            'compensado' => ['own', 'cleared', '500.00', '2027-01-09'],
        ] as $name => [$kind, $status, $amount, $goodOn]) {
            $this->check($name, $kind, $status, $amount, $goodOn);
        }
    }

    public function test_listing_filters_orders_and_totals_each_check_once(): void
    {
        $page = $this->getJson($this->url.'/cheques')->assertOk()->assertJsonPath('rows.total', 7)->assertJsonPath('filters.status', '')
            ->assertJsonPath('totals', [
                'in_hand' => ['amount' => '200.00', 'count' => 1], 'deposited' => ['amount' => '300.00', 'count' => 1],
                'issued' => ['amount' => '400.00', 'count' => 1], 'cleared' => ['amount' => '500.00', 'count' => 1],
            ])->assertJsonPath('accounts.*.label', ['Banco Movimento', 'Caixa'])->assertJsonPath('banks.0.label', '001 Banco do Brasil');
        $this->assertSame(array_reverse(array_values($this->checks)), $page->json('rows.data.*.id'));

        $ids = fn (string $query): array => $this->getJson($this->url.'/cheques?'.$query)->assertOk()->json('rows.data.*.id');
        $of = fn (string ...$names): array => array_map(fn (string $name): int => $this->checks[$name], $names);
        $this->assertSame($of('compensado', 'emitido', 'proprio'), $ids('kind=own'));
        $this->assertSame($of('carteira'), $ids('status=in_hand'));
        $this->assertSame($of('emitido'), $ids('search=N-emitido'));
        $this->assertSame($of('livre'), $ids('search=Titular livre'));
        // O depositado está no banco, e o próprio fica na conta que o emitiu.
        $this->assertSame($of('compensado', 'emitido', 'proprio', 'depositado'), $ids('account='.$this->checking));
        $this->assertCount(7, $ids('bank_id='.$this->bank));
        $this->assertSame([], $ids('bank_id=999999'));
        $this->assertSame($of('compensado', 'depositado'), $ids('from=2027-01-08&to=2027-01-09'));
        $this->assertSame([], $ids('date_by=registered_on&from=2027-01-02'));
        $this->assertSame($of('carteira', 'depositado'), array_slice($ids('sort=good_on&direction=asc'), 0, 2));
        $this->assertSame($of('compensado', 'emitido'), array_slice($ids('sort=amount&direction=desc'), 0, 2));
        $this->getJson($this->url.'/cheques?kind=own')->assertJsonPath('totals.in_hand.count', 0)->assertJsonPath('totals.issued.amount', '400.00');
        $this->getJson($this->url.'/cheques?status=trocado')->assertUnprocessable();
    }

    public function test_actions_follow_the_situation_and_the_permission(): void
    {
        $actions = fn (): array => array_column((array) $this->getJson($this->url.'/cheques')->assertOk()->json('rows.data'), 'actions', 'id');
        $expected = [
            'livre' => ['transfer', 'return', 'lose', 'update', 'delete'], 'carteira' => ['deposit', 'transfer', 'return', 'lose'],
            'depositado' => ['clear', 'return', 'reverse'], 'repassado' => ['return'], 'proprio' => ['return', 'lose', 'update', 'delete'],
            'emitido' => ['clear', 'return', 'lose'], 'compensado' => ['return', 'reverse'],
        ];
        $found = $actions();
        foreach ($expected as $name => $list) {
            $this->assertSame($list, $found[$this->checks[$name]], $name);
        }
        // Com histórico além do cadastro, não se exclui.
        $this->occurrence($this->checks['livre'], 'returned');
        $this->occurrence($this->checks['livre'], 'reversed');
        $this->assertNotContains('delete', $actions()[$this->checks['livre']]);

        $this->signIn(['view', 'deposit', 'return', 'lose', 'delete']);
        $this->getJson($this->url.'/cheques')->assertJsonPath('totals', null);
        $found = $actions();
        // Sem poder estornar a baixa, não oferece o que a desfaria.
        $this->assertSame(['deposit'], $found[$this->checks['carteira']]);
        $this->assertSame([], $found[$this->checks['repassado']]);
        $this->assertSame(['return'], $found[$this->checks['depositado']]);
        $this->getJson($this->url.'/cheques/exportar/csv')->assertForbidden();
        $this->signIn(['deposit']);
        $this->getJson($this->url.'/cheques')->assertForbidden();
        $this->getJson($this->url.'/cheques/'.$this->checks['livre'])->assertForbidden();
    }

    public function test_details_show_the_settled_entry_and_every_occurrence(): void
    {
        [$installment, $number] = $this->settledEntry();
        $check = $this->checks['carteira'];
        DB::table('financial_checks')->where('id', $check)->update(['receipt_payment_id' => DB::table('financial_settlement_payments')->value('id')]);
        $this->occurrence($check, 'received', DB::table('financial_settlements')->value('operation_id'), 'Motivo informado');

        $entry = ['direction' => 'receivable', 'installment_id' => $installment, 'number' => $number];
        $this->getJson($this->url.'/cheques/'.$check)->assertOk()
            ->assertJsonPath('counterparty', 'Ana Cliente')->assertJsonPath('entry', $entry)
            ->assertJsonPath('links', [[
                'label' => 'Recebimento', 'direction' => 'receivable', 'counterparty' => 'Ana Cliente',
                'entry_number' => $number, 'installment_id' => $installment,
            ]])
            ->assertJsonPath('occurrences.*.label', ['Recebimento', 'Cadastro'])->assertJsonPath('occurrences.0.reason', 'Motivo informado');
        $this->assertSame([$check], $this->getJson($this->url.'/cheques?search=Ana')->json('rows.data.*.id'));
        // Perdido, a baixa vigente sai, e a contraparte continua a do último título.
        DB::table('financial_checks')->where('id', $check)->update(['status' => 'lost', 'receipt_payment_id' => null]);
        $this->getJson($this->url.'/cheques/'.$check)->assertJsonPath('entry', $entry)->assertJsonPath('links', []);
        $this->getJson($this->url.'/cheques/'.$this->checks['proprio'])->assertOk()
            ->assertJsonPath('bank', '001 Banco do Brasil')->assertJsonPath('branch', '1234')->assertJsonPath('account_number', '5678-9');
    }

    public function test_settlement_choices_bring_only_usable_checks(): void
    {
        $available = fn (string $query): array => $this->getJson($this->url.'/cheques/disponiveis?'.$query)->assertOk()->json('checks.*.id');
        $this->assertSame([$this->checks['livre']], $available('use=receipt'));
        $this->assertSame([$this->checks['carteira'], $this->checks['proprio']], $available('use=payment'));
        $this->assertSame([$this->checks['proprio']], $available('use=payment&search=N-proprio'));
        $this->getJson($this->url.'/cheques/disponiveis')->assertUnprocessable();
        $this->getJson($this->url.'/cheques/opcoes')->assertOk()->assertJsonPath('today', '2027-01-10')
            ->assertJsonPath('cash_accounts.*.label', ['Caixa', 'Fundo Fixo'])
            ->assertJsonPath('bank_accounts', [['value' => (string) $this->checking, 'label' => 'Banco Movimento']])
            ->assertJsonPath('banks', [['value' => (string) $this->bank, 'label' => '001 Banco do Brasil']]);
    }

    public function test_files_follow_the_filters_and_are_audited(): void
    {
        DB::table('financial_checks')->where('id', $this->checks['livre'])->update(['holder' => '=Titular']);
        $csv = (string) $this->get($this->url.'/cheques/exportar/csv?status=registered')->assertOk()->getContent();
        $this->assertStringContainsString("\"De terceiro\";;;'=Titular;N-livre", $csv);
        $this->assertStringContainsString('01/02/2027;Cadastrado', $csv);
        $this->assertStringContainsString('100,00', $csv);
        $this->assertStringNotContainsString('N-carteira', $csv);
        $pdf = $this->get($this->url.'/cheques/exportar/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());
        $this->get($this->url.'/cheques/exportar/pdf?status=lost')->assertOk();
        $this->assertSame(3, DB::table('audit_records')->where('event', 'exported')->count());
    }

    public function test_another_account_never_sees_the_checks(): void
    {
        $other = $this->account('Outra conta');
        $this->company($other, 'Outra empresa', '99888777');
        $this->actingAs($this->administrator($other));
        $url = '/contas/'.$other->code.'/financeiro/cheques';
        $this->getJson($url)->assertOk()->assertJsonPath('rows.total', 0)->assertJsonPath('banks', [])->assertJsonPath('accounts', []);
        $this->getJson($url.'/'.$this->checks['livre'])->assertNotFound();
        $this->assertSame([], $this->getJson($url.'/disponiveis?use=payment')->assertOk()->json('checks'));
        $this->assertStringNotContainsString('N-livre', (string) $this->get($url.'/exportar/csv')->assertOk()->getContent());
    }

    /** @param array<string,mixed> $extra */
    private function financialAccount(string $name, string $type, array $extra = []): int
    {
        $this->postJson($this->url.'/contas', [
            'name' => $name, 'allows_negative' => true, ...$extra,
            'type_id' => DB::table('financial_account_types')->where('technical_key', $type)->orWhere('name', $type)->value('id'),
        ])->assertOk();

        return (int) DB::table('financial_accounts')->where('name', $name)->value('id');
    }

    /** Direto na tabela: as operações têm os próprios testes. */
    private function check(string $name, string $kind, string $status, string $amount, string $goodOn): void
    {
        $own = $kind === 'own';
        $this->checks[$name] = DB::table('financial_checks')->insertGetId([
            'account_id' => $this->account->id, 'company_id' => $this->company, 'kind' => $kind, 'status' => $status, 'status_on' => '2027-01-01',
            'registered_on' => '2027-01-01', 'good_on' => $goodOn, 'financial_account_id' => $own ? $this->checking : $this->cash,
            'bank_id' => $own ? null : $this->bank, 'branch' => $own ? null : '77', 'account_number' => $own ? null : '8899',
            'number' => 'N-'.$name, 'holder' => 'Titular '.$name, 'amount' => $amount, 'identity_key' => $name,
            'deposit_account_id' => $status === 'deposited' ? $this->checking : null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->occurrence($this->checks[$name], 'registered');
    }

    private function occurrence(int $check, string $kind, ?int $operation = null, ?string $reason = null): void
    {
        DB::table('financial_check_occurrences')->insert([
            'account_id' => $this->account->id, 'company_id' => $this->company, 'check_id' => $check, 'kind' => $kind, 'to_status' => 'registered',
            'effective_on' => '2027-01-01', 'operation_id' => $operation, 'reason' => $reason, 'user_id' => $this->user, 'created_at' => now(),
        ]);
    }

    /** @param list<string> $abilities */
    private function signIn(array $abilities): void
    {
        $role = $this->role($this->account, implode(' ', $abilities), array_map(static fn (string $name): string => 'account.checks.'.$name, $abilities));
        $this->actingAs($this->operator($this->account, [[$role, AccessNode::tenant($this->account->id)]]));
    }

    /** @return array{int,int} Parcela e número do título quitado */
    private function settledEntry(): array
    {
        $root = '/contas/'.$this->account->code;
        $this->postJson($root.'/plano-de-contas', ['name' => 'Vendas', 'analytical' => true, 'nature' => 'result', 'result_classification' => 'revenue'])->assertOk();
        $plan = DB::table('item_financial_references')->where('name', 'Vendas')->value('id');
        $this->postJson($root.'/unidades-de-medida', ['name' => 'Unidade', 'abbreviation' => 'UN'])->assertOk();
        $this->postJson($root.'/itens', [
            'description' => 'Consultoria', 'unit' => DB::table('item_units')->where('account_id', $this->account->id)->value('code'),
            'sale_price' => '200.00', 'reference_cost' => '0.00', 'revenue' => true, 'expense' => false, 'active' => true, 'revenue_plan_id' => $plan,
        ])->assertOk();
        $person = DB::table('people')->insertGetId([
            'account_id' => $this->account->id, 'name' => 'Ana Cliente', 'document' => '11444777000161', 'person_type' => 'company',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $customer = DB::table('customers')->insertGetId([
            'account_id' => $this->account->id, 'company_id' => $this->company, 'person_id' => $person, 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->postJson($this->url.'/formas-de-pagamento/sugestoes', ['names' => ['Pix']])->assertOk();
        $this->postJson($this->url.'/contas-a-receber', [
            'counterparty_id' => $customer, 'issued_on' => '2027-01-10', 'competence' => '2027-01',
            'items' => [['item_id' => DB::table('items')->value('id'), 'quantity' => '1', 'unit_price' => '200.00', 'plan_id' => $plan]],
            'installments' => [['key' => 'a', 'due_on' => '2027-01-20', 'amount' => '200.00']], 'submission_key' => 'titulo',
        ])->assertOk();
        $entry = DB::table('financial_entries')->sole();
        $installment = (int) DB::table('financial_installments')->value('id');
        $this->postJson($this->url."/contas-a-receber/{$entry->id}/baixas", [
            'version' => $entry->version, 'submission_key' => 'baixa', 'settlement' => [
                'effective_on' => '2027-01-10', 'installments' => [['id' => $installment, 'principal' => '200.00']],
                'payments' => [[
                    'payment_method_id' => DB::table('payment_methods')->where('name', 'Pix')->value('id'),
                    'financial_account_id' => $this->cash, 'amount' => '200.00',
                ]],
            ],
        ])->assertOk();

        return [$installment, (int) $entry->number];
    }
}
