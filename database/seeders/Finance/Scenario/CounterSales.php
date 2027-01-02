<?php

declare(strict_types=1);

namespace Database\Seeders\Finance\Scenario;

use App\Domains\Finance\Application\Actions\Cards\CompensateCardReceivablesAction;
use App\Domains\Finance\Application\Data\Cards\CompensateCardReceivablesData;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\SeedCatalog;
use Illuminate\Support\Facades\DB;

/** Fechamento diário do balcão, com dinheiro, Pix e cartão, e a compensação do que a operadora deposita. */
final readonly class CounterSales
{
    /** Os depósitos dos últimos dias ainda não foram conferidos por ninguém. */
    private const UNCHECKED_DAYS = 3;

    public function __construct(private FinancialDesk $desk, private Agenda $agenda, private CarbonImmutable $today) {}

    public function day(CarbonImmutable $day): void
    {
        if ($this->agenda->opensBank($day) && $day->lessThan($this->today->subDays(self::UNCHECKED_DAYS))) {
            $this->compensate($day);
        }
        // O dia de hoje só fecha à noite.
        if ($day->lessThan($this->today)) {
            $this->close($day);
        }
    }

    private function close(CarbonImmutable $day): void
    {
        $key = 'balcao'.$day->toDateString();
        $total = $day->isSaturday() ? Variation::money($key, 7800, 10400) : Variation::money($key, 4300, 6900);
        // Dezembro vende mais; a primeira semana do mês também, depois do salário.
        $total = Variation::share($total, 100 + ($day->month === 12 ? 18 : 0) + ($day->day <= 7 ? 9 : 0));
        $cash = Variation::share($total, Variation::between($key.'dinheiro', 17, 25));
        $debit = Variation::share($total, Variation::between($key.'debito', 17, 24));
        $credit = Variation::share($total, Variation::between($key.'credito', 14, 20));
        $payments = [
            $this->desk->direct('Dinheiro', SeedCatalog::STORE_CASH, $cash),
            $this->desk->swiped(SeedCatalog::STORE_TERMINAL, 'debit', $debit),
            $this->desk->swiped(SeedCatalog::STORE_TERMINAL, 'credit', $credit),
        ];
        $rest = $total->minus($cash)->minus($debit)->minus($credit);
        if ($day->isWednesday() || $day->isSaturday()) {
            $delivery = Variation::share($total, Variation::between($key.'entregas', 7, 12));
            $payments[] = $this->desk->swiped(SeedCatalog::DELIVERY_TERMINAL, $day->isSaturday() ? 'credit' : 'debit', $delivery);
            $rest = $rest->minus($delivery);
        }
        $payments[] = $this->desk->direct('Pix', SeedCatalog::MAIN_BANK, $rest);

        $this->desk->entry(
            EntryDirection::Receivable,
            SeedCatalog::COUNTER_CUSTOMER,
            $day,
            [['Vendas do dia no balcão', '1', $total->decimal()]],
            [$day],
            'Fechamento do balcão, '.Agenda::text($day, 'l, d \d\e F'),
            'FC '.$day->format('dmy'),
            $payments,
        );
    }

    private function compensate(CarbonImmutable $day): void
    {
        $rows = DB::table('card_receivables as receivable')->join('card_transactions as sale', 'sale.id', '=', 'receivable.transaction_id')
            ->join('card_terminals as terminal', 'terminal.id', '=', 'sale.terminal_id')
            ->where('receivable.company_id', $this->desk->records->companyId)->whereNull('sale.reversal_operation_id')
            ->where('receivable.due_on', '<=', $day->toDateString())->whereRaw('receivable.cleared_amount + receivable.adjusted_amount < receivable.gross')
            ->orderBy('receivable.id')->limit(500)->get(['receivable.*', 'terminal.settlement_account_id']);
        if ($rows->isEmpty()) {
            return;
        }
        $payload = [
            'effective_on' => $day->toDateString(), 'submission_key' => $this->desk->key(),
            'receivables' => $rows->map(static fn (\stdClass $row): array => [
                'id' => (int) $row->id, 'open' => Money::of($row->gross)->minus(Money::of($row->cleared_amount))->decimal(),
                'fee' => Money::of($row->fee)->minus(Money::of($row->cleared_fee))->decimal(), 'account_id' => (int) $row->settlement_account_id,
            ])->all(),
        ];
        app(CompensateCardReceivablesAction::class)
            ->execute(CompensateCardReceivablesData::fromInput($payload), $this->desk->node, $payload);
    }
}
