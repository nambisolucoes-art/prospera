<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use App\Domains\Finance\Domain\Enums\CardPendingNature;
use App\Domains\Finance\Domain\ValueObjects\CardReceivableBalance;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** O que a janela de compensação precisa: saldo e taxa de cada repasse, impedimentos e devoluções a descontar. */
final readonly class PrepareCardClearingQuery
{
    public function __construct(private CardReceivableSourceQuery $source) {}

    /**
     * @param  list<int>  $ids
     * @param  array<int,array{gross:Money,fee:Money}>  $restoring  Repasse => o que o depósito a corrigir devolve
     * @return array<string,mixed>
     */
    public function execute(FinanceContext $context, array $ids, array $restoring = [], ?int $correcting = null): array
    {
        $rows = $this->source->execute($context->companyId)->whereIn('receivable.id', $ids)
            ->orderBy('receivable.due_on')->orderBy('receivable.id')->get(CardReceivableSourceQuery::columns());
        abort_if($rows->count() !== count($ids), 404);

        $receivables = $rows->map(static function (\stdClass $row) use ($restoring): array {
            $restored = $restoring[(int) $row->id] ?? null;
            if ($restored !== null) {
                $row->cleared_amount = Money::of($row->cleared_amount)->minus($restored['gross'])->decimal();
                $row->cleared_fee = Money::of($row->cleared_fee)->minus($restored['fee'])->decimal();
            }
            $balance = CardReceivableBalance::of($row);

            return [
                'id' => $row->id, 'due_on' => substr((string) $row->due_on, 0, 10), 'sold_on' => substr((string) $row->sold_on, 0, 10),
                'counterparty' => $row->counterparty, 'terminal' => $row->terminal_name, 'receipt' => $row->receipt,
                'opened_on' => $row->opened_on === null ? null : substr((string) $row->opened_on, 0, 10),
                'entry_number' => $row->entry_number, 'document_number' => $row->document_number,
                'sequence' => $row->sequence, 'installments' => $row->installments, 'open' => $balance->open->decimal(),
                'expected_fee' => $balance->fee->decimal(),
                // Mesma operadora e mesma conta podem dividir um depósito.
                'group' => CardReceivableSourceQuery::operatorKey($row).'-'.$row->settlement_account_id,
                'operator_key' => CardReceivableSourceQuery::operatorKey($row),
                // Na compensação, cada maquineta é um depósito.
                'terminal_key' => $row->terminal_id.'-'.CardReceivableSourceQuery::operatorKey($row),
                'operator' => $row->operator ?? $row->terminal_name,
                'account' => $row->settlement_account, 'account_id' => (int) $row->settlement_account_id,
                'impediment' => match (true) {
                    $row->reversal_operation_id !== null => 'A venda foi estornada.',
                    ! $balance->open->isPositive() => 'Já foi compensado ou cancelado.',
                    // A correção fica na conta original, e quem a confere é a gravação.
                    $restored === null && ! $row->settlement_active => 'A conta '.$row->settlement_account.' está inativa. Troque a conta de '
                        .'depósito da maquineta '.$row->terminal_name.', em Maquinetas.',
                    default => null,
                },
            ];
        });

        return [
            'receivables' => $receivables->all(),
            'refunds' => $this->refunds($context, array_values($receivables->pluck('operator_key')->unique()->all()), $correcting),
            'natures' => CardPendingNature::options(), 'today' => $context->today->toDateString(),
        ];
    }

    /**
     * Devoluções marcadas como "A descontar pela operadora" das operadoras escolhidas.
     *
     * @param  list<string>  $operators
     * @return list<array<string,mixed>>
     */
    private function refunds(FinanceContext $context, array $operators, ?int $correcting): array
    {
        $restored = $correcting === null ? collect() : DB::table('financial_settlements as settlement')
            ->join('financial_settlement_installments as part', 'part.settlement_id', '=', 'settlement.id')
            ->where('settlement.operation_id', $correcting)->pluck('part.principal', 'settlement.entry_id');
        $rows = DB::table('financial_entries as refund')
            ->join('financial_installments as installment', 'installment.entry_id', '=', 'refund.id')
            ->join('card_transactions as sale', 'sale.id', '=', 'refund.card_transaction_id')
            ->join('card_terminals as terminal', 'terminal.id', '=', 'sale.terminal_id')
            ->leftJoin('customers', 'customers.id', '=', 'refund.customer_id')
            ->leftJoin('people', 'people.id', '=', 'customers.person_id')
            ->where('refund.company_id', $context->companyId)->whereNull('refund.canceled_at')
            ->where(fn ($query) => $query->whereColumn('installment.settled_amount', '<', 'installment.amount')
                ->orWhereIn('refund.id', $restored->keys()))
            ->orderBy('refund.issued_on')->orderBy('refund.id')
            ->get(['refund.id', 'refund.number', 'refund.issued_on', 'people.name', 'sale.receipt', 'sale.terminal_id',
                'sale.terminal_name', DB::raw(CardReceivableSourceQuery::SUPPLIER.' as supplier_id'),
                DB::raw('installment.amount - installment.settled_amount as open')]);

        return array_values($rows->filter(static fn (\stdClass $row): bool => in_array(
            CardReceivableSourceQuery::operatorKey($row),
            $operators,
            true,
        ))->map(static fn (\stdClass $row): array => [
            'entry_id' => $row->id, 'number' => $row->number, 'issued_on' => substr((string) $row->issued_on, 0, 10),
            'counterparty' => $row->name, 'receipt' => $row->receipt, 'terminal' => $row->terminal_name,
            'operator_key' => CardReceivableSourceQuery::operatorKey($row),
            'open' => Money::of($row->open)->plus(Money::of($restored->get($row->id)))->decimal(),
        ])->all());
    }
}
