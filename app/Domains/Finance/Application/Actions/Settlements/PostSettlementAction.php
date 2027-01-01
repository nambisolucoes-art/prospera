<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Settlements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\PostFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Data\Settlements\SettlementInput;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Finance\Domain\ValueObjects\MovementDraft;
use App\Domains\Finance\Domain\ValueObjects\OperationDraft;
use App\Domains\Finance\Domain\ValueObjects\SettlementPayment;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registra uma baixa de um lançamento: movimentos, parcelas, formas e apropriação. Interna: quem chama autoriza a baixa,
 * trava o lançamento e confere a versão.
 */
final readonly class PostSettlementAction
{
    public function __construct(
        private PostFinancialOperationAction $post,
        private ApportionSettlementAction $apportion,
        private AuthorizeEntryAction $authorize,
        private EnsureFinancialBalancesAction $ensureBalances,
        private PreparePaymentsAction $prepare,
        private StoreSettlementAction $store,
    ) {}

    /** @param array<string,int> $references Chave da ficha => parcela, no cadastro com baixa */
    public function execute(
        FinanceContext $context,
        FinancialEntry $entry,
        SettlementInput $input,
        ?int $submissionId,
        bool $acknowledged,
        array $references = [],
        ?int $replacesId = null,
        bool $checkBalances = true,
    ): FinancialOperation {
        $direction = $entry->direction;
        if ($input->hasCharges()) {
            if ($entry->origin === 'refund') {
                throw ValidationException::withMessages(['_form' => 'A devolução é paga pelo valor exato, sem desconto, juros ou multa.']);
            }
            $this->authorize->execute($direction, 'adjust-charges', AccessNode::tenant($context->accountId));
        }
        if ($entry->origin === 'refund' && $input->effectiveOn->lessThan($entry->issued_on)) {
            throw ValidationException::withMessages([
                'settlement.effective_on' => 'O pagamento não pode ser anterior à devolução, de '.$entry->issued_on->format('d/m/Y').'.',
            ]);
        }

        $installments = DB::table('financial_installments')->where('entry_id', $entry->id)->get()->keyBy('id');
        $entry->ensureInstallmentsFree(array_map(static fn (array $row): int => $references[$row['ref']] ?? (int) $row['ref'], $input->installments));
        $errors = [];
        $rows = [];
        $totals = ['principal' => Money::zero(), 'discount' => Money::zero(), 'interest' => Money::zero(), 'fine' => Money::zero()];
        foreach ($input->installments as $index => $row) {
            $field = "settlement.installments.{$index}.";
            $id = $references[$row['ref']] ?? (int) $row['ref'];
            $installment = $installments->get($id);
            abort_if($installment === null || isset($rows[$id]), 404);
            $balance = Money::of($installment->amount)->minus(Money::of($installment->settled_amount));
            if (! $row['principal']->isPositive()) {
                $errors[$field.'principal'] = 'Informe um valor maior que zero.';
            } elseif ($row['principal']->cents > $balance->cents) {
                $errors[$field.'principal'] = 'O valor passa do saldo da parcela, de '.$balance->formatted().'.';
            }
            if ($row['discount']->cents >= $row['principal']->cents && ! $row['discount']->isZero()) {
                $errors[$field.'discount'] = 'O desconto precisa ser menor que o valor baixado.';
            }
            $rows[$id] = $row;
            foreach ($totals as $component => $total) {
                $totals[$component] = $total->plus($row[$component]);
            }
        }

        $due = $totals['principal']->minus($totals['discount'])->plus($totals['interest'])->plus($totals['fine']);
        $prepared = $this->prepare->execute($context, $direction, $input->payments, $input->effectiveOn, 'settlement.payments');
        ['payments' => $payments, 'total' => $paid] = $prepared;
        $errors += $prepared['errors'];
        if ($errors === [] && $paid->cents !== $due->cents) {
            $difference = $due->minus($paid);
            $errors['settlement.payments'] = $difference->isPositive()
                ? 'Faltam '.$difference->formatted().' nas formas informadas.'
                : 'As formas passam '.$difference->negated()->formatted().' do valor a baixar.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $parts = $this->apportion->principal($entry, $totals['principal']);
        foreach ([
            'discount' => $direction->financialDiscount(), 'interest' => $direction->interest(), 'fine' => $direction->fine(),
        ] as $component => $key) {
            $position = array_find_key($input->installments, static fn (array $row): bool => ! $row[$component]->isZero()) ?? 0;
            $field = "settlement.installments.{$position}.{$component}";
            array_push($parts, ...$this->apportion->charge($entry, $component, $key, $totals[$component], $field));
        }

        $label = $this->describe($entry, array_map(static fn (int $id): int => $installments->get($id)->sequence, array_keys($rows)), $entry->last_sequence);
        $operation = $this->post->execute($context, new OperationDraft(
            kind: OperationKind::Settlement,
            effectiveOn: $input->effectiveOn,
            movements: array_map(static fn (SettlementPayment $payment): MovementDraft => new MovementDraft(
                (int) $payment->financialAccountId,
                $direction === EntryDirection::Receivable ? $payment->amount : $payment->amount->negated(),
                $label,
            ), $payments),
            documentNumber: $entry->document_number,
            description: $label,
            replacesId: $replacesId,
            submissionId: $submissionId,
            acknowledged: $acknowledged,
            dateField: 'settlement.effective_on',
        ), checkBalances: false);

        if ($checkBalances) {
            $this->ensureBalances->execute([$operation->id], 'settlement.payments', 'settlement.effective_on');
        }
        $this->store->execute($context, $entry, $operation, 'settlement', 1, $rows, $payments, $parts, $input->notes);

        $entry->sequence_locked_at ??= CarbonImmutable::now();
        $entry->version++;
        $entry->saveOrFail();
        AuditLog::record('financial-entry', $entry->id, $entry->account_id, 'settled', $entry->auditLabel(), [
            'settled' => ['label' => 'Valor baixado', 'before' => null, 'after' => $due->formatted()],
            'payments' => ['label' => 'Formas', 'before' => null, 'after' => implode(', ', array_map(
                static fn (SettlementPayment $payment): string => $payment->methodName.' '.$payment->amount->formatted(),
                $payments,
            ))],
        ], $entry->company_id);

        return $operation;
    }

    /** @param list<int> $sequences */
    public static function describe(FinancialEntry $entry, array $sequences, int $last): string
    {
        $table = $entry->customer_id !== null ? 'customers' : 'suppliers';
        $name = (string) DB::table($table)->join('people', 'people.id', '=', $table.'.person_id')
            ->where($table.'.id', $entry->counterpartyId())->value('people.name');
        sort($sequences);

        return mb_substr($name, 0, 140).', lançamento '.$entry->number
            .match (count($sequences)) {
                0 => '',
                1 => ', parcela '.$sequences[0].'/'.$last,
                default => ', parcelas '.implode(', ', array_slice($sequences, 0, 12)),
            };
    }
}
