<?php

declare(strict_types=1);

namespace Database\Seeders\Finance\Scenario;

use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\SeedCatalog;

/** Casos que fogem da rotina: acordos, estornos, cancelamentos e pagamentos parciais, sempre com a mesma idade. */
final readonly class Stories
{
    public function __construct(
        private FinancialDesk $desk,
        private Agenda $agenda,
        private Treasury $treasury,
        private CorporateCardPurchases $cards,
        private CarbonImmutable $today,
    ) {}

    public function schedule(): void
    {
        $this->steakhouseAgreement();
        $this->neighborAgreement();
        $this->meatSupplierAgreement();
        $this->receiptOnWrongCustomer();
        $this->returnedPix();
        $this->treasuryMistakes();
        $this->duplicatedInvoice();
        $this->cancelledTrip();
        $this->openPartials();
    }

    /** A churrascaria pagou a primeira de três e renegociou o resto depois da reforma. */
    private function steakhouseAgreement(): void
    {
        $side = EntryDirection::Receivable;
        $this->ago(150, function (CarbonImmutable $day) use ($side): void {
            $entry = $this->desk->entry($side, 'Brasa Viva', $day, [['Carne bovina, corte traseiro', '180', '44.90'], ['Refrigerante 2 L, fardo com 6', '24', '54.90']],
                [$day->addDays(30), $day->addDays(60), $day->addDays(90)], 'Carnes e bebidas para a reinauguração do salão', 'NF 7741');
            $this->agenda->on($day->addDays(30), fn (CarbonImmutable $on): int => $this->desk->settle($side, $entry, $on, 'Boleto', SeedCatalog::MAIN_BANK));
            $this->ago(45, function (CarbonImmutable $on) use ($side, $entry): void {
                $agreement = $this->desk->renegotiate($side, $entry, $on, $this->monthly($on, 4),
                    ['interest' => Money::of('185.00'), 'fine' => Money::of('126.00')], 'Acordo da churrascaria em quatro vezes',
                    'Movimento caiu durante a reforma; acordo fechado com o gerente na loja');
                $this->agenda->on($on->addMonthNoOverflow(), fn (CarbonImmutable $paid): int => $this->desk
                    ->settle($side, $agreement, $paid, 'Pix', SeedCatalog::MAIN_BANK, notes: 'Primeira parcela do acordo, paga no dia'));
            });
        });
    }

    /** Cliente antigo que atrasou, fez acordo, pagou uma parcela e atrasou de novo. */
    private function neighborAgreement(): void
    {
        $side = EntryDirection::Receivable;
        $this->ago(135, function (CarbonImmutable $day) use ($side): void {
            $entry = $this->desk->entry($side, 'Paulo Henrique Batista', $day, [['Cesta básica família', '3', '189.90'], ['Carne bovina, corte traseiro', '8', '44.90']],
                [$day->addDays(20), $day->addDays(50)], 'Compra da caderneta, duas vezes', 'Ficha 212');
            $this->ago(75, function (CarbonImmutable $on) use ($side, $entry): void {
                $agreement = $this->desk->renegotiate($side, $entry, $on, $this->monthly($on, 5), ['discount' => Money::of('28.80')],
                    'Acordo da caderneta em cinco vezes', 'Cliente ficou desempregado e pediu parcelas menores');
                $this->agenda->on($on->addMonthNoOverflow(), fn (CarbonImmutable $paid): int => $this->desk
                    ->settle($side, $agreement, $paid, 'Dinheiro', SeedCatalog::STORE_CASH, notes: 'Pagou no caixa 2, recibo entregue'));
            });
        });
    }

    /** O frigorífico aceitou dividir a carga do fim de ano em mais três boletos. */
    private function meatSupplierAgreement(): void
    {
        $side = EntryDirection::Payable;
        $this->ago(95, function (CarbonImmutable $day) use ($side): void {
            $entry = $this->desk->entry($side, 'Boi Forte', $day, [['Carne bovina, corte traseiro', '420', '31.90'], ['Frango resfriado', '300', '9.60']],
                [$day->addDays(21), $day->addDays(50)], 'Carga extra para a semana do churrasco', 'NF 90.417');
            $this->agenda->on($day->addDays(21), fn (CarbonImmutable $on) => $this->pay($entry, $on, 'Boleto', SeedCatalog::SUPPLIER_BANK, 'a carga extra de carnes'));
            $this->ago(50, function (CarbonImmutable $on) use ($side, $entry): void {
                $agreement = $this->desk->renegotiate($side, $entry, $on, $this->monthly($on, 3), ['interest' => Money::of('164.00')],
                    'Carga extra de carnes, saldo em três boletos', 'Câmara fria parou e parte da carne foi vendida com desconto; fornecedor aceitou alongar');
                $this->agenda->on($on->addMonthNoOverflow(), fn (CarbonImmutable $paid) => $this->pay($agreement, $paid, 'Boleto', SeedCatalog::SUPPLIER_BANK, 'o acordo com o frigorífico'));
            });
        });
    }

    private function receiptOnWrongCustomer(): void
    {
        $side = EntryDirection::Receivable;
        $this->ago(88, function (CarbonImmutable $day) use ($side): void {
            $entry = $this->desk->entry($side, 'Fernando Araújo Matos', $day, [['Kit café da manhã', '22', '28.50']], [$day->addDays(12)],
                'Café da manhã do encontro de corretores', 'NF 7902');
            $this->agenda->on($day->addDays(5), function (CarbonImmutable $on) use ($side, $entry): void {
                $receipt = $this->desk->settle($side, $entry, $on, 'Pix', SeedCatalog::MAIN_BANK);
                $this->agenda->on($on->addDay(), fn () => $this->desk->reverse($side, $entry, $receipt,
                    'O Pix era de outro Fernando, que comprou no balcão; este cliente ainda não pagou'));
            });
            $this->agenda->on($day->addDays(12), fn (CarbonImmutable $on): int => $this->desk->settle($side, $entry, $on, 'Pix', SeedCatalog::MAIN_BANK,
                notes: 'Comprovante conferido com o nome completo'));
        });
    }

    private function returnedPix(): void
    {
        $side = EntryDirection::Payable;
        $this->ago(64, function (CarbonImmutable $day) use ($side): void {
            $entry = $this->desk->entry($side, 'Rota do Sertão', $day, [['Frete de mercadorias', '4', '320.00']], [$day->addDays(7)],
                'Quatro viagens entre o centro de distribuição e Guanambi', 'CT-e 15.882');
            $this->agenda->on($day->addDays(7), function (CarbonImmutable $on) use ($side, $entry): void {
                $this->treasury->cover(SeedCatalog::MAIN_BANK, $this->desk->outstanding($entry), $on, 'o frete de Guanambi');
                $payment = $this->desk->settle($side, $entry, $on, 'Pix', SeedCatalog::MAIN_BANK);
                $this->agenda->on($on->addDay(), fn () => $this->desk->reverse($side, $entry, $payment,
                    'Pix devolvido pelo banco: a transportadora trocou a chave'));
                $this->agenda->on($on->addDays(3), fn (CarbonImmutable $again) => $this->pay($entry, $again, 'Pix', SeedCatalog::MAIN_BANK, 'o frete de Guanambi'));
            });
        });
    }

    private function treasuryMistakes(): void
    {
        $this->ago(97, function (CarbonImmutable $day): void {
            $transfer = $this->treasury->move(SeedCatalog::MAIN_BANK, SeedCatalog::SAVINGS, Money::of('1800.00'), $day, 'Reforço do Itaú para os boletos da semana');
            $this->agenda->on($day->addDay(), function (CarbonImmutable $on) use ($transfer): void {
                $this->treasury->undo($transfer, 'O destino era o Itaú, e o valor foi lançado na poupança');
                $this->treasury->move(SeedCatalog::MAIN_BANK, SeedCatalog::SUPPLIER_BANK, Money::of('1800.00'), $on, 'Reforço do Itaú para os boletos da semana, agora na conta certa');
            });
        });
        $this->ago(70, function (CarbonImmutable $day): void {
            $difference = $this->treasury->adjust(SeedCatalog::VAULT, Money::of('200.00'), 'debit', $day, 'Diferença na contagem do cofre com a equipe do carro-forte');
            $this->agenda->on($day->addDays(2), fn () => $this->treasury->undo($difference, 'Os R$ 200,00 estavam no malote seguinte, conferido pela transportadora'));
        });
    }

    private function duplicatedInvoice(): void
    {
        $side = EntryDirection::Payable;
        $this->ago(38, function (CarbonImmutable $day) use ($side): void {
            $entry = $this->desk->entry($side, 'Laticínios Vale Verde', $day, [['Leite integral, caixa com 12', '52', '49.20']], [$day->addDays(21)],
                'Leite da semana, nota lançada pela recepção', 'NF 90.733');
            $this->agenda->on($day->addDay(), fn () => $this->desk->cancel($side, $entry, 'A recepção e o financeiro lançaram a mesma nota; ficou só a do financeiro'));
        });
    }

    /** A hospedagem foi paga na fatura e cancelada depois: o valor volta como crédito no cartão. */
    private function cancelledTrip(): void
    {
        $side = EntryDirection::Payable;
        $this->ago(125, function (CarbonImmutable $day) use ($side): void {
            $entry = $this->cards->buy($day, SeedCatalog::OFFICE_CARD, 'Farol da Barra', [['Hospedagem em viagem de compras', '2', '289.00']],
                'Reserva para a feira de supermercados em Salvador', document: 'Reserva FB-3306');
            $operation = $this->desk->lastSettlement($entry);
            $this->agenda->on($day->addDays(52), function () use ($side, $entry, $operation): void {
                $this->desk->reverse($side, $entry, $operation, 'Feira adiada; o hotel confirmou o crédito na próxima fatura');
                $this->desk->cancel($side, $entry, 'Hospedagem cancelada sem custo, porque a feira foi adiada');
            });
        });
    }

    /** Parciais recentes, que continuam com saldo na tela. */
    private function openPartials(): void
    {
        $this->ago(24, function (CarbonImmutable $day): void {
            $side = EntryDirection::Receivable;
            $entry = $this->desk->entry($side, 'Festa Boa', $day, [['Queijo muçarela', '45', '46.90'], ['Suco de uva integral', '60', '18.90']], [$day->addDays(12)],
                'Coquetel de encerramento do congresso de saúde', 'NF 8214');
            $this->agenda->on($day->addDays(12), fn (CarbonImmutable $on): int => $this->desk->settle($side, $entry, $on, 'Pix', SeedCatalog::MAIN_BANK,
                principal: Money::of('1500.00'), notes: 'Sinal; o resto depende do repasse do organizador do congresso'));
        });
        $this->ago(20, function (CarbonImmutable $day): void {
            $side = EntryDirection::Payable;
            $entry = $this->desk->entry($side, 'Refrigeração Polar', $day, [['Manutenção das câmaras frias', '18', '165.00']], [$day->addDays(25)],
                'Revisão geral das câmaras antes do verão', 'OS 2.871');
            $this->agenda->on($day->addDays(4), function (CarbonImmutable $on) use ($side, $entry): void {
                $half = Variation::share($this->desk->outstanding($entry), 50);
                $this->treasury->cover(SeedCatalog::MAIN_BANK, $half, $on, 'metade da revisão das câmaras');
                $this->desk->settle($side, $entry, $on, 'Pix', SeedCatalog::MAIN_BANK, principal: $half, notes: 'Metade na aprovação do orçamento, metade na entrega');
            });
        });
    }

    private function pay(int $entry, CarbonImmutable $on, string $method, string $account, string $reason): void
    {
        $this->treasury->cover($account, $this->desk->outstanding($entry), $on, $reason);
        $this->desk->settle(EntryDirection::Payable, $entry, $on, $method, $account);
    }

    /** @param callable(CarbonImmutable): mixed $task */
    private function ago(int $days, callable $task): void
    {
        $this->agenda->on($this->today->subDays($days), static function (CarbonImmutable $day) use ($task): void {
            $task($day);
        });
    }

    /** @return list<CarbonImmutable> */
    private function monthly(CarbonImmutable $from, int $parts): array
    {
        return array_map(static fn (int $part): CarbonImmutable => $from->addMonthsNoOverflow($part), range(1, $parts));
    }
}
