<?php

declare(strict_types=1);

namespace Database\Seeders\Finance\Scenario;

use App\Domains\Finance\Application\Actions\CorporateCards\CloseCardBillAction;
use App\Domains\Finance\Application\Actions\CorporateCards\ReopenCardBillAction;
use App\Domains\Finance\Application\Data\Cards\ReverseCardOperationData;
use App\Domains\Finance\Application\Data\CorporateCards\CloseCardBillData;
use App\Domains\Finance\Application\Data\CorporateCards\ListCardChargesData;
use App\Domains\Finance\Application\Queries\CorporateCards\PrepareCardBillQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\SeedCatalog;
use Illuminate\Support\Facades\DB;

/** Compras nos dois cartões da empresa e, no vencimento, o faturamento do que elas somaram. */
final class CorporateCardPurchases
{
    private const SIDE = EntryDirection::Payable;

    private const BANKS = [
        SeedCatalog::OFFICE_CARD => [SeedCatalog::MAIN_BANK, SeedCatalog::SUPPLIER_BANK],
        SeedCatalog::OPERATIONS_CARD => [SeedCatalog::SUPPLIER_BANK, SeedCatalog::MAIN_BANK],
    ];

    private int $bills = 0;

    public function __construct(
        private readonly FinancialDesk $desk,
        private readonly Agenda $agenda,
        private readonly Treasury $treasury,
        private readonly CarbonImmutable $today,
    ) {}

    public function day(CarbonImmutable $day): void
    {
        if ($day->day === 1) {
            $this->plan($day);
        }
        if ($this->agenda->opensBank($day)) {
            $this->payDueBills($day);
        }
    }

    /** @param list<array{string,string,string}> $items */
    public function buy(CarbonImmutable $day, string $card, string $supplier, array $items, string $description, int $installments = 1, ?string $document = null): int
    {
        return $this->desk->entry(self::SIDE, $supplier, $day, $items, [$day], $description, $document,
            [$this->desk->charged($card, FinancialDesk::total($items), $installments)]);
    }

    /** Agenda do mês: o que é recorrente e o que só acontece em alguns meses. */
    private function plan(CarbonImmutable $first): void
    {
        $key = $first->format('Y-m');
        $month = Agenda::text($first);
        $office = SeedCatalog::OFFICE_CARD;
        $operations = SeedCatalog::OPERATIONS_CARD;
        $liters = static fn (int $week): string => Variation::between('diesel'.$key.$week, 95, 165).'.'.Variation::between($key.$week, 10, 99);

        $plan = [
            [3, $office, 'Papelaria Central', [['Papel A4, caixa com 5 resmas', (string) Variation::between('a4'.$key, 1, 3), '142.00'], ['Bobina térmica para caixa', (string) Variation::between('bobina'.$key, 2, 5), '118.00']], 'Papel e bobinas dos caixas para '.$month, 1],
            [9, $office, 'Clique Publicidade', [['Impulsionamento de anúncios', '1', Variation::money('anuncio'.$key, 480, 890)->decimal()]], 'Anúncios das ofertas de '.$month.' nas redes sociais', 1],
            [14, $office, 'Varejo Fácil', [['Licença do sistema de vendas', '1', '689.00']], 'Mensalidade do sistema dos caixas, '.$month, 1],
            [4, $operations, 'Posto Avenida', [['Diesel S10 para entregas', $liters(1), '6.19']], 'Abastecimento do caminhão, rota Brumado', 1],
            [12, $operations, 'Posto Avenida', [['Diesel S10 para entregas', $liters(2), '6.19']], 'Abastecimento da van de entregas', 1],
            [19, $operations, 'Posto Avenida', [['Diesel S10 para entregas', $liters(3), '6.25']], 'Abastecimento do caminhão, rota Guanambi', 1],
            [27, $operations, 'Posto Avenida', [['Diesel S10 para entregas', $liters(4), '6.25']], 'Abastecimento da van, entregas do fim do mês', 1],
            [17, $operations, 'Higiene Total', [['Material de limpeza para uso da loja', (string) Variation::between('limpeza'.$key, 3, 7), '86.00']], 'Limpeza da loja e da área de manipulação', 1],
        ];
        if ($first->month % 2 === 0) {
            $plan[] = [16, $operations, 'Dois Irmãos', [['Revisão da frota de entregas', '1', Variation::money('oficina'.$key, 980, 1640)->decimal()]], 'Freios, óleo e filtros do caminhão', 3];
        }
        if ($first->month % 3 === 0) {
            $plan[] = [23, $operations, 'Refrigeração Polar', [['Manutenção das câmaras frias', (string) Variation::between('polar'.$key, 9, 16), '165.00']], 'Troca do compressor da câmara de carnes', 4];
            $plan[] = [18, $office, 'Farol da Barra', [['Hospedagem em viagem de compras', (string) Variation::between('hotel'.$key, 3, 5), '289.00']], 'Viagem a Salvador para negociar com fornecedores', 2];
        }
        if ($first->month % 4 === 1) {
            $plan[] = [21, $office, 'Varejo em Foco', [['Curso de atendimento e prevenção de perdas', '16', '95.00']], 'Turma dos operadores de caixa e fiscais de loja', 6];
        }

        foreach ($plan as $index => [$on, $card, $supplier, $items, $description, $installments]) {
            $document = 'CP '.$first->format('ym').str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT);
            $this->agenda->on($first->setDay($on), fn (CarbonImmutable $day): int => $this
                ->buy($day, $card, $supplier, $items, $description, $installments, $document));
        }
    }

    /** Cada vencimento que chegou vira um título em Contas a pagar, com as parcelas daquele mês. */
    private function payDueBills(CarbonImmutable $day): void
    {
        foreach (self::BANKS as $name => $banks) {
            $card = DB::table('corporate_cards')->where('id', $this->desk->records->card($name))->sole();
            $due = $day->setDay(min((int) $card->due_day, $day->daysInMonth));
            if (! $this->agenda->businessDay($due)->isSameDay($day)) {
                continue;
            }
            if (! $this->hasCharges((int) $card->id, $due)) {
                continue;
            }
            $number = ++$this->bills;
            // O Pix da fatura saiu do banco errado em um dos meses: desfaz no dia seguinte e fatura de novo.
            $wrongBank = $name === SeedCatalog::OFFICE_CARD && $due->isSameMonth($this->today->subMonthsNoOverflow(2));
            $shared = $number % 4 === 0;
            $bill = $this->close($day, $name, $due, $wrongBank ? array_reverse($banks) : $banks, $shared);
            if ($wrongBank) {
                $this->agenda->on($day->addDay(), function (CarbonImmutable $on) use ($bill, $name, $due, $banks): void {
                    app(ReopenCardBillAction::class)->execute(ReverseCardOperationData::fromInput([
                        'reason' => 'Pagamento registrado no Itaú, mas o extrato mostra que saiu do Banco do Brasil',
                        'submission_key' => $this->desk->key(),
                    ]), $this->desk->node, $bill);
                    $this->close($on, $name, $due, $banks, false);
                });
            }
        }
    }

    /** @param array{string,string} $banks */
    private function close(CarbonImmutable $day, string $name, CarbonImmutable $due, array $banks, bool $shared): int
    {
        $context = app(FindFinanceContextQuery::class)->require($this->desk->node->accountId);
        $draft = app(PrepareCardBillQuery::class)->execute($context, $this->filter($this->desk->records->card($name), $due), null);
        $total = Money::of($draft['total']);
        $second = $shared ? Variation::share($total, 35) : Money::zero();
        $payments = [];
        foreach ([[$banks[0], $total->minus($second)], [$banks[1], $second]] as [$bank, $amount]) {
            if ($amount->isPositive()) {
                $this->treasury->cover($bank, $amount, $day, 'a fatura do '.$name);
                $payments[] = [...$this->desk->direct('Pix', $bank, $amount), 'effective_on' => $day->toDateString()];
            }
        }
        $payload = [
            'card_id' => $draft['card_id'], 'charges' => $draft['charges'], 'counterparty_id' => $draft['supplier']['value'],
            'issued_on' => $draft['issued_on'], 'competence' => substr((string) $draft['issued_on'], 0, 7), 'description' => $draft['description'],
            'notes' => $shared ? 'Pagamento dividido entre duas contas para não zerar o saldo de nenhuma' : null,
            'items' => [[
                'item_id' => $draft['item']['value'], 'quantity' => '1', 'unit_price' => $draft['total'],
                'plan_id' => $draft['item']['plan_id'], 'allocation' => $draft['item']['allocation'],
            ]],
            'installments' => [['key' => 'fatura', 'due_on' => $draft['due_on'], 'amount' => $draft['total']]],
            'settlement' => [
                'effective_on' => $day->toDateString(), 'installments' => [['key' => 'fatura', 'principal' => $draft['total']]], 'payments' => $payments,
            ],
            'submission_key' => $this->desk->key(),
        ];

        return (int) app(CloseCardBillAction::class)->execute(CloseCardBillData::fromInput($payload), $this->desk->node, $payload)['bill_id'];
    }

    private function hasCharges(int $card, CarbonImmutable $due): bool
    {
        return DB::table('corporate_card_charges')->where('card_id', $card)->where('due_on', $due->toDateString())
            ->where('direction', 'charge')->whereNull('reversal_operation_id')->exists();
    }

    private function filter(int $card, CarbonImmutable $due): ListCardChargesData
    {
        return ListCardChargesData::fromInput(['card' => $card, 'from' => $due->toDateString(), 'to' => $due->toDateString()]);
    }
}
