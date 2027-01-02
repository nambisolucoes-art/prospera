<?php

declare(strict_types=1);

namespace Database\Seeders\Finance\Scenario;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Entries\CancelEntryAction;
use App\Domains\Finance\Application\Actions\Entries\CreateEntryAction;
use App\Domains\Finance\Application\Actions\Entries\RenegotiateEntryAction;
use App\Domains\Finance\Application\Actions\Settlements\CreateSettlementAction;
use App\Domains\Finance\Application\Actions\Settlements\ReverseSettlementAction;
use App\Domains\Finance\Application\Data\Entries\CancelEntryData;
use App\Domains\Finance\Application\Data\Entries\CreateEntryData;
use App\Domains\Finance\Application\Data\Entries\RenegotiateEntryData;
use App\Domains\Finance\Application\Data\Settlements\CreateSettlementData;
use App\Domains\Finance\Application\Data\Settlements\ReverseSettlementData;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Support\Money;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\FinancialRecords;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A mesa de quem opera o financeiro: traduz "vendi isto para tal cliente" no mesmo conteúdo que a ficha envia e chama a
 * Action da tela. Toda regra, trava e auditoria é a da aplicação.
 *
 * @phpstan-type Payment array<string,mixed>
 */
final class FinancialDesk
{
    private CarbonImmutable $clock;

    private int $submissions = 0;

    public function __construct(
        public readonly FinancialRecords $records,
        public readonly AccessNode $node,
        private readonly CarbonImmutable $realNow,
    ) {
        $this->clock = $realNow;
    }

    /** Abre o expediente: a partir daqui, cada operação acontece alguns minutos depois da anterior. */
    public function startDay(CarbonImmutable $day): void
    {
        $this->clock = $day->setTime(8, 10);
        $this->tick();
    }

    public function key(): string
    {
        $this->tick();

        return 'cenario-'.(++$this->submissions);
    }

    /**
     * @param  list<array{string,string,string}>  $items  Item, quantidade e valor unitário
     * @param  list<CarbonImmutable>  $dues  Um vencimento por parcela, em partes iguais
     * @param  list<Payment>  $payments  Vazio deixa o título em aberto
     */
    public function entry(
        EntryDirection $side,
        string $party,
        CarbonImmutable $on,
        array $items,
        array $dues,
        string $description,
        ?string $document = null,
        array $payments = [],
        ?string $notes = null,
    ): int {
        $total = self::total($items);
        $installments = array_map(static fn (CarbonImmutable $due, Money $amount, int $index): array => [
            'key' => 'p'.$index, 'due_on' => $due->toDateString(), 'amount' => $amount->decimal(),
        ], $dues, $total->split(count($dues)), array_keys($dues));
        $payload = [
            'counterparty_id' => $this->records->counterparty($side, $party), 'issued_on' => $on->toDateString(),
            'competence' => $on->format('Y-m'), 'description' => $description, 'document_number' => $document, 'notes' => $notes,
            'items' => array_map(fn (array $item): array => [
                ...$this->records->classified($side, $item[0]), 'quantity' => $item[1], 'unit_price' => $item[2],
            ], $items),
            'installments' => $installments, 'submission_key' => $this->key(),
        ];
        if ($payments !== []) {
            $payload['settlement'] = [
                'effective_on' => $on->toDateString(), 'payments' => $payments,
                'installments' => array_map(static fn (array $row): array => ['key' => $row['key'], 'principal' => $row['amount']], $installments),
            ];
        }

        return (int) app(CreateEntryAction::class)
            ->execute(CreateEntryData::fromInput($payload), $this->node, $side, $payload)['entry_id'];
    }

    /**
     * Baixa de uma parcela. Sem valor informado, baixa todo o saldo.
     *
     * @param  array{discount?:Money,interest?:Money,fine?:Money}  $charges
     */
    public function settle(
        EntryDirection $side,
        int $entry,
        CarbonImmutable $on,
        string $method,
        string $account,
        int $sequence = 1,
        ?Money $principal = null,
        array $charges = [],
        ?string $notes = null,
    ): int {
        $installment = $this->installments($entry)->firstWhere('sequence', $sequence);
        $principal ??= $this->balance($installment);
        $paid = $principal->plus($charges['interest'] ?? Money::zero())->plus($charges['fine'] ?? Money::zero())
            ->minus($charges['discount'] ?? Money::zero());

        return $this->post($side, $entry, $on, [$this->direct($method, $account, $paid)], [
            'id' => (int) $installment->id, 'principal' => $principal->decimal(),
            ...array_map(static fn (Money $charge): string => $charge->decimal(), $charges),
        ], $notes);
    }

    /**
     * Baixa de uma parcela em várias formas, no valor da soma delas.
     *
     * @param  list<Payment>  $payments
     */
    public function settleWith(EntryDirection $side, int $entry, CarbonImmutable $on, array $payments, ?string $notes = null): int
    {
        return $this->post($side, $entry, $on, $payments, [
            'id' => (int) $this->installments($entry)->firstWhere('sequence', 1)->id,
            'principal' => Money::sum(array_map(static fn (array $payment): Money => Money::of($payment['amount']), $payments))->decimal(),
        ], $notes);
    }

    /**
     * @param  list<Payment>  $payments
     * @param  array<string,int|string>  $installment
     */
    private function post(EntryDirection $side, int $entry, CarbonImmutable $on, array $payments, array $installment, ?string $notes): int
    {
        $payload = [
            'settlement' => [
                'effective_on' => $on->toDateString(), 'notes' => $notes, 'payments' => $payments, 'installments' => [$installment],
            ],
            'version' => $this->version($entry), 'submission_key' => $this->key(),
        ];

        return (int) app(CreateSettlementAction::class)
            ->execute(CreateSettlementData::fromInput($payload), $this->node, $side, $entry, $payload)['operation_id'];
    }

    public function reverse(EntryDirection $side, int $entry, int $operation, string $reason): void
    {
        app(ReverseSettlementAction::class)->execute(ReverseSettlementData::fromInput([
            'reason' => $reason, 'version' => $this->version($entry), 'submission_key' => $this->key(),
        ]), $this->node, $side, $entry, $operation);
    }

    public function cancel(EntryDirection $side, int $entry, string $reason): void
    {
        $this->tick();
        app(CancelEntryAction::class)->execute(
            CancelEntryData::fromInput(['reason' => $reason, 'version' => $this->version($entry)]),
            $this->node,
            $side,
            $entry,
        );
    }

    /**
     * Novo acordo sobre tudo o que está em aberto no título.
     *
     * @param  list<CarbonImmutable>  $dues
     * @param  array{interest?:Money,fine?:Money,discount?:Money}  $charges
     */
    public function renegotiate(
        EntryDirection $side,
        int $entry,
        CarbonImmutable $on,
        array $dues,
        array $charges,
        string $description,
        string $reason,
    ): int {
        $open = $this->installments($entry)->filter(fn (\stdClass $row): bool => $this->balance($row)->isPositive());
        $total = Money::sum($open->map(fn (\stdClass $row): Money => $this->balance($row))->all())
            ->plus($charges['interest'] ?? Money::zero())->plus($charges['fine'] ?? Money::zero())
            ->minus($charges['discount'] ?? Money::zero());
        $payload = [
            'renegotiated_on' => $on->toDateString(), 'competence' => $on->format('Y-m'), 'description' => $description,
            'reason' => $reason, 'confirmed' => true, 'installment_ids' => array_values($open->map(fn (\stdClass $row): int => (int) $row->id)->all()),
            'installments' => array_map(static fn (CarbonImmutable $due, Money $amount): array => [
                'due_on' => $due->toDateString(), 'amount' => $amount->decimal(),
            ], $dues, $total->split(count($dues))),
            ...array_map(static fn (Money $charge): string => $charge->decimal(), $charges),
            'version' => $this->version($entry), 'submission_key' => $this->key(),
        ];

        return (int) app(RenegotiateEntryAction::class)
            ->execute(RenegotiateEntryData::fromInput($payload), $this->node, $side, $entry, $payload)['entry_id'];
    }

    /** @return Payment */
    public function direct(string $method, string $account, Money $amount): array
    {
        return [
            'payment_method_id' => $this->records->method($method), 'amount' => $amount->decimal(),
            'financial_account_id' => $this->records->account($account),
        ];
    }

    /** @return Payment Venda na maquineta */
    public function swiped(string $terminal, string $modality, Money $amount, int $installments = 1): array
    {
        return [
            'payment_method_id' => $this->records->method($modality === 'debit' ? 'Cartão de débito' : 'Cartão de crédito'),
            'amount' => $amount->decimal(),
            'card' => ['terminal_id' => $this->records->terminal($terminal), 'modality' => $modality, 'installments' => $installments],
        ];
    }

    /** @return Payment Compra no cartão de crédito da empresa */
    public function charged(string $card, Money $amount, int $installments): array
    {
        return [
            'payment_method_id' => $this->records->method('Cartão de crédito'), 'amount' => $amount->decimal(),
            'card' => ['corporate_card_id' => $this->records->card($card), 'installments' => $installments],
        ];
    }

    /** @param list<array{string,string,string}> $items */
    public static function total(array $items): Money
    {
        return Money::sum(array_map(static fn (array $item): Money => Money::product($item[1], $item[2]), $items));
    }

    /** Saldo em aberto de uma parcela do título. */
    public function outstanding(int $entry, int $sequence = 1): Money
    {
        return $this->balance($this->installments($entry)->firstWhere('sequence', $sequence));
    }

    /** Operação da baixa mais recente do título. */
    public function lastSettlement(int $entry): int
    {
        return (int) DB::table('financial_settlements')->where('entry_id', $entry)->latest('id')->value('operation_id');
    }

    private function balance(\stdClass $installment): Money
    {
        return Money::of($installment->amount)->minus(Money::of($installment->settled_amount))
            ->minus(Money::of($installment->renegotiated_amount));
    }

    /** @return Collection<int,\stdClass> */
    private function installments(int $entry): Collection
    {
        return DB::table('financial_installments')->where('entry_id', $entry)->orderBy('sequence')->get();
    }

    private function version(int $entry): int
    {
        return (int) DB::table('financial_entries')->where('id', $entry)->value('version');
    }

    /** O relógio nunca passa da hora real, para nada ficar registrado no futuro. */
    private function tick(): void
    {
        $this->clock = $this->clock->addMinutes(4)->min($this->realNow);
        Carbon::setTestNow($this->clock);
    }
}
