<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Saldo das contas de cartão contra a agenda, que precisam ser iguais (plano 005, 8.1 e 9.1). A receber: repasses em aberto, menos o
 * que a operadora vai descontar de vendas estornadas.
 * A pagar: parcelas a faturar mais o saldo das faturas, com os créditos abatidos.
 */
final readonly class CardPositionQuery
{
    /**
     * @param  ?list<int>  $financialAccountIds  Nulo confere todas
     * @return list<string> Nomes das contas que divergem
     */
    public function mismatches(?array $financialAccountIds = null): array
    {
        $terminals = DB::table('card_terminals as terminal')
            ->join('financial_accounts as account', 'account.id', '=', 'terminal.financial_account_id')
            ->when($financialAccountIds !== null, fn ($query) => $query->whereIn('account.id', $financialAccountIds))
            ->get(['account.id', 'account.name']);
        $balances = DB::table('financial_daily_totals')->whereIn('financial_account_id', $terminals->pluck('id'))
            ->groupBy('financial_account_id')->selectRaw('financial_account_id, SUM(inflow + outflow) as total')
            ->pluck('total', 'financial_account_id');
        $open = DB::table('card_receivables as receivable')
            ->join('card_transactions as sale', 'sale.id', '=', 'receivable.transaction_id')
            ->whereIn('sale.financial_account_id', $terminals->pluck('id'))
            ->groupBy('sale.financial_account_id')->selectRaw('sale.financial_account_id, '
                .'SUM(CASE WHEN sale.reversal_operation_id IS NULL THEN receivable.gross - receivable.cleared_amount
                    ELSE receivable.adjusted_amount - receivable.cleared_amount END) as total')
            ->pluck('total', 'financial_account_id');

        $receivable = array_values($terminals->filter(static fn (\stdClass $row): bool => Money::of($balances->get($row->id))->cents
            !== Money::of($open->get($row->id))->cents)->map(static fn (\stdClass $row): string => $row->name)->all());

        return [...$receivable, ...$this->payable($financialAccountIds)];
    }

    /**
     * @param  ?list<int>  $financialAccountIds
     * @return list<string>
     */
    private function payable(?array $financialAccountIds): array
    {
        $cards = DB::table('corporate_cards as card')->join('financial_accounts as account', 'account.id', '=', 'card.financial_account_id')
            ->when($financialAccountIds !== null, fn ($query) => $query->whereIn('account.id', $financialAccountIds))
            ->get(['card.id', 'account.id as account_id', 'account.name']);
        if ($cards->isEmpty()) {
            return [];
        }
        $balances = DB::table('financial_daily_totals')->whereIn('financial_account_id', $cards->pluck('account_id'))
            ->groupBy('financial_account_id')->selectRaw('financial_account_id, SUM(inflow + outflow) as total')
            ->pluck('total', 'financial_account_id');
        $open = CorporateChargeQuery::open()->whereIn('charge.card_id', $cards->pluck('id'))->groupBy('charge.card_id')
            ->selectRaw('charge.card_id, SUM('.CorporateChargeQuery::NET.') as total')->pluck('total', 'card_id');
        $billed = DB::table('corporate_card_bills as bill')->whereIn('bill.card_id', $cards->pluck('id'))->whereNull('bill.reopened_at')
            ->groupBy('bill.card_id')->selectRaw('bill.card_id, SUM(bill.total - '.CorporateChargeQuery::PAID.') as total')
            ->pluck('total', 'card_id');

        return array_values($cards->filter(static fn (\stdClass $card): bool => Money::of($balances->get($card->account_id))
            ->plus(Money::of($open->get($card->id)))->plus(Money::of($billed->get($card->id)))->cents !== 0)
            ->map(static fn (\stdClass $card): string => $card->name)->all());
    }

    /** @param list<int> $financialAccountIds */
    public function ensure(array $financialAccountIds): void
    {
        $names = $financialAccountIds === [] ? [] : $this->mismatches($financialAccountIds);
        if ($names !== []) {
            throw new \LogicException('Saldo de cartão diferente da agenda: '.implode(', ', $names));
        }
    }
}
