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
    public function __construct(private EntryInstallmentSource $source) {}

    /** @return array{rows:LengthAwarePaginator<array-key,array<string,mixed>>,totals:array<string,string>} */
    public function execute(FinanceContext $context, EntryDirection $direction, ListEntriesData $filters): array
    {
        $query = $this->source->filtered($context, $direction, $filters);
        // Contagem e totais na mesma passagem: a contagem inclui os cancelados, os valores não.
        $live = 'CASE WHEN entry.canceled_at IS NULL';
        $totals = (clone $query)->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM({$live} THEN installment.amount - installment.renegotiated_amount ELSE 0 END) as forecast")
            ->selectRaw("SUM({$live} THEN installment.settled_amount ELSE 0 END) as settled")
            ->selectRaw(
                "SUM({$live} AND installment.due_on < ? THEN ".EntryInstallmentSource::BALANCE.' ELSE 0 END) as overdue',
                [$context->today->toDateString()],
            )->first();
        $moved = $this->source->settled($context, $direction, totalsOnly: true)
            ->whereIn('part.installment_id', (clone $query)->whereNull('entry.canceled_at')->select('installment.id'))->first();

        // Primeiro só os números das parcelas da página; os detalhes vêm depois, para elas.
        $page = self::recent($query)->select('installment.id')
            ->paginate($filters->perPage, total: (int) $totals?->total)->withQueryString();
        $ids = collect($page->items())->pluck('id');
        $page->setCollection(self::recent($this->source->source()->whereIn('installment.id', $ids))
            ->select([
                'installment.id', 'installment.entry_id', 'installment.sequence', 'installment.due_on',
                'installment.original_due_on', 'installment.amount', 'installment.settled_amount', 'installment.renegotiated_amount',
                'installment.description', 'installment.document_number as installment_document', 'entry.number',
                'installment.changed_at', 'entry.description as title', 'entry.document_number', 'entry.issued_on', 'entry.competence', 'entry.canceled_at', 'entry.origin',
                'entry.version', 'entry.card_transaction_id', 'entry.last_sequence as installment_count', 'person.name as counterparty', 'method.name as method',
            ])
            ->selectRaw('CASE WHEN '.EntryInstallmentSource::RENEGOTIABLE.' THEN 1 ELSE 0 END as renegotiable, '
                .EntryInstallmentSource::DEAL.' as deal_id')
            ->selectRaw('CASE WHEN '.EntryInstallmentSource::REFUNDED.' THEN 1 ELSE 0 END as refunded')
            ->selectRaw('CASE WHEN '.EntryInstallmentSource::UNDONE.' THEN 1 ELSE 0 END as undone')->get());

        $titles = EntryInstallmentSource::itemTitles($page->getCollection()->whereNull('title')->pluck('entry_id'));
        $sums = $this->source->settled($context, $direction)->whereIn('part.installment_id', $ids)->groupBy('part.installment_id')
            ->addSelect('part.installment_id')->get()->keyBy('installment_id');
        $today = $context->today->toDateString();
        $accounts = DB::table('financial_settlement_installments as part')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'part.settlement_id')
            ->join('financial_settlement_payments as payment', 'payment.settlement_id', '=', 'settlement.id')
            ->whereIn('part.installment_id', $ids)->whereRaw(EntryInstallmentSource::CASH)
            ->whereNotExists(fn (Builder $reversal) => $reversal->from('financial_settlements as reversal')
                ->whereColumn('reversal.reverses_settlement_id', 'settlement.id'))
            ->distinct()->orderBy('payment.account_name')->get(['part.installment_id', 'settlement.id', 'payment.account_name'])
            ->groupBy('installment_id');

        $open = Money::of($totals?->forecast)->minus(Money::of($totals?->settled));
        $paid = Money::of($moved?->paid);

        /** @var LengthAwarePaginator<array-key,array<string,mixed>> $rows */
        $rows = $page->through(static function (\stdClass $row) use ($today, $accounts, $sums, $titles): array {
            $sum = $sums->get($row->id);
            $amount = Money::of($row->amount);
            $settled = Money::of($row->settled_amount);
            $renegotiated = Money::of($row->renegotiated_amount);
            $balance = $amount->minus($settled)->minus($renegotiated);
            $used = $accounts->get($row->id, collect());

            return [
                'title' => $row->title ?? $titles->get($row->entry_id, ''), 'changed_at' => substr((string) $row->changed_at, 0, 19),
                'id' => $row->id, 'entry_id' => $row->entry_id, 'number' => $row->number, 'version' => $row->version,
                'sequence' => $row->sequence, 'count' => (int) $row->installment_count,
                'due_on' => substr((string) $row->due_on, 0, 10), 'issued_on' => substr((string) $row->issued_on, 0, 10),
                'competence' => Competence::text((int) $row->competence), 'counterparty' => $row->counterparty,
                'document' => $row->installment_document ?? $row->document_number, 'description' => $row->description,
                'method' => $row->method, 'origin' => $row->origin, 'amount' => $amount->decimal(),
                'balance' => $row->canceled_at === null ? $balance->decimal() : '0.00',
                'paid' => Money::of($sum?->paid)->decimal(), 'charges' => Money::of($sum?->charges)->decimal(),
                'discount' => Money::of($sum?->discount)->decimal(),
                'status' => self::status($row->canceled_at !== null, $amount, $settled, $renegotiated),
                'overdue' => $row->canceled_at === null && $balance->isPositive()
                    && substr((string) $row->due_on, 0, 10) < $today,
                'renegotiated' => $renegotiated->decimal(), 'renegotiable' => (bool) $row->renegotiable, 'deal_id' => $row->deal_id === null ? null : (int) $row->deal_id, 'refunded' => (bool) $row->refunded,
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

    /** O que mudou por último vem primeiro. As parcelas alteradas juntas ficam em sequência. */
    private static function recent(Builder $query): Builder
    {
        return $query->orderByDesc('installment.changed_at')->orderByDesc('installment.entry_id')->orderBy('installment.sequence');
    }

    /** Situação única, calculada pelos valores. */
    public static function status(bool $canceled, Money $amount, Money $settled, Money $renegotiated): string
    {
        return match (true) {
            $canceled => 'canceled',
            $renegotiated->isPositive() && $settled->plus($renegotiated)->cents >= $amount->cents => 'renegotiated',
            $settled->isZero() => 'open',
            $settled->cents >= $amount->cents => 'settled',
            default => 'partial',
        };
    }
}
