<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Actions\Entries\RegisterEntryAction;
use App\Domains\Finance\Application\Data\CorporateCards\CloseCardBillData;
use App\Domains\Finance\Application\Data\Entries\EntryInput;
use App\Domains\Finance\Application\Data\Settlements\SettlementInput;
use App\Domains\Finance\Application\Queries\Cards\SettlementAccountsQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CardBillSelectionQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateCycleQuery;
use App\Domains\Finance\Application\Queries\Entries\SearchEntryItemsQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Domains\Finance\Domain\Models\CorporateCard;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\CardBillPlan;
use App\Domains\Finance\Domain\ValueObjects\CardBillPosting;
use App\Domains\Finance\Domain\ValueObjects\Competence;
use App\Domains\Finance\Domain\ValueObjects\CorporateCardCycle;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Fatura o que foi marcado: agrupa compras e créditos, gera o título em Contas a pagar e registra a quitação dele, tudo na
 * mesma gravação. A despesa já foi lançada na compra, e o título só liquida a dívida (plano 005, seções 9.5 e 9.6).
 */
final readonly class CloseCardBillAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
        private RunFinancialSubmissionAction $submit,
        private LockFinancialResourcesAction $lock,
        private SettlementAccountsQuery $accounts,
        private CardBillSelectionQuery $selection,
        private SearchEntryItemsQuery $items,
        private RegisterEntryAction $register,
        private SplitCardCreditAction $split,
        private PayCardBillAction $pay,
        private CorporateCycleQuery $cycles,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(CloseCardBillData $data, AccessNode $node, array $payload): array
    {
        Gate::authorize('account.card-bills.close', $node);
        $this->authorize->execute(EntryDirection::Payable, 'create', $node);
        $this->authorize->execute(EntryDirection::Payable, 'settle', $node);

        return $this->submit->execute($node->accountId, $data->form->submissionKey, 'close-card-bill', $payload,
            function (int $submissionId) use ($data, $node): array {
                $context = $this->findContext->require($node->accountId);
                $account = DB::table('corporate_cards')->where('company_id', $context->companyId)->where('id', $data->cardId)
                    ->value('financial_account_id');
                abort_if($account === null, 404);
                // A linha do cartão é travada aqui: dois faturamentos das mesmas parcelas esperam um pelo outro.
                $this->lock->execute($context, [], [(int) $account, ...$this->accounts->execute($context, $data->settlement)]);
                $card = DB::table('corporate_cards')->where('id', $data->cardId)->sole();
                $charges = $this->selection->execute($card, $data->chargeIds);
                $settlements = $data->settlement->byDate();
                $plan = CardBillPlan::for($charges, $settlements[0]->effectiveOn);
                $total = CardBillPlan::total($charges);
                $this->validateForm($data->form->entry, $card, $plan, $total);
                $this->validateSettlement($context, $data->settlement, $charges, $total);

                $posting = new CardBillPosting((int) $account, 'Fatura '.CorporateChargeQuery::month($plan->reference).' do '
                    .CorporateCard::title($card->name, $card->last_digits));
                $title = $this->title($context, $data->form->entry, $card, $plan, $total, $submissionId);
                $billId = $this->bill($context, $card, $charges, $plan, $total, $title['entry'], array_first($title['installments']));
                foreach ($settlements as $settlement) {
                    $this->pay->record(
                        $context,
                        $billId,
                        $title['entry'],
                        $posting,
                        $settlement,
                        $title['installments'],
                        $submissionId,
                        $data->form->acknowledged,
                    );
                }

                return ['bill_id' => $billId, 'entry_id' => $title['entry']->id, 'number' => $title['entry']->number];
            });
    }

    /**
     * Fornecedor, item, valor e vencimento vêm do cartão e das parcelas. A ficha os mostra travados, e o que chegar
     * diferente é recusado.
     */
    private function validateForm(EntryInput $form, \stdClass $card, CardBillPlan $plan, Money $total): void
    {
        $errors = [];
        if ($form->counterpartyId !== (int) $card->supplier_id) {
            $errors['counterparty_id'] = 'O fornecedor do faturamento vem do cadastro do cartão e não pode ser trocado.';
        }
        $item = $form->items[0];
        if (count($form->items) !== 1) {
            $errors['items'] = 'O faturamento tem só o item do cartão. Outros itens podem ser incluídos depois, na edição do título.';
        } elseif ((int) $item['item_id'] !== (int) $card->item_id) {
            $errors['items.0.item_id'] = 'O item do faturamento vem do cadastro do cartão e não pode ser trocado.';
        } elseif ((float) $item['quantity'] !== 1.0 || Money::of($item['unit_price'])->cents !== $total->cents) {
            $errors['items.0.unit_price'] = 'O valor é a soma dos registros marcados, '.$total->formatted().'. Para mudar, cancele e refaça a seleção.';
        }
        $extras = array_map(static fn (string $key): Money => Money::of($item[$key] ?? '0'), ['discount', 'freight', 'other_costs', 'other_expenses']);
        if (! Money::sum([...$extras, ...array_values($form->totals)])->isZero() || $form->freightMode !== 'none') {
            $errors['items'] ??= 'O faturamento não aceita frete, desconto nem acréscimo.';
        }
        $installment = $form->installments[0];
        if (count($form->installments) !== 1 || Money::of($installment['amount'])->cents !== $total->cents) {
            $errors['installments'] = 'O faturamento tem uma parcela só, de '.$total->formatted().'.';
        } elseif ($installment['due_on'] !== $plan->dueOn->toDateString()) {
            $errors['installments.0.due_on'] = 'O vencimento é o da fatura, '.$plan->dueOn->format('d/m/Y').'.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Quitação integral, em dinheiro: pagar a fatura com cartão só trocaria uma dívida por outra.
     *
     * @param  Collection<int,\stdClass>  $charges
     */
    private function validateSettlement(FinanceContext $context, SettlementInput $settlement, Collection $charges, Money $total): void
    {
        $errors = [];
        $paid = Money::sum(array_map(static fn (array $row): Money => Money::of($row['amount']), $settlement->payments));
        $row = $settlement->installments[0];
        if (count($settlement->installments) !== 1 || $settlement->hasCharges() || $row['principal']->cents !== $total->cents || $paid->cents !== $total->cents) {
            $errors['settlement.payments'] = 'O pagamento precisa somar '.$total->formatted().', o valor dos registros marcados. '
                .'Se o valor pago foi outro, cancele e marque só os registros que ele cobre.';
        }
        $direct = DB::table('payment_methods')->where('account_id', $context->accountId)
            ->where('payment_behavior', SettlementBehavior::Direct->value)->pluck('id')->flip();
        // Dívida trazida por carga só existe a partir da data de início dela.
        $opening = DB::table('corporate_card_purchases as purchase')->join('financial_operations as operation', 'operation.id', '=', 'purchase.operation_id')
            ->whereIn('purchase.id', $charges->pluck('purchase_id'))->max('operation.effective_on');
        $first = substr(max((string) $charges->max('posted_on'), (string) $opening), 0, 10);
        foreach ($settlement->payments as $index => $payment) {
            if (! $direct->has((int) $payment['payment_method_id'])) {
                $errors["settlement.payments.{$index}.payment_method_id"] = 'Escolha uma forma que saia de caixa ou banco. Cartão de crédito não paga fatura.';
            }
            if (($payment['effective_on'] ?? $settlement->effectiveOn->toDateString()) < $first) {
                $errors["settlement.payments.{$index}.effective_on"] = 'Há compra ou crédito marcado de '
                    .CarbonImmutable::parse($first)->format('d/m/Y').'. O pagamento não pode ser anterior.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * O que é livre vem da ficha. O plano de contas e os centros de custos são os do cadastro do item.
     *
     * @return array{entry:FinancialEntry,installments:array<string,int>}
     */
    private function title(FinanceContext $context, EntryInput $form, \stdClass $card, CardBillPlan $plan, Money $total, int $submissionId): array
    {
        $item = $this->items->execute($context->accountId, EntryDirection::Payable, '', 1, only: (int) $card->item_id)['options'][0];
        try {
            return $this->register->billed($context, EntryInput::from([
                'counterparty_id' => $card->supplier_id, 'description' => $form->description, 'document_number' => $form->documentNumber,
                'issued_on' => $form->issuedOn->toDateString(), 'competence' => Competence::text($form->competence), 'notes' => $form->notes,
                'items' => [['item_id' => $card->item_id, 'quantity' => '1', 'unit_price' => $total->decimal(),
                    'plan_id' => $item['plan_id'], 'allocation' => $item['allocation']]],
                'installments' => [[...$form->installments[0], 'id' => null, 'due_on' => $plan->dueOn->toDateString(), 'amount' => $total->decimal()]],
            ]), $submissionId);
        } catch (ValidationException $exception) {
            // Plano de contas e rateio não se corrigem na ficha do faturamento.
            $errors = $exception->errors();
            $classification = $errors['items.0.plan_id'] ?? $errors['items.0.allocation'] ?? null;
            throw $classification === null ? $exception : ValidationException::withMessages([
                '_form' => 'Ajuste o cadastro do item '.$item['label'].' para faturar. '.$classification[0],
            ]);
        }
    }

    /** @param Collection<int,\stdClass> $charges */
    private function bill(
        FinanceContext $context,
        \stdClass $card,
        Collection $charges,
        CardBillPlan $plan,
        Money $total,
        FinancialEntry $entry,
        int $installmentId,
    ): int {
        $name = CorporateCard::title($card->name, $card->last_digits);
        $billId = DB::table('corporate_card_bills')->insertGetId([
            'account_id' => $context->accountId, 'company_id' => $context->companyId, 'card_id' => $card->id, 'card_name' => $name,
            'reference_month' => $plan->reference, 'cycle_on' => $plan->closedOn->toDateString(), 'closed_on' => $plan->closedOn->toDateString(),
            'due_on' => $plan->dueOn->toDateString(), 'description' => $entry->description === null ? null : mb_substr($entry->description, 0, 120),
            'total' => $total->decimal(), 'entry_id' => $entry->id, 'installment_id' => $installmentId,
            'user_id' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $purchases = $charges->where('direction', 'charge');
        $rows = $purchases->map(static fn (\stdClass $row): array => [
            'bill_id' => $billId, 'charge_id' => $row->id, 'amount' => $row->amount,
        ])->values()->all();
        $spent = Money::sum($purchases->map(static fn (\stdClass $row): Money => Money::of($row->amount))->all());
        array_push($rows, ...$this->credits($card, $charges->where('direction', 'credit'), $spent, $billId));
        DB::table('corporate_card_bill_charges')->insert($rows);
        AuditLog::record('card-bill', $billId, $context->accountId, 'closed',
            'Fatura '.CorporateChargeQuery::month($plan->reference).' do '.$name, [
                'total' => ['label' => 'Total', 'before' => null, 'after' => $total->formatted()],
                'entry' => ['label' => 'Lançamento', 'before' => null, 'after' => (string) $entry->number],
                'closed_on' => ['label' => 'Fechamento', 'before' => null, 'after' => $plan->closedOn->format('d/m/Y')],
                'due_on' => ['label' => 'Vencimento', 'before' => null, 'after' => $plan->dueOn->format('d/m/Y')],
            ], $context->companyId);

        return $billId;
    }

    /**
     * O crédito abate até zerar a fatura. O que sobra fica em outra linha da mesma origem, para a próxima.
     *
     * @param  Collection<int,\stdClass>  $credits
     * @return list<array{bill_id:int,charge_id:int,amount:string}>
     */
    private function credits(\stdClass $card, Collection $credits, Money $room, int $billId): array
    {
        $rows = [];
        foreach ($credits as $credit) {
            if ($room->isZero()) {
                break;
            }
            $amount = Money::of($credit->amount);
            if ($amount->cents > $room->cents) {
                $closing = $this->cycles->execute($card, CarbonImmutable::parse($credit->posted_on));
                $due = (new CorporateCardCycle((int) $card->closing_day, (int) $card->due_day))->dueFor($closing);
                $this->split->execute($credit, $room, $closing->toDateString(), $due->toDateString());
                $amount = $room;
            }
            $room = $room->minus($amount);
            $rows[] = ['bill_id' => $billId, 'charge_id' => (int) $credit->id, 'amount' => $amount->negated()->decimal()];
        }

        return $rows;
    }
}
