<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\CorporateCards\CloseCardBillData;
use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateCycleQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\CorporateCard;
use App\Domains\Finance\Domain\ValueObjects\CorporateCardCycle;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Fecha a fatura: agrupa parcelas e créditos. Não movimenta dinheiro, não quita e não cria despesa (plano 005, 9.5). */
final readonly class CloseCardBillAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockFinancialResourcesAction $lock,
        private SplitCardCreditAction $split,
        private CorporateCycleQuery $cycles,
        private CardPositionQuery $position,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(CloseCardBillData $data, AccessNode $node, array $payload): array
    {
        Gate::authorize('account.card-bills.close', $node);

        return $this->submit->execute($node->accountId, $data->submissionKey, 'close-card-bill', $payload,
            function () use ($data, $node): array {
                $context = $this->findContext->require($node->accountId);
                $card = DB::table('corporate_cards')->where('company_id', $context->companyId)->where('id', $data->cardId)->first();
                abort_if($card === null, 404);
                $this->lock->execute($context, [], [(int) $card->financial_account_id]);
                $charges = CorporateChargeQuery::open()->where('charge.card_id', $card->id)->whereIn('charge.id', $data->chargeIds)
                    ->orderBy('charge.closing_on')->orderBy('charge.id')->get(['charge.*']);
                $this->validate($context, $data, $charges);

                $purchases = $charges->where('direction', 'charge');
                $credits = $charges->where('direction', 'credit');
                $total = Money::sum($purchases->map(static fn (\stdClass $row): Money => Money::of($row->amount)
                    ->minus(Money::of($row->cancelled_amount)))->all());
                $billId = $this->store($context, $data, $card, $total, $credits);
                $rows = $purchases->map(static fn (\stdClass $row): array => [
                    'bill_id' => $billId, 'charge_id' => $row->id,
                    'amount' => Money::of($row->amount)->minus(Money::of($row->cancelled_amount))->decimal(),
                ])->values()->all();
                array_push($rows, ...$this->credits($card, $credits, $total, $billId));
                DB::table('corporate_card_bill_charges')->insert($rows);
                $this->position->ensure([(int) $card->financial_account_id]);
                AuditLog::record('card-bill', $billId, $context->accountId, 'closed', $this->label($card, $data->referenceMonth), [
                    'total' => ['label' => 'Total', 'before' => null,
                        'after' => Money::sum(array_map(static fn (array $row): Money => Money::of($row['amount']), $rows))->formatted()],
                    'closed_on' => ['label' => 'Fechamento', 'before' => null, 'after' => $data->closedOn->format('d/m/Y')],
                    'due_on' => ['label' => 'Vencimento', 'before' => null, 'after' => $data->dueOn->format('d/m/Y')],
                ], $context->companyId);

                return ['bill_id' => $billId];
            });
    }

    /** @param Collection<int,\stdClass> $charges */
    private function validate(FinanceContext $context, CloseCardBillData $data, Collection $charges): void
    {
        $closed = $data->closedOn->toDateString();
        $errors = [];
        if ($charges->count() !== count($data->chargeIds)) {
            $errors['charges'] = 'Uma parcela marcada já está em outra fatura ou foi cancelada. Atualize a lista.';
        } elseif ($charges->where('direction', 'charge')->isEmpty()) {
            $errors['charges'] = 'Marque ao menos uma compra. Só com créditos não há fatura a fechar.';
        }
        if ($closed > $context->today->toDateString()) {
            $errors['closed_on'] = 'A fatura só fecha em data que já chegou.';
        } elseif ($charges->contains(static fn (\stdClass $row): bool => substr((string) $row->posted_on, 0, 10) > $closed)) {
            $errors['closed_on'] = 'Há compra ou crédito marcado depois desta data.';
        }
        if ($data->dueOn->toDateString() < $closed) {
            $errors['due_on'] = 'O vencimento não pode ser anterior ao fechamento.';
        }
        $repeated = DB::table('corporate_card_bills')->where('card_id', $data->cardId)->where('closed_on', $closed)
            ->whereNull('reopened_at')->exists();
        if ($repeated) {
            $errors['closed_on'] = 'Este cartão já tem fatura fechada nesta data.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** @param Collection<int,\stdClass> $credits */
    private function store(FinanceContext $context, CloseCardBillData $data, \stdClass $card, Money $purchases, Collection $credits): int
    {
        $used = Money::sum($credits->map(static fn (\stdClass $row): Money => Money::of($row->amount))->all());
        $total = $used->cents > $purchases->cents ? Money::zero() : $purchases->minus($used);

        return DB::table('corporate_card_bills')->insertGetId([
            'account_id' => $context->accountId, 'company_id' => $context->companyId, 'card_id' => $card->id,
            'card_name' => CorporateCard::title($card->name, $card->last_digits), 'reference_month' => $data->referenceMonth,
            'cycle_on' => $data->cycleOn, 'closed_on' => $data->closedOn->toDateString(), 'due_on' => $data->dueOn->toDateString(),
            'description' => $data->description, 'total' => $total->decimal(), 'printed_total' => $data->printedTotal?->decimal(),
            'user_id' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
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

    private function label(\stdClass $card, string $reference): string
    {
        return 'Fatura '.CorporateChargeQuery::month($reference).' do '.CorporateCard::title($card->name, $card->last_digits);
    }
}
