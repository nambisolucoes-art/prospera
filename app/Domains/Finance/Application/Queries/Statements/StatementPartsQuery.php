<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Statements;

use App\Domains\Finance\Application\Queries\Cards\CardReceivableSourceQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** O que compõe cada depósito de cartão e cada pagamento de fatura do extrato, lido de uma vez para todas as linhas. */
final readonly class StatementPartsQuery
{
    /**
     * @param  list<array<string,mixed>>  $rows
     * @return array<int,list<array{name:string,note:string,amount:string}>> Pela operação original
     */
    public function execute(
        FinancialAccount $account,
        FinancialAccountNature $nature,
        array $rows,
        bool $deposits,
        bool $bills,
    ): array {
        $operations = static fn (OperationKind $kind): array => array_values(array_unique(array_map(
            static fn (array $row): int => $row['original_id'] ?? $row['operation_id'],
            array_filter($rows, static fn (array $row): bool => $row['kind'] === $kind->value),
        )));
        $clearings = $deposits ? $operations(OperationKind::CardClearing) : [];
        $payments = $bills ? $operations(OperationKind::CardBillPayment) : [];

        return ($clearings === [] ? [] : $this->deposits($account, $nature, $clearings))
            + ($payments === [] ? [] : $this->bills($account, $nature, $payments));
    }

    /**
     * No banco entra o líquido. Na conta de cartão sai o bruto, e o líquido vai para a observação.
     *
     * @param  list<int>  $operations
     * @return array<int,list<array{name:string,note:string,amount:string}>>
     */
    private function deposits(FinancialAccount $account, FinancialAccountNature $nature, array $operations): array
    {
        $gross = $nature === FinancialAccountNature::CardReceivable;
        $money = static fn (mixed $value): string => str_replace('R$ ', '', Money::of($value)->formatted());
        $found = [];
        $items = DB::table('card_clearing_items as item')
            ->join('card_clearings as clearing', 'clearing.id', '=', 'item.clearing_id')
            ->join('card_receivables as receivable', 'receivable.id', '=', 'item.receivable_id')
            ->join('card_transactions as sale', 'sale.id', '=', 'receivable.transaction_id')
            ->leftJoin('financial_settlement_payments as payment', 'payment.id', '=', 'sale.payment_id')
            ->leftJoin('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
            ->leftJoin('financial_entries as entry', 'entry.id', '=', 'settlement.entry_id')
            ->leftJoin('customers', 'customers.id', '=', 'entry.customer_id')
            ->leftJoin('people as person', 'person.id', '=', 'customers.person_id')
            ->where('clearing.company_id', $account->company_id)->whereIn('clearing.operation_id', $operations)
            // Um depósito pode juntar maquinetas, e cada conta de cartão responde só pelas vendas dela.
            ->when($gross, static fn ($query) => $query->where('sale.financial_account_id', $account->id))
            ->orderBy('receivable.due_on')->orderBy('receivable.id')
            ->get(['clearing.operation_id', 'item.gross', 'item.fee', 'item.net', 'receivable.sequence',
                'sale.installments', 'sale.receipt', DB::raw(CardReceivableSourceQuery::COUNTERPARTY.' as counterparty')]);
        foreach ($items as $item) {
            $name = $item->counterparty ?? (filled($item->receipt) ? 'Recibo '.$item->receipt : 'Sem identificação');
            $found[(int) $item->operation_id][] = [
                'name' => $name.', '.$item->sequence.'/'.$item->installments,
                'note' => ($gross ? 'Líquido '.$money($item->net) : 'Bruto '.$money($item->gross)).'; taxa '.$money($item->fee),
                'amount' => Money::of($gross ? $item->gross : $item->net)->decimal(),
            ];
        }

        $adjustments = DB::table('card_clearing_adjustments as item')
            ->join('card_clearings as clearing', 'clearing.id', '=', 'item.clearing_id')
            ->join('card_receivables as receivable', 'receivable.id', '=', 'item.receivable_id')
            ->join('card_transactions as sale', 'sale.id', '=', 'receivable.transaction_id')
            ->where('clearing.company_id', $account->company_id)->whereIn('clearing.operation_id', $operations)
            ->when($gross, static fn ($query) => $query->where('sale.financial_account_id', $account->id))
            ->orderBy('item.id')->get(['clearing.operation_id', 'item.amount', 'receivable.sequence', 'sale.installments', 'sale.sold_on']);
        foreach ($adjustments as $item) {
            $found[(int) $item->operation_id][] = [
                'name' => 'Estorno descontado, '.$item->sequence.'/'.$item->installments,
                'note' => 'Venda de '.CarbonImmutable::parse($item->sold_on)->format('d/m/Y'),
                'amount' => Money::of($item->amount)->negated()->decimal(),
            ];
        }

        return $found;
    }

    /**
     * @param  list<int>  $operations
     * @return array<int,list<array{name:string,note:string,amount:string}>>
     */
    private function bills(FinancialAccount $account, FinancialAccountNature $nature, array $operations): array
    {
        $found = [];
        $bills = DB::table('corporate_card_bill_payments as payment')
            ->join('corporate_card_bills as bill', 'bill.id', '=', 'payment.bill_id')
            ->join('corporate_cards as card', 'card.id', '=', 'bill.card_id')
            ->where('payment.company_id', $account->company_id)->whereIn('payment.operation_id', $operations)
            // Uma saída pode pagar vários cartões, e o extrato do cartão mostra só as faturas dele.
            ->when($nature === FinancialAccountNature::CardPayable,
                static fn ($query) => $query->where('card.financial_account_id', $account->id))
            ->orderBy('payment.id')
            ->get(['payment.operation_id', 'payment.amount', 'bill.reference_month', 'bill.card_name', 'bill.due_on']);
        foreach ($bills as $bill) {
            $found[(int) $bill->operation_id][] = [
                'name' => 'Fatura '.CorporateChargeQuery::month($bill->reference_month),
                'note' => $bill->card_name.', vence em '.CarbonImmutable::parse($bill->due_on)->format('d/m/Y'),
                'amount' => Money::of($bill->amount)->decimal(),
            ];
        }

        return $found;
    }
}
