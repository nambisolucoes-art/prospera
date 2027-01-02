<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Finance\Domain\Contracts\InstallmentLockSource;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Support\Money;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Grava as parcelas de cobrança por ID e cuida da numeração (planos 004, seção 6.5, e 005, seção 6.4). Interna.
 */
final readonly class SyncInstallmentsAction
{
    /** @param iterable<InstallmentLockSource> $locks */
    public function __construct(#[Tag('finance.installment-lock')] private iterable $locks) {}

    /**
     * @param  list<array<string,mixed>>  $rows
     * @return array<string,int> Referência da ficha (ID ou chave) => ID gravado
     */
    public function execute(FinancialEntry $entry, array $rows, Money $net): array
    {
        $existing = DB::table('financial_installments')->where('entry_id', $entry->id)->get()->keyBy('id');
        $history = DB::table('financial_settlement_installments')->whereIn('installment_id', $existing->keys())
            ->distinct()->pluck('installment_id')
            ->merge(DB::table('financial_installment_reschedules')->whereIn('installment_id', $existing->keys())
                ->distinct()->pluck('installment_id'))
            ->merge(DB::table('financial_renegotiation_installments')->whereIn('installment_id', $existing->keys())
                ->distinct()->pluck('installment_id'))->map(intval(...))->all();
        $reasons = [];
        foreach ($this->locks as $source) {
            $reasons += $source->reasons(array_values(array_map(intval(...), $existing->keys()->all())));
        }
        $methods = DB::table('payment_methods')->where('account_id', $entry->account_id)
            ->whereIn('id', array_filter(array_column($rows, 'payment_method_id')))->get()->keyBy('id');

        $errors = [];
        $total = Money::zero();
        $seen = [];
        foreach ($rows as $index => $row) {
            $prefix = "installments.{$index}.";
            $current = isset($row['id']) ? $existing->get((int) $row['id']) : null;
            abort_if(isset($row['id']) && $current === null, 404);
            $amount = Money::of($row['amount']);
            $total = $total->plus($amount);
            if (! $amount->isPositive()) {
                $errors[$prefix.'amount'] = 'O valor da parcela precisa ser maior que zero.';
            }
            // Fatura paga com atraso: o título pode ser emitido depois do vencimento dela.
            $billed = $entry->origin === FinancialEntry::CARD_BILL
                && ($existing->isEmpty() || ($current !== null && (int) $current->id === $entry->billedInstallmentId()));
            if (! $billed && $row['due_on'] < $entry->issued_on->toDateString()) {
                $errors[$prefix.'due_on'] = 'O vencimento não pode ser anterior à emissão.';
            }
            $methodId = (int) ($row['payment_method_id'] ?? 0);
            if ($methodId !== 0 && $methodId !== (int) ($current->payment_method_id ?? 0)) {
                $method = $methods->get($methodId);
                $behavior = $method?->{$entry->direction->behaviorColumn()};
                if ($method === null || ! $method->active || $behavior === null
                    || $behavior === SettlementBehavior::Withheld->value) {
                    $errors[$prefix.'payment_method_id'] = 'Selecione uma forma ativa deste lado.';
                }
            }
            if ($current === null) {
                continue;
            }
            $seen[] = (int) $current->id;
            $changed = ! Money::of($current->amount)->minus($amount)->isZero()
                || $methodId !== (int) $current->payment_method_id
                || (string) ($row['document_number'] ?? '') !== (string) $current->document_number;
            if (substr((string) $current->due_on, 0, 10) !== $row['due_on']) {
                if (Money::of($current->renegotiated_amount)->isPositive()) {
                    $errors[$prefix.'due_on'] = 'Parcela renegociada não muda. Estorne a renegociação antes.';
                } elseif (Money::of($current->settled_amount)->cents >= Money::of($current->amount)->cents) {
                    $errors[$prefix.'due_on'] = 'Parcela quitada não muda de vencimento. Estorne a baixa antes.';
                } elseif (isset($reasons[(int) $current->id])) {
                    $errors[$prefix.'due_on'] = $reasons[(int) $current->id];
                }
            }
            if ($changed && Money::of($current->renegotiated_amount)->isPositive()) {
                $errors[$prefix.'amount'] = 'Parcela renegociada não muda. Estorne a renegociação antes.';
            } elseif ($changed && ! Money::of($current->settled_amount)->isZero()) {
                $errors[$prefix.'amount'] = 'Parcela com baixa não pode ser alterada. Estorne a baixa antes.';
            }
            if ($changed && isset($reasons[(int) $current->id])) {
                $errors[$prefix.'amount'] = $reasons[(int) $current->id];
            }
        }

        $removed = $existing->reject(fn ($row): bool => in_array((int) $row->id, $seen, true));
        foreach ($removed as $row) {
            if (in_array((int) $row->id, $history, true) || isset($reasons[(int) $row->id])) {
                $errors['installments'] = 'A parcela '.$row->sequence.' tem histórico e não pode ser removida.';
            }
        }
        if (! isset($errors['installments']) && $total->cents !== $net->cents) {
            $difference = $net->minus($total);
            $errors['installments'] = $difference->isPositive()
                ? 'Faltam '.$difference->formatted().' para fechar o valor do lançamento.'
                : 'As parcelas passam '.$difference->negated()->formatted().' do valor do lançamento.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        DB::table('financial_installments')->whereIn('id', $removed->keys())->delete();

        // Ordem por vencimento, com empate pela ordem da ficha. Congelada, a numeração só cresce.
        $order = array_keys($rows);
        usort($order, static fn (int $a, int $b): int => [$rows[$a]['due_on'], $a] <=> [$rows[$b]['due_on'], $b]);
        $next = 1 + ($entry->sequence_locked_at === null ? 0 : $entry->last_sequence);
        if ($entry->sequence_locked_at === null) {
            DB::table('financial_installments')->where('entry_id', $entry->id)->update(['sequence' => DB::raw('-sequence')]);
        }
        $map = [];
        foreach ($order as $index) {
            $row = $rows[$index];
            $values = [
                'amount' => Money::of($row['amount'])->decimal(), 'description' => $row['description'] ?? null,
                'document_number' => $row['document_number'] ?? null,
                'payment_method_id' => isset($row['payment_method_id']) ? (int) $row['payment_method_id'] : null,
            ];
            if (isset($row['id'])) {
                $id = (int) $row['id'];
                if ($entry->sequence_locked_at === null) {
                    $values['sequence'] = $next++;
                }
                DB::table('financial_installments')->where('id', $id)->update($values);
                $current = $existing->get($id);
                if (substr((string) $current->due_on, 0, 10) !== $row['due_on']) {
                    $this->moveDueDate($entry, $current, $values['amount'], $row['due_on']);
                }
            } else {
                $id = DB::table('financial_installments')->insertGetId([
                    ...$values, 'entry_id' => $entry->id, 'account_id' => $entry->account_id,
                    'company_id' => $entry->company_id, 'direction' => $entry->direction->value, 'sequence' => $next++, 'changed_at' => now(),
                    'due_on' => $row['due_on'], 'original_due_on' => $row['due_on'],
                ]);
            }
            $map[(string) ($row['id'] ?? $row['key'] ?? 'nova-'.$index)] = $id;
        }

        // Fica fora do salvamento do lançamento: numerar parcelas não é, por si, uma alteração do cabeçalho.
        DB::table('financial_entries')->where('id', $entry->id)->update(['last_sequence' => $next - 1]);
        $entry->last_sequence = $next - 1;
        $entry->syncOriginalAttribute('last_sequence');

        return $map;
    }

    /**
     * Só os vencimentos da ficha. O resto da parcela vale como está gravado.
     *
     * @param  list<array<string,mixed>>  $rows
     */
    public function dueDates(FinancialEntry $entry, array $rows): void
    {
        $due = array_column($rows, 'due_on', 'id');
        $saved = DB::table('financial_installments')->where('entry_id', $entry->id)->orderBy('sequence')->get();
        abort_if(array_diff(array_keys($due), $saved->pluck('id')->all()) !== [], 404);
        // A posição identifica o campo do erro, e por isso segue a da ficha.
        $order = array_flip(array_keys($due));
        $this->execute($entry, array_values($saved->sortBy(static fn (\stdClass $row): int => $order[$row->id] ?? PHP_INT_MAX)
            ->map(static fn (\stdClass $row): array => [
                'id' => $row->id, 'due_on' => $due[$row->id] ?? substr((string) $row->due_on, 0, 10), 'amount' => (string) $row->amount,
                'description' => $row->description, 'document_number' => $row->document_number, 'payment_method_id' => $row->payment_method_id,
            ])->all()), Money::sum($saved->map(static fn (\stdClass $row): Money => Money::of($row->amount))->all()));
    }

    /** A data editada vale na hora. A anterior fica no histórico da parcela, e a original nunca muda. */
    private function moveDueDate(FinancialEntry $entry, \stdClass $installment, string $amount, string $dueOn): void
    {
        DB::table('financial_installment_reschedules')->insert([
            'installment_id' => $installment->id, 'account_id' => $entry->account_id,
            'sequence' => 1 + (int) DB::table('financial_installment_reschedules')
                ->where('installment_id', $installment->id)->max('sequence'),
            'kind' => 'correction', 'previous_due_on' => substr((string) $installment->due_on, 0, 10), 'new_due_on' => $dueOn,
            'balance' => Money::of($amount)->minus(Money::of($installment->settled_amount))->decimal(),
            'reason' => 'Vencimento editado na ficha.', 'user_id' => Auth::id(), 'created_at' => now(),
            'last_settlement_id' => DB::table('financial_settlement_installments')->where('installment_id', $installment->id)->max('id'),
        ]);
        DB::table('financial_installments')->where('id', $installment->id)->update(['due_on' => $dueOn]);
    }
}
