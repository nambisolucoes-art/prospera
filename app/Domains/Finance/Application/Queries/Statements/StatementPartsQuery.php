<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Statements;

use App\Domains\Finance\Application\Queries\Cards\CardReceivableSourceQuery;
use App\Domains\Finance\Application\Queries\Checks\OperationChecksQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\ListCardChargesQuery;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * O que compõe cada linha do extrato: vendas de um depósito de cartão, compras de uma fatura paga, parcelas de uma baixa
 * com várias e o cheque recebido, depositado ou compensado. Lido de uma vez para todas as linhas. A soma das partes é sempre o valor da linha.
 */
final readonly class StatementPartsQuery
{
    public function __construct(private OperationChecksQuery $checks) {}

    /**
     * @param  list<array<string,mixed>>  $rows
     * @return array<int,list<array{name:string,note:string,amount:string,entry?:array{direction:string,installment_id:int}}>> Pelo movimento
     */
    public function execute(
        FinancialAccount $account,
        FinancialAccountNature $nature,
        array $rows,
        bool $deposits,
        bool $bills,
        bool $checks,
    ): array {
        $operations = static fn (OperationKind $kind): array => array_values(array_unique(array_map(
            static fn (array $row): int => $row['original_id'] ?? $row['operation_id'],
            array_filter($rows, static fn (array $row): bool => $row['kind'] === $kind->value),
        )));
        $clearings = $deposits ? $operations(OperationKind::CardClearing) : [];
        $payments = $bills ? $operations(OperationKind::CardBillPayment) : [];
        $settlements = $operations(OperationKind::Settlement);
        $installments = $settlements === [] ? [] : $this->installments($account, $settlements);
        $instruments = $checks
            ? $this->checks($account, $settlements, [...$operations(OperationKind::CheckDeposit), ...$operations(OperationKind::CheckClearing)]) : [];
        foreach (array_intersect_key($installments, $instruments) as $operation => $list) {
            $installments[$operation] = array_map(static fn (array $part): array => [
                ...$part, 'note' => $part['note'].', '.lcfirst($instruments[$operation][0]['name']),
            ], $list);
        }
        $found = $installments + $instruments + ($clearings === [] ? [] : $this->deposits($account, $nature, $clearings))
            + ($payments === [] ? [] : $this->bills($account, $nature, $payments));
        $parts = [];
        foreach ($rows as $row) {
            $operation = $row['original_id'] ?? $row['operation_id'];
            if (! isset($found[$operation])) {
                continue;
            }
            $parts[$row['id']] = $found[$operation];
            // Paga de mais de uma forma ou conta: cada linha do extrato leva só a parte dela.
            $amount = Money::of($row['amount']);
            $rest = ($amount->isNegative() ? $amount->negated() : $amount)
                ->minus(Money::sum(array_map(static fn (array $part): Money => Money::of($part['amount']), $found[$operation])));
            if ((isset($installments[$operation]) || $row['kind'] === OperationKind::CardBillPayment->value) && ! $rest->isZero()) {
                $parts[$row['id']][] = ['name' => isset($installments[$operation]) ? 'Pago de outra forma' : 'Pago por outra conta ou forma', 'note' => '', 'amount' => $rest->decimal()];
            }
        }

        return $parts;
    }

    /**
     * Parcelas de cada baixa que quitou mais de uma.
     *
     * @param  list<int>  $operations
     * @return array<int,list<array{name:string,note:string,amount:string,entry:array{direction:string,installment_id:int}}>>
     */
    private function installments(FinancialAccount $account, array $operations): array
    {
        $found = [];
        $rows = DB::table('financial_settlement_installments as part')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'part.settlement_id')
            ->join('financial_installments as installment', 'installment.id', '=', 'part.installment_id')
            ->where('settlement.company_id', $account->company_id)->whereIn('settlement.operation_id', $operations)
            ->orderBy('installment.sequence')->orderBy('part.id')
            ->get(['settlement.operation_id', 'settlement.direction', 'part.*', 'installment.sequence', 'installment.due_on',
                DB::raw('(SELECT COUNT(*) FROM financial_installments sibling WHERE sibling.entry_id = installment.entry_id) as total')]);
        foreach ($rows as $row) {
            $found[(int) $row->operation_id][] = [
                'name' => 'Parcela '.$row->sequence.'/'.$row->total,
                'note' => 'Vence em '.CarbonImmutable::parse($row->due_on)->format('d/m/Y'),
                'amount' => Money::of($row->principal)->minus(Money::of($row->discount))->plus(Money::of($row->interest))
                    ->plus(Money::of($row->fine))->decimal(),
                'entry' => ['direction' => (string) $row->direction, 'installment_id' => (int) $row->installment_id],
            ];
        }

        return array_filter($found, static fn (array $parts): bool => count($parts) > 1);
    }

    /**
     * O cheque de cada baixa, depósito ou compensação. Nos dois últimos, leva ao título que ele quitou.
     *
     * @param  list<int>  $settlements
     * @param  list<int>  $moves
     * @return array<int,list<array{name:string,note:string,amount:string,entry?:array{direction:string,installment_id:int}}>>
     */
    private function checks(FinancialAccount $account, array $settlements, array $moves): array
    {
        $titles = $this->checks->titles($account->company_id, $moves);
        $found = [];
        foreach ($this->checks->execute($account->company_id, [...$settlements, ...$moves]) as $operation => $check) {
            $title = $titles[$operation] ?? null;
            $part = [
                'name' => 'Cheque '.OperationChecksQuery::text($check),
                'note' => 'Bom para '.CarbonImmutable::parse($check['good_on'])->format('d/m/Y').($title === null ? '' : ', título '.$title['number']),
                'amount' => $check['amount'],
            ];
            $found[$operation][] = $title === null ? $part
                : [...$part, 'entry' => ['direction' => $title['direction'], 'installment_id' => $title['installment_id']]];
        }

        return $found;
    }

    /**
     * No banco entra o líquido. Na conta de cartão sai o bruto, e o líquido vai para a observação.
     *
     * @param  list<int>  $operations
     * @return array<int,list<array{name:string,note:string,amount:string,entry?:array{direction:string,installment_id:int}}>>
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
                'sale.installments', 'sale.receipt', DB::raw(CardReceivableSourceQuery::COUNTERPARTY.' as counterparty'),
                DB::raw('(SELECT MIN(part.id) FROM financial_installments part WHERE part.entry_id = entry.id) as installment_id')]);
        foreach ($items as $item) {
            $name = $item->counterparty ?? (filled($item->receipt) ? 'Recibo '.$item->receipt : 'Sem identificação');
            $part = [
                'name' => $name.', '.$item->sequence.'/'.$item->installments,
                'note' => ($gross ? 'Líquido '.$money($item->net) : 'Bruto '.$money($item->gross)).'; taxa '.$money($item->fee),
                'amount' => Money::of($gross ? $item->gross : $item->net)->decimal(),
            ];
            $found[(int) $item->operation_id][] = $item->installment_id === null ? $part
                : [...$part, 'entry' => ['direction' => 'receivable', 'installment_id' => (int) $item->installment_id]];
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
     * As compras de cada fatura paga, e não só o nome da fatura. O que ficou fora deste pagamento sai em linha própria.
     *
     * @param  list<int>  $operations
     * @return array<int,list<array{name:string,note:string,amount:string,entry?:array{direction:string,installment_id:int}}>>
     */
    private function bills(FinancialAccount $account, FinancialAccountNature $nature, array $operations): array
    {
        $payments = DB::table('corporate_card_bill_payments as payment')
            ->join('corporate_card_bills as bill', 'bill.id', '=', 'payment.bill_id')
            ->join('corporate_cards as card', 'card.id', '=', 'bill.card_id')
            ->where('payment.company_id', $account->company_id)->whereIn('payment.operation_id', $operations)
            // Uma saída pode pagar vários cartões, e o extrato do cartão mostra só as faturas dele.
            ->when($nature === FinancialAccountNature::CardPayable,
                static fn ($query) => $query->where('card.financial_account_id', $account->id))
            // Várias contas podem pagar a mesma fatura, e as compras dela aparecem uma vez só.
            ->groupBy('payment.operation_id', 'payment.bill_id', 'bill.reference_month', 'bill.total', 'bill.card_name')
            ->orderByRaw('MIN(payment.id)')->get(['payment.operation_id', 'payment.bill_id', DB::raw('SUM(payment.amount) as amount'),
                'bill.reference_month', 'bill.total', 'bill.card_name']);
        $charges = ListCardChargesQuery::withOrigin(CorporateChargeQuery::base())
            ->join('corporate_card_bill_charges as own', 'own.charge_id', '=', 'charge.id')
            ->whereIn('own.bill_id', $payments->pluck('bill_id')->unique())
            ->orderBy('purchase.purchased_on')->orderBy('charge.id')
            ->select(['own.bill_id as own_bill', 'own.amount as own_amount', 'charge.direction', 'charge.sequence', 'purchase.installments',
                'purchase.purchased_on', 'purchase.receipt', 'purchase.description', 'people.name as supplier'])
            ->selectRaw('(SELECT MIN(part.id) FROM financial_installments part WHERE part.entry_id = entry.id) as installment_id')
            ->get()->groupBy('own_bill');
        $several = $payments->countBy('operation_id');
        $found = [];
        foreach ($payments as $payment) {
            $month = CorporateChargeQuery::month($payment->reference_month);
            $bill = $several->get($payment->operation_id) > 1 ? ', fatura '.$month.' do '.$payment->card_name : '';
            foreach ($charges->get($payment->bill_id) ?? [] as $charge) {
                $part = [
                    'name' => (string) ($charge->supplier ?? $charge->description ?? 'Compra no cartão'),
                    'note' => ($charge->direction === 'credit' ? 'Crédito' : $charge->sequence.'/'.$charge->installments)
                        .', compra em '.CarbonImmutable::parse($charge->purchased_on)->format('d/m/Y')
                        .(filled($charge->receipt) ? ', recibo '.$charge->receipt : '').$bill,
                    'amount' => Money::of($charge->own_amount)->decimal(),
                ];
                $found[(int) $payment->operation_id][] = $charge->installment_id === null ? $part
                    : [...$part, 'entry' => ['direction' => 'payable', 'installment_id' => (int) $charge->installment_id]];
            }
            $outside = Money::of($payment->amount)->minus(Money::of($payment->total));
            if (! $outside->isZero()) {
                $found[(int) $payment->operation_id][] = [
                    'name' => 'Parte da fatura '.$month.' fora deste pagamento', 'note' => '', 'amount' => $outside->decimal(),
                ];
            }
        }

        return $found;
    }
}
