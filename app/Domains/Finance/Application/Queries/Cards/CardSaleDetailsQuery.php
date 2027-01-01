<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use App\Domains\Finance\Domain\Enums\CardModality;
use App\Domains\Finance\Domain\Enums\CardReceivableStatus;
use App\Domains\Finance\Domain\ValueObjects\CardReceivableBalance;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Vendas no cartão ligadas às formas de uma baixa, com os repasses e as mudanças de agenda. */
final readonly class CardSaleDetailsQuery
{
    /**
     * @param  Collection<array-key,mixed>  $paymentIds
     * @return array<array-key,array<string,mixed>> Pela forma
     */
    public function execute(Collection $paymentIds): array
    {
        $sales = DB::table('card_transactions')->whereIn('payment_id', $paymentIds)->pluck('payment_id', 'id');
        $details = $this->bySale($sales->keys());

        return $sales->mapWithKeys(static fn ($paymentId, $id): array => [$paymentId => $details[$id]])->all();
    }

    /**
     * @param  Collection<array-key,mixed>  $saleIds
     * @return array<array-key,array<string,mixed>> Pela venda
     */
    public function bySale(Collection $saleIds): array
    {
        $sales = DB::table('card_transactions')->whereIn('id', $saleIds)->orderBy('id')->get();
        $receivables = DB::table('card_receivables')->whereIn('transaction_id', $sales->pluck('id'))->orderBy('sequence')
            ->get()->groupBy('transaction_id');
        $revisions = DB::table('card_receivable_revisions as revision')->join('users', 'users.id', '=', 'revision.user_id')
            ->whereIn('revision.transaction_id', $sales->pluck('id'))->orderBy('revision.id')
            ->get(['revision.*', 'users.name as user'])->groupBy('transaction_id');

        $deposits = ListCardReceivablesQuery::standing()
            ->join('card_receivables as receivable', 'receivable.id', '=', 'item.receivable_id')
            ->join('financial_operations as operation', 'operation.id', '=', 'clearing.operation_id')
            ->whereIn('receivable.transaction_id', $sales->pluck('id'))->distinct()->orderBy('operation.number')
            ->get(['receivable.transaction_id', 'clearing.operation_id', 'operation.number'])->groupBy('transaction_id');

        return $sales->keyBy('id')->map(static fn (\stdClass $sale): array => [
            'id' => $sale->id, 'version' => $sale->version, 'terminal_id' => (string) $sale->terminal_id,
            'terminal' => $sale->terminal_name, 'modality' => $sale->modality,
            'modality_label' => CardModality::from($sale->modality)->label(), 'sold_on' => substr((string) $sale->sold_on, 0, 10),
            'installments' => $sale->installments,
            'deposits' => $deposits->get($sale->id, collect())->map(static fn (\stdClass $row): array => [
                'operation_id' => $row->operation_id, 'number' => $row->number,
            ])->all(),
            'receivables' => $receivables->get($sale->id, collect())->map(static function (\stdClass $row) use ($sale): array {
                $gross = Money::of($row->gross);
                $balance = CardReceivableBalance::of($row);

                return [
                    'id' => $row->id, 'sequence' => $row->sequence, 'due_on' => substr((string) $row->due_on, 0, 10),
                    'gross' => $row->gross, 'fee' => $row->fee, 'net' => $gross->minus(Money::of($row->fee))->decimal(),
                    'open' => $sale->reversal_operation_id === null ? $balance->open->decimal() : '0.00',
                    'cancelled' => $row->cancelled_amount,
                    'status' => CardReceivableStatus::of(
                        $gross,
                        Money::of($row->cleared_amount),
                        Money::of($row->cancelled_amount),
                        $sale->reversal_operation_id !== null,
                    )->value,
                ];
            })->all(),
            'revisions' => $revisions->get($sale->id, collect())->map(static fn (\stdClass $row): array => [
                'id' => $row->id, 'at' => $row->created_at, 'user' => $row->user, 'reason' => $row->reason,
                'before' => json_decode((string) $row->before, true), 'after' => json_decode((string) $row->after, true),
            ])->all(),
        ])->all();
    }
}
