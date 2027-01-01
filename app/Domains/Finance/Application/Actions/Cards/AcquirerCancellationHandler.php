<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Finance\Domain\Contracts\SettlementPaymentHandler;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Domains\Finance\Domain\ValueObjects\CardReceivableBalance;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cancelamento na operadora: a devolução reduz os repasses em aberto da venda, e nada sai do banco. */
final readonly class AcquirerCancellationHandler implements SettlementPaymentHandler
{
    public const NAME = 'Cancelamento na operadora';

    /** Não é uma forma do cadastro: só a devolução a oferece. */
    public function supports(EntryDirection $direction, SettlementBehavior $behavior): bool
    {
        return false;
    }

    public function account(FinanceContext $context, array $line, Money $amount, CarbonImmutable $on, string $field): int
    {
        $sale = DB::table('card_transactions')->where('company_id', $context->companyId)->where('id', $line['sale_id'])->firstOrFail();
        $rows = DB::table('card_receivables')->where('transaction_id', $sale->id)->get()->keyBy('id');
        $errors = [];
        $seen = [];
        foreach ($line['receivables'] ?? [] as $index => $part) {
            $row = $rows->get((int) $part['id']);
            abort_if($row === null, 404);
            if (isset($seen[(int) $part['id']])) {
                $errors["{$field}.receivables.{$index}.amount"] = 'Este recebível já está nesta devolução.';
            }
            $seen[(int) $part['id']] = true;
            $open = CardReceivableBalance::of($row)->open;
            if (Money::of($part['amount'])->cents > $open->cents) {
                $errors["{$field}.receivables.{$index}.amount"] = 'Passa do que falta repassar, de '.$open->formatted().'.';
            }
        }
        $sum = self::total($line);
        if ($errors === [] && $sum->cents !== $amount->cents) {
            $errors[$field.'.amount'] = 'Os recebíveis somam '.$sum->formatted().', e o cancelamento é de '.$amount->formatted().'.';
        }
        if ($on->toDateString() < substr((string) $sale->sold_on, 0, 10)) {
            $errors['effective_on'] = 'A devolução não pode ser anterior à venda no cartão.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return (int) $sale->financial_account_id;
    }

    public function registered(FinanceContext $context, int $paymentId, array $line, Money $amount, CarbonImmutable $on): void
    {
        foreach ($line['receivables'] ?? [] as $part) {
            $share = Money::of($part['amount']);
            if ($share->isZero()) {
                continue;
            }
            DB::table('card_receivable_cancellations')->insert([
                'account_id' => $context->accountId, 'company_id' => $context->companyId, 'payment_id' => $paymentId,
                'receivable_id' => (int) $part['id'], 'amount' => $share->decimal(),
            ]);
            $this->change((int) $part['id'], $share);
        }
    }

    public function ensureReversible(int $paymentId): void {}

    public function reversed(int $paymentId, int $operationId): void
    {
        foreach (DB::table('card_receivable_cancellations')->where('payment_id', $paymentId)->orderBy('receivable_id')->get() as $row) {
            $this->change((int) $row->receivable_id, Money::of($row->amount)->negated());
        }
    }

    /** @param array<string,mixed> $line */
    public static function total(array $line): Money
    {
        return Money::sum(array_map(static fn (array $part): Money => Money::of($part['amount']), $line['receivables'] ?? []));
    }

    private function change(int $receivableId, Money $amount): void
    {
        $current = Money::of(DB::table('card_receivables')->where('id', $receivableId)->value('cancelled_amount'));
        DB::table('card_receivables')->where('id', $receivableId)->update(['cancelled_amount' => $current->plus($amount)->decimal()]);
    }
}
