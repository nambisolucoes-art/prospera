<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Checks;

use Illuminate\Support\Facades\DB;

/** Cheques contra baixas, operações e ocorrências, somente leitura. */
final readonly class ListCheckViolationsQuery
{
    public function __construct(private CheckPositionQuery $position) {}

    /** @return list<string> */
    public function execute(): array
    {
        $found = [];
        foreach ($this->position->mismatches() as $name) {
            $found[] = "{$name}: o saldo não é a soma dos cheques.";
        }

        $reversed = 'EXISTS (SELECT 1 FROM financial_operations reversal WHERE reversal.reversal_of_id = ';
        foreach (['receipt_payment_id' => 'receivable', 'issue_payment_id' => 'payable'] as $column => $direction) {
            $links = DB::table('financial_checks as held')
                ->join('financial_settlement_payments as payment', 'payment.id', '=', 'held.'.$column)
                ->join('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
                ->where(fn ($query) => $query->whereRaw('ROUND(payment.amount - held.amount, 2) <> 0')
                    ->orWhere('payment.behavior', '<>', 'instrument')->orWhere('settlement.direction', '<>', $direction)
                    ->orWhere('settlement.purpose', '<>', 'settlement')->orWhereRaw($reversed.'settlement.operation_id)'))
                ->pluck('held.id');
            foreach ($links as $id) {
                $found[] = "Cheque #{$id}: não confere com a baixa.";
            }
        }
        foreach (['deposit_operation_id' => 'check_deposit', 'clearing_operation_id' => 'check_clearing'] as $column => $kind) {
            $operations = DB::table('financial_checks as held')
                ->join('financial_operations as operation', 'operation.id', '=', 'held.'.$column)
                ->where(fn ($query) => $query->where('operation.kind', '<>', $kind)->orWhereRaw($reversed.'operation.id)')
                    ->orWhereRaw('ROUND((SELECT SUM(amount) FROM financial_movements WHERE operation_id = operation.id AND amount > 0)
                        - held.amount, 2) <> 0'))
                ->pluck('held.id');
            foreach ($operations as $id) {
                $found[] = "Cheque #{$id}: a operação vigente não confere.";
            }
        }

        $orphans = DB::table('financial_settlement_payments as payment')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
            ->where('payment.behavior', 'instrument')->where('settlement.purpose', 'settlement')
            ->whereRaw('NOT '.$reversed.'settlement.operation_id)')
            ->whereNotExists(fn ($query) => $query->from('financial_checks as held')
                ->whereColumn('held.receipt_payment_id', 'payment.id')->orWhereColumn('held.issue_payment_id', 'payment.id'))
            ->pluck('settlement.id');
        foreach ($orphans as $id) {
            $found[] = "Baixa #{$id}: pagamento em cheque sem o cheque.";
        }

        $histories = DB::table('financial_checks as held')
            ->whereRaw("held.status <> COALESCE((SELECT occurrence.to_status FROM financial_check_occurrences occurrence
                WHERE occurrence.check_id = held.id ORDER BY occurrence.id DESC LIMIT 1), '')")->pluck('held.id');
        foreach ($histories as $id) {
            $found[] = "Cheque #{$id}: a situação não confere com a última ocorrência.";
        }

        return $found;
    }
}
