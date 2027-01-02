<?php

declare(strict_types=1);

namespace Database\Seeders\Finance\Scenario;

use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\SeedCatalog;

/** Vendas a prazo para empresas e clientes conhecidos da loja. A maioria paga em dia; o resto segue a vida real. */
final class CustomerInvoices
{
    private const SIDE = EntryDirection::Receivable;

    private const CANCELLATIONS = [
        'Cliente desistiu antes da separação, sem saída de mercadoria',
        'Pedido digitado em duplicidade pelo vendedor',
        'Endereço fora da rota de entrega, pedido refeito para retirada',
    ];

    /** Cliente, prazo em dias, forma, itens (com quantidade mínima e máxima) e o que foi cada pedido. */
    private const CUSTOMERS = [
        ['Hotel Serra Azul', 21, 'Boleto', [['Kit café da manhã', 60, 110, '28.50'], ['Frutas da estação', 40, 80, '9.80']],
            ['Café da manhã dos hóspedes, primeira quinzena', 'Café da manhã do grupo de turismo de Salvador', 'Reforço do café para o feriado']],
        ['Pequeno Saber', 15, 'Boleto', [['Leite integral, caixa com 12', 8, 16, '64.80'], ['Frutas da estação', 50, 90, '9.80']],
            ['Merenda da semana', 'Lanche da semana de provas', 'Frutas para a feira de ciências']],
        ['Festa Boa', 14, 'Pix', [['Queijo muçarela', 18, 40, '46.90'], ['Presunto cozido', 15, 35, '32.90'], ['Refrigerante 2 L, fardo com 6', 10, 25, '54.90']],
            ['Frios para casamento de sábado', 'Bebidas e frios da formatura de enfermagem', 'Festa de quinze anos no Espaço Candeias']],
        ['Planalto Baiano', 28, 'Transferência bancária', [['Cesta básica família', 14, 28, '189.90'], ['Entrega programada', 1, 3, '35.00']],
            ['Cestas básicas da equipe da obra Recreio', 'Cestas do mês para o canteiro da Olívia Flores', 'Cestas dos novos contratados']],
        ['Sabor da Serra', 14, 'Boleto', [['Arroz tipo 1, fardo 30 kg', 4, 9, '168.90'], ['Carne bovina, corte traseiro', 25, 55, '44.90'], ['Feijão carioca', 20, 45, '8.90']],
            ['Abastecimento da cozinha para a semana', 'Carnes e grãos para o rodízio de domingo', 'Reposição depois do festival gastronômico']],
        ['Ponto Certo', 10, 'Pix', [['Refrigerante 2 L, fardo com 6', 8, 20, '54.90'], ['Presunto cozido', 6, 14, '32.90']],
            ['Bebidas e frios da quinzena', 'Reposição para a volta às aulas', 'Pedido de sexta para o fim de semana']],
        ['Recanto das Flores', 21, 'Boleto', [['Café torrado 500 g', 12, 30, '22.90'], ['Ovos brancos', 20, 45, '11.90'], ['Papel higiênico, fardo com 64', 2, 5, '98.90']],
            ['Despensa da pousada para a alta temporada', 'Café e ovos para os quartos ocupados', 'Reposição depois do evento de motociclistas']],
        ['Mundo Feliz', 20, 'Boleto', [['Leite integral, caixa com 12', 10, 18, '64.80'], ['Verduras e legumes sortidos', 40, 70, '7.90']],
            ['Leite e verduras do cardápio infantil', 'Sopas da semana fria', 'Cardápio da nutricionista para o mês']],
        ['Juliana Andrade Rocha', 30, 'Cartão', [['Cesta básica família', 2, 4, '189.90']],
            ['Cestas para doação da igreja', 'Compra do mês parcelada no cartão', 'Cestas para a campanha do agasalho']],
        ['Vida Plena', 15, 'Pix', [['Água mineral 20 L', 20, 40, '14.00'], ['Café torrado 500 g', 8, 18, '22.90']],
            ['Água e café da recepção', 'Copa dos consultórios', 'Galões para a campanha de vacinação']],
        ['Jardim Europa', 20, 'Boleto', [['Detergente neutro, caixa com 24', 3, 7, '62.40'], ['Papel higiênico, fardo com 64', 3, 6, '98.90']],
            ['Limpeza das áreas comuns', 'Material para a faxina do salão de festas', 'Reposição pedida pelo zelador']],
        ['Corpo em Movimento', 14, 'Pix', [['Água mineral 20 L', 25, 50, '14.00'], ['Suco de uva integral', 15, 35, '18.90']],
            ['Água e suco para a lanchonete da academia', 'Bebidas da corrida de rua', 'Galões para as aulas de verão']],
        ['Marcos Vinícius Teles', 30, 'Cartão', [['Carne bovina, corte traseiro', 12, 22, '44.90'], ['Refrigerante 2 L, fardo com 6', 2, 5, '54.90']],
            ['Churrasco de aniversário', 'Confraternização do time de futebol', 'Almoço de família no sítio']],
        ['Cláudia Regina Barreto', 15, 'Pix', [['Cesta básica família', 1, 3, '189.90'], ['Entrega programada', 1, 1, '35.00']],
            ['Compra do mês entregue em casa', 'Cesta enviada para a mãe em Poções', 'Compra do mês com entrega no trabalho']],
    ];

    private int $sequence = 0;

    public function __construct(private readonly FinancialDesk $desk, private readonly Agenda $agenda, private readonly CarbonImmutable $today) {}

    public function day(CarbonImmutable $day): void
    {
        if (! $this->agenda->opensBank($day)) {
            return;
        }
        if (in_array($day->dayOfWeekIso, [1, 2, 4], true)) {
            $this->sell($day);
        }
        // A associação monta a banca de artesanato na entrada da loja e paga o mês adiantado.
        if ($this->agenda->businessDay($day->startOfMonth()->addDays(2))->isSameDay($day)) {
            $this->rent($day);
        }
    }

    private function sell(CarbonImmutable $day): void
    {
        $number = ++$this->sequence;
        [$customer, $term, $method, $goods, $stories] = self::CUSTOMERS[($number - 1) % count(self::CUSTOMERS)];
        $items = [];
        foreach ($goods as [$item, $minimum, $maximum, $price]) {
            $items[] = [$item, (string) Variation::between($number.$item, $minimum, $maximum), $price];
        }
        $story = $stories[intdiv($number - 1, count(self::CUSTOMERS)) % count($stories)];
        $document = 'NF '.(3140 + $number * 3);
        if ($method === 'Cartão') {
            $installments = 2 + $number % 3;
            $this->desk->entry(self::SIDE, $customer, $day, $items, [$day], $story, $document,
                [$this->desk->swiped(SeedCatalog::STORE_TERMINAL, 'installments', FinancialDesk::total($items), $installments)]);

            return;
        }
        $parts = $number % 7 === 0 ? 3 : 1;
        $dues = array_map(static fn (int $part): CarbonImmutable => $part === 0 ? $day->addDays($term) : $day->addDays($term)->addMonthsNoOverflow($part), range(0, $parts - 1));
        $entry = $this->desk->entry(self::SIDE, $customer, $day, $items, $dues, $story, $document);
        if ($number % 29 === 0) {
            $reason = self::CANCELLATIONS[intdiv($number, 29) % count(self::CANCELLATIONS)];
            $this->agenda->on($day->addDays(2), fn () => $this->desk->cancel(self::SIDE, $entry, $reason));

            return;
        }
        foreach ($dues as $index => $due) {
            $this->expect($number, $entry, $index + 1, $due, $method);
        }
    }

    /** Como cada parcela será recebida, decidido pelo número da venda. */
    private function expect(int $number, int $entry, int $sequence, CarbonImmutable $due, string $method): void
    {
        $account = $method === 'Transferência bancária' ? SeedCatalog::SUPPLIER_BANK : SeedCatalog::MAIN_BANK;
        $receive = fn (CarbonImmutable $on, ?Money $part = null, array $charges = [], ?string $notes = null): int => $this->desk
            ->settle(self::SIDE, $entry, $on, $method, $account, $sequence, $part, $charges, $notes);

        if ($number % 17 === 0) {
            // Cobrança antiga já se resolveu; a recente continua vencida na tela.
            if ($due->lessThan($this->today->subDays(90))) {
                $this->agenda->on($due->addDays(38), fn (CarbonImmutable $on): int => $receive($on, null, $this->late($entry, $sequence, 38),
                    'Pagou depois da terceira ligação da cobrança'));
            }

            return;
        }
        if ($number % 11 === 0) {
            $this->agenda->on($due, fn (CarbonImmutable $on): int => $receive($on,
                Variation::share($this->desk->outstanding($entry, $sequence), 60), [], 'Cliente pagou uma parte e pediu prazo para o restante'));
            $this->agenda->on($due->addDays(18), fn (CarbonImmutable $on): int => $receive($on, null, [], 'Restante combinado com o cliente'));

            return;
        }
        if ($number % 9 === 0) {
            $days = 4 + $number % 6;
            $this->agenda->on($due->addDays($days), fn (CarbonImmutable $on): int => $receive($on, null, $this->late($entry, $sequence, $days)));

            return;
        }
        if ($number % 13 === 0) {
            $this->agenda->on($due->subDays(5), fn (CarbonImmutable $on): int => $receive($on, null, [
                'discount' => Variation::share($this->desk->outstanding($entry, $sequence), 3),
            ], 'Desconto de 3% por antecipar o pagamento'));

            return;
        }
        $this->agenda->on($due, fn (CarbonImmutable $on): int => $receive($on));
    }

    /** @return array{interest:Money,fine:Money} Multa de 2% e juros de 1% ao mês */
    private function late(int $entry, int $sequence, int $days): array
    {
        $open = $this->desk->outstanding($entry, $sequence);

        return ['interest' => $open->percentage(intdiv($days * 100, 30)), 'fine' => Variation::share($open, 2)];
    }

    private function rent(CarbonImmutable $day): void
    {
        $month = Agenda::text($day);
        $entry = $this->desk->entry(self::SIDE, 'Feirantes do Sudoeste', $day, [['Aluguel de espaço na entrada da loja', '1', '1250.00']],
            [$day->addDays(7)], 'Banca de artesanato na entrada, '.$month, 'Recibo '.$day->format('m/Y'));
        $this->agenda->on($day->addDays(7), fn (CarbonImmutable $on): int => $this->desk
            ->settle(self::SIDE, $entry, $on, 'Dinheiro', SeedCatalog::VAULT, notes: 'Entregue em dinheiro pela tesoureira da associação'));
    }
}
