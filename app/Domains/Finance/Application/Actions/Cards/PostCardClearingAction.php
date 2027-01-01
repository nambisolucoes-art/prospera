<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\PostFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Entries\RegisterEntryAction;
use App\Domains\Finance\Application\Actions\Settlements\ApportionSettlementAction;
use App\Domains\Finance\Application\Actions\Settlements\StoreSettlementAction;
use App\Domains\Finance\Application\Data\Cards\CreateCardClearingsData;
use App\Domains\Finance\Application\Queries\Cards\CardReceivableSourceQuery;
use App\Domains\Finance\Application\Queries\Cards\SettlementDestinationQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use App\Domains\Finance\Domain\ValueObjects\CardReceivableBalance;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Finance\Domain\ValueObjects\MovementDraft;
use App\Domains\Finance\Domain\ValueObjects\OperationDraft;
use App\Domains\Finance\Domain\ValueObjects\SettlementPayment;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Registra um depósito da operadora: uma operação, uma linha no banco, a taxa como despesa já quitada e as devoluções que
 * ela descontou (plano 005, seção 8.4). Interna: quem chama autoriza, trava e, no fim do lote,
 * confere a agenda.
 *
 * @phpstan-import-type Deposit from CreateCardClearingsData
 * @phpstan-import-type Item from CreateCardClearingsData
 */
final readonly class PostCardClearingAction
{
    public function __construct(
        private CardReceivableSourceQuery $source,
        private PostFinancialOperationAction $post,
        private ComposeCardFeeAction $composeFee,
        private RegisterEntryAction $register,
        private ApportionSettlementAction $apportion,
        private StoreSettlementAction $store,
    ) {}

    /**
     * @param  Deposit  $deposit
     * @param  ?int  $accountId  Conta em que o depósito corrigido caiu. Nos demais, vale a da maquineta.
     */
    public function execute(
        FinanceContext $context,
        array $deposit,
        string $field,
        int $submissionId,
        bool $acknowledged,
        ?int $replacesId,
        ?int $accountId = null,
    ): FinancialOperation {
        $rows = $this->source->execute($context->companyId)
            ->whereIn('receivable.id', array_column($deposit['items'], 'receivable_id'))
            ->get(CardReceivableSourceQuery::columns())->keyBy('id');
        abort_if($rows->count() !== count($deposit['items']), 404);
        $account = $this->account($context, $rows, $field, $accountId);
        $this->validate($deposit, $rows, $field, checkAccount: $accountId === null);
        $refunds = $this->refunds($context, $deposit, $rows, $field);

        $first = $rows->firstOrFail();
        $fee = self::sum($deposit['items'], 'fee');
        $refunded = self::sum($deposit['items'], 'refund');
        $operator = $first->operator ?? $first->terminal_name;
        $label = $rows->count() === 1 ? self::name($first) : $rows->count().' recebíveis, '
            .mb_substr($rows->pluck('terminal_name')->unique()->count() === 1 ? $first->terminal_name : $operator, 0, 120);

        $cleared = [];
        foreach ($deposit['items'] as $item) {
            $id = (int) $rows->get($item['receivable_id'])?->terminal_account_id;
            $cleared[$id] = ($cleared[$id] ?? Money::zero())->plus($item['open']->minus($item['pending']));
        }
        $movements = $deposit['amount']->isPositive() ? [new MovementDraft($account->id, $deposit['amount'], $label)] : [];
        foreach ($cleared as $id => $amount) {
            $movements[] = new MovementDraft($id, $amount->negated(), $label);
        }
        $operation = $this->post->execute($context, new OperationDraft(
            kind: OperationKind::CardClearing,
            effectiveOn: $deposit['effective_on'],
            movements: $movements,
            documentNumber: $deposit['reference'],
            description: $label,
            replacesId: $replacesId,
            submissionId: $submissionId,
            acknowledged: $acknowledged,
            dateField: $field.'.effective_on',
        ), checkBalances: false);

        $feeEntry = $fee->isZero() ? null
            : $this->fee($context, $deposit, $rows, $operation, $submissionId, $field);
        foreach ($refunds as $entryId => $entry) {
            $this->settle($context, $entry, $operation, 'refund', [new SettlementPayment(
                $deposit['refunds'][$entryId]['amount'],
                'Descontada pela operadora',
                SettlementBehavior::Withheld,
                accountName: mb_substr($operator, 0, 80),
                reference: $deposit['reference'],
            )]);
            AuditLog::record('financial-entry', $entry->id, $entry->account_id, 'settled', $entry->auditLabel(), [
                'settled' => ['label' => 'Valor baixado', 'before' => null, 'after' => $deposit['refunds'][$entryId]['amount']->formatted()],
                'payments' => ['label' => 'Formas', 'before' => null, 'after' => "Descontada pela operadora, operação {$operation->number}"],
            ], $entry->company_id);
        }

        $expected = self::sum($deposit['items'], 'expected_fee');
        $clearingId = DB::table('card_clearings')->insertGetId([
            'account_id' => $context->accountId, 'company_id' => $context->companyId, 'operation_id' => $operation->id,
            'supplier_id' => $first->supplier_id, 'operator_name' => mb_substr($operator, 0, 160),
            'financial_account_id' => $account->id, 'account_name' => $account->name,
            'effective_on' => $deposit['effective_on']->toDateString(), 'reference' => $deposit['reference'],
            'gross' => Money::sum($cleared)->decimal(), 'fee' => $fee->decimal(), 'refunds' => $refunded->decimal(),
            'deposited' => $deposit['amount']->decimal(), 'expected_fee' => $expected->decimal(),
            'fee_reason' => $fee->cents === $expected->cents ? null : $deposit['fee_reason'],
            'fee_entry_id' => $feeEntry?->id, 'created_at' => now(),
        ]);
        foreach ($deposit['items'] as $item) {
            $gross = $item['open']->minus($item['pending']);
            DB::table('card_clearing_items')->insert([
                'account_id' => $context->accountId, 'company_id' => $context->companyId, 'clearing_id' => $clearingId,
                'receivable_id' => $item['receivable_id'], 'gross' => $gross->decimal(),
                'expected_fee' => $item['expected_fee']->decimal(), 'fee' => $item['fee']->decimal(),
                'refund' => $item['refund']->decimal(),
                'net' => $gross->minus($item['fee'])->minus($item['refund'])->decimal(),
                'pending' => $item['pending']->decimal(), 'nature' => $item['pending']->isZero() ? null : $item['nature'],
                'note' => $item['note'],
            ]);
            $row = $rows->get($item['receivable_id']);
            DB::table('card_receivables')->where('id', $item['receivable_id'])->update([
                'cleared_amount' => Money::of($row?->cleared_amount)->plus($gross)->decimal(),
                'cleared_fee' => Money::of($row?->cleared_fee)->plus($item['fee'])->decimal(),
            ]);
        }

        AuditLog::record('card-clearing', $operation->id, $context->accountId, 'cleared', $label, array_filter([
            'deposited' => ['label' => 'Valor depositado', 'before' => null, 'after' => $deposit['amount']->formatted()],
            'fee' => $fee->isZero() ? null : ['label' => 'Taxa cobrada', 'before' => null, 'after' => $fee->formatted()],
            'refunds' => $refunded->isZero() ? null
                : ['label' => 'Devoluções descontadas', 'before' => null, 'after' => $refunded->formatted()],
            'items' => ['label' => 'Recebíveis', 'before' => null, 'after' => (string) $rows->count()],
        ]), $context->companyId);

        return $operation;
    }

    /**
     * A conta é a do cadastro da maquineta, e a requisição não a escolhe.
     *
     * @param  Collection<array-key,\stdClass>  $rows
     */
    private function account(FinanceContext $context, Collection $rows, string $field, ?int $accountId): \stdClass
    {
        if ($rows->map(CardReceivableSourceQuery::operatorKey(...))->unique()->count() > 1) {
            throw ValidationException::withMessages([$field.'.items' => 'Um depósito tem uma operadora só. Separe em outro depósito.']);
        }
        if ($accountId === null && $rows->pluck('settlement_account_id')->unique()->count() > 1) {
            throw ValidationException::withMessages([
                $field.'.items' => 'Estas maquinetas depositam em contas diferentes. Separe em outro depósito.',
            ]);
        }
        $id = $accountId ?? (int) $rows->firstOrFail()->settlement_account_id;

        return SettlementDestinationQuery::active($context, $id)->first(['account.id', 'account.name'])
            ?? throw ValidationException::withMessages([
                $field.'.items' => 'A conta '.DB::table('financial_accounts')->where('id', $id)->value('name').' está inativa. '
                    .($accountId === null ? 'Troque a conta de depósito da maquineta '.$rows->firstOrFail()->terminal_name.', em Maquinetas.'
                        : 'Ative a conta para corrigir este depósito.'),
            ]);
    }

    /**
     * Revalida tudo o que a tela mostrou. O operador informa o depósito, a taxa e as devoluções: a diferença nunca vira
     * despesa, só continua a receber.
     *
     * @param  Deposit  $deposit
     * @param  Collection<array-key,\stdClass>  $rows
     */
    private function validate(array $deposit, Collection $rows, string $field, bool $checkAccount): void
    {
        $errors = [];
        $changed = false;
        foreach ($deposit['items'] as $index => $item) {
            $prefix = "{$field}.items.{$index}.";
            $row = $rows->get($item['receivable_id']);
            if ($row === null) {
                continue;
            }
            $balance = CardReceivableBalance::of($row);
            if ($row->reversal_operation_id !== null || ! $balance->open->isPositive()) {
                $errors[$prefix.'receivable_id'] = self::name($row).($row->reversal_operation_id !== null
                    ? ': a venda foi estornada.' : ': já foi compensado ou cancelado.');

                continue;
            }
            $changed = $changed || $balance->open->cents !== $item['open']->cents
                || $balance->fee->cents !== $item['expected_fee']->cents
                || ($checkAccount && $item['account'] !== (int) $row->settlement_account_id);
            if ($deposit['effective_on']->toDateString() < substr((string) $row->sold_on, 0, 10)) {
                $errors[$field.'.effective_on'] = 'O depósito não pode ser anterior à venda.';
            }
            if ($row->opened_on !== null && $deposit['effective_on']->toDateString() < substr((string) $row->opened_on, 0, 10)) {
                $errors[$field.'.effective_on'] = 'O depósito não pode ser anterior ao início destes recebíveis no sistema, em '
                    .CarbonImmutable::parse($row->opened_on)->format('d/m/Y').'.';
            }
            $gross = $item['open']->minus($item['pending']);
            if (! $gross->isPositive()) {
                $errors[$prefix.'pending'] = 'Nada deste recebível entrou no depósito. Retire-o ou informe o que entrou.';
            } elseif ($gross->minus($item['fee'])->minus($item['refund'])->isNegative()) {
                $errors[$prefix.($item['refund']->isZero() ? 'fee' : 'refund')] = 'Passa do valor do recebível, de '
                    .$gross->formatted().'.';
            }
            if ($item['pending']->isPositive() && $item['nature'] === null) {
                $errors[$prefix.'nature'] = 'Escolha o motivo da diferença.';
            }
            if ($item['fee']->isPositive()
                && ($row->supplier_id === null || ($row->fee_plan_id === null && $row->fee_item_id === null))) {
                $errors[$prefix.'fee'] = 'A maquineta '.$row->terminal_name
                    .' não tem a operadora e o plano de contas da taxa. Complete em Maquinetas.';
            }
        }
        if ($errors === [] && $changed) {
            throw new ConflictHttpException('Um recebível mudou depois que você abriu esta tela. Atualize os valores para continuar.');
        }
        $fee = self::sum($deposit['items'], 'fee');
        $difference = self::sum($deposit['items'], 'open')->minus($fee)->minus(self::sum($deposit['items'], 'refund'))
            ->minus(self::sum($deposit['items'], 'pending'))->minus($deposit['amount']);
        if (! $difference->isZero()) {
            $errors[$field.'.amount'] = $difference->isPositive()
                ? 'Faltam '.$difference->formatted().' sem explicação. Indique em qual recebível isso continua a receber.'
                : 'O depósito passa '.$difference->negated()->formatted().' do que há a receber. Lance o excedente com a origem dele.';
        }
        if ($fee->cents !== self::sum($deposit['items'], 'expected_fee')->cents) {
            if (! $deposit['fee_confirmed']) {
                $errors[$field.'.fee_confirmed'] = 'A taxa é diferente da prevista. Confirme que ela consta no demonstrativo.';
            }
            if (mb_strlen((string) $deposit['fee_reason']) < 5) {
                $errors[$field.'.fee_reason'] = 'Explique a diferença da taxa, com ao menos 5 caracteres.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * @param  Deposit  $deposit
     * @param  Collection<array-key,\stdClass>  $rows
     * @return array<int,FinancialEntry>
     */
    private function refunds(FinanceContext $context, array $deposit, Collection $rows, string $field): array
    {
        $entries = [];
        $total = Money::zero();
        $operator = CardReceivableSourceQuery::operatorKey($rows->firstOrFail());
        foreach ($deposit['refunds'] as $id => $refund) {
            $entry = FinancialEntry::query()->where('company_id', $context->companyId)->whereNotNull('card_transaction_id')
                ->lockForUpdate()->findOrFail($id);
            $sale = DB::table('card_transactions as sale')->join('card_terminals as terminal', 'terminal.id', '=', 'sale.terminal_id')
                ->where('sale.id', $entry->card_transaction_id)
                ->selectRaw(CardReceivableSourceQuery::SUPPLIER.' as supplier_id, sale.terminal_id')->first();
            abort_if($sale === null || CardReceivableSourceQuery::operatorKey($sale) !== $operator, 404);
            $installment = DB::table('financial_installments')->where('entry_id', $entry->id)->firstOrFail();
            $open = Money::of($installment->amount)->minus(Money::of($installment->settled_amount));
            if ($entry->canceled_at !== null || $open->cents !== $refund['open']->cents) {
                throw new ConflictHttpException('Uma devolução mudou depois que você abriu esta tela. Atualize os valores para continuar.');
            }
            if (! $refund['amount']->isPositive() || $refund['amount']->cents > $open->cents) {
                throw ValidationException::withMessages([
                    $field.'.refunds' => "A devolução {$entry->number} tem ".$open->formatted().' a descontar.',
                ]);
            }
            if ($deposit['effective_on']->lessThan($entry->issued_on)) {
                throw ValidationException::withMessages([
                    $field.'.effective_on' => "O depósito não pode ser anterior à devolução {$entry->number}.",
                ]);
            }
            $total = $total->plus($refund['amount']);
            $entries[$id] = $entry;
        }
        $shared = Money::sum(array_column($deposit['items'], 'refund'));
        if ($shared->cents !== $total->cents) {
            throw ValidationException::withMessages([
                $field.'.refunds' => 'As devoluções somam '.$total->formatted().', e os recebíveis descontam '.$shared->formatted().'.',
            ]);
        }

        return $entries;
    }

    /**
     * A taxa é uma conta a pagar da operadora, quitada pela própria retenção.
     *
     * @param  Deposit  $deposit
     * @param  Collection<array-key,\stdClass>  $rows
     */
    private function fee(
        FinanceContext $context,
        array $deposit,
        Collection $rows,
        FinancialOperation $operation,
        int $submissionId,
        string $field,
    ): FinancialEntry {
        $parts = [];
        $methods = [];
        foreach ($deposit['items'] as $item) {
            $row = $rows->get($item['receivable_id']);
            if ($row === null || $item['fee']->isZero()) {
                continue;
            }
            $planned = $row->fee_plan_id !== null;
            $key = $planned ? "{$row->fee_plan_id}-{$row->fee_center_id}" : "item-{$row->fee_item_id}";
            $parts[$key] = [
                'plan_id' => $planned ? (int) $row->fee_plan_id : null,
                'center_id' => $planned && $row->fee_center_id !== null ? (int) $row->fee_center_id : null,
                'item_id' => $planned ? null : (int) $row->fee_item_id,
                'amount' => ($parts[$key]['amount'] ?? Money::zero())->plus($item['fee']),
            ];
            $methods[(int) $row->fee_method_id] = ($methods[(int) $row->fee_method_id] ?? Money::zero())->plus($item['fee']);
        }
        $entry = $this->register->cardFee(
            $context,
            (int) $rows->firstOrFail()->supplier_id,
            $this->composeFee->execute($context->accountId, array_values($parts), $field.'.items.0.fee'),
            $deposit['effective_on'],
            $deposit['reference'],
            $submissionId,
        );
        $names = DB::table('payment_methods')->where('account_id', $context->accountId)->whereIn('id', array_keys($methods))
            ->pluck('name', 'id');
        $this->settle($context, $entry, $operation, 'settlement', array_map(
            static fn (int $id, Money $amount): SettlementPayment => new SettlementPayment(
                $amount,
                (string) ($names->get($id) ?? 'Retida pela operadora'),
                SettlementBehavior::Withheld,
                methodId: $id === 0 ? null : $id,
                reference: $deposit['reference'],
            ),
            array_keys($methods),
            $methods,
        ));

        return $entry;
    }

    /**
     * Quita, sem movimento próprio, um lançamento dentro do depósito.
     *
     * @param  'settlement'|'refund'  $purpose
     * @param  list<SettlementPayment>  $payments
     */
    private function settle(
        FinanceContext $context,
        FinancialEntry $entry,
        FinancialOperation $operation,
        string $purpose,
        array $payments,
    ): void {
        $amount = Money::sum(array_map(static fn (SettlementPayment $payment): Money => $payment->amount, $payments));
        $installment = (int) DB::table('financial_installments')->where('entry_id', $entry->id)->value('id');
        $parts = $this->apportion->principal($entry, $amount);
        $this->store->execute($context, $entry, $operation, $purpose, 1, [$installment => ['principal' => $amount]], $payments, $parts);
        $entry->sequence_locked_at ??= CarbonImmutable::now();
        $entry->version++;
        $entry->saveOrFail();
    }

    private static function name(\stdClass $row): string
    {
        return mb_substr($row->counterparty ?? ($row->receipt === null ? 'Sem identificação' : 'Recibo '.$row->receipt), 0, 120)
            .", {$row->sequence}/{$row->installments}";
    }

    /**
     * @param  list<Item>  $items
     * @param  'open'|'expected_fee'|'fee'|'refund'|'pending'  $key
     */
    private static function sum(array $items, string $key): Money
    {
        return Money::sum(array_map(static fn (array $item): Money => $item[$key], $items));
    }
}
