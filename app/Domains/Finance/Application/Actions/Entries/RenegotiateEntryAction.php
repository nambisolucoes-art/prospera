<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Entries;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\AssertFinancialPeriodOpenAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Entries\RenegotiateEntryData;
use App\Domains\Finance\Application\Queries\Entries\CarriedBalanceQuery;
use App\Domains\Finance\Application\Queries\Entries\EntryLineBalanceQuery;
use App\Domains\Finance\Application\Queries\Entries\EntryRenegotiationQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\EntryComposition;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Encerra o saldo das parcelas escolhidas e gera outro com o que foi acordado (plano 005, seção 6.8). Nenhuma baixa nem movimento nasce
 * aqui: o que foi recebido ou pago continua no original.
 */
final readonly class RenegotiateEntryAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
        private RunFinancialSubmissionAction $submit,
        private AssertFinancialPeriodOpenAction $assertPeriodOpen,
        private EntryRenegotiationQuery $renegotiation,
        private EntryLineBalanceQuery $balances,
        private CarriedBalanceQuery $carried,
        private ComposeEntryAction $compose,
        private RegisterEntryAction $register,
    ) {}

    /**
     * @param  array<string,mixed>  $payload  Conteúdo enviado, para reconhecer a repetição
     * @return array<string,mixed>
     */
    public function execute(RenegotiateEntryData $data, AccessNode $node, EntryDirection $direction, int $entryId, array $payload): array
    {
        $this->authorize->execute($direction, 'reschedule', $node);
        if ($data->correction['value']->isPositive() || $data->discount['value']->isPositive() || $data->interest->isPositive() || $data->fine->isPositive()) {
            $this->authorize->execute($direction, 'adjust-charges', $node);
        }
        // Item novo é receita ou despesa nova, e pede a mesma permissão do cadastro.
        if (($payload['items'] ?? []) !== []) {
            $this->authorize->execute($direction, 'create', $node);
        }
        $payload['entry'] = $entryId;

        return $this->submit->execute($node->accountId, $data->submissionKey, 'renegotiate', $payload,
            function (int $submissionId) use ($data, $node, $direction, $entryId): array {
                $context = $this->findContext->require($node->accountId);
                $entry = FinancialEntry::lockVersion($context->companyId, $direction, $entryId, $data->version);
                $installments = $this->renegotiation->ensureRenegotiable($entry, $data->installmentIds);
                $this->ensureDate($context, $entry, $data);

                $carried = Money::sum($installments->pluck('balance')->all());
                $adjustments = $data->adjustments($carried);
                if ($adjustments['discount']->cents > $carried->cents) {
                    throw ValidationException::withMessages([
                        'discount' => 'O desconto não pode passar do saldo, de '.$carried->formatted().'.',
                    ]);
                }
                $input = $data->entry($entry->counterpartyId());
                $shares = $this->balances->share($entry->id, $carried);
                $balance = $this->carried->execute($entry, $shares, $adjustments);
                $added = $input->items === [] ? new EntryComposition([]) : $this->compose->execute($context, $direction, $input);
                $composition = new EntryComposition([...$balance->items, ...$added->items]);
                if (! $composition->net->isPositive()) {
                    throw ValidationException::withMessages(['discount' => 'O novo título precisa ficar com valor maior que zero.']);
                }
                if ($composition->net->cents > Money::MAX_CENTS) {
                    throw ValidationException::withMessages(['_form' => 'O valor total está acima do limite.']);
                }

                $generated = $this->register->renegotiated($context, $direction, $input, $composition, $submissionId)['entry'];
                $this->record($context, $entry, $generated, $data, $installments->all(), $shares, $carried, $adjustments, $added->net, $submissionId);

                // O acordo cita as parcelas pelo número: daqui em diante ele não muda.
                $entry->sequence_locked_at ??= CarbonImmutable::now();
                $entry->version++;
                $entry->saveOrFail();
                $entry->bringToTop();
                $money = static fn (Money $value): array => ['before' => null, 'after' => $value->formatted()];
                AuditLog::record('financial-entry', $entry->id, $entry->account_id, 'renegotiated', $entry->auditLabel(), array_filter([
                    'on' => ['label' => 'Data da renegociação', 'before' => null, 'after' => $data->on->format('d/m/Y')],
                    'installments' => ['label' => 'Parcelas', 'before' => null, 'after' => $installments->implode('sequence', ', ')],
                    'generated' => ['label' => 'Novo lançamento', 'before' => null, 'after' => (string) $generated->number],
                    'carried' => ['label' => 'Saldo transportado', ...$money($carried)],
                    'correction' => $adjustments['correction']->isZero() ? null : ['label' => 'Correção', ...$money($adjustments['correction'])],
                    'interest' => $adjustments['interest']->isZero() ? null : ['label' => 'Juros', ...$money($adjustments['interest'])],
                    'fine' => $adjustments['fine']->isZero() ? null : ['label' => 'Multa', ...$money($adjustments['fine'])],
                    'discount' => $adjustments['discount']->isZero() ? null : ['label' => 'Desconto', ...$money($adjustments['discount'])],
                    'items' => $added->net->isZero() ? null : ['label' => 'Novos itens', ...$money($added->net)],
                    'total' => ['label' => 'Total renegociado', ...$money($composition->net)],
                    'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $data->reason],
                ]), $entry->company_id);

                return ['entry_id' => $generated->id, 'number' => $generated->number, 'original_number' => $entry->number];
            });
    }

    private function ensureDate(FinanceContext $context, FinancialEntry $entry, RenegotiateEntryData $data): void
    {
        $on = $data->on;
        $limit = $this->renegotiation->notBefore($entry, $data->installmentIds);
        if ($on->toDateString() > $context->today->toDateString()) {
            throw ValidationException::withMessages(['renegotiated_on' => 'A data não pode ser futura.']);
        }
        if ($on->toDateString() < $limit) {
            throw ValidationException::withMessages([
                'renegotiated_on' => 'Use '.CarbonImmutable::parse($limit)->format('d/m/Y').' ou depois: é a data da emissão ou da última baixa.',
            ]);
        }
        $this->assertPeriodOpen->execute($context, $on, 'renegotiated_on');
    }

    /**
     * @param  array<int,\stdClass>  $installments
     * @param  list<array{line:\stdClass,settled:Money,open:Money}>  $shares
     * @param  array{correction:Money,interest:Money,fine:Money,discount:Money}  $adjustments
     */
    private function record(
        FinanceContext $context,
        FinancialEntry $entry,
        FinancialEntry $generated,
        RenegotiateEntryData $data,
        array $installments,
        array $shares,
        Money $carried,
        array $adjustments,
        Money $added,
        int $submissionId,
    ): void {
        $settled = Money::of(DB::table('financial_installments')->where('entry_id', $entry->id)->sum('settled_amount'));
        $id = DB::table('financial_renegotiations')->insertGetId([
            'account_id' => $context->accountId, 'company_id' => $context->companyId, 'direction' => $entry->direction->value,
            'original_entry_id' => $entry->id, 'generated_entry_id' => $generated->id, 'submission_id' => $submissionId,
            'renegotiated_on' => $data->on->toDateString(), 'reason' => $data->reason, 'settled_amount' => $settled->decimal(),
            'carried_amount' => $carried->decimal(), 'correction_amount' => $adjustments['correction']->decimal(),
            'correction_percent' => $data->correction['percent'] ? $data->correction['value']->decimal() : null,
            'interest_amount' => $adjustments['interest']->decimal(), 'fine_amount' => $adjustments['fine']->decimal(),
            'discount_amount' => $adjustments['discount']->decimal(),
            'discount_percent' => $data->discount['percent'] ? $data->discount['value']->decimal() : null,
            'items_amount' => $added->decimal(), 'total_amount' => $generated->net_amount, 'user_id' => Auth::id(), 'created_at' => now(),
        ]);
        foreach ($installments as $row) {
            DB::table('financial_renegotiation_installments')->insert([
                'renegotiation_id' => $id, 'account_id' => $context->accountId, 'installment_id' => $row->id, 'sequence' => $row->sequence,
                'due_on' => substr((string) $row->due_on, 0, 10), 'amount' => $row->amount, 'settled_amount' => $row->settled_amount,
                'carried_amount' => $row->balance->decimal(),
            ]);
            DB::table('financial_installments')->where('id', $row->id)->update(['renegotiated_amount' => $row->balance->decimal()]);
        }
        foreach ($shares as $row) {
            if ($row['open']->isPositive()) {
                DB::table('financial_renegotiation_apportionments')->insert([
                    'renegotiation_id' => $id, 'account_id' => $context->accountId, 'entry_item_id' => $row['line']->entry_item_id,
                    'type' => $row['line']->type, 'center_id' => $row['line']->center_id, 'amount' => $row['open']->decimal(),
                ]);
            }
        }
    }
}
