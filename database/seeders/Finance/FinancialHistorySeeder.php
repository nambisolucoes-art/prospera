<?php

declare(strict_types=1);

namespace Database\Seeders\Finance;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\Finance\Scenario\Agenda;
use Database\Seeders\Finance\Scenario\CheckStories;
use Database\Seeders\Finance\Scenario\CorporateCardPurchases;
use Database\Seeders\Finance\Scenario\CounterSales;
use Database\Seeders\Finance\Scenario\CustomerInvoices;
use Database\Seeders\Finance\Scenario\FinancialDesk;
use Database\Seeders\Finance\Scenario\FixedExpenses;
use Database\Seeders\Finance\Scenario\Stories;
use Database\Seeders\Finance\Scenario\SupplierPurchases;
use Database\Seeders\Finance\Scenario\Treasury;
use Database\Seeders\Support\FinancialRecords;
use Database\Seeders\Support\SeedCatalog;
use Database\Seeders\Support\SeedsAccountScenario;
use Illuminate\Database\Seeder;

/**
 * Doze meses do financeiro, vividos um dia por vez até hoje. Cada dia vende, paga, deposita e concilia pelas mesmas
 * Actions da tela, com o relógio naquele dia. O que vence depois de hoje fica em aberto.
 */
final class FinancialHistorySeeder extends Seeder
{
    use SeedsAccountScenario;

    private const TIMEZONE = 'America/Sao_Paulo';

    /** Primeiro dia do histórico: o começo do mês, um ano atrás. */
    public static function start(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->subYearNoOverflow()->startOfMonth();
    }

    public function run(): void
    {
        $clock = Carbon::getTestNow();
        Carbon::setTestNow();
        $now = CarbonImmutable::now(self::TIMEZONE);

        try {
            $this->live($now);
        } finally {
            Carbon::setTestNow($clock);
            $this->stopActing();
        }
    }

    private function live(CarbonImmutable $now): void
    {
        $today = $now->startOfDay();
        $start = self::start();
        $node = AccessNode::tenant($this->account()->id);
        $desk = new FinancialDesk(new FinancialRecords($node->accountId, $this->company(SeedCatalog::SUPERMARKET_ROOT)->id), $node, $now);
        $agenda = new Agenda;
        $treasury = new Treasury($desk, $agenda);
        $cards = new CorporateCardPurchases($desk, $agenda, $treasury, $today);
        $routines = [
            new CounterSales($desk, $agenda, $today),
            new CustomerInvoices($desk, $agenda, $today),
            new SupplierPurchases($desk, $agenda, $treasury, $today),
            new FixedExpenses($desk, $agenda, $treasury, $start),
            $cards,
        ];
        (new Stories($desk, $agenda, $treasury, $cards, $today))->schedule();
        (new CheckStories($desk, $agenda, $treasury, $today))->schedule();

        for ($day = $start; $day->lessThanOrEqualTo($today); $day = $day->addDay()) {
            $desk->startDay($day);
            $this->actAsAccountAdministrator();
            if ($day->isSameDay($start)) {
                $treasury->start($day);
            }
            // Domingo e feriado a loja não abre; as contas fixas do mês ainda são agendadas.
            foreach ($routines as $routine) {
                if ($agenda->opensStore($day) || ! $routine instanceof CounterSales) {
                    $routine->day($day);
                }
            }
            $agenda->run($day);
            if ($agenda->opensStore($day)) {
                $treasury->day($day);
            }
        }
    }
}
