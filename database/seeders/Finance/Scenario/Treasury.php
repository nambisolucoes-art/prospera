<?php

declare(strict_types=1);

namespace Database\Seeders\Finance\Scenario;

use App\Domains\Finance\Application\Actions\Movements\CreateBalanceEntryAction;
use App\Domains\Finance\Application\Actions\Movements\CreateTransferAction;
use App\Domains\Finance\Application\Actions\Movements\ReverseBalanceOperationAction;
use App\Domains\Finance\Application\Data\Movements\CreateBalanceEntryData;
use App\Domains\Finance\Application\Data\Movements\CreateTransferData;
use App\Domains\Finance\Application\Data\Movements\ReverseOperationData;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\SeedCatalog;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Tesouraria: leva o dinheiro do caixa ao banco, cobre pagamentos, aplica a sobra e lança diferenças de saldo. */
final class Treasury
{
    private const OPENING = [
        [SeedCatalog::PETTY_CASH, '400.00', 'Troco e vales contados na abertura do controle'],
        [SeedCatalog::STORE_CASH, '1350.00', 'Fundo de troco dos quatro caixas da loja'],
        [SeedCatalog::VAULT, '6200.00', 'Dinheiro contado no cofre com a gerente da loja'],
        [SeedCatalog::MAIN_BANK, '58740.35', 'Saldo do extrato do Banco do Brasil na abertura do controle'],
        [SeedCatalog::SUPPLIER_BANK, '72915.80', 'Saldo do extrato do Itaú na abertura do controle'],
        [SeedCatalog::CARD_BANK, '21480.12', 'Saldo do extrato do Sicoob na abertura do controle'],
        [SeedCatalog::WALLET, '1265.40', 'Saldo da carteira do Mercado Pago na abertura do controle'],
        [SeedCatalog::SAVINGS, '9500.00', 'Reserva que já existia para o décimo terceiro'],
        [SeedCatalog::INVESTMENT, '45000.00', 'Valor do CDB informado pelo gerente do banco'],
    ];

    /** Contas que socorrem as outras, com o nome usado na descrição. */
    private const SOURCES = [
        SeedCatalog::MAIN_BANK => 'Banco do Brasil', SeedCatalog::CARD_BANK => 'Sicoob',
        SeedCatalog::SUPPLIER_BANK => 'Itaú', SeedCatalog::INVESTMENT => 'CDB',
    ];

    private int $documents = 0;

    public function __construct(private readonly FinancialDesk $desk, private readonly Agenda $agenda) {}

    public function start(CarbonImmutable $day): void
    {
        foreach (self::OPENING as [$account, $amount, $description]) {
            $this->adjust($account, Money::of($amount), 'credit', $day, $description);
        }
    }

    public function day(CarbonImmutable $day): void
    {
        $this->collectCash($day);
        if (! $this->agenda->opensBank($day)) {
            return;
        }
        if ($day->isTuesday() || $day->isFriday()) {
            $this->move(SeedCatalog::VAULT, SeedCatalog::MAIN_BANK, $this->surplus(SeedCatalog::VAULT, 1500, 100), $day,
                'Depósito do cofre pelo carro-forte, malote '.Variation::between('malote'.$day->toDateString(), 10400, 98900));
        }
        if ($day->isThursday()) {
            $this->move(SeedCatalog::WALLET, SeedCatalog::MAIN_BANK, $this->surplus(SeedCatalog::WALLET, 300, 50), $day,
                'Saque semanal das vendas das entregas');
        }
        if ($this->agenda->businessDay($day->startOfMonth())->isSameDay($day)) {
            $this->monthlyYields($day);
        }
        if ($this->agenda->businessDay($day->startOfMonth()->addDays(14))->isSameDay($day)) {
            $this->move(SeedCatalog::STORE_CASH, SeedCatalog::PETTY_CASH, Money::of('220.00'), $day,
                'Reposição do fundo fixo para copa, correio e pequenos reparos');
        }
        if ($this->agenda->businessDay($day->startOfMonth()->addDays(26))->isSameDay($day)) {
            $this->reserve($day);
        }
        if ($day->day % 23 === 0) {
            $this->countDifference($day);
        }
    }

    /** Garante o saldo antes de um pagamento, trazendo de quem tem mais. */
    public function cover(string $account, Money $amount, CarbonImmutable $day, string $reason): void
    {
        for ($attempt = 0; $attempt < 4 && $this->balance($account)->cents < $amount->cents; $attempt++) {
            $missing = $amount->minus($this->balance($account));
            $source = $this->richest($account);
            $wealth = $this->balance($source)->cents;
            // Arredonda para a centena de cima, como quem transfere com folga.
            $wanted = (int) ceil($missing->cents / 50000) * 50000 + 100000;
            $this->move($source, $account, Money::cents(min($wanted, $wealth)), $day,
                'Cobertura vinda do '.(self::SOURCES[$source] ?? $source).' para pagar '.$reason);
        }
    }

    /** Conta com mais saldo para socorrer a informada. */
    private function richest(string $needy): string
    {
        $balances = [];
        foreach (array_diff(array_keys(self::SOURCES), [$needy]) as $name) {
            $balances[$name] = $this->balance($name)->cents;
        }
        arsort($balances);

        return array_key_first($balances) ?? throw new RuntimeException('Nenhuma conta para cobrir '.$needy.'.');
    }

    public function move(string $from, string $to, Money $amount, CarbonImmutable $day, string $description): int
    {
        if (! $amount->isPositive()) {
            return 0;
        }

        return (int) app(CreateTransferAction::class)->execute(CreateTransferData::fromInput([
            'source_id' => $this->desk->records->account($from), 'target_id' => $this->desk->records->account($to),
            'amount' => $amount->decimal(), 'effective_on' => $day->toDateString(), 'document_number' => $this->document('TR', $day),
            'description' => $description, 'submission_key' => $this->desk->key(),
        ]), $this->desk->node)['operation_id'];
    }

    public function adjust(string $account, Money $amount, string $direction, CarbonImmutable $day, string $description): int
    {
        return (int) app(CreateBalanceEntryAction::class)->execute(CreateBalanceEntryData::fromInput([
            'financial_account_id' => $this->desk->records->account($account), 'amount' => $amount->decimal(), 'direction' => $direction,
            'effective_on' => $day->toDateString(), 'document_number' => $this->document('LS', $day), 'description' => $description,
            'submission_key' => $this->desk->key(),
        ]), $this->desk->node)['operation_id'];
    }

    public function undo(int $operation, string $reason): void
    {
        app(ReverseBalanceOperationAction::class)->execute(
            ReverseOperationData::fromInput(['reason' => $reason, 'submission_key' => $this->desk->key()]),
            $this->desk->node,
            $operation,
        );
    }

    public function balance(string $account): Money
    {
        return Money::of(DB::table('financial_daily_totals')->where('financial_account_id', $this->desk->records->account($account))
            ->selectRaw('COALESCE(SUM(inflow + outflow), 0) as balance')->value('balance'));
    }

    private function collectCash(CarbonImmutable $day): void
    {
        $description = match ($day->dayOfWeekIso) {
            1 => 'Recolhimento ao cofre do dinheiro de sábado',
            3 => 'Sangria do meio da semana, conferida pela gerente da loja',
            5 => 'Sangria antes do movimento do fim de semana',
            default => null,
        };
        if ($description !== null) {
            $this->move(SeedCatalog::STORE_CASH, SeedCatalog::VAULT, $this->surplus(SeedCatalog::STORE_CASH, 1200, 50), $day, $description);
        }
    }

    private function monthlyYields(CarbonImmutable $day): void
    {
        $month = Agenda::text($day->subMonthNoOverflow());
        foreach ([[SeedCatalog::INVESTMENT, 92, 'Rendimento líquido do CDB em '], [SeedCatalog::SAVINGS, 54, 'Rendimento da poupança em ']] as [$account, $points, $text]) {
            $yield = $this->balance($account)->percentage($points);
            if ($yield->isPositive()) {
                $this->adjust($account, $yield, 'credit', $day, $text.$month);
            }
        }
    }

    /** Fim de mês: separa o décimo terceiro e aplica o que passa da reserva de giro. */
    private function reserve(CarbonImmutable $day): void
    {
        $month = Agenda::text($day);
        if ($day->month < 11 && $this->balance(SeedCatalog::MAIN_BANK)->cents > 1000000) {
            $this->move(SeedCatalog::MAIN_BANK, SeedCatalog::SAVINGS, Money::of('2600.00'), $day, 'Parcela de '.$month.' da reserva do décimo terceiro');
        }
        $this->move(SeedCatalog::MAIN_BANK, SeedCatalog::INVESTMENT, $this->surplus(SeedCatalog::MAIN_BANK, 45000, 1000), $day,
            'Aplicação da sobra de caixa de '.$month.', com resgate diário');
    }

    private function countDifference(CarbonImmutable $day): void
    {
        $short = $day->month % 3 !== 0;
        $amount = Variation::money('contagem'.$day->toDateString(), 4, 38);
        $this->adjust(SeedCatalog::STORE_CASH, $amount, $short ? 'debit' : 'credit', $day, $short
            ? 'Falta de caixa na conferência do turno da noite, troco dado a mais'
            : 'Sobra de caixa na conferência da manhã, sem reclamação de cliente');
    }

    /** O que passa da reserva, em valor redondo. */
    private function surplus(string $account, int $keep, int $step): Money
    {
        $over = $this->balance($account)->cents - $keep * 100;

        return Money::cents(max(0, intdiv($over, $step * 100) * $step * 100));
    }

    private function document(string $prefix, CarbonImmutable $day): string
    {
        return $prefix.'-'.$day->format('ym').'-'.str_pad((string) ++$this->documents, 4, '0', STR_PAD_LEFT);
    }
}
