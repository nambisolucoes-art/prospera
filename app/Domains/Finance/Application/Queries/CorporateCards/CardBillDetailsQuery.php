<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/** Fatura com as parcelas, os pagamentos e o histórico; ou o que uma saída bancária pagou. */
final readonly class CardBillDetailsQuery
{
    /** @return array<string,mixed> */
    public function execute(FinanceContext $context, int $id): array
    {
        $today = $context->today->toDateString();
        $bill = DB::table('corporate_card_bills as bill')->join('users', 'users.id', '=', 'bill.user_id')
            ->join('corporate_cards as card', 'card.id', '=', 'bill.card_id')
            ->leftJoin('users as reopener', 'reopener.id', '=', 'bill.reopened_by')
            ->where('bill.company_id', $context->companyId)->where('bill.id', $id)
            ->select(['bill.*', 'bill.id as bill_id', 'users.name as user', 'reopener.name as reopened_by_name', 'card.payment_account_id'])
            ->selectRaw(CorporateChargeQuery::PAID.' as paid')
            ->selectRaw('(SELECT COUNT(*) FROM corporate_card_bill_charges part WHERE part.bill_id = bill.id) as items')->first();
        abort_if($bill === null, 404);
        // A fatura desfeita mostra o que continha. A situação de cada parcela é a de hoje.
        $charges = CorporateChargeQuery::withStatus(ListCardChargesQuery::withOrigin(CorporateChargeQuery::base())
            ->join('corporate_card_bill_charges as own', 'own.charge_id', '=', 'charge.id')->where('own.bill_id', $id)
            ->select([...ListCardChargesQuery::columns(), 'own.amount as billed_amount']))
            ->orderBy('purchase.purchased_on')->orderBy('charge.id')->get()
            ->map(static fn (\stdClass $row): array => [...ListCardChargesQuery::present($row, $today), 'amount' => $row->billed_amount]);

        return [
            ...ListCardBillsQuery::present($bill, $today), 'printed_total' => $bill->printed_total,
            'payment_account_id' => $bill->payment_account_id === null ? null : (string) $bill->payment_account_id,
            'user' => $bill->user, 'registered_at' => $bill->created_at,
            'reopened' => $bill->reopened_at === null ? null : [
                'at' => $bill->reopened_at, 'by' => $bill->reopened_by_name, 'reason' => $bill->reopen_reason,
            ],
            'charges' => $charges->all(), 'payments' => $this->payments($id),
        ];
    }

    /** @return array<string,mixed> Composição de um pagamento, para o extrato */
    public function payment(FinanceContext $context, int $operationId): array
    {
        $rows = DB::table('corporate_card_bill_payments as payment')->join('corporate_card_bills as bill', 'bill.id', '=', 'payment.bill_id')
            ->where('payment.company_id', $context->companyId)->where('payment.operation_id', $operationId)->orderBy('payment.id')
            ->get(['payment.*', 'bill.reference_month', 'bill.card_name', 'bill.due_on']);
        abort_if($rows->isEmpty(), 404);

        return ['bills' => $rows->map(static fn (\stdClass $row): array => [
            'id' => $row->bill_id, 'card' => $row->card_name, 'reference' => CorporateChargeQuery::month($row->reference_month),
            'due_on' => substr((string) $row->due_on, 0, 10), 'amount' => $row->amount,
        ])->all()];
    }

    /** @return list<array<string,mixed>> */
    private function payments(int $billId): array
    {
        $shared = DB::table('corporate_card_bill_payments')->groupBy('operation_id')->selectRaw('operation_id, COUNT(*) as bills, SUM(amount) as total');

        return array_values(DB::table('corporate_card_bill_payments as payment')
            ->join('financial_operations as operation', 'operation.id', '=', 'payment.operation_id')
            ->join('users', 'users.id', '=', 'operation.user_id')->joinSub($shared, 'shared', 'shared.operation_id', '=', 'payment.operation_id')
            ->leftJoin('financial_operations as reversal', 'reversal.reversal_of_id', '=', 'operation.id')
            ->leftJoin('users as undoer', 'undoer.id', '=', 'reversal.user_id')
            ->where('payment.bill_id', $billId)->orderBy('operation.effective_on')->orderBy('operation.id')
            ->get(['payment.*', 'operation.number', 'operation.effective_on', 'operation.document_number', 'operation.created_at as registered_at',
                'users.name as user', 'shared.bills', 'shared.total as outflow', 'reversal.number as reversal_number',
                'reversal.reason as reversal_reason', 'reversal.created_at as reversed_at', 'undoer.name as reversed_by'])
            ->map(static fn (\stdClass $row): array => [
                'operation_id' => $row->operation_id, 'number' => $row->number, 'effective_on' => substr((string) $row->effective_on, 0, 10),
                'account' => $row->account_name, 'amount' => $row->amount, 'reference' => $row->document_number, 'notes' => $row->notes,
                'user' => $row->user, 'registered_at' => $row->registered_at, 'bills' => (int) $row->bills,
                'outflow' => Money::of($row->outflow)->decimal(),
                'movements' => self::movements((int) $row->operation_id),
                'reversal' => $row->reversal_number === null ? null : [
                    'number' => $row->reversal_number, 'reason' => $row->reversal_reason, 'at' => $row->reversed_at, 'by' => $row->reversed_by,
                ],
            ])->all());
    }

    /** @return list<array<string,mixed>> Efeito de cada conta, para a janela de estorno */
    private static function movements(int $operationId): array
    {
        return array_values(DB::table('financial_movements as movement')
            ->join('financial_accounts as account', 'account.id', '=', 'movement.financial_account_id')
            ->where('movement.operation_id', $operationId)->orderBy('movement.position')
            ->get(['movement.id', 'movement.financial_account_id', 'movement.amount', 'account.name'])
            ->map(static fn (\stdClass $row): array => [
                'id' => $row->id, 'financial_account_id' => $row->financial_account_id, 'account' => $row->name, 'amount' => $row->amount,
            ])->all());
    }
}
