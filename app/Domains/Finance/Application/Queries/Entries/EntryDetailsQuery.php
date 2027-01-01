<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Domains\Finance\Application\Queries\Attachments\ListAttachmentsQuery;
use App\Domains\Finance\Application\Queries\Cards\CardRefundQuery;
use App\Domains\Finance\Application\Queries\Cards\CardSaleDetailsQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporatePurchaseDetailsQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateRefundQuery;
use App\Domains\Finance\Application\Queries\FinancialPeriodQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\Competence;
use App\Domains\Finance\Domain\ValueObjects\EntryLine;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Ficha completa: itens, parcelas, baixas com os retratos da época e lançamentos ligados. */
final readonly class EntryDetailsQuery
{
    public function __construct(
        private RefundableAmountQuery $refundable,
        private CardSaleDetailsQuery $cards,
        private CardRefundQuery $cardRefunds,
        private CorporatePurchaseDetailsQuery $corporate,
        private CorporateRefundQuery $corporateRefunds,
        private ListAttachmentsQuery $attachments,
        private EntryRenegotiationQuery $renegotiation,
        private FinancialPeriodQuery $period,
        private InstallmentReductionsQuery $reductions,
    ) {}

    /** @return array<string,mixed> */
    public function execute(FinanceContext $context, EntryDirection $direction, int $id): array
    {
        $entry = FinancialEntry::query()->where('company_id', $context->companyId)->where('direction', $direction)
            ->findOrFail($id);
        $table = $entry->customer_id !== null ? 'customers' : 'suppliers';
        $person = DB::table($table)->join('people', 'people.id', '=', $table.'.person_id')
            ->where($table.'.id', $entry->counterpartyId())->first(['people.name', 'people.document', $table.'.active']);
        $installments = $this->installments($entry, $context->today->toDateString());
        $settledAll = collect($installments)->every(static fn (array $row): bool => $row['status'] === 'settled');
        $renegotiated = collect($installments)->contains(static fn (array $row): bool => $row['status'] === 'renegotiated');
        $pending = collect($installments)->contains(static fn (array $row): bool => $row['balance'] !== '0.00');
        $settledAny = collect($installments)->contains(static fn (array $row): bool => $row['settled'] !== '0.00');

        return [
            'id' => $entry->id, 'number' => $entry->number, 'version' => $entry->version, 'origin' => $entry->origin, 'direction' => $entry->direction->value,
            'counterparty' => [
                'value' => (string) $entry->counterpartyId(), 'label' => $person?->name,
                'document' => SearchCounterpartiesQuery::mask($person?->document), 'active' => (bool) $person?->active,
            ],
            'description' => $entry->description, 'document_number' => $entry->document_number, 'issued_on' => $entry->issued_on->toDateString(),
            'competence' => Competence::text($entry->competence), 'notes' => $entry->notes,
            'gross' => $entry->gross_amount, 'discount' => $entry->discount_amount, 'charges' => $entry->charges_amount,
            'net' => $entry->net_amount, 'modes' => $entry->charge_modes, 'freight_mode' => $entry->freight_mode,
            'freight_treatment' => $entry->freight_treatment, 'freight_included' => $entry->freight_included,
            'status' => match (true) {
                $entry->canceled_at !== null => 'canceled', $renegotiated && ! $pending => 'renegotiated', $settledAll => 'settled', $settledAny => 'partial', default => 'open',
            },
            'canceled' => $entry->canceled_at === null ? null : [
                'at' => $entry->canceled_at->toIso8601ZuluString(), 'reason' => $entry->cancel_reason,
                'by' => DB::table('users')->where('id', $entry->canceled_by)->value('name'),
            ],
            // Com baixa ou devolução, itens e valores só se consultam.
            'locked' => $entry->canceled_at !== null || $settledAny || $renegotiated || $entry->hasStandingRefund()
                || in_array($entry->origin, ['refund', 'card_fee', FinancialEntry::RENEGOTIATED], true),
            // Com devolução valendo, nem parcelas nem itens mudam, mesmo que o saldo tenha voltado inteiro.
            'refunded' => $entry->hasStandingRefund(), 'refundable' => $this->refundable->total($entry->id)->decimal(),
            'renegotiated' => $renegotiated,
            // Emissão em período fechado: só vencimento e observações mudam.
            'closed_through' => $this->period->lockOver($context, $entry->issued_on)?->toDateString(),
            'counterparty_locked' => $entry->hasSettlementHistory() || $entry->hasRenegotiationHistory(),
            'last_sequence' => $entry->last_sequence, 'numbering_locked' => $entry->sequence_locked_at !== null,
            'items' => $this->items($entry), 'installments' => $installments, 'settlements' => $this->settlements($context, $entry),
            'renegotiations' => $this->renegotiation->chain($entry), 'related' => $this->related($entry), 'attachments' => $this->attachments->execute($entry->id),
            // Parte desta devolução que ainda depende do depósito da operadora.
            'withheld_by' => $entry->card_transaction_id === null ? null
                : DB::table('card_transactions')->where('id', $entry->card_transaction_id)->value('terminal_name'),
            'card_sales' => $entry->direction === EntryDirection::Receivable && $entry->canceled_at === null
                ? $this->cardRefunds->options($entry->id) : [],
            'corporate_purchases' => $entry->direction === EntryDirection::Payable && $entry->canceled_at === null
                ? $this->corporateRefunds->options($context, $entry->id) : [],
        ];
    }

    /** @return list<array<string,mixed>> */
    private function items(FinancialEntry $entry): array
    {
        $lines = DB::table('financial_entry_lines')->where('entry_id', $entry->id)->orderBy('id')->get()->groupBy('entry_item_id');
        $sellers = DB::table('employees')->join('people', 'people.id', '=', 'employees.person_id')
            ->where('employees.company_id', $entry->company_id)->pluck('people.name', 'employees.id');
        $apportioned = DB::table('financial_settlement_apportionments')
            ->whereIn('entry_item_id', $lines->keys())->distinct()->pluck('entry_item_id')
            ->merge(DB::table('financial_renegotiation_apportionments')->whereIn('entry_item_id', $lines->keys())->distinct()->pluck('entry_item_id'))->flip();

        return array_values(DB::table('financial_entry_items')->where('entry_id', $entry->id)->orderBy('position')->get()
            ->map(static function (\stdClass $item) use ($lines, $sellers, $apportioned): array {
                /** @var Collection<int,\stdClass> $own */
                $own = $lines->get($item->id, collect());
                $sum = static fn (string $type): string => Money::sum($own->where('type', $type)
                    ->map(static fn (\stdClass $line): Money => Money::of($line->net_amount))->all())->decimal();

                return [
                    'id' => $item->id, 'nature' => $item->nature, 'charges' => $item->charges_amount, 'item_id' => (string) $item->item_id, 'description' => $item->description,
                    'unit' => $item->unit_label, 'document_number' => $item->document_number, 'complement' => $item->complement,
                    'seller_id' => $item->seller_id === null ? null : (string) $item->seller_id,
                    'seller' => $sellers->get($item->seller_id), 'quantity' => rtrim(rtrim((string) $item->quantity, '0'), '.'),
                    'unit_price' => Money::of($item->unit_price)->decimal(), 'gross' => $item->gross_amount,
                    'discount' => $item->discount_amount, 'net' => $item->net_amount, 'freight' => $sum('freight'),
                    'other_costs' => $sum('other_costs'), 'other_expenses' => $sum('other_expenses'),
                    'correction' => $sum(EntryLine::CORRECTION), 'interest' => $sum(EntryLine::INTEREST), 'fine' => $sum(EntryLine::FINE),
                    'plan_id' => $item->plan_id, 'plan' => $item->plan_id === null ? null : $item->plan_code.' '.$item->plan_name,
                    'removable' => ! $apportioned->has($item->id),
                    'allocation' => $own->where('type', EntryLine::ITEM)->whereNotNull('center_id')
                        ->map(static fn (\stdClass $line): array => [
                            'center_id' => (string) $line->center_id, 'percent' => Money::cents((int) $line->basis_points)->decimal(),
                            'center' => $line->center_code.' '.$line->center_name, 'amount' => $line->net_amount,
                        ])->values()->all(),
                ];
            })->all());
    }

    /** @return list<array<string,mixed>> */
    private function installments(FinancialEntry $entry, string $today): array
    {
        $rows = DB::table('financial_installments as installment')
            ->leftJoin('payment_methods as method', 'method.id', '=', 'installment.payment_method_id')
            ->where('installment.entry_id', $entry->id)->orderBy('installment.sequence')
            ->get(['installment.*', 'method.name as method']);
        $history = DB::table('financial_settlement_installments')->whereIn('installment_id', $rows->pluck('id'))->distinct()->pluck('installment_id')
            ->merge(DB::table('financial_renegotiation_installments')->whereIn('installment_id', $rows->pluck('id'))->distinct()->pluck('installment_id'))->flip();

        $changes = DB::table('financial_installment_reschedules as change')->join('users', 'users.id', '=', 'change.user_id')
            ->whereIn('change.installment_id', $rows->pluck('id'))->orderBy('change.sequence')
            ->get(['change.*', 'users.name as user'])->groupBy('installment_id');
        $refundable = $this->refundable->installments($entry->id);
        $reductions = $this->reductions->execute($rows->pluck('id'));

        return array_values($rows->map(static function (\stdClass $row) use ($entry, $today, $history, $changes, $refundable, $reductions): array {
            $amount = Money::of($row->amount);
            $settled = Money::of($row->settled_amount);
            $renegotiated = Money::of($row->renegotiated_amount);
            $status = ListEntriesQuery::status($entry->canceled_at !== null, $amount, $settled, $renegotiated);
            $due = substr((string) $row->due_on, 0, 10);

            return [
                'id' => $row->id, 'sequence' => $row->sequence, 'due_on' => $due,
                'original_due_on' => substr((string) $row->original_due_on, 0, 10), 'amount' => $amount->decimal(),
                'reduced' => InstallmentReductionsQuery::total($reductions->get($row->id))->decimal(),
                'settled' => $settled->decimal(), 'renegotiated' => $renegotiated->decimal(),
                'balance' => $amount->minus($settled)->minus($renegotiated)->decimal(),
                'description' => $row->description, 'document_number' => $row->document_number,
                'payment_method_id' => $row->payment_method_id === null ? null : (string) $row->payment_method_id,
                'method' => $row->method, 'status' => $status, 'has_history' => $history->has($row->id),
                'refundable' => ($refundable[$row->id] ?? Money::zero())->decimal(),
                'changes' => self::changes($changes->get($row->id, collect())),
                'overdue' => in_array($status, ['open', 'partial'], true) && $due < $today,
            ];
        })->all());
    }

    /**
     * @param  Collection<int,\stdClass>  $rows
     * @return list<array<string,mixed>>
     */
    private static function changes(Collection $rows): array
    {
        $undone = $rows->pluck('undoes_id')->filter();

        return array_values($rows->map(static fn (\stdClass $row): array => [
            'id' => $row->id, 'kind' => $row->kind, 'from' => substr((string) $row->previous_due_on, 0, 10),
            'to' => substr((string) $row->new_due_on, 0, 10), 'balance' => $row->balance, 'reason' => $row->reason,
            'user' => $row->user, 'at' => $row->created_at, 'undone' => $undone->contains($row->id),
        ])->all());
    }

    /** @return list<array<string,mixed>> */
    private function settlements(FinanceContext $context, FinancialEntry $entry): array
    {
        $owners = DB::table('financial_entries')->where('refund_of_entry_id', $entry->id)->pluck('id')->push($entry->id);
        $rows = DB::table('financial_settlements as settlement')->whereIn('settlement.entry_id', $owners)
            ->join('financial_operations as operation', 'operation.id', '=', 'settlement.operation_id')
            ->join('users', 'users.id', '=', 'operation.user_id')
            ->leftJoin('financial_settlements as reversal', 'reversal.reverses_settlement_id', '=', 'settlement.id')
            ->leftJoin('financial_operations as undo', 'undo.id', '=', 'reversal.operation_id')
            ->leftJoin('users as undoer', 'undoer.id', '=', 'undo.user_id')
            ->leftJoin('financial_operations as replaced', 'replaced.id', '=', 'operation.replaces_operation_id')
            ->leftJoin('financial_operations as replacement', 'replacement.replaces_operation_id', '=', 'operation.id')
            ->join('financial_entries as owner', 'owner.id', '=', 'settlement.entry_id')
            // A devolução aparece na ficha do título. O abatimento sai na mesma linha dela, sem repetir.
            // O que foi pago ou descontado depois fica na ficha da própria devolução.
            ->where(fn ($query) => $query->where(fn ($refund) => $refund->where('owner.refund_of_entry_id', $entry->id)
                ->where('operation.kind', 'refund'))->orWhere(fn ($own) => $own
                ->where('settlement.entry_id', $entry->id)->where('settlement.purpose', '<>', 'abatement')))
            ->whereNull('settlement.reverses_settlement_id')
            ->orderBy('settlement.effective_on')->orderBy('settlement.id')
            ->get([
                'settlement.*', 'owner.number as entry_number', 'owner.refund_scope', 'operation.number', 'operation.kind', 'operation.created_at as registered_at', 'users.name as user',
                'undo.number as undo_number', 'undo.reason as undo_reason', 'undo.created_at as undone_at',
                'undoer.name as undone_by', 'replaced.number as replaces', 'replacement.number as replaced_by',
            ]);
        $ids = $rows->pluck('id');
        $parts = DB::table('financial_settlement_installments as part')
            ->join('financial_installments as installment', 'installment.id', '=', 'part.installment_id')
            ->whereIn('part.settlement_id', $ids)->orderBy('installment.sequence')
            ->get(['part.*', 'installment.sequence'])->groupBy('settlement_id');
        $payments = DB::table('financial_settlement_payments')->whereIn('settlement_id', $ids)->orderBy('position')
            ->get()->groupBy('settlement_id');

        $withheld = CardRefundQuery::withheld(canceled: true)->where(fn ($query) => $query->where('refund.refund_of_entry_id', $entry->id)
            ->orWhere('refund.id', $entry->id))->get()->keyBy('id');
        $cards = $this->cards->execute($payments->flatten(1)->pluck('id'));
        $purchases = $this->corporate->execute($context, $payments->flatten(1)->pluck('id'));
        $movements = DB::table('financial_movements as movement')
            ->join('financial_accounts as account', 'account.id', '=', 'movement.financial_account_id')
            ->whereIn('movement.operation_id', $rows->pluck('operation_id'))->orderBy('movement.position')
            ->get(['movement.id', 'movement.operation_id', 'movement.financial_account_id', 'movement.amount', 'account.name'])
            ->groupBy('operation_id');

        return array_values($rows->map(static fn (\stdClass $row): array => [
            'movements' => $movements->get($row->operation_id, collect())->map(static fn (\stdClass $movement): array => [
                'id' => $movement->id, 'financial_account_id' => $movement->financial_account_id,
                'account' => $movement->name, 'amount' => $movement->amount,
            ])->all(),
            'id' => $row->id, 'operation_id' => $row->operation_id, 'number' => $row->number, 'kind' => $row->kind,
            'purpose' => $row->purpose, 'sign' => $row->sign,
            'withheld' => $row->kind === 'refund' && $withheld->has($row->entry_id)
                ? Money::of($withheld->get($row->entry_id)?->total)->decimal() : null,
            'refund_scope' => $row->purpose === 'refund' ? $row->refund_scope ?? 'owed' : null, 'refund_entry' => $row->entry_id === $entry->id ? null : $row->entry_number,
            'effective_on' => substr((string) $row->effective_on, 0, 10),
            'notes' => $row->notes, 'user' => $row->user, 'registered_at' => $row->registered_at,
            'replaces' => $row->replaces, 'replaced_by' => $row->replaced_by,
            'reversal' => $row->undo_number === null ? null : [
                'number' => $row->undo_number, 'reason' => $row->undo_reason, 'at' => $row->undone_at, 'by' => $row->undone_by,
            ],
            'total' => Money::sum($payments->get($row->id, collect())
                ->map(static fn (\stdClass $payment): Money => Money::of($payment->amount))->all())->decimal(),
            'installments' => $parts->get($row->id, collect())->map(static fn (\stdClass $part): array => [
                'installment_id' => $part->installment_id, 'sequence' => $part->sequence, 'principal' => $part->principal,
                'discount' => $part->discount, 'interest' => $part->interest, 'fine' => $part->fine,
            ])->all(),
            'payments' => $payments->get($row->id, collect())->map(static fn (\stdClass $payment): array => [
                'id' => $payment->id, 'payment_method_id' => $payment->payment_method_id === null ? null : (string) $payment->payment_method_id,
                'method' => $payment->method_name, 'behavior' => $payment->behavior,
                'financial_account_id' => $payment->financial_account_id === null ? null : (string) $payment->financial_account_id,
                'account' => $payment->account_name, 'amount' => $payment->amount, 'reference' => $payment->reference,
                'card' => $cards[$payment->id] ?? null, 'purchase' => $purchases[$payment->id] ?? null,
            ])->all(),
        ])->all());
    }

    /** @return list<array<string,mixed>> */
    private function related(FinancialEntry $entry): array
    {
        return array_values(FinancialEntry::query()
            ->where(fn ($query) => $query->where('related_entry_id', $entry->id)->orWhere('id', $entry->related_entry_id ?? 0)
                ->orWhere('refund_of_entry_id', $entry->id)->orWhere('id', $entry->refund_of_entry_id ?? 0))
            ->orderBy('id')->get()->map(static function (FinancialEntry $row) use ($entry): array {
                $table = $row->customer_id !== null ? 'customers' : 'suppliers';

                return [
                    'installment_id' => DB::table('financial_installments')->where('entry_id', $row->id)->min('id'),
                    'id' => $row->id, 'number' => $row->number, 'direction' => $row->direction->value, 'net' => $row->net_amount,
                    'canceled' => $row->canceled_at !== null,
                    'counterparty' => DB::table($table)->join('people', 'people.id', '=', $table.'.person_id')
                        ->where($table.'.id', $row->counterpartyId())->value('people.name'),
                    'relation' => match (true) {
                        $row->related_entry_id === $entry->id => 'freight', $row->id === $entry->related_entry_id => 'purchase',
                        $row->refund_of_entry_id === $entry->id => 'refund', default => 'refunded',
                    },
                ];
            })->all());
    }
}
