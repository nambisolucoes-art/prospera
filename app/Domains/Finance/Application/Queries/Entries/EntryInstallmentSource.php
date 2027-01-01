<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Domains\Finance\Application\Data\Entries\ListEntriesData;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Parcelas e baixas com os filtros da tela. A listagem e a exportação partem daqui, para nunca divergirem. */
final readonly class EntryInstallmentSource
{
    /** Saldo em aberto da parcela: o que foi para outro título não é mais devido neste. */
    public const BALANCE = 'installment.amount - installment.settled_amount - installment.renegotiated_amount';

    /** Renegociação vigente da parcela: a que a encerrou ou, sem essa, a que gerou o título dela. */
    public const DEAL = 'COALESCE((SELECT leaving.id FROM financial_renegotiation_installments moved
            JOIN financial_renegotiations leaving ON leaving.id = moved.renegotiation_id AND leaving.undone_at IS NULL
            WHERE moved.installment_id = installment.id),
        (SELECT arriving.id FROM financial_renegotiations arriving WHERE arriving.generated_entry_id = entry.id AND arriving.undone_at IS NULL))';

    /** Parcela com saldo que pode ser renegociada. */
    public const RENEGOTIABLE = "(entry.canceled_at IS NULL AND entry.origin IN ('manual', 'freight', 'renegotiated')
        AND installment.amount - installment.settled_amount - installment.renegotiated_amount > 0)";

    /** Devolução que reabriu esta parcela, ou lançamento de devolução do título. */
    public const REFUNDED = "(EXISTS (SELECT 1 FROM financial_entries refund
        WHERE refund.refund_of_entry_id = entry.id AND refund.canceled_at IS NULL)
        OR EXISTS (SELECT 1 FROM financial_settlement_installments part
            JOIN financial_settlements returned ON returned.id = part.settlement_id
            WHERE part.installment_id = installment.id AND returned.purpose = 'refund' AND entry.origin <> 'refund'
            AND NOT EXISTS (SELECT 1 FROM financial_settlements undone WHERE undone.reverses_settlement_id = returned.id)))";

    /** Baixa, ou quitação do próprio lançamento de devolução. A que reabre um título (sinal negativo) não é recebimento. */
    public const CASH = "(settlement.purpose = 'settlement' OR (settlement.purpose = 'refund' AND settlement.sign = 1))";

    /** Venda ou compra cancelada por inteiro, com devolução. */
    public const UNDONE = "EXISTS (SELECT 1 FROM financial_entries refund
        WHERE refund.refund_of_entry_id = entry.id AND refund.canceled_at IS NULL AND refund.refund_scope = 'full')";

    public function filtered(FinanceContext $context, EntryDirection $direction, ListEntriesData $filters): Builder
    {
        $query = $this->matching($context, $direction, $filters);
        // Somar todas as baixas é caro: só entra quando o filtro depende delas.
        if (in_array('reversed', $filters->marks, true) || ($filters->dateType === 'settled' && $filters->hasPeriod())
            || ($filters->valueType === 'paid' && ($filters->valueFrom !== null || $filters->valueTo !== null))) {
            $sums = $this->settled($context, $direction)->groupBy('part.installment_id')->addSelect('part.installment_id');
            $query->leftJoinSub($sums, 'settled', 'settled.installment_id', '=', 'installment.id');
        }

        return $query;
    }

    /** Soma das baixas, para quem chama agrupar por parcela. Nos totais, a última data e os estornos não entram. */
    public function settled(FinanceContext $context, EntryDirection $direction, bool $totalsOnly = false): Builder
    {
        // O estorno entra pelo propósito do registro que ele desfaz. Abatimento é desconto, nunca dinheiro.
        // No lançamento de devolução, a parte abatida do original também não é dinheiro.
        $offset = "(CASE WHEN COALESCE(original.purpose, settlement.purpose) = 'refund' THEN COALESCE((
            SELECT SUM(payment.amount) FROM financial_settlement_payments payment
            WHERE payment.settlement_id = settlement.id AND payment.behavior = 'offset'), 0) ELSE 0 END)";

        return DB::table('financial_settlement_installments as part')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'part.settlement_id')
            ->leftJoin('financial_settlements as original', 'original.id', '=', 'settlement.reverses_settlement_id')
            ->where('settlement.company_id', $context->companyId)->where('settlement.direction', $direction->value)
            ->selectRaw("SUM(CASE WHEN COALESCE(original.purpose, settlement.purpose) = 'abatement' THEN 0
                ELSE settlement.sign * (part.principal - part.discount + part.interest + part.fine - {$offset}) END) as paid")
            ->selectRaw('SUM(settlement.sign * (part.interest + part.fine)) as charges')
            ->selectRaw("SUM(settlement.sign * CASE WHEN COALESCE(original.purpose, settlement.purpose) = 'abatement'
                THEN part.principal ELSE part.discount + {$offset} END) as discount")
            ->when(! $totalsOnly, fn (Builder $query) => $query
                ->selectRaw('MAX(CASE WHEN '.self::CASH.' AND NOT EXISTS (
                SELECT 1 FROM financial_settlements undone WHERE undone.reverses_settlement_id = settlement.id
                ) THEN settlement.effective_on END) as last_on')
                ->selectRaw("SUM(CASE WHEN original.purpose = 'settlement' THEN 1 ELSE 0 END) as reversals"));
    }

    /**
     * Nome dos lançamentos sem descrição própria: o do primeiro item, com a quantidade dos demais.
     *
     * @param  Collection<array-key,mixed>  $entryIds
     * @return Collection<array-key,string>
     */
    public static function itemTitles(Collection $entryIds): Collection
    {
        return DB::table('financial_entry_items')->whereIn('entry_id', $entryIds->unique())->orderBy('entry_id')->orderBy('position')
            ->get(['entry_id', 'description'])->groupBy('entry_id')->map(static fn (Collection $items): string => $items->first()?->description
                .($items->count() > 1 ? ' e mais '.($items->count() - 1) : ''));
    }

    public function source(): Builder
    {
        return DB::table('financial_installments as installment')
            ->join('financial_entries as entry', 'entry.id', '=', 'installment.entry_id')
            ->leftJoin('customers', 'customers.id', '=', 'entry.customer_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'entry.supplier_id')
            ->join('people as person', fn ($join) => $join
                ->on('person.id', '=', DB::raw('COALESCE(customers.person_id, suppliers.person_id)')))
            ->leftJoin('payment_methods as method', 'method.id', '=', 'installment.payment_method_id');
    }

    private function matching(FinanceContext $context, EntryDirection $direction, ListEntriesData $filters): Builder
    {
        $balance = self::BALANCE;
        $dateColumn = ['due' => 'installment.due_on', 'issued' => 'entry.issued_on', 'settled' => 'settled.last_on'][$filters->dateType] ?? null;
        $valueColumn = ['amount' => 'installment.amount', 'balance' => $balance, 'paid' => 'settled.paid'][$filters->valueType];
        $relation = $direction->counterpartyTable();
        $column = 'entry.'.$direction->counterpartyColumn();
        $text = '%'.addcslashes($filters->description, '%_\\').'%';

        return $this->source()
            ->where('installment.company_id', $context->companyId)->where('installment.direction', $direction->value)
            ->when($filters->search !== '', fn (Builder $query) => $query->whereIn('installment.id', $this->found($context, $direction, $filters->search)))
            ->when($filters->statuses !== [], fn (Builder $query) => $query->where(function (Builder $match) use ($filters, $context, $balance): void {
                foreach ($filters->statuses as $status) {
                    $match->orWhere(fn (Builder $one) => $this->situation($one, $status, $balance, $context->today->toDateString()));
                }
            }))
            ->when($filters->marks !== [], fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->when(in_array('generated', $filters->marks, true), fn (Builder $mark) => $mark->orWhere(fn (Builder $deal) => $deal->where('entry.origin', FinancialEntry::RENEGOTIATED)->whereNull('entry.canceled_at')))
                ->when(in_array('refunded', $filters->marks, true), fn (Builder $mark) => $mark->orWhereRaw(self::REFUNDED))
                ->when(in_array('reversed', $filters->marks, true), fn (Builder $mark) => $mark->orWhere('settled.reversals', '>', 0))))
            ->when($dateColumn !== null && $filters->from !== null, fn (Builder $query) => $query->where($dateColumn, '>=', $filters->from?->toDateString()))
            ->when($dateColumn !== null && $filters->to !== null, fn (Builder $query) => $query->where($dateColumn, '<=', $filters->to?->toDateString()))
            ->when($filters->competenceFrom !== null, fn (Builder $query) => $query
                ->where('entry.competence', '>=', $filters->competenceFrom))
            ->when($filters->competenceTo !== null, fn (Builder $query) => $query
                ->where('entry.competence', '<=', $filters->competenceTo))
            ->when($filters->paymentMethodId !== null, fn (Builder $query) => $query
                ->where('installment.payment_method_id', $filters->paymentMethodId))
            ->when($filters->planId !== null, fn (Builder $query) => $query->whereExists(fn (Builder $line) => $line
                ->from('financial_entry_lines')->whereColumn('financial_entry_lines.entry_id', 'entry.id')
                ->where('financial_entry_lines.plan_id', $filters->planId)))
            ->when($filters->centerId !== null, fn (Builder $query) => $query->whereExists(fn (Builder $line) => $line
                ->from('financial_entry_lines')->whereColumn('financial_entry_lines.entry_id', 'entry.id')
                ->where('financial_entry_lines.center_id', $filters->centerId)))
            ->when($filters->dateType === 'canceled', fn (Builder $query) => $this->instant($query, 'entry.canceled_at', $context, $filters))
            ->when($filters->dateType === 'renegotiated' && $filters->hasPeriod(), fn (Builder $query) => $query
                ->whereExists(fn (Builder $deal) => $deal->from('financial_renegotiations as deal')
                    ->join('financial_renegotiation_installments as moved', 'moved.renegotiation_id', '=', 'deal.id')->whereColumn('moved.installment_id', 'installment.id')
                    ->whereNull('deal.undone_at')
                    ->when($filters->from !== null, fn (Builder $date) => $date->where('deal.renegotiated_on', '>=', $filters->from?->toDateString()))
                    ->when($filters->to !== null, fn (Builder $date) => $date->where('deal.renegotiated_on', '<=', $filters->to?->toDateString()))))
            ->when($filters->counterpartyId !== null, fn (Builder $query) => $query->where($column, $filters->counterpartyId))
            ->when($filters->counterpartyStatus !== '', fn (Builder $query) => $query
                ->where($relation.'.active', $filters->counterpartyStatus === 'active'))
            ->when($filters->tagId !== null, fn (Builder $query) => $query->whereExists(fn (Builder $tag) => $tag
                ->from($relation.'_tags as tagged')->whereColumn('tagged.relation_id', $column)->where('tagged.tag_id', $filters->tagId)))
            ->when($filters->description !== '', fn (Builder $query) => $query
                ->where(fn (Builder $match) => $this->titled($match, $context, $text)))
            ->when($filters->itemId !== null, fn (Builder $query) => $query->whereExists(fn (Builder $item) => $item
                ->from('financial_entry_items as line')->whereColumn('line.entry_id', 'entry.id')->where('line.item_id', $filters->itemId)))
            ->when($filters->sellerId !== null, fn (Builder $query) => $query->whereExists(fn (Builder $item) => $item
                ->from('financial_entry_items as line')->whereColumn('line.entry_id', 'entry.id')->where('line.seller_id', $filters->sellerId)))
            // Forma e conta valem juntas: a mesma baixa precisa ter as duas.
            ->when($filters->paidMethodId !== null || $filters->accountId !== null, fn (Builder $query) => $query
                ->whereExists(fn (Builder $payment) => $payment->from('financial_settlement_installments as part')
                    ->join('financial_settlements as settlement', 'settlement.id', '=', 'part.settlement_id')
                    ->join('financial_settlement_payments as payment', 'payment.settlement_id', '=', 'settlement.id')
                    ->whereColumn('part.installment_id', 'installment.id')->whereRaw(self::CASH)
                    ->whereNotExists(fn (Builder $reversal) => $reversal->from('financial_settlements as reversal')
                        ->whereColumn('reversal.reverses_settlement_id', 'settlement.id'))
                    ->when($filters->paidMethodId !== null, fn (Builder $paid) => $paid->where('payment.payment_method_id', $filters->paidMethodId))
                    ->when($filters->accountId !== null, fn (Builder $paid) => $paid->where('payment.financial_account_id', $filters->accountId))))
            ->when($filters->valueFrom !== null, fn (Builder $query) => $query->whereRaw($valueColumn.' >= CAST(? AS NUMERIC)', [$filters->valueFrom]))
            ->when($filters->valueTo !== null, fn (Builder $query) => $query->whereRaw('COALESCE('.$valueColumn.', 0) <= CAST(? AS NUMERIC)', [$filters->valueTo]));
    }

    /** @param literal-string $balance */
    private function situation(Builder $query, string $status, string $balance, string $today): Builder
    {
        if ($status === 'canceled') {
            return $query->whereNotNull('entry.canceled_at');
        }
        $query->whereNull('entry.canceled_at');
        if ($status === 'settled' || $status === 'renegotiated') {
            return $query->whereRaw($balance.' = 0')->where('installment.renegotiated_amount', $status === 'settled' ? '=' : '>', 0);
        }

        return $query->whereRaw($balance.' > 0')
            ->where('installment.settled_amount', str_starts_with($status, 'partial') ? '>' : '=', 0)
            ->where('installment.due_on', str_ends_with($status, 'overdue') ? '<' : '>=', $today);
    }

    /**
     * Parcelas que a busca da listagem encontra. Cada lugar é consultado por si, para cada um usar o próprio índice:
     * juntos em um só "ou", obrigavam a ler todas as parcelas da empresa.
     */
    private function found(FinanceContext $context, EntryDirection $direction, string $search): Builder
    {
        $needle = '%'.addcslashes($search, '%_\\').'%';
        $digits = preg_replace('/\D/', '', $search) ?? '';
        $scope = static fn (string $table): Builder => DB::table($table)->where($table.'.company_id', $context->companyId)->where($table.'.direction', $direction->value);
        $entries = static fn (): Builder => $scope('financial_entries')->select('financial_entries.id');
        $installments = static fn (): Builder => $scope('financial_installments')->select('financial_installments.id');
        // A devolução é do lado oposto e guarda a contraparte do título de origem.
        $people = static fn (string $table): Builder => DB::table($table)->select($table.'.id')->where($table.'.company_id', $context->companyId)
            ->whereIn($table.'.person_id', DB::table('people')->select('id')->where('account_id', $context->accountId)
                ->where(static fn (Builder $person) => $person->whereLike('name', $needle)
                    ->when(strlen($digits) >= 3, static fn (Builder $document) => $document->orWhereLike('document', $digits.'%'))));
        $found = $entries()->whereIn('customer_id', $people('customers'))
            ->union($entries()->whereIn('supplier_id', $people('suppliers')))
            ->union($entries()->whereLike('document_number', $needle))
            ->union($entries()->whereLike('description', $needle))
            ->union($entries()->whereIn('id', DB::table('financial_entry_items')->select('entry_id')
                ->where('account_id', $context->accountId)->whereLike('description', $needle)));
        if (ctype_digit($search)) {
            $found->union($entries()->where('number', (int) $search));
        }

        return $installments()->whereIn('entry_id', $found)
            ->union($installments()->whereLike('document_number', $needle))
            ->union($installments()->whereLike('description', $needle));
    }

    /** Texto na descrição do lançamento, da parcela ou de algum item. */
    private function titled(Builder $query, FinanceContext $context, string $text): Builder
    {
        return $query->whereLike('entry.description', $text)->orWhereLike('installment.description', $text)
            ->orWhereIn('entry.id', fn (Builder $item) => $item->from('financial_entry_items as line')->select('line.entry_id')
                ->where('line.account_id', $context->accountId)->whereLike('line.description', $text));
    }

    /** Período sobre uma data com hora, guardada em UTC e escolhida no fuso da empresa. */
    private function instant(Builder $query, string $column, FinanceContext $context, ListEntriesData $filters): Builder
    {
        $start = static fn (string $day): string => CarbonImmutable::parse($day, $context->timezone)->utc()->toDateTimeString();

        return $query
            ->when($filters->from !== null, fn (Builder $date) => $date->where($column, '>=', $start((string) $filters->from?->toDateString())))
            ->when($filters->to !== null, fn (Builder $date) => $date
                ->where($column, '<', $start((string) $filters->to?->addDay()->toDateString())));
    }
}
