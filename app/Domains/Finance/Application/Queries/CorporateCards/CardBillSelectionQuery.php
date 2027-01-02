<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Domain\ValueObjects\CardBillPlan;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** As parcelas marcadas que podem virar uma fatura. A mesma regra abre a ficha e grava. */
final readonly class CardBillSelectionQuery
{
    /**
     * @param  list<int>  $chargeIds
     * @return Collection<int,\stdClass>
     */
    public function execute(\stdClass $card, array $chargeIds): Collection
    {
        $charges = CorporateChargeQuery::open()->where('charge.card_id', $card->id)->whereIn('charge.id', $chargeIds)
            ->orderBy('charge.closing_on')->orderBy('charge.id')->get(['charge.*']);
        $months = $charges->where('direction', 'charge')->map(static fn (\stdClass $row): string => substr((string) $row->due_on, 0, 7))
            ->unique()->sort()->map(CorporateChargeQuery::month(...));
        $error = match (true) {
            $charges->count() !== count($chargeIds) => 'Foram selecionados registros já faturados ou estornados. Atualize a lista.',
            $months->isEmpty() => 'Selecione ao menos uma compra em aberto.',
            $months->count() > 1 => 'A seleção mistura as faturas '.$months->implode(', ').'. Cada uma tem o próprio vencimento: fature uma por vez.',
            CardBillPlan::total($charges)->isZero() => 'Os créditos marcados cobrem todas as compras, e não há valor a pagar. Marque mais compras ou menos créditos.',
            default => $this->setup($card),
        };
        if ($error !== null) {
            throw ValidationException::withMessages(['charges' => $error]);
        }

        return $charges;
    }

    /** O título sai com o fornecedor e o item do cadastro do cartão, que precisam estar em uso. */
    private function setup(\stdClass $card): ?string
    {
        $item = DB::table('items')->where('account_id', $card->account_id)->where('id', $card->item_id)->first(['active', 'expense']);

        return match (true) {
            $card->item_id === null => 'Este cartão ainda não tem o item do faturamento. Escolha um em Cartões de crédito.',
            $item === null || ! $item->active || ! $item->expense => 'O item do faturamento está inativo ou não aceita despesa. Troque em Cartões de crédito.',
            ! DB::table('suppliers')->where('id', $card->supplier_id)->value('active') => 'O fornecedor deste cartão está inativo. Ative ou troque em Cartões de crédito.',
            default => null,
        };
    }
}
