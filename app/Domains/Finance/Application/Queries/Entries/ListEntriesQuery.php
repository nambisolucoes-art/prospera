<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Domains\Finance\Application\Data\Entries\ListEntriesData;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\ValueObjects\Competence;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Uma linha por parcela de cobrança. Itens e parcelas nunca são somados depois de unidos. */
final readonly class ListEntriesQuery
{
    /** Reagendamento não desfeito. Correção de digitação não conta. */
    private const RESCHEDULED = "EXISTS (SELECT 1 FROM financial_installment_reschedules change
        WHERE change.installment_id = installment.id AND change.kind = 'reschedule' AND NOT EXISTS (
            SELECT 1 FROM financial_installment_reschedules undo WHERE undo.undoes_id = change.id))";

    /** Devolução que reabriu esta parcela, ou lançamento de devolução do título. */
    private const REFUNDED = "(EXISTS (SELECT 1 FROM financial_entries refund
        WHERE refund.refund_of_entry_id = entry.id AND refund.canceled_at IS NULL)
        OR EXISTS (SELECT 1 FROM financial_settlement_installments part
            JOIN financial_settlements returned ON returned.id = part.settlement_id
            WHERE part.installment_id = installment.id AND returned.purpose = 'refund' AND entry.origin <> 'refund'
            AND NOT EXISTS (SELECT 1 FROM financial_settlements undone WHERE undone.reverses_settlement_id = returned.id)))";

    /** Baixa, ou quitação do próprio lançamento de devolução. A que reabre um título (sinal negativo) não é recebimento. */
    private const CASH = "(settlement.purpose = 'settlement' OR (settlement.purpose = 'refund' AND settlement.sign = 1))";

    /** Venda ou compra cancelada por inteiro, com devolução. */
    private const UNDONE = "EXISTS (SELECT 1 FROM financial_entries refund
        WHERE refund.refund_of_entry_id = entry.id AND refund.canceled_at IS NULL AND refund.refund_scope = 'full')";

    /** @return array{rows:LengthAwarePaginator<array-key,array<string,mixed>>,totals:array<string,string>} */
    public function execute(FinanceContext $context, EntryDirection $direction, ListEntriesData $filters): array
    {
        $query = $this->filtered($context, $direction, $filters);
        // Somar todas as baixas é caro: a contagem e a página só o fazem quando o filtro depende delas.
        if ($filters->status === 'reversed' || ($filters->dateType === 'settled' && ($filters->from !== null || $filters->to !== null))) {
            $sums = $this->settled($context, $direction)->groupBy('part.installment_id')->addSelect('part.installment_id');
            $query->leftJoinSub($sums, 'settled', 'settled.installment_id', '=', 'installment.id');
        }
        // Contagem e totais na mesma passagem: a contagem inclui os cancelados, os valores não.
        $live = 'CASE WHEN entry.canceled_at IS NULL';
        $totals = (clone $query)->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM({$live} THEN installment.amount ELSE 0 END) as forecast")
            ->selectRaw("SUM({$live} THEN installment.settled_amount ELSE 0 END) as settled")
            ->selectRaw(
                "SUM({$live} AND installment.due_on < ? THEN installment.amount - installment.settled_amount ELSE 0 END) as overdue",
                [$context->today->toDateString()],
            )->first();
        $moved = $this->settled($context, $direction, totalsOnly: true)
            ->whereIn('part.installment_id', (clone $query)->whereNull('entry.canceled_at')->select('installment.id'))->first();

        // Primeiro só os números das parcelas da página; os detalhes vêm depois, para elas.
        $page = $query->orderBy('installment.due_on')->orderBy('installment.id')->select('installment.id')
            ->paginate($filters->perPage, total: (int) $totals?->total)->withQueryString();
        $ids = collect($page->items())->pluck('id');
        $page->setCollection($this->source()->whereIn('installment.id', $ids)
            ->orderBy('installment.due_on')->orderBy('installment.id')
            ->select([
                'installment.id', 'installment.entry_id', 'installment.sequence', 'installment.due_on',
                'installment.original_due_on', 'installment.amount', 'installment.settled_amount',
                'installment.description', 'installment.document_number as installment_document', 'entry.number',
                'entry.document_number', 'entry.issued_on', 'entry.competence', 'entry.canceled_at', 'entry.origin',
                'entry.version', 'entry.card_transaction_id', 'entry.last_sequence as installment_count', 'person.name as counterparty', 'method.name as method',
            ])
            ->selectRaw('CASE WHEN '.self::RESCHEDULED.' THEN 1 ELSE 0 END as rescheduled')
            ->selectRaw('CASE WHEN '.self::REFUNDED.' THEN 1 ELSE 0 END as refunded')
            ->selectRaw('CASE WHEN '.self::UNDONE.' THEN 1 ELSE 0 END as undone')->get());

        $sums = $this->settled($context, $direction)->whereIn('part.installment_id', $ids)->groupBy('part.installment_id')
            ->addSelect('part.installment_id')->get()->keyBy('installment_id');
        $today = $context->today->toDateString();
        $accounts = DB::table('financial_settlement_installments as part')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'part.settlement_id')
            ->join('financial_settlement_payments as payment', 'payment.settlement_id', '=', 'settlement.id')
            ->whereIn('part.installment_id', $ids)->whereRaw(self::CASH)
            ->whereNotExists(fn (Builder $reversal) => $reversal->from('financial_settlements as reversal')
                ->whereColumn('reversal.reverses_settlement_id', 'settlement.id'))
            ->distinct()->orderBy('payment.account_name')->get(['part.installment_id', 'settlement.id', 'payment.account_name'])
            ->groupBy('installment_id');

        $open = Money::of($totals?->forecast)->minus(Money::of($totals?->settled));
        $paid = Money::of($moved?->paid);

        /** @var LengthAwarePaginator<array-key,array<string,mixed>> $rows */
        $rows = $page->through(static function (\stdClass $row) use ($today, $accounts, $sums): array {
            $sum = $sums->get($row->id);
            $amount = Money::of($row->amount);
            $settled = Money::of($row->settled_amount);
            $balance = $amount->minus($settled);
            $used = $accounts->get($row->id, collect());

            return [
                'id' => $row->id, 'entry_id' => $row->entry_id, 'number' => $row->number, 'version' => $row->version,
                'sequence' => $row->sequence, 'count' => (int) $row->installment_count,
                'due_on' => substr((string) $row->due_on, 0, 10), 'issued_on' => substr((string) $row->issued_on, 0, 10),
                'competence' => Competence::text((int) $row->competence), 'counterparty' => $row->counterparty,
                'document' => $row->installment_document ?? $row->document_number, 'description' => $row->description,
                'method' => $row->method, 'origin' => $row->origin, 'amount' => $amount->decimal(),
                'balance' => $row->canceled_at === null ? $balance->decimal() : '0.00',
                'paid' => Money::of($sum?->paid)->decimal(), 'charges' => Money::of($sum?->charges)->decimal(),
                'discount' => Money::of($sum?->discount)->decimal(),
                'status' => self::status($row->canceled_at !== null, $amount, $settled),
                'overdue' => $row->canceled_at === null && $balance->isPositive()
                    && substr((string) $row->due_on, 0, 10) < $today,
                'rescheduled' => (bool) $row->rescheduled, 'refunded' => (bool) $row->refunded,
                'undone' => (bool) $row->undone,
                'withheld' => $row->canceled_at === null && $row->card_transaction_id !== null && $balance->isPositive(),
                'reversed' => (int) $sum?->reversals > 0,
                'last_on' => $sum?->last_on === null ? null : substr((string) $sum->last_on, 0, 10),
                'settlements' => $used->unique('id')->count(),
                'accounts' => $used->pluck('account_name')->filter()->unique()->implode(', '),
            ];
        });

        return [
            'rows' => $rows,
            'totals' => [
                'forecast' => Money::of($totals?->forecast)->decimal(), 'open' => $open->decimal(),
                'overdue' => Money::of($totals?->overdue)->decimal(), 'paid' => $paid->decimal(),
                'charges' => Money::of($moved?->charges)->decimal(), 'discount' => Money::of($moved?->discount)->decimal(),
                'total' => $paid->plus($open)->decimal(),
            ],
        ];
    }

    /** Situação única, calculada pelos valores. */
    public static function status(bool $canceled, Money $amount, Money $settled): string
    {
        return match (true) {
            $canceled => 'canceled',
            $settled->isZero() => 'open',
            $settled->cents >= $amount->cents => 'settled',
            default => 'partial',
        };
    }

    /** Soma das baixas, para quem chama agrupar por parcela. Nos totais, a última data e os estornos não entram. */
    private function settled(FinanceContext $context, EntryDirection $direction, bool $totalsOnly = false): Builder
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

    private function source(): Builder
    {
        return DB::table('financial_installments as installment')
            ->join('financial_entries as entry', 'entry.id', '=', 'installment.entry_id')
            ->leftJoin('customers', 'customers.id', '=', 'entry.customer_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'entry.supplier_id')
            ->join('people as person', fn ($join) => $join
                ->on('person.id', '=', DB::raw('COALESCE(customers.person_id, suppliers.person_id)')))
            ->leftJoin('payment_methods as method', 'method.id', '=', 'installment.payment_method_id');
    }

    private function filtered(FinanceContext $context, EntryDirection $direction, ListEntriesData $filters): Builder
    {
        $balance = 'installment.amount - installment.settled_amount';
        $needle = '%'.addcslashes($filters->search, '%_\\').'%';
        $digits = preg_replace('/\D/', '', $filters->search) ?? '';
        $dateColumn = ['due' => 'installment.due_on', 'issued' => 'entry.issued_on', 'settled' => 'settled.last_on'][$filters->dateType];

        return $this->source()
            ->where('installment.company_id', $context->companyId)->where('installment.direction', $direction->value)
            ->when($filters->search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereLike('person.name', $needle)->orWhereLike('entry.document_number', $needle)
                ->orWhereLike('installment.document_number', $needle)
                ->when(strlen($digits) >= 3, fn (Builder $document) => $document
                    ->orWhereLike('person.document', $digits.'%'))
                ->when(ctype_digit($filters->search), fn (Builder $number) => $number
                    ->orWhere('entry.number', (int) $filters->search))))
            ->when($filters->status === 'canceled', fn (Builder $query) => $query->whereNotNull('entry.canceled_at'))
            ->when(! in_array($filters->status, ['canceled', 'all'], true), fn (Builder $query) => $query
                ->whereNull('entry.canceled_at'))
            ->when(in_array($filters->status, ['', 'overdue'], true), fn (Builder $query) => $query->whereRaw($balance.' > 0'))
            ->when($filters->status === 'overdue', fn (Builder $query) => $query
                ->where('installment.due_on', '<', $context->today->toDateString()))
            ->when($filters->status === 'open', fn (Builder $query) => $query->where('installment.settled_amount', 0))
            ->when($filters->status === 'partial', fn (Builder $query) => $query
                ->where('installment.settled_amount', '>', 0)->whereRaw($balance.' > 0'))
            ->when($filters->status === 'settled', fn (Builder $query) => $query->whereRaw($balance.' = 0'))
            ->when($filters->status === 'reversed', fn (Builder $query) => $query->where('settled.reversals', '>', 0))
            ->when($filters->status === 'rescheduled', fn (Builder $query) => $query->whereRaw(self::RESCHEDULED))
            ->when($filters->status === 'refunded', fn (Builder $query) => $query->whereRaw(self::REFUNDED))
            ->when($filters->from !== null, fn (Builder $query) => $query->where($dateColumn, '>=', $filters->from?->toDateString()))
            ->when($filters->to !== null, fn (Builder $query) => $query->where($dateColumn, '<=', $filters->to?->toDateString()))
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
                ->where('financial_entry_lines.center_id', $filters->centerId)));
    }
}
