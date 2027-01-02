<?php

declare(strict_types=1);

namespace Database\Seeders\Items;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Items\Application\Actions\CreateItemAction;
use App\Domains\Items\Application\Actions\CreateItemUnitAction;
use App\Domains\Items\Application\Data\CreateItemData;
use App\Domains\Items\Application\Data\CreateItemUnitData;
use Database\Seeders\Support\FinancialRecords;
use Database\Seeders\Support\SeedCatalog;
use Database\Seeders\Support\SeedsAccountScenario;
use Illuminate\Database\Seeder;

/** Itens do supermercado com unidade, plano de contas e rateio por centro de custos. */
final class ItemSeeder extends Seeder
{
    use SeedsAccountScenario;

    private const UNITS = [
        'CX' => 'Caixa', 'PCT' => 'Pacote', 'FD' => 'Fardo', 'SC' => 'Saco', 'DZ' => 'Dúzia', 'KWH' => 'Quilowatt-hora',
        'M3' => 'Metro cúbico', 'DIA' => 'Diária',
    ];

    public function run(): void
    {
        $this->actAsAccountAdministrator();
        $node = AccessNode::tenant($this->account()->id);

        foreach (self::UNITS as $abbreviation => $name) {
            app(CreateItemUnitAction::class)->execute(
                CreateItemUnitData::fromInput(['name' => $name, 'abbreviation' => $abbreviation]),
                $node,
            );
        }

        $records = new FinancialRecords($node->accountId, $this->company(SeedCatalog::SUPERMARKET_ROOT)->id);
        foreach ([...$this->goods(), ...$this->revenues(), ...$this->expenses()] as $position => $row) {
            [$description, $unit, $price, $cost, $revenue, $expense] = $row;
            app(CreateItemAction::class)->execute(CreateItemData::fromInput([
                'code' => 'IT'.str_pad((string) ($position + 1), 4, '0', STR_PAD_LEFT), 'description' => $description,
                'unit' => $records->unit($unit), 'sale_price' => $price, 'reference_cost' => $cost, 'active' => true,
                'revenue' => $revenue !== null, 'expense' => $expense !== null,
                ...$this->classification($records, 'revenue', $revenue), ...$this->classification($records, 'expense', $expense),
            ]), $node);
        }

        $this->stopActing();
    }

    /**
     * @param  ?array{string,array<string,string>}  $side
     * @return array<string,mixed>
     */
    private function classification(FinancialRecords $records, string $kind, ?array $side): array
    {
        if ($side === null) {
            return [];
        }

        return [
            $kind.'_plan_id' => $records->plan($side[0]),
            $kind.'_allocation' => array_map(
                fn (string $center, string $percent): array => ['center_id' => $records->center($center), 'percent' => $percent],
                array_keys($side[1]),
                array_values($side[1]),
            ),
        ];
    }

    /**
     * Mercadorias compradas para revenda e vendidas também para empresas.
     *
     * @return list<array{string,string,string,string,?array{string,array<string,string>},?array{string,array<string,string>}}>
     */
    private function goods(): array
    {
        $sale = ['4.1.1.4', ['1.2.5' => '100']];
        $stock = ['1.4.2' => '80', '1.2.4' => '20'];
        $grocery = ['4.3.2.1', $stock];
        $dairy = ['4.3.2.3', $stock];
        $drinks = ['4.3.2.5', $stock];
        $cleaning = ['4.3.2.6', $stock];
        $produce = ['4.3.2.2', ['1.4.5' => '100']];
        $meat = ['4.3.2.4', ['1.4.4' => '100']];

        return [
            ['Arroz tipo 1, fardo 30 kg', 'FD', '168.90', '124.50', $sale, $grocery],
            ['Feijão carioca', 'KG', '8.90', '6.15', $sale, $grocery],
            ['Açúcar cristal, fardo 30 kg', 'FD', '129.90', '97.80', $sale, $grocery],
            ['Óleo de soja 900 ml, caixa com 20', 'CX', '159.80', '122.40', $sale, $grocery],
            ['Café torrado 500 g', 'PCT', '22.90', '16.70', $sale, $grocery],
            ['Farinha de trigo 25 kg', 'SC', '118.00', '86.00', $sale, $grocery],
            ['Leite integral, caixa com 12', 'CX', '64.80', '49.20', $sale, $dairy],
            ['Queijo muçarela', 'KG', '46.90', '33.80', $sale, $dairy],
            ['Presunto cozido', 'KG', '32.90', '23.40', $sale, $dairy],
            ['Ovos brancos', 'DZ', '11.90', '8.20', $sale, $dairy],
            ['Frutas da estação', 'KG', '9.80', '5.60', $sale, $produce],
            ['Verduras e legumes sortidos', 'KG', '7.90', '4.30', $sale, $produce],
            ['Carne bovina, corte traseiro', 'KG', '44.90', '32.60', $sale, $meat],
            ['Frango resfriado', 'KG', '14.90', '9.90', $sale, $meat],
            ['Refrigerante 2 L, fardo com 6', 'FD', '54.90', '39.60', $sale, $drinks],
            ['Água mineral 20 L', 'UN', '14.00', '7.50', $sale, $drinks],
            ['Suco de uva integral', 'L', '18.90', '12.40', $sale, $drinks],
            ['Detergente neutro, caixa com 24', 'CX', '62.40', '44.90', $sale, $cleaning],
            ['Papel higiênico, fardo com 64', 'FD', '98.90', '71.20', $sale, $cleaning],
        ];
    }

    /** @return list<array{string,string,string,string,?array{string,array<string,string>},?array{string,array<string,string>}}> */
    private function revenues(): array
    {
        $companies = ['4.1.1.4', ['1.2.5' => '100']];

        return [
            ['Vendas do dia no balcão', 'UN', '0.00', '0.00', ['4.1.1.3', ['1.2.4' => '70', '1.4.4' => '18', '1.4.5' => '12']], null],
            ['Cesta básica família', 'UN', '189.90', '141.00', $companies, null],
            ['Kit café da manhã', 'UN', '28.50', '17.90', $companies, null],
            ['Entrega programada', 'SERV', '35.00', '18.00', ['4.1.1.2', ['1.4.3' => '100']], null],
            ['Aluguel de espaço na entrada da loja', 'MES', '1250.00', '0.00', ['4.1.2.1', ['1.2.1' => '100']], null],
        ];
    }

    /** @return list<array{string,string,string,string,?array{string,array<string,string>},?array{string,array<string,string>}}> */
    private function expenses(): array
    {
        $whole = ['1.1.1' => '20', '1.2.4' => '45', '1.4.2' => '20', '1.4.4' => '15'];
        $finance = ['1.1.1' => '100'];
        $people = ['1.1.2' => '15', '1.2.4' => '45', '1.4.2' => '20', '1.4.4' => '12', '1.4.5' => '8'];
        $upkeep = ['1.1.4' => '100'];
        $marketing = ['1.2.3' => '70', '1.3.2' => '30'];
        $rows = [
            ['Energia elétrica', 'KWH', '0.92', '4.2.1.1', $whole],
            ['Água e esgoto', 'M3', '11.80', '4.2.1.4', $whole],
            ['Link de internet e telefonia', 'MES', '389.90', '4.2.1.2', ['1.1.3' => '100']],
            ['Aluguel do prédio da loja', 'MES', '8500.00', '4.2.1.5', $whole],
            ['Assessoria contábil mensal', 'MES', '1850.00', '4.2.1.6', $finance],
            ['Licença do sistema de vendas', 'MES', '689.00', '4.2.1.7', ['1.1.3' => '40', '1.2.4' => '60']],
            ['Vigilância e monitoramento', 'MES', '2400.00', '4.2.1.8', $upkeep],
            ['Seguro empresarial da loja', 'SERV', '7200.00', '4.2.1.10', $upkeep],
            ['Material de limpeza para uso da loja', 'CX', '86.00', '4.2.1.9', ['1.1.4' => '50', '1.4.4' => '50']],
            ['Papel A4, caixa com 5 resmas', 'CX', '142.00', '4.2.1.3', $finance],
            ['Bobina térmica para caixa', 'CX', '118.00', '4.2.1.3', ['1.2.4' => '100']],
            ['Copa e pequenas compras', 'UN', '30.00', '4.2.1.11', $finance],
            ['Salários da equipe', 'MES', '28400.00', '4.2.2.1', $people],
            ['Encargos sobre a folha', 'MES', '8900.00', '4.2.2.2', $people],
            ['Vale-alimentação', 'MES', '3120.00', '4.2.2.3', $people],
            ['Curso de atendimento e prevenção de perdas', 'H', '95.00', '4.2.2.4', ['1.1.2' => '100']],
            ['Impulsionamento de anúncios', 'SERV', '650.00', '4.2.3.1', $marketing],
            ['Encarte de ofertas impresso', 'UN', '0.38', '4.2.3.1', $marketing],
            ['Frete de mercadorias', 'SERV', '320.00', '4.2.3.2', ['1.4.3' => '100']],
            ['Diesel S10 para entregas', 'L', '6.19', '4.2.3.3', ['1.4.3' => '100']],
            ['Hospedagem em viagem de compras', 'DIA', '289.00', '4.2.3.4', ['1.4.2' => '100']],
            ['Tarifa de manutenção de conta', 'SERV', '89.90', '4.2.4.1', $finance],
            ['Manutenção das câmaras frias', 'H', '165.00', '4.2.5.1', ['1.1.4' => '40', '1.4.4' => '60']],
            ['Revisão da frota de entregas', 'SERV', '1180.00', '4.2.5.2', ['1.4.3' => '100']],
            ['Impostos sobre vendas', 'MES', '6100.00', '4.2.6.1', $finance],
            ['Embalagens e sacolas', 'PCT', '36.50', '4.3.2.7', ['1.2.4' => '100']],
            [SeedCatalog::CARD_BILL_ITEM, 'UN', '0.00', '4.2.4.3', $finance],
        ];

        return array_values(array_map(
            static fn (array $row): array => [$row[0], $row[1], '0.00', $row[2], null, [$row[3], $row[4]]],
            $rows,
        ));
    }
}
