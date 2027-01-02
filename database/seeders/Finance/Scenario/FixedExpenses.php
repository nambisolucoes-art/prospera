<?php

declare(strict_types=1);

namespace Database\Seeders\Finance\Scenario;

use App\Domains\Finance\Domain\Enums\EntryDirection;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\SeedCatalog;

/** Contas que voltam todo mês: consumo, contratos, folha, impostos e o dinheiro miúdo do fundo fixo. */
final class FixedExpenses
{
    private const SIDE = EntryDirection::Payable;

    private const PETTY = [
        'Café, açúcar e copos da copa', 'Correio, envio de contrato para Salvador', 'Chaveiro para a porta do estoque',
        'Lâmpadas da entrada da loja', 'Cópias autenticadas no cartório', 'Gelo para a ação de degustação', 'Água para a equipe do inventário',
    ];

    public function __construct(
        private readonly FinancialDesk $desk,
        private readonly Agenda $agenda,
        private readonly Treasury $treasury,
        private readonly CarbonImmutable $start,
    ) {}

    public function day(CarbonImmutable $day): void
    {
        if ($day->day === 1) {
            $this->plan($day);
        }
        if ($day->isWednesday() && $this->agenda->opensStore($day)) {
            $amount = Variation::money('miudos'.$day->toDateString(), 18, 54);
            $this->desk->entry(self::SIDE, SeedCatalog::PETTY_SUPPLIER, $day, [['Copa e pequenas compras', '1', $amount->decimal()]], [$day],
                self::PETTY[intdiv($day->dayOfYear, 7) % count(self::PETTY)], null, [$this->desk->direct('Dinheiro', SeedCatalog::PETTY_CASH, $amount)]);
        }
    }

    /** Agenda do mês: cada conta é lançada quando chega e paga no vencimento. */
    private function plan(CarbonImmutable $first): void
    {
        $month = Agenda::text($first);
        $previous = Agenda::text($first->subMonthNoOverflow());
        $key = $first->format('Y-m');
        $power = (string) Variation::between('energia'.$key, 5100, 6500);
        $water = (string) Variation::between('agua'.$key, 62, 96);
        $main = SeedCatalog::MAIN_BANK;
        $itau = SeedCatalog::SUPPLIER_BANK;

        $this->bill($first, 1, 5, SeedCatalog::PAYROLL, [['Salários da equipe', '1', Variation::money('folha'.$key, 27600, 29400)->decimal()]], 'Salários de '.$previous, 'Transferência bancária', $itau);
        $this->bill($first, 1, 8, 'Prisma Contábil', [['Assessoria contábil mensal', '1', '1850.00']], 'Honorários de '.$previous, 'Pix', $main);
        $this->bill($first, 2, 10, 'Conecta', [['Link de internet e telefonia', '1', '389.90']], 'Internet e telefones de '.$month, 'Boleto', $main);
        $this->bill($first, 3, 18, 'Sentinela', [['Vigilância e monitoramento', '1', '2400.00']], 'Vigia noturno e câmeras de '.$month, 'Boleto', $itau);
        $this->bill($first, 4, 14, 'Energia Sudoeste', [['Energia elétrica', $power, '0.92']], 'Conta de luz da loja, leitura de '.$month, 'Débito automático', $main);
        $this->bill($first, 6, 16, 'Águas do Planalto', [['Água e esgoto', $water, '11.80']], 'Conta de água da loja, leitura de '.$month, 'Débito automático', $main);
        $this->bill($first, 7, 20, SeedCatalog::TAXES, [['Encargos sobre a folha', '1', Variation::money('encargos'.$key, 8600, 9300)->decimal()]], 'INSS e FGTS de '.$previous, 'Pix', $itau);
        $this->bill($first, 10, 20, SeedCatalog::TAXES, [['Impostos sobre vendas', '1', Variation::money('impostos'.$key, 5600, 6900)->decimal()]], 'Guia de impostos sobre as vendas de '.$previous, 'Pix', $main);
        $this->bill($first, 20, 25, SeedCatalog::PAYROLL, [['Vale-alimentação', '1', '3120.00']], 'Recarga do vale-alimentação para o mês seguinte', 'Pix', $itau);
        $this->bill($first, 11, 21, 'Clique Publicidade', [['Encarte de ofertas impresso', (string) (Variation::between('encarte'.$key, 24, 42) * 100), '0.38']], 'Encarte das ofertas de '.$month, 'Boleto', $main);

        foreach ([[$main, 'do Banco do Brasil', '89.90'], [$itau, 'do Itaú', '74.50']] as [$account, $bank, $fee]) {
            $this->bill($first, 2, 2, SeedCatalog::BANK_FEES, [['Tarifa de manutenção de conta', '1', $fee]], 'Pacote de serviços '.$bank.' em '.$month, 'Débito automático', $account);
        }
        if ($first->month === 11 || $first->month === 12) {
            $part = $first->month === 11 ? 'Primeira' : 'Segunda';
            $this->bill($first, 15, $first->month === 11 ? 28 : 18, SeedCatalog::PAYROLL, [['Salários da equipe', '1', '14200.00']],
                $part.' parcela do décimo terceiro', 'Transferência bancária', SeedCatalog::SAVINGS);
        }
        $this->contracts($first);
    }

    /** Contratos parcelados: é deles que vêm os vencimentos dos próximos meses. */
    private function contracts(CarbonImmutable $first): void
    {
        $age = (int) $this->start->diffInMonths($first);
        if ($age % 6 === 0) {
            $this->contract($first->addDays(1), 9, 6, 'Olívia Flores Imóveis', [['Aluguel do prédio da loja', '6', '8500.00']],
                'Aluguel do prédio, contrato do semestre', 'Contrato 118/'.$first->format('y'), SeedCatalog::SUPPLIER_BANK);
        }
        if ($age === 5) {
            $this->contract($first->addDays(8), 15, 10, 'Planalto Seguros', [['Seguro empresarial da loja', '1', '7200.00']],
                'Seguro contra incêndio e roubo, renovação anual', 'Apólice 55.204', SeedCatalog::MAIN_BANK);
        }
    }

    /** @param list<array{string,string,string}> $items */
    private function contract(CarbonImmutable $on, int $dueDay, int $parts, string $supplier, array $items, string $description, string $document, string $account): void
    {
        $this->agenda->on($on, function (CarbonImmutable $day) use ($dueDay, $parts, $supplier, $items, $description, $document, $account): void {
            $dues = array_map(static fn (int $part): CarbonImmutable => $day->startOfMonth()->addMonthsNoOverflow($part)->setDay($dueDay), range(0, $parts - 1));
            $entry = $this->desk->entry(self::SIDE, $supplier, $day, $items, $dues, $description, $document);
            foreach ($dues as $index => $due) {
                $this->pay($entry, $index + 1, $due, 'Boleto', $account, $description);
            }
        });
    }

    /** @param list<array{string,string,string}> $items */
    private function bill(CarbonImmutable $first, int $arrives, int $due, string $supplier, array $items, string $description, string $method, string $account): void
    {
        $this->agenda->on($first->setDay($arrives), function (CarbonImmutable $day) use ($first, $due, $supplier, $items, $description, $method, $account): void {
            $dueOn = $first->setDay($due)->max($day);
            $entry = $this->desk->entry(self::SIDE, $supplier, $day, $items, [$dueOn], $description);
            $this->pay($entry, 1, $dueOn, $method, $account, $description);
        });
    }

    private function pay(int $entry, int $sequence, CarbonImmutable $due, string $method, string $account, string $description): void
    {
        $this->agenda->on($due, function (CarbonImmutable $on) use ($entry, $sequence, $method, $account, $description): void {
            $this->treasury->cover($account, $this->desk->outstanding($entry, $sequence), $on, mb_lcfirst($description));
            $this->desk->settle(self::SIDE, $entry, $on, $method, $account, $sequence);
        });
    }
}
