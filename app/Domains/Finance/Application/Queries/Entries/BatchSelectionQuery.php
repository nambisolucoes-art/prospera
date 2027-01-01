<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Domains\Finance\Application\Actions\Settlements\UndoSettlementAction;
use App\Domains\Finance\Application\Data\Settlements\SettleBatchData;
use App\Domains\Finance\Application\Queries\FinancialPeriodQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Parcelas marcadas na listagem, lidas de novo no servidor, na ordem em que foram marcadas. */
final readonly class BatchSelectionQuery
{
    public function __construct(
        private EntryInstallmentSource $source,
        private FinancialPeriodQuery $period,
        private UndoSettlementAction $undo,
        private RefundableAmountQuery $refundable,
    ) {}

    /** @return list<int> */
    public static function ids(string $value): array
    {
        $ids = array_values(array_unique(array_map(intval(...), array_filter(explode(',', $value), ctype_digit(...)))));
        if ($ids === [] || count($ids) > SettleBatchData::LIMIT) {
            throw ValidationException::withMessages(['parcelas' => 'Selecione de 1 a '.SettleBatchData::LIMIT.' parcelas.']);
        }

        return $ids;
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string,mixed>>
     */
    public function installments(FinanceContext $context, EntryDirection $direction, array $ids): array
    {
        $rows = $this->source->source()->where('installment.company_id', $context->companyId)
            ->where('installment.direction', $direction->value)->whereIn('installment.id', $ids)->get([
                'installment.id', 'installment.entry_id', 'installment.sequence', 'installment.due_on', 'installment.amount',
                'installment.settled_amount', 'installment.renegotiated_amount', 'entry.number', 'entry.last_sequence', 'entry.canceled_at',
                'entry.description as title', 'person.name as counterparty', 'person.document',
            ])->keyBy('id');
        abort_if($rows->count() !== count($ids), 404);
        $titles = EntryInstallmentSource::itemTitles($rows->whereNull('title')->pluck('entry_id'));

        return array_map(static function (int $id) use ($rows, $titles, $context): array {
            $row = $rows->get($id) ?? abort(404);
            $settled = Money::of($row->settled_amount);
            $balance = $row->canceled_at !== null ? Money::zero()
                : Money::of($row->amount)->minus($settled)->minus(Money::of($row->renegotiated_amount));
            $due = substr((string) $row->due_on, 0, 10);

            return [
                'id' => $id, 'entry_id' => $row->entry_id, 'number' => $row->number, 'sequence' => $row->sequence, 'count' => $row->last_sequence,
                'title' => $row->title ?? $titles->get($row->entry_id, ''), 'counterparty' => $row->counterparty,
                'document' => SearchCounterpartiesQuery::mask($row->document), 'due_on' => $due,
                'overdue' => $balance->isPositive() && $due < $context->today->toDateString(),
                'amount' => Money::of($row->amount)->decimal(), 'settled' => $settled->decimal(), 'balance' => $balance->decimal(),
            ];
        }, $ids);
    }

    /**
     * Baixas em vigor das parcelas marcadas, com as outras parcelas que cada uma cobre e o que impede o estorno.
     *
     * @param  list<int>  $ids
     * @return list<array<string,mixed>>
     */
    public function settlements(FinanceContext $context, EntryDirection $direction, array $ids): array
    {
        $rows = DB::table('financial_settlements as settlement')
            ->join('financial_operations as operation', 'operation.id', '=', 'settlement.operation_id')
            ->where('settlement.company_id', $context->companyId)->where('settlement.direction', $direction->value)
            ->where('settlement.purpose', 'settlement')
            ->whereIn('settlement.id', DB::table('financial_settlement_installments')->whereIn('installment_id', $ids)->select('settlement_id'))
            ->whereNotExists(fn ($query) => $query->from('financial_settlements as reversal')
                ->whereColumn('reversal.reverses_settlement_id', 'settlement.id'))
            ->orderBy('settlement.effective_on')->orderBy('settlement.id')
            ->get(['settlement.id', 'settlement.entry_id', 'settlement.operation_id', 'settlement.effective_on', 'operation.number']);
        /** @var Collection<int,Collection<int,\stdClass>> $parts */
        $parts = DB::table('financial_settlement_installments as part')
            ->join('financial_installments as installment', 'installment.id', '=', 'part.installment_id')
            ->whereIn('part.settlement_id', $rows->pluck('id'))->orderBy('installment.sequence')
            ->get(['part.settlement_id', 'part.installment_id', 'installment.sequence', 'part.principal', 'part.discount'])->groupBy('settlement_id');
        $payments = DB::table('financial_settlement_payments')->whereIn('settlement_id', $rows->pluck('id'))->orderBy('position')
            ->get(['settlement_id', 'method_name', 'amount'])->groupBy('settlement_id');
        $entries = FinancialEntry::query()->whereIn('id', $rows->pluck('entry_id')->unique())->get()->keyBy('id');
        $names = collect($this->installments($context, $direction, $ids))->keyBy('entry_id');

        return array_values($rows->map(function (\stdClass $row) use ($parts, $payments, $entries, $names, $ids, $context): array {
            $own = $parts->get($row->id, collect());
            $paid = $payments->get($row->id, collect());
            $entry = $entries->get($row->entry_id) ?? abort(404);

            return [
                'operation_id' => $row->operation_id, 'number' => $row->number, 'entry_id' => $row->entry_id, 'entry_number' => $entry->number,
                'title' => $names[$row->entry_id]['title'], 'counterparty' => $names[$row->entry_id]['counterparty'],
                'effective_on' => substr((string) $row->effective_on, 0, 10), 'methods' => $paid->pluck('method_name')->unique()->implode(', '),
                'total' => Money::sum($paid->map(static fn (\stdClass $payment): Money => Money::of($payment->amount))->all())->decimal(),
                'sequences' => $own->whereIn('installment_id', $ids)->pluck('sequence')->all(),
                'others' => $own->whereNotIn('installment_id', $ids)->pluck('sequence')->all(), 'count' => $entry->last_sequence,
                'block' => $this->block($context, $entry, $row, $own),
            ];
        })->all());
    }

    /** @param Collection<int,\stdClass> $parts */
    private function block(FinanceContext $context, FinancialEntry $entry, \stdClass $settlement, Collection $parts): ?string
    {
        $closed = $this->period->lockOver($context, CarbonImmutable::parse((string) $settlement->effective_on));
        if ($closed !== null) {
            return 'O financeiro está bloqueado até '.$closed->format('d/m/Y').'.';
        }
        try {
            $this->undo->ensureReversible($entry, (int) $settlement->id);
        } catch (ValidationException $exception) {
            return $exception->getMessage();
        }
        $cash = Money::sum($parts->map(static fn (\stdClass $part): Money => Money::of($part->principal)->minus(Money::of($part->discount)))->all());

        return $entry->origin !== 'refund' && $this->refundable->total($entry->id)->cents < $cash->cents
            ? 'Há devolução sobre este valor. Estorne a devolução antes.' : null;
    }
}
