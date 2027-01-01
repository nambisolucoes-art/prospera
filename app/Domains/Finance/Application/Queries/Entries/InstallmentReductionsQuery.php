<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Parte quitada das parcelas que não foi dinheiro: desconto da baixa e saldo abatido em devolução. */
final readonly class InstallmentReductionsQuery
{
    /**
     * @param  Collection<array-key,mixed>  $installmentIds
     * @return Collection<array-key,Collection<int,\stdClass>> Por parcela, com o envio que gravou cada parte
     */
    public function execute(Collection $installmentIds): Collection
    {
        return DB::table('financial_settlement_installments as part')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'part.settlement_id')
            ->join('financial_operations as operation', 'operation.id', '=', 'settlement.operation_id')
            ->leftJoin('financial_settlements as original', 'original.id', '=', 'settlement.reverses_settlement_id')
            ->whereIn('part.installment_id', $installmentIds)->orderBy('part.id')
            ->selectRaw("part.installment_id, operation.submission_id, settlement.sign * CASE
                WHEN COALESCE(original.purpose, settlement.purpose) = 'abatement' THEN part.principal ELSE part.discount END as amount")
            ->get()->groupBy('installment_id');
    }

    /**
     * @param  ?Collection<int,\stdClass>  $parts
     * @param  ?int  $before  Só o que foi gravado antes deste envio
     */
    public static function total(?Collection $parts, ?int $before = null): Money
    {
        return Money::sum(($parts ?? collect())
            ->filter(static fn (\stdClass $part): bool => $before === null || (int) $part->submission_id < $before)
            ->map(static fn (\stdClass $part): Money => Money::of($part->amount))->all());
    }
}
