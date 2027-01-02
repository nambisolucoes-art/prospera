<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Checks;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Cheques com banco, conta e a pessoa do título. Base da listagem, da ficha, da escolha na baixa e dos arquivos. */
final readonly class CheckSourceQuery
{
    /** O cheque próprio usa os dados bancários da conta que o emitiu. */
    public const BANK = 'COALESCE(checks.bank_id, account.bank_id)';

    /** Depositado, o papel está no banco. Antes disso, no caixa. */
    public const PLACE = 'COALESCE(checks.deposit_account_id, checks.financial_account_id)';

    /** Devolvido e perdido não têm mais baixa vigente: vale a última que o cheque quitou. */
    private const SETTLEMENT = "COALESCE(
        (SELECT payment.settlement_id FROM financial_settlement_payments payment
            WHERE payment.id = COALESCE(checks.issue_payment_id, checks.receipt_payment_id)),
        CASE WHEN checks.status IN ('returned', 'lost') THEN (SELECT MAX(past.id) FROM financial_settlements past
            WHERE past.reverses_settlement_id IS NULL AND past.operation_id = (SELECT occurrence.operation_id
                FROM financial_check_occurrences occurrence
                WHERE occurrence.check_id = checks.id AND occurrence.kind IN ('received', 'issued')
                ORDER BY occurrence.id DESC LIMIT 1)) END)";

    public function execute(int $companyId): Builder
    {
        return DB::table('financial_checks as checks')
            ->join('financial_accounts as account', 'account.id', '=', DB::raw(self::PLACE))
            ->leftJoin('banks as bank', 'bank.id', '=', DB::raw(self::BANK))
            ->leftJoin('financial_settlements as settlement', 'settlement.id', '=', DB::raw(self::SETTLEMENT))
            ->leftJoin('financial_entries as entry', 'entry.id', '=', 'settlement.entry_id')
            ->leftJoin('customers', 'customers.id', '=', 'entry.customer_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'entry.supplier_id')
            ->leftJoin('people as person', 'person.id', '=', DB::raw('COALESCE(customers.person_id, suppliers.person_id)'))
            ->where('checks.company_id', $companyId);
    }

    /** @return list<mixed> */
    public static function columns(): array
    {
        return [
            'checks.*', 'account.name as account_name', 'account.branch as own_branch', 'account.branch_digit as own_branch_digit',
            'account.number as own_number', 'account.number_digit as own_number_digit', 'bank.code as bank_code',
            DB::raw(self::BANK.' as used_bank_id'), DB::raw('COALESCE(bank.short_name, bank.name) as bank_name'),
            'person.name as counterparty', 'entry.number as entry_number', 'entry.direction as entry_direction',
            DB::raw('(SELECT MIN(part.installment_id) FROM financial_settlement_installments part
                WHERE part.settlement_id = settlement.id) as installment_id'),
            DB::raw('(SELECT COUNT(*) FROM financial_check_occurrences occurrence WHERE occurrence.check_id = checks.id) as occurrences'),
        ];
    }
}
