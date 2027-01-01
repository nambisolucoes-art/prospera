<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Domains\Finance\Domain\Contracts\InstallmentLockSource;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Support\Money;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** O que pode ser renegociado, o que impede o estorno e a cadeia de renegociações de um título (plano 005, seção 6.8). */
final readonly class EntryRenegotiationQuery
{
    public const ORIGINS = ['manual', 'freight', FinancialEntry::RENEGOTIATED];

    /** @param iterable<InstallmentLockSource> $locks */
    public function __construct(#[Tag('finance.installment-lock')] private iterable $locks, private InstallmentReductionsQuery $reductions) {}

    /**
     * Recusa o que não tem dívida a renegociar. A mesma regra abre a tela e grava.
     *
     * @param  list<int>  $installmentIds
     * @return Collection<int,\stdClass> As parcelas escolhidas, com `balance` em Money
     */
    public function ensureRenegotiable(FinancialEntry $entry, array $installmentIds): Collection
    {
        $entry->ensureActive();
        if (! in_array($entry->origin, self::ORIGINS, true)) {
            throw ValidationException::withMessages(['_form' => 'Devolução e taxa de cartão não são renegociadas.']);
        }
        $chosen = DB::table('financial_installments')->where('entry_id', $entry->id)->whereIn('id', $installmentIds)->orderBy('sequence')->get();
        abort_if($chosen->isEmpty() || $chosen->count() !== count($installmentIds), 404);
        $entry->ensureInstallmentsFree($installmentIds);
        foreach ($chosen as $row) {
            $row->balance = Money::of($row->amount)->minus(Money::of($row->settled_amount));
            if (! $row->balance->isPositive()) {
                throw ValidationException::withMessages(['_form' => "A parcela {$row->sequence} não tem saldo a renegociar."]);
            }
        }
        $reason = $this->lockReason($installmentIds);
        if ($reason !== null) {
            throw ValidationException::withMessages(['_form' => $reason]);
        }

        return $chosen;
    }

    /**
     * Menor data aceita: a emissão do original ou a última baixa que ainda vale nas parcelas escolhidas.
     *
     * @param  list<int>  $installmentIds
     */
    public function notBefore(FinancialEntry $entry, array $installmentIds): string
    {
        $last = DB::table('financial_settlements as settlement')->where('settlement.entry_id', $entry->id)
            ->whereExists(fn ($query) => $query->from('financial_settlement_installments as part')
                ->whereColumn('part.settlement_id', 'settlement.id')->whereIn('part.installment_id', $installmentIds))
            ->whereNull('settlement.reverses_settlement_id')
            ->whereNotExists(fn ($query) => $query->from('financial_settlements as reversal')
                ->whereColumn('reversal.reverses_settlement_id', 'settlement.id'))->max('settlement.effective_on');

        return max($entry->issued_on->toDateString(), substr((string) $last, 0, 10));
    }

    /** O que precisa ser desfeito no título gerado antes de estornar a renegociação. */
    public function impediment(FinancialEntry $generated): ?string
    {
        $subject = "O lançamento {$generated->number}";
        $settled = $generated->direction === EntryDirection::Receivable ? 'recebimento' : 'pagamento';
        $into = $generated->renegotiatedInto();

        return match (true) {
            $into !== null => "{$subject} já foi renegociado no lançamento {$into}. Estorne essa renegociação antes.",
            $generated->hasStandingRefund() => "{$subject} tem devolução registrada. Estorne a devolução antes.",
            $generated->hasSettledAmount() => "{$subject} tem {$settled} registrado. Estorne o {$settled} antes.",
            default => $this->lockReason(DB::table('financial_installments')->where('entry_id', $generated->id)
                ->pluck('id')->map(intval(...))->all()),
        };
    }

    /**
     * Da primeira à última renegociação da mesma dívida, com as estornadas.
     *
     * @return list<array<string,mixed>>
     */
    public function chain(FinancialEntry $entry): array
    {
        $ids = [];
        $entries = [$entry->id];
        do {
            $rows = DB::table('financial_renegotiations')->where('company_id', $entry->company_id)
                ->where(fn ($query) => $query->whereIn('original_entry_id', $entries)->orWhereIn('generated_entry_id', $entries))
                ->whereNotIn('id', $ids)->get(['id', 'original_entry_id', 'generated_entry_id']);
            $ids = [...$ids, ...$rows->pluck('id')->all()];
            $entries = [...$rows->pluck('original_entry_id')->all(), ...$rows->pluck('generated_entry_id')->all()];
        } while ($entries !== []);
        if ($ids === []) {
            return [];
        }

        $rows = DB::table('financial_renegotiations as renegotiation')->join('users', 'users.id', '=', 'renegotiation.user_id')
            ->leftJoin('users as undoer', 'undoer.id', '=', 'renegotiation.undone_by')
            ->whereIn('renegotiation.id', $ids)->orderBy('renegotiation.id')
            ->get(['renegotiation.*', 'users.name as user', 'undoer.name as undone_by_name']);
        $parts = DB::table('financial_renegotiation_installments')->whereIn('renegotiation_id', $ids)->orderBy('sequence')->get()
            ->groupBy('renegotiation_id');
        $titles = FinancialEntry::query()->whereIn('id', $rows->pluck('original_entry_id')->merge($rows->pluck('generated_entry_id')))
            ->get()->keyBy('id');
        $installments = DB::table('financial_installments')->whereIn('entry_id', $titles->keys())->groupBy('entry_id')
            ->selectRaw('entry_id, MIN(id) as first')->pluck('first', 'entry_id');
        $reductions = $this->reductions->execute(DB::table('financial_installments')
            ->whereIn('entry_id', $rows->pluck('original_entry_id'))->pluck('id'));
        $owners = DB::table('financial_installments')->whereIn('id', $reductions->keys())->pluck('entry_id', 'id');
        $title = static fn (int $id): array => [
            'id' => $id, 'number' => $titles->get($id)?->number, 'version' => $titles->get($id)?->version,
            'net' => Money::of($titles->get($id)?->net_amount)->decimal(), 'installment_id' => $installments->get($id),
        ];

        return array_values($rows->map(fn (\stdClass $row): array => [
            'id' => $row->id, 'original' => $title((int) $row->original_entry_id), 'generated' => $title((int) $row->generated_entry_id),
            'on' => substr((string) $row->renegotiated_on, 0, 10), 'reason' => $row->reason, 'user' => $row->user, 'at' => $row->created_at,
            // O que já estava quitado no dia do acordo: dinheiro de um lado, desconto e abatimento do outro.
            'settled' => Money::of($row->settled_amount)->minus($reduced = Money::sum($reductions
                ->filter(static fn ($parts, $id): bool => (int) $owners->get($id) === (int) $row->original_entry_id)
                ->map(static fn (Collection $parts): Money => InstallmentReductionsQuery::total($parts, (int) $row->submission_id))->all()))->decimal(),
            'reduced' => $reduced->decimal(), 'carried' => Money::of($row->carried_amount)->decimal(),
            'correction' => Money::of($row->correction_amount)->decimal(), 'correction_percent' => $row->correction_percent === null ? null : Money::of($row->correction_percent)->decimal(),
            'interest' => Money::of($row->interest_amount)->decimal(), 'fine' => Money::of($row->fine_amount)->decimal(),
            'discount' => Money::of($row->discount_amount)->decimal(), 'discount_percent' => $row->discount_percent === null ? null : Money::of($row->discount_percent)->decimal(),
            'items' => Money::of($row->items_amount)->decimal(), 'total' => Money::of($row->total_amount)->decimal(),
            'installments' => $parts->get($row->id, collect())->map(fn (\stdClass $part): array => [
                'id' => $part->id, 'installment_id' => $part->installment_id, 'sequence' => $part->sequence, 'due_on' => substr((string) $part->due_on, 0, 10),
                'amount' => Money::of($part->amount)->decimal(),
                'settled' => Money::of($part->settled_amount)->minus($less = InstallmentReductionsQuery::total($reductions->get($part->installment_id), (int) $row->submission_id))->decimal(),
                'reduced' => $less->decimal(), 'carried' => Money::of($part->carried_amount)->decimal(),
            ])->all(),
            'undone' => $row->undone_at === null ? null : [
                'at' => $row->undone_at, 'by' => $row->undone_by_name, 'reason' => $row->undo_reason,
            ],
            'impediment' => $row->undone_at !== null || ! $titles->has($row->generated_entry_id) ? null
                : $this->impediment($titles->get($row->generated_entry_id)),
        ])->all());
    }

    /** @param array<array-key,int> $installmentIds */
    private function lockReason(array $installmentIds): ?string
    {
        foreach ($this->locks as $source) {
            foreach ($source->reasons(array_values($installmentIds)) as $reason) {
                return $reason;
            }
        }

        return null;
    }
}
