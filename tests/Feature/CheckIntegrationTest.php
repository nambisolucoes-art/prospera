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

/** O cheque dentro do que já existia: ficha, recibo, relatório, extrato e contas financeiras (plano 008). */
final class CheckIntegrationTest extends TestCase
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
        foreach (['Caixa' => 'Caixa', 'Banco' => 'Carteira digital'] as $name => $type) {
            $typeId = $type === 'Caixa' ? DB::table('financial_account_types')->where('technical_key', 'cash')->value('id')
                : DB::table('financial_account_types')->where('name', $type)->value('id');
            $this->postJson($this->url.'/financeiro/contas', [
                'name' => $name, 'allows_negative' => true, 'plan_id' => $plan('Disponibilidades'), 'type_id' => $typeId,
                'bank_id' => $type === 'Caixa' ? null : $this->bank,
            ])->assertOk();
        }
        $find = static fn (string $name): int => (int) DB::table('financial_accounts')->where('name', $name)->value('id');
        [$this->cash, $this->bankAccount] = [$find('Caixa'), $find('Banco')];
    }

    public function test_title_receipt_and_report_show_the_check(): void
    {
        $entry = $this->entry('receber', '260.00');
        $new = [...$this->fields(['number' => '200'], amount: false)];
        $this->settle('receber', $entry, [
            $this->by($this->check()), $this->money('60.00'), ['payment_method_id' => $this->method, 'amount' => '100.00', 'check' => ['new' => $new]],
        ])->assertOk();

        $payments = collect($this->getJson($this->url.'/financeiro/contas-a-receber/'.$entry)->assertOk()->json('settlements'))->flatMap(fn (array $row): array => $row['payments']);
        $this->assertSame(['100', '200'], $payments->pluck('check.number')->filter()->sort()->values()->all());
        $this->assertNull($payments->firstWhere('method', 'Pix')['check']);
        $shown = $payments->firstWhere('check.number', '100')['check'];
        $this->assertSame(['999 Banco Teste', 'Ana Cliente', '2027-02-10', '100.00', 'Em carteira'],
            [$shown['bank'], $shown['holder'], $shown['good_on'], $shown['amount'], $shown['status_label']]);

        $installment = (int) DB::table('financial_installments')->where('entry_id', $entry)->value('id');
        $receipt = $this->pdfText((string) $this->get($this->url.'/financeiro/contas-a-receber/imprimir/recibo?parcelas='.$installment)->assertOk()->getContent());
        $this->assertStringContainsString('Cheque nº 100, 999 Banco Teste', $receipt);
        $csv = $this->get($this->url.'/financeiro/contas-a-receber/exportar/csv?status=all')->assertOk()->streamedContent();
        $this->assertStringContainsString('Cheques em carteira nº 100', $csv);
        $this->clean();
    }

    public function test_correction_swaps_the_check_and_the_undone_settlement_still_shows_it(): void
    {
        $check = $this->check();
        $entry = $this->entry('receber', '100.00');
        $this->settle('receber', $entry, [$this->by($check)])->assertOk();
        $operation = (int) DB::table('financial_settlements')->where('entry_id', $entry)->value('operation_id');
        $correct = fn (int $replaces, array $payments): TestResponse => $this->postJson($this->url."/financeiro/contas-a-receber/{$entry}/baixas", [
            'settlement' => $this->settlement($entry, $payments), 'replaces_id' => $replaces, 'replace_reason' => 'Cliente trocou a forma', ...$this->submission($entry),
        ]);
        // A correção pode manter o mesmo cheque: ele volta a ficar livre antes da nova baixa.
        $correct($operation, [[...$this->by($check), 'reference' => 'Folha 1']])->assertOk();
        $second = (int) DB::table('financial_settlements')->where('entry_id', $entry)->max('operation_id');
        $correct($second, [$this->money('100.00')])->assertOk();

        $this->assertSame('registered', DB::table('financial_checks')->where('id', $check)->value('status'));
        $rows = collect($this->getJson($this->url.'/financeiro/contas-a-receber/'.$entry)->assertOk()->json('settlements'));
        $this->assertSame(['100', '100'], $rows->whereNotNull('reversal')->pluck('payments.0.check.number')->all());
        $this->assertSame(['Pix'], $rows->whereNull('reversal')->pluck('payments.0.method')->all());
        $this->clean();
    }

    public function test_statement_follows_the_check_from_the_title_to_the_bank(): void
    {
        $check = $this->check();
        $entry = $this->entry('receber', '100.00');
        $this->settle('receber', $entry, [$this->by($check)])->assertOk();
        $installment = (int) DB::table('financial_installments')->where('entry_id', $entry)->value('id');
        $address = fn (string $account, string $format = ''): string => $this->url.'/financeiro/extrato'.$format.'?from=2027-01-01&to=2027-01-31&account='
            .DB::table('financial_accounts')->where('technical_key', $account)->orWhere('name', $account)->value('id');
        $this->getJson($address('Banco'))->assertOk()->assertJsonCount(0, 'rows.data');

        $this->deposit([$check]);
        $this->getJson($address('Banco'))->assertOk()->assertJsonCount(0, 'rows.data');
        $this->send('compensar', [$check], ['effective_on' => '2027-01-10'])->assertOk();

        $part = ['name' => 'Cheque nº 100, 999 Banco Teste, Ana Cliente', 'amount' => '100.00'];
        foreach (['check_portfolio' => ['Baixa', 'Depósito de cheque'], 'check_deposit' => ['Depósito de cheque', 'Compensação de cheque'],
            'Banco' => ['Compensação de cheque']] as $account => $types) {
            $page = $this->getJson($address($account))->assertOk();
            $this->assertSame($types, $page->json('rows.data.*.type'), $account);
            $this->assertSame(['Ana Cliente'], array_values(array_unique($page->json('rows.data.*.counterparty'))), $account);
            foreach ($page->json('rows.data') as $line) {
                $found = $page->json('parts.'.$line['id'].'.0');
                $this->assertSame($part, array_intersect_key($found, $part));
                if ($line['kind'] !== 'settlement') {
                    $this->assertSame(['direction' => 'receivable', 'installment_id' => $installment], $found['entry']);
                }
            }
        }
        $this->assertStringContainsString('Cheque nº 100', $this->get($address('Banco', '/csv'))->assertOk()->streamedContent());
        foreach (['/retrato', '/paisagem'] as $layout) {
            $text = $this->pdfText((string) $this->get($address('check_portfolio', $layout))->assertOk()->getContent());
            $this->assertStringContainsString('A compensar final em 31/01/2027', $text);
            $this->assertStringContainsString('Cheque nº 100', $text);
        }

        $role = $this->role($this->account, 'Extrato', ['account.financial-statements.view', 'account.financial-balances.view']);
        $this->actingAs($this->operator($this->account, [[$role, AccessNode::tenant($this->account->id)]]));
        $this->getJson($address('Banco'))->assertOk()->assertJsonCount(1, 'rows.data')->assertJsonMissing(['name' => $part['name']]);
    }

    public function test_checks_stay_out_of_available_and_the_issued_ones_show_as_debt(): void
    {
        $this->settle('receber', $this->entry('receber', '100.00'), [$this->by($this->check())])->assertOk();
        $this->settle('pagar', $this->entry('pagar', '40.00'), [$this->by($this->check(['kind' => 'own', 'amount' => '40.00']), '40.00')])->assertOk();

        $totals = $this->getJson($this->url.'/financeiro/contas?from=2027-01-01&to=2027-01-31')->assertOk()->json('totals');
        $this->assertSame(['0.00', '100.00', '-40.00'], [$totals['available'], $totals['check_receivable'], $totals['check_payable']]);
        $issued = (int) DB::table('financial_accounts')->where('technical_key', 'check_issued')->value('id');
        $csv = $this->get($this->url.'/financeiro/extrato/csv?from=2027-01-01&to=2027-01-31&account='.$issued)->assertOk()->streamedContent();
        $this->assertStringContainsString(';-40,00;40,00;', $csv);
        $this->get($this->url.'/financeiro/contas/exportar/pdf')->assertOk();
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

    /** @return array<string,mixed> */
    private function submission(int $entry, ?string $key = null): array
    {
        return [
            'version' => (int) DB::table('financial_entries')->where('id', $entry)->value('version'),
            'submission_key' => $key ?? 'envio-'.(++$this->keys),
        ];
    }

    private function clean(): void
    {
        $this->artisan('finance:check')->assertSuccessful();
    }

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
}
