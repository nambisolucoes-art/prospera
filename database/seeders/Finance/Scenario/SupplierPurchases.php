<?php

declare(strict_types=1);

namespace Database\Seeders\Finance\Scenario;

use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\SeedCatalog;

/** Mercadorias para revenda, compradas a prazo e pagas por boleto ou Pix. */
final class SupplierPurchases
{
    private const SIDE = EntryDirection::Payable;

    /** Fornecedor, prazo em dias, parcelas, forma, itens (quantidade mínima e máxima) e o que foi cada compra. */
    private const SUPPLIERS = [
        ['Nordeste Alimentos', 28, 2, 'Boleto', [['Arroz tipo 1, fardo 30 kg', 22, 38, '124.50'], ['Feijão carioca', 120, 220, '6.15'], ['Óleo de soja 900 ml, caixa com 20', 10, 20, '122.40']],
            ['Grãos e óleo para o giro do mês', 'Reposição antes da semana do pagamento', 'Compra antecipada por causa da alta do arroz']],
        ['Serra Fresca', 7, 1, 'Pix', [['Frutas da estação', 220, 380, '5.60'], ['Verduras e legumes sortidos', 240, 400, '4.30']],
            ['Hortifrúti da semana', 'Frutas para a quarta verde', 'Verduras colhidas na véspera']],
        ['Boi Forte', 14, 1, 'Boleto', [['Carne bovina, corte traseiro', 130, 210, '32.60'], ['Frango resfriado', 160, 280, '9.90']],
            ['Carnes para o açougue', 'Reforço para o churrasco do feriado', 'Carga da quinzena, conferida na câmara fria']],
        ['Laticínios Vale Verde', 21, 1, 'Boleto', [['Leite integral, caixa com 12', 45, 80, '49.20'], ['Queijo muçarela', 40, 75, '33.80']],
            ['Leite e queijo da semana', 'Frios para a oferta de quinta', 'Reposição da geladeira de laticínios']],
        ['Bebidas Chapada', 21, 1, 'Boleto', [['Refrigerante 2 L, fardo com 6', 60, 110, '39.60'], ['Água mineral 20 L', 60, 120, '7.50'], ['Suco de uva integral', 40, 80, '12.40']],
            ['Bebidas para o mês', 'Estoque para os jogos do campeonato', 'Reposição das gôndolas de bebidas']],
        ['Serra Fresca', 7, 1, 'Pix', [['Frutas da estação', 200, 340, '5.60'], ['Verduras e legumes sortidos', 220, 380, '4.30']],
            ['Hortifrúti do fim de semana', 'Frutas para a escola e a creche', 'Folhas e raízes, entrega das cinco da manhã']],
        ['Trigo Bom', 28, 1, 'Boleto', [['Farinha de trigo 25 kg', 26, 46, '86.00'], ['Açúcar cristal, fardo 30 kg', 12, 24, '97.80']],
            ['Farinha e açúcar da padaria', 'Reforço para panetones e bolos', 'Farinha para a produção da quinzena']],
        ['Higiene Total', 28, 1, 'Boleto', [['Detergente neutro, caixa com 24', 20, 36, '44.90'], ['Papel higiênico, fardo com 64', 24, 44, '71.20']],
            ['Produtos de limpeza para revenda', 'Reposição do corredor de higiene', 'Compra com preço de fim de tabela']],
        ['Antônio Ferreira Gomes', 10, 1, 'Pix', [['Ovos brancos', 180, 320, '8.20']],
            ['Ovos caipiras da semana', 'Ovos para a promoção de segunda', 'Entrega do sítio do Antônio']],
        ['Atlântico Importados', 30, 3, 'Boleto', [['Presunto cozido', 60, 110, '23.40'], ['Café torrado 500 g', 90, 160, '16.70']],
            ['Frios e cafés especiais', 'Café para a degustação do mês', 'Linha de importados da prateleira de ofertas']],
        ['Plastibahia', 21, 1, 'Boleto', [['Embalagens e sacolas', 45, 80, '36.50']],
            ['Sacolas dos caixas', 'Bandejas e filme do açougue', 'Embalagens da padaria']],
    ];

    private int $sequence = 0;

    public function __construct(
        private readonly FinancialDesk $desk,
        private readonly Agenda $agenda,
        private readonly Treasury $treasury,
        private readonly CarbonImmutable $today,
    ) {}

    public function day(CarbonImmutable $day): void
    {
        if ($this->agenda->opensBank($day) && in_array($day->dayOfWeekIso, [1, 3, 5], true)) {
            $this->buy($day);
        }
    }

    private function buy(CarbonImmutable $day): void
    {
        $number = ++$this->sequence;
        [$supplier, $term, $parts, $method, $goods, $stories] = self::SUPPLIERS[($number - 1) % count(self::SUPPLIERS)];
        $items = [];
        foreach ($goods as [$item, $minimum, $maximum, $price]) {
            $items[] = [$item, (string) Variation::between('compra'.$number.$item, $minimum, $maximum), $price];
        }
        $dues = array_map(static fn (int $part): CarbonImmutable => $day->addDays($term * $part), range(1, $parts));
        $story = $stories[intdiv($number - 1, count(self::SUPPLIERS)) % count($stories)];
        $entry = $this->desk->entry(self::SIDE, $supplier, $day, $items, $dues, $story, 'NF '.(88120 + $number * 17));

        foreach ($dues as $index => $due) {
            $this->schedule($number, $entry, $index + 1, $due, $method, $supplier);
        }
    }

    private function schedule(int $number, int $entry, int $sequence, CarbonImmutable $due, string $method, string $supplier): void
    {
        // Boleto esquecido: o antigo foi pago com juros e o recente segue vencido.
        $forgotten = $number % 19 === 0;
        if ($forgotten && $due->greaterThan($this->today->subDays(40))) {
            return;
        }
        $this->agenda->on($forgotten ? $due->addDays(6) : $due, function (CarbonImmutable $on) use ($entry, $sequence, $method, $supplier, $forgotten): void {
            $open = $this->desk->outstanding($entry, $sequence);
            $charges = $forgotten ? ['interest' => $open->percentage(20), 'fine' => Variation::share($open, 2)] : [];
            $account = $method === 'Pix' ? SeedCatalog::MAIN_BANK : SeedCatalog::SUPPLIER_BANK;
            $this->treasury->cover($account, Money::sum([$open, ...array_values($charges)]), $on, 'fornecedor '.$supplier);
            $this->desk->settle(self::SIDE, $entry, $on, $method, $account, $sequence, charges: $charges,
                notes: $forgotten ? 'Boleto ficou preso na caixa de entrada e venceu' : null);
        });
    }
}
