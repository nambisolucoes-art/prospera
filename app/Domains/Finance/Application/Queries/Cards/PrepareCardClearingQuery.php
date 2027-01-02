<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use App\Domains\Finance\Domain\Enums\CardPendingNature;
use App\Domains\Finance\Domain\ValueObjects\CardReceivableBalance;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** O que a janela de compensação precisa: saldo e taxa de cada repasse, impedimentos e estornos a descontar. */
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
                    $restored === null && $row->reversal_operation_id !== null => 'A venda foi estornada.',
                    ! $balance->open->isPositive() => 'Já foi compensado.',
                    // A correção fica na conta original, e quem a confere é a gravação.
                    $restored === null && ! $row->settlement_active => 'A conta '.$row->settlement_account.' está inativa. Troque a conta de '
                        .'depósito da maquineta '.$row->terminal_name.', em Maquinetas.',
                    default => null,
                },
            ];
        });

        return [
            'receivables' => $receivables->all(),
            'adjustments' => $this->adjustments($context, array_values($receivables->pluck('operator_key')->unique()->all()), $correcting),
            'natures' => CardPendingNature::options(), 'today' => $context->today->toDateString(),
        ];
    }

    /**
     * Vendas estornadas que as operadoras escolhidas já pagaram e ainda vão descontar.
     *
     * @param  list<string>  $operators
     * @return list<array<string,mixed>>
     */
    private function adjustments(FinanceContext $context, array $operators, ?int $correcting): array
    {
        $restored = $correcting === null ? collect() : DB::table('card_clearing_adjustments as item')
            ->join('card_clearings as clearing', 'clearing.id', '=', 'item.clearing_id')
            ->where('clearing.operation_id', $correcting)->pluck('item.amount', 'item.receivable_id');
        $rows = $this->source->execute($context->companyId)->whereNotNull('sale.reversal_operation_id')
            ->where(fn ($query) => $query->whereColumn('receivable.adjusted_amount', '<', 'receivable.cleared_amount')
                ->orWhereIn('receivable.id', $restored->keys()))
            ->orderBy('sale.sold_on')->orderBy('receivable.id')->get(CardReceivableSourceQuery::columns());

        return array_values($rows->filter(static fn (\stdClass $row): bool => in_array(
            CardReceivableSourceQuery::operatorKey($row),
            $operators,
            true,
        ))->map(static fn (\stdClass $row): array => [
            'receivable_id' => $row->id, 'sold_on' => substr((string) $row->sold_on, 0, 10), 'counterparty' => $row->counterparty,
            'receipt' => $row->receipt, 'terminal' => $row->terminal_name, 'sequence' => $row->sequence, 'installments' => $row->installments,
            'entry_number' => $row->entry_number, 'document_number' => $row->document_number,
            'operator_key' => CardReceivableSourceQuery::operatorKey($row),
            'open' => CardReceivableBalance::adjustment($row)->plus(Money::of($restored->get($row->id)))->decimal(),
        ])->all());
    }
}
