<?php

declare(strict_types=1);

namespace Database\Seeders\Finance\Scenario;

use App\Domains\Finance\Application\Actions\Checks\ClearChecksAction;
use App\Domains\Finance\Application\Actions\Checks\CreateCheckAction;
use App\Domains\Finance\Application\Actions\Checks\DepositChecksAction;
use App\Domains\Finance\Application\Actions\Checks\LoseChecksAction;
use App\Domains\Finance\Application\Actions\Checks\ReturnChecksAction;
use App\Domains\Finance\Application\Actions\Checks\TransferChecksAction;
use App\Domains\Finance\Application\Data\Checks\ClearChecksData;
use App\Domains\Finance\Application\Data\Checks\CreateCheckData;
use App\Domains\Finance\Application\Data\Checks\DepositChecksData;
use App\Domains\Finance\Application\Data\Checks\LoseChecksData;
use App\Domains\Finance\Application\Data\Checks\ReturnChecksData;
use App\Domains\Finance\Application\Data\Checks\TransferChecksData;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\SeedCatalog;
use Illuminate\Support\Facades\DB;

/** Cheques de clientes e da empresa, da baixa à compensação, com o que dá errado no caminho. Sempre com a mesma idade. */
final readonly class CheckStories
{
    private const RECEIVABLE = EntryDirection::Receivable;

    private const PAYABLE = EntryDirection::Payable;

    /** Cliente, banco, agência e conta do talão, titular. */
    private const HOLDERS = [
        ['Brasa Viva', '237', '1452', '30817-4', 'Brasa Viva Churrascaria'],
        ['Ponto Certo', '104', '0079', '2214-8', 'Ponto Certo Conveniência'],
        ['Marcos Vinícius Teles', '001', '0188', '45120-9', 'Marcos Vinícius Teles'],
    ];

    public function __construct(
        private FinancialDesk $desk,
        private Agenda $agenda,
        private Treasury $treasury,
        private CarbonImmutable $today,
    ) {}

    public function schedule(): void
    {
        $this->monthlyCustomers();
        $this->mixedReceipt();
        $this->bouncedAndPaid();
        $this->presentedAgain();
        $this->endorsedToSupplier();
        $this->ownChecks();
        $this->lostInTheMail();
        $this->unused();
    }

    /** Um cheque por mês, para trinta dias. Os mais novos ainda estão no cofre ou esperando o banco. */
    private function monthlyCustomers(): void
    {
        foreach (range(330, 10, 32) as $index => $days) {
            $this->ago($days, function (CarbonImmutable $day) use ($index): void {
                $items = [['Carne bovina, corte traseiro', (string) (14 + $index * 2), '44.90'], ['Refrigerante 2 L, fardo com 6', (string) (4 + $index), '54.90']];
                $number = (string) (100410 + $index * 7);
                $this->receive($day, $index % 3, $items, $number, $day->addDays(30), 'Compra do mês com cheque para trinta dias');
                $this->agenda->on($day->addDays(30), fn (CarbonImmutable $on) => $this->bank($number, $on));
            });
        }
        // Depositado há poucos dias: o banco ainda não respondeu.
        $this->ago(4, function (CarbonImmutable $day): void {
            $this->receive($day, 1, [['Presunto cozido', '18', '32.90']], '100502', $day, 'Frios do fim de semana, cheque à vista');
            $this->agenda->on($day->addDay(), fn (CarbonImmutable $on) => $this->deposit(['100502'], $on));
        });
    }

    /** Dois cheques e um Pix no mesmo título, com os dois depositados juntos. */
    private function mixedReceipt(): void
    {
        $this->ago(82, function (CarbonImmutable $day): void {
            $entry = $this->desk->entry(self::RECEIVABLE, 'Festa Boa', $day, [['Queijo muçarela', '40', '46.90'], ['Presunto cozido', '30', '32.90']],
                [$day->addDays(6)], 'Frios do casamento, pagos em duas folhas e um Pix', 'NF 7955');
            $this->agenda->on($day->addDays(6), function (CarbonImmutable $on) use ($entry): void {
                $talon = ['', '341', '0722', '18450-2', 'Festa Boa Eventos'];
                $rest = $this->desk->outstanding($entry)->minus(Money::of('2400.00'));
                $this->desk->settleWith(self::RECEIVABLE, $entry, $on, [
                    $this->newCheck($talon, '000211', $on, $on->addDays(10), Money::of('1200.00')),
                    $this->newCheck($talon, '000212', $on, $on->addDays(10), Money::of('1200.00')),
                    $this->desk->direct('Pix', SeedCatalog::MAIN_BANK, $rest),
                ], 'Duas folhas para dez dias e a diferença no Pix');
                $this->agenda->on($on->addDays(10), function (CarbonImmutable $later): void {
                    $this->deposit(['000211', '000212'], $later);
                    $this->agenda->on($later->addDays(2), fn (CarbonImmutable $cleared) => $this->clear(['000211', '000212'], $cleared));
                });
            });
        });
    }

    /** Voltou sem fundos: o título reabre e o cliente paga no Pix. */
    private function bouncedAndPaid(): void
    {
        $this->ago(66, function (CarbonImmutable $day): void {
            $entry = $this->receive($day, 2, [['Carne bovina, corte traseiro', '16', '44.90']], '000871', $day->addDays(5), 'Churrasco da família');
            $this->agenda->on($day->addDays(5), function (CarbonImmutable $on) use ($entry): void {
                $this->deposit(['000871'], $on);
                $this->agenda->on($on->addDays(2), fn (CarbonImmutable $back) => $this->giveBack('000871', $back, 'Devolvido pelo banco sem fundos, motivo 11', 'reopen'));
                $this->agenda->on($on->addDays(9), fn (CarbonImmutable $paid): int => $this->desk
                    ->settle(self::RECEIVABLE, $entry, $paid, 'Pix', SeedCatalog::MAIN_BANK, notes: 'Trocou o cheque devolvido por Pix e levou a folha'));
            });
        });
        // Este voltou há pouco, e o cliente ainda não acertou.
        $this->ago(19, function (CarbonImmutable $day): void {
            $this->receive($day, 0, [['Carne bovina, corte traseiro', '21', '44.90']], '100498', $day->addDays(4), 'Carnes para o fim de semana');
            $this->agenda->on($day->addDays(4), function (CarbonImmutable $on): void {
                $this->deposit(['100498'], $on);
                $this->agenda->on($on->addDays(2), fn (CarbonImmutable $back) => $this->giveBack('100498', $back, 'Devolvido pelo banco sem fundos, motivo 12', 'reopen'));
            });
        });
    }

    /** O banco devolveu na primeira vez e pagou na segunda. O título nunca deixou de estar quitado. */
    private function presentedAgain(): void
    {
        $this->ago(112, function (CarbonImmutable $day): void {
            $this->receive($day, 1, [['Refrigerante 2 L, fardo com 6', '15', '54.90']], '100477', $day->addDays(3), 'Bebidas para o feriado');
            $this->agenda->on($day->addDays(3), function (CarbonImmutable $on): void {
                $this->deposit(['100477'], $on);
                $this->agenda->on($on->addDays(2), fn (CarbonImmutable $back) => $this->giveBack('100477', $back, 'Sem fundos na primeira apresentação, cliente pediu para reapresentar', 'portfolio'));
                $this->agenda->on($on->addDays(8), fn (CarbonImmutable $again) => $this->bank('100477', $again));
            });
        });
    }

    /** O cheque do cliente paga a transportadora, com a diferença no Pix. */
    private function endorsedToSupplier(): void
    {
        $this->ago(47, function (CarbonImmutable $day): void {
            $this->receive($day, 0, [['Carne bovina, corte traseiro', '20', '44.90']], '100490', $day->addDays(20), 'Carnes para o rodízio');
            $this->agenda->on($day->addDays(3), function (CarbonImmutable $on): void {
                $entry = $this->desk->entry(self::PAYABLE, 'Rota do Sertão', $on, [['Frete de mercadorias', '4', '320.00']], [$on],
                    'Viagens de reposição, pagas com cheque de cliente', 'CT-e 15.960');
                $check = $this->find('100490');
                $rest = $this->desk->outstanding($entry)->minus(Money::of($check->amount));
                $this->treasury->cover(SeedCatalog::MAIN_BANK, $rest, $on, 'a diferença do frete');
                $this->desk->settleWith(self::PAYABLE, $entry, $on, [
                    ['payment_method_id' => $this->desk->records->method('Cheque'), 'amount' => Money::of($check->amount)->decimal(), 'check' => ['id' => (int) $check->id]],
                    $this->desk->direct('Pix', SeedCatalog::MAIN_BANK, $rest),
                ], 'Transportadora aceitou o cheque da churrascaria');
            });
        });
    }

    /** Folhas da empresa: duas já compensadas e uma que o fornecedor ainda não apresentou. */
    private function ownChecks(): void
    {
        foreach ([[205, '850101', 28], [98, '850102', 15], [8, '850104', 30]] as [$days, $number, $term]) {
            $this->ago($days, function (CarbonImmutable $day) use ($number, $term): void {
                $this->issue($day, 'Refrigeração Polar', [['Manutenção das câmaras frias', '6', '165.00']], $number, $day->addDays($term), 'Manutenção preventiva, paga com cheque');
                $this->agenda->on($day->addDays($term), function (CarbonImmutable $on) use ($number): void {
                    $this->treasury->cover(SeedCatalog::MAIN_BANK, Money::of($this->find($number)->amount), $on, 'o cheque '.$number);
                    $this->clear([$number], $on);
                });
            });
        }
    }

    private function lostInTheMail(): void
    {
        $this->ago(36, function (CarbonImmutable $day): void {
            $entry = $this->issue($day, 'Laticínios Vale Verde', [['Leite integral, caixa com 12', '20', '49.20']], '850103', $day->addDays(20), 'Leite da semana, cheque enviado pelo malote');
            $this->agenda->on($day->addDays(7), function (CarbonImmutable $on) use ($entry): void {
                $payload = [...$this->batch(['850103'], $on), 'reason' => 'Malote extraviado; folha sustada no banco'];
                app(LoseChecksAction::class)->execute(LoseChecksData::fromInput($payload), $this->desk->node, $payload);
                $this->treasury->cover(SeedCatalog::MAIN_BANK, $this->desk->outstanding($entry), $on, 'o leite da semana');
                $this->desk->settle(self::PAYABLE, $entry, $on, 'Pix', SeedCatalog::MAIN_BANK, notes: 'Pago no Pix no lugar do cheque extraviado');
            });
        });
    }

    /** Cadastrados e ainda sem uso: aparecem na escolha de Receber e de Pagar. */
    private function unused(): void
    {
        $this->ago(6, function (CarbonImmutable $day): void {
            $this->desk->key();
            foreach ([
                [...$this->fields(self::HOLDERS[2], '000902', $day, $day->addDays(25)), 'amount' => '480.00'],
                [...$this->ownFields('850105', $day, $day->addDays(30)), 'amount' => '1650.00'],
            ] as $check) {
                app(CreateCheckAction::class)->execute(CreateCheckData::fromInput($check), $this->desk->node);
            }
        });
    }

    /** @param list<array{string,string,string}> $items */
    private function receive(CarbonImmutable $day, int $holder, array $items, string $number, CarbonImmutable $goodOn, string $story): int
    {
        $talon = self::HOLDERS[$holder];
        $entry = $this->desk->entry(self::RECEIVABLE, $talon[0], $day, $items, [$day], $story, 'NF C'.$number,
            [$this->newCheck($talon, $number, $day, $goodOn, FinancialDesk::total($items))]);
        // O caixa da loja recebe, e a tesouraria guarda.
        $payload = [...$this->batch([$number], $day), 'financial_account_id' => $this->desk->records->account(SeedCatalog::VAULT)];
        app(TransferChecksAction::class)->execute(TransferChecksData::fromInput($payload), $this->desk->node, $payload);

        return $entry;
    }

    /** @param list<array{string,string,string}> $items */
    private function issue(CarbonImmutable $day, string $supplier, array $items, string $number, CarbonImmutable $goodOn, string $story): int
    {
        return $this->desk->entry(self::PAYABLE, $supplier, $day, $items, [$day], $story, 'NF C'.$number, [[
            'payment_method_id' => $this->desk->records->method('Cheque'), 'amount' => FinancialDesk::total($items)->decimal(),
            'check' => ['new' => $this->ownFields($number, $day, $goodOn)],
        ]]);
    }

    /** Deposita e, dois dias depois, compensa. */
    private function bank(string $number, CarbonImmutable $on): void
    {
        $this->deposit([$number], $on);
        $this->agenda->on($on->addDays(2), fn (CarbonImmutable $cleared) => $this->clear([$number], $cleared));
    }

    /** @param list<string> $numbers */
    private function deposit(array $numbers, CarbonImmutable $on): void
    {
        $payload = [
            ...$this->batch($numbers, $on), 'financial_account_id' => $this->desk->records->account(SeedCatalog::MAIN_BANK),
            'reference' => 'Envelope '.$on->format('dm'),
        ];
        app(DepositChecksAction::class)->execute(DepositChecksData::fromInput($payload), $this->desk->node, $payload);
    }

    /** @param list<string> $numbers */
    private function clear(array $numbers, CarbonImmutable $on): void
    {
        $payload = $this->batch($numbers, $on);
        app(ClearChecksAction::class)->execute(ClearChecksData::fromInput($payload), $this->desk->node, $payload);
    }

    private function giveBack(string $number, CarbonImmutable $on, string $reason, string $outcome): void
    {
        $payload = [...$this->batch([$number], $on), 'reason' => $reason, 'outcome' => $outcome];
        app(ReturnChecksAction::class)->execute(ReturnChecksData::fromInput($payload), $this->desk->node, $payload);
    }

    /**
     * @param  list<string>  $numbers
     * @return array<string,mixed>
     */
    private function batch(array $numbers, CarbonImmutable $on): array
    {
        return [
            'checks' => array_map(fn (string $number): int => (int) $this->find($number)->id, $numbers),
            'effective_on' => $on->toDateString(), 'submission_key' => $this->desk->key(),
        ];
    }

    private function find(string $number): \stdClass
    {
        return DB::table('financial_checks')->where('company_id', $this->desk->records->companyId)->where('number', $number)->sole();
    }

    /**
     * @param  array{string,string,string,string,string}  $talon
     * @return array<string,mixed>
     */
    private function newCheck(array $talon, string $number, CarbonImmutable $on, CarbonImmutable $goodOn, Money $amount): array
    {
        return [
            'payment_method_id' => $this->desk->records->method('Cheque'), 'amount' => $amount->decimal(),
            'check' => ['new' => $this->fields($talon, $number, $on, $goodOn)],
        ];
    }

    /**
     * @param  array{string,string,string,string,string}  $talon
     * @return array<string,int|string>
     */
    private function fields(array $talon, string $number, CarbonImmutable $on, CarbonImmutable $goodOn): array
    {
        return [
            'kind' => 'third_party', 'registered_on' => $on->toDateString(), 'good_on' => $goodOn->toDateString(),
            'financial_account_id' => $this->desk->records->account(SeedCatalog::STORE_CASH), 'number' => $number,
            'bank_id' => $this->desk->records->bank($talon[1]), 'branch' => $talon[2], 'account_number' => $talon[3], 'holder' => $talon[4],
        ];
    }

    /** @return array<string,int|string> */
    private function ownFields(string $number, CarbonImmutable $on, CarbonImmutable $goodOn): array
    {
        return [
            'kind' => 'own', 'registered_on' => $on->toDateString(), 'good_on' => $goodOn->toDateString(),
            'financial_account_id' => $this->desk->records->account(SeedCatalog::MAIN_BANK), 'number' => $number, 'holder' => 'Horizonte Supermercados',
        ];
    }

    /** @param callable(CarbonImmutable): mixed $task */
    private function ago(int $days, callable $task): void
    {
        $this->agenda->on($this->today->subDays($days), static function (CarbonImmutable $day) use ($task): void {
            $task($day);
        });
    }
}
