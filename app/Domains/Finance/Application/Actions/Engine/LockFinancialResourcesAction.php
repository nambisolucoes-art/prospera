<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Engine;

use App\Domains\Finance\Application\Queries\Movements\LaterAdjustmentsQuery;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Trava operações, vendas no cartão, cartões de crédito, cheques e depois contas financeiras, por ID e de uma vez, antes de
 * uma gravação com mais de um passo (plano 005, seção 4.5). Os passos internos encontram as travas já obtidas.
 */
final readonly class LockFinancialResourcesAction
{
    public function __construct(private LaterAdjustmentsQuery $laterAdjustments) {}

    /**
     * @param  list<int>  $operationIds  Operações que serão estornadas
     * @param  list<int>  $financialAccountIds  Contas do registro novo
     * @param  list<int>  $saleIds  Vendas no cartão do registro novo
     * @param  list<int>  $checkIds  Cheques do registro novo
     */
    public function execute(
        FinanceContext $context,
        array $operationIds,
        array $financialAccountIds = [],
        bool $withAdjustments = false,
        array $saleIds = [],
        array $checkIds = [],
    ): void {
        $accounts = DB::table('financial_movements')->where('company_id', $context->companyId)
            ->whereIn('operation_id', $operationIds)->distinct()->pluck('financial_account_id')->map(intval(...));
        $opening = DB::table('financial_accounts')->where('company_id', $context->companyId)
            ->whereIn('opening_operation_id', $operationIds)->pluck('id')->map(intval(...));
        if ($withAdjustments) {
            $from = DB::table('financial_operations')->where('company_id', $context->companyId)
                ->whereIn('id', $operationIds)->min('effective_on');
            $later = $from === null ? collect() : $this->laterAdjustments
                ->execute(array_values($accounts->all()), CarbonImmutable::parse($from))->pluck('id');
            $operationIds = [...$operationIds, ...$later->map(intval(...))->all()];
        }

        DB::table('financial_operations')->where('company_id', $context->companyId)->whereIn('id', $operationIds)
            ->orderBy('id')->lockForUpdate()->pluck('id');
        // Venda e depois repasses, como no Ajustar agenda: os da baixa, da carga, do depósito e dos estornos descontados.
        $payments = DB::table('financial_settlement_payments as payment')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
            ->whereIn('settlement.operation_id', $operationIds)->select('payment.id');
        $touched = DB::table('card_clearing_items as item')
            ->join('card_clearings as clearing', 'clearing.id', '=', 'item.clearing_id')
            ->whereIn('clearing.operation_id', $operationIds)->select('item.receivable_id')
            ->union(DB::table('card_clearing_adjustments as item')
                ->join('card_clearings as clearing', 'clearing.id', '=', 'item.clearing_id')
                ->whereIn('clearing.operation_id', $operationIds)->select('item.receivable_id'));
        $sales = DB::table('card_transactions')->where('company_id', $context->companyId)->where(fn ($query) => $query
            ->whereIn('id', $saleIds)->orWhereIn('payment_id', $payments)->orWhereIn('operation_id', $operationIds)
            ->orWhereIn('id', DB::table('card_receivables')->whereIn('id', $touched)->select('transaction_id')))
            ->orderBy('id')->lockForUpdate()->pluck('id');
        DB::table('card_receivables')->whereIn('transaction_id', $sales)->orderBy('id')->lockForUpdate()->pluck('id');
        $touchedAccounts = $accounts->merge($opening)->merge($financialAccountIds)->unique();
        // A linha do cartão guarda a vez de quem mexe nas parcelas e faturas dele.
        DB::table('corporate_cards')->where('company_id', $context->companyId)->whereIn('financial_account_id', $touchedAccounts->all())
            ->orderBy('id')->lockForUpdate()->pluck('id');
        $checks = DB::table('financial_checks')->where('company_id', $context->companyId)->where(fn ($query) => $query
            ->whereIn('id', $checkIds)->orWhereIn('receipt_payment_id', $payments)->orWhereIn('issue_payment_id', $payments)
            ->orWhereIn('deposit_operation_id', $operationIds)->orWhereIn('clearing_operation_id', $operationIds))
            ->orderBy('id')->lockForUpdate()->get(['financial_account_id', 'deposit_account_id']);
        // Gravar o cheque confere de novo as contas dele: elas entram na mesma trava, e não depois.
        $touchedAccounts = $touchedAccounts->merge($checks->pluck('financial_account_id'))
            ->merge($checks->pluck('deposit_account_id')->filter())->map(intval(...))->unique()->all();
        DB::table('financial_accounts')->where('company_id', $context->companyId)
            ->whereIn('id', $touchedAccounts)
            ->orderBy('id')->lockForUpdate()->pluck('id');
    }
}
