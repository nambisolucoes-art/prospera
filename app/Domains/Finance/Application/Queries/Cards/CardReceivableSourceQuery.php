<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Repasses com a venda, a maquineta, quem comprou e a operadora da época. Base da listagem, da prévia e da compensação. */
final readonly class CardReceivableSourceQuery
{
    /** Operadora e conta do depósito. Venda feita sem taxa usa a configuração atual da maquineta. */
    public const SUPPLIER = 'COALESCE(sale.supplier_id, terminal.supplier_id)';

    private const UNCLASSIFIED = 'sale.fee_plan_id IS NULL AND sale.fee_item_id IS NULL';

    public const COUNTERPARTY = 'COALESCE(person.name, sale.description)';

    public function execute(int $companyId): Builder
    {
        return DB::table('card_receivables as receivable')
            ->join('card_transactions as sale', 'sale.id', '=', 'receivable.transaction_id')
            ->join('card_terminals as terminal', 'terminal.id', '=', 'sale.terminal_id')
            ->join('financial_accounts as settlement_account', 'settlement_account.id', '=', 'terminal.settlement_account_id')
            ->leftJoin('suppliers as operator', 'operator.id', '=', DB::raw(self::SUPPLIER))
            ->leftJoin('people as operator_person', 'operator_person.id', '=', 'operator.person_id')
            ->leftJoin('financial_operations as opening', 'opening.id', '=', 'sale.operation_id')
            ->leftJoin('financial_settlement_payments as payment', 'payment.id', '=', 'sale.payment_id')
            ->leftJoin('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
            ->leftJoin('financial_entries as entry', 'entry.id', '=', 'settlement.entry_id')
            ->leftJoin('customers', 'customers.id', '=', 'entry.customer_id')
            ->leftJoin('people as person', 'person.id', '=', 'customers.person_id')
            ->where('receivable.company_id', $companyId);
    }

    /** @return list<mixed> */
    public static function columns(): array
    {
        return [
            'receivable.*', 'sale.terminal_id', 'sale.terminal_name', 'sale.receipt', 'sale.installments', 'sale.sold_on',
            'sale.modality', 'sale.financial_account_id as terminal_account_id', 'sale.reversal_operation_id',
            'sale.payment_id', 'terminal.settlement_account_id',
            'settlement_account.name as settlement_account', 'operator_person.name as operator', 'entry.id as entry_id',
            'entry.number as entry_number', 'entry.document_number', 'opening.effective_on as opened_on', DB::raw(self::SUPPLIER.' as supplier_id'),
            'settlement_account.active as settlement_active',
            // A classificação da época da venda vale inteira. Só a venda feita sem nenhuma usa a atual da maquineta.
            DB::raw('CASE WHEN '.self::UNCLASSIFIED.' THEN terminal.fee_plan_id ELSE sale.fee_plan_id END as fee_plan_id'),
            DB::raw('CASE WHEN '.self::UNCLASSIFIED.' THEN terminal.fee_center_id ELSE sale.fee_center_id END as fee_center_id'),
            DB::raw('CASE WHEN '.self::UNCLASSIFIED.' THEN terminal.fee_item_id ELSE sale.fee_item_id END as fee_item_id'),
            DB::raw('CASE WHEN '.self::UNCLASSIFIED.' THEN terminal.fee_method_id ELSE sale.fee_method_id END as fee_method_id'),
            DB::raw(self::COUNTERPARTY.' as counterparty'),
        ];
    }

    /** Quem deposita. Sem fornecedor informado, cada maquineta é uma operadora. */
    public static function operatorKey(\stdClass $row): string
    {
        return $row->supplier_id === null ? 'terminal-'.$row->terminal_id : 'supplier-'.$row->supplier_id;
    }
}
