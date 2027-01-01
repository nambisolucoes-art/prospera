<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateCycleQuery;
use App\Domains\Finance\Domain\Contracts\SettlementPaymentHandler;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Domains\Finance\Domain\ValueObjects\CorporateCardCycle;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Devolução no cartão da empresa: cancela parcelas ainda não faturadas ou cria crédito para a próxima fatura. */
final readonly class CorporateCardRefundHandler implements SettlementPaymentHandler
{
    public const CANCEL = 'uncharge';

    public const CREDIT = 'credit';

    public function __construct(private CorporateCycleQuery $cycles) {}

    public static function name(string $kind): string
    {
        return $kind === self::CANCEL ? 'Cancelamento de parcelas do cartão' : 'Crédito no cartão';
    }

    /** Não é uma forma do cadastro: só a devolução a oferece. */
    public function supports(EntryDirection $direction, SettlementBehavior $behavior): bool
    {
        return false;
    }

    public function account(FinanceContext $context, array $line, Money $amount, CarbonImmutable $on, string $field): int
    {
        $purchase = DB::table('corporate_card_purchases as purchase')->join('corporate_cards as card', 'card.id', '=', 'purchase.card_id')
            ->where('purchase.company_id', $context->companyId)->where('purchase.id', $line['purchase_id'])
            ->first(['purchase.id', 'purchase.purchased_on', 'card.financial_account_id']);
        abort_if($purchase === null, 404);
        $errors = $line['kind'] === self::CANCEL ? $this->charges((int) $purchase->id, $line, $amount, $field) : [];
        if ($on->toDateString() < substr((string) $purchase->purchased_on, 0, 10)) {
            $errors['effective_on'] = 'A devolução não pode ser anterior à compra no cartão.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return (int) $purchase->financial_account_id;
    }

    public function registered(FinanceContext $context, int $paymentId, array $line, Money $amount, CarbonImmutable $on): void
    {
        $scope = ['account_id' => $context->accountId, 'company_id' => $context->companyId];
        if ($line['kind'] === self::CANCEL) {
            foreach ($line['charges'] ?? [] as $part) {
                $share = Money::of($part['amount']);
                if ($share->isPositive()) {
                    DB::table('corporate_card_charge_cancellations')->insert([
                        ...$scope, 'payment_id' => $paymentId, 'charge_id' => (int) $part['id'], 'amount' => $share->decimal(),
                    ]);
                    $this->change((int) $part['id'], $share);
                }
            }

            return;
        }
        $card = DB::table('corporate_cards')->where('id', DB::table('corporate_card_purchases')
            ->where('id', $line['purchase_id'])->value('card_id'))->sole();
        $closing = $this->cycles->execute($card, $on);
        DB::table('corporate_card_charges')->insert([
            ...$scope, 'card_id' => $card->id, 'purchase_id' => (int) $line['purchase_id'], 'direction' => 'credit',
            'sequence' => self::nextCredit((int) $line['purchase_id']), 'payment_id' => $paymentId,
            'posted_on' => $on->toDateString(), 'closing_on' => $closing->toDateString(),
            'due_on' => (new CorporateCardCycle((int) $card->closing_day, (int) $card->due_day))->dueFor($closing)->toDateString(),
            'amount' => $amount->decimal(),
        ]);
    }

    /** Crédito ou parcela reduzida que já entrou em fatura vigente, ou crédito já reembolsado, seguram a devolução. */
    public function ensureReversible(int $paymentId): void
    {
        $touched = DB::table('corporate_card_charges')->where('payment_id', $paymentId)->select('id')
            ->union(DB::table('corporate_card_charge_cancellations')->where('payment_id', $paymentId)->select('charge_id'));
        $bills = CorporateChargeQuery::billLabels($touched);
        if ($bills !== []) {
            throw ValidationException::withMessages([
                '_form' => 'Esta devolução já está '.(count($bills) === 1 ? 'na fatura ' : 'nas faturas ').implode(', ', $bills)
                    .'. Desfaça o fechamento antes, em Cartões a pagar.',
            ]);
        }
        $refunded = DB::table('corporate_card_charges as charge')->where('charge.payment_id', $paymentId)
            ->whereRaw(CorporateChargeQuery::REFUNDED)->exists();
        if ($refunded) {
            throw ValidationException::withMessages([
                '_form' => 'O emissor já reembolsou este crédito. Estorne o reembolso antes, em Cartões a pagar.',
            ]);
        }
    }

    public function reversed(int $paymentId, int $operationId): void
    {
        DB::table('corporate_card_charges')->where('payment_id', $paymentId)->update(['reversal_operation_id' => $operationId]);
        foreach (DB::table('corporate_card_charge_cancellations')->where('payment_id', $paymentId)->orderBy('charge_id')->get() as $row) {
            $this->change((int) $row->charge_id, Money::of($row->amount)->negated());
        }
    }

    public static function nextCredit(int $purchaseId): int
    {
        return (int) DB::table('corporate_card_charges')->where('purchase_id', $purchaseId)->where('direction', 'credit')->max('sequence') + 1;
    }

    /**
     * @param  array<string,mixed>  $line
     * @return array<string,string>
     */
    private function charges(int $purchaseId, array $line, Money $amount, string $field): array
    {
        $open = CorporateChargeQuery::open()->where('charge.purchase_id', $purchaseId)->where('charge.direction', 'charge')
            ->get(['charge.id', 'charge.amount', 'charge.cancelled_amount'])->keyBy('id');
        $errors = [];
        $sum = Money::zero();
        $seen = [];
        foreach ($line['charges'] ?? [] as $index => $part) {
            $share = Money::of($part['amount']);
            $row = $open->get((int) $part['id']);
            $limit = $row === null ? Money::zero() : Money::of($row->amount)->minus(Money::of($row->cancelled_amount));
            if (isset($seen[(int) $part['id']])) {
                $errors["{$field}.charges.{$index}.amount"] = 'Esta parcela já está nesta devolução.';
            } elseif ($share->cents > $limit->cents) {
                $errors["{$field}.charges.{$index}.amount"] = $row === null
                    ? 'Esta parcela já foi faturada ou cancelada. Use o crédito no cartão.'
                    : 'Passa do valor da parcela, de '.$limit->formatted().'.';
            }
            $seen[(int) $part['id']] = true;
            $sum = $sum->plus($share);
        }
        if ($errors === [] && $sum->cents !== $amount->cents) {
            $errors[$field.'.amount'] = 'As parcelas somam '.$sum->formatted().', e o cancelamento é de '.$amount->formatted().'.';
        }

        return $errors;
    }

    private function change(int $chargeId, Money $amount): void
    {
        $current = Money::of(DB::table('corporate_card_charges')->where('id', $chargeId)->value('cancelled_amount'));
        DB::table('corporate_card_charges')->where('id', $chargeId)->update(['cancelled_amount' => $current->plus($amount)->decimal()]);
    }
}
