<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Settlements;

use App\Domains\Finance\Domain\Contracts\SettlementPaymentHandler;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Finance\Domain\ValueObjects\SettlementPayment;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Confere as formas de uma baixa ou devolução e acha quem executa cada uma. Interna: nada é gravado aqui. */
final readonly class PreparePaymentsAction
{
    /** @param iterable<SettlementPaymentHandler> $handlers */
    public function __construct(#[Tag('finance.payment-handler')] private iterable $handlers) {}

    /**
     * @param  EntryDirection  $flow  Receber ou pagar: na devolução, é o lado contrário do lançamento
     * @param  array<int,array<string,mixed>>  $lines  A posição identifica o campo de erro
     * @param  bool  $cards  A devolução só sai ou entra direto de caixa ou banco
     * @return array{payments:list<SettlementPayment>,errors:array<string,string>,total:Money}
     */
    public function execute(
        FinanceContext $context,
        EntryDirection $flow,
        array $lines,
        CarbonImmutable $on,
        string $prefix,
        bool $cards = true,
    ): array {
        $methods = DB::table('payment_methods')->where('account_id', $context->accountId)
            ->whereIn('id', array_column($lines, 'payment_method_id'))->get()->keyBy('id');
        $accounts = DB::table('financial_accounts')->where('company_id', $context->companyId)->pluck('name', 'id');
        $errors = [];
        $payments = [];
        $total = Money::zero();
        foreach ($lines as $index => $line) {
            $field = "{$prefix}.{$index}";
            $amount = Money::of($line['amount']);
            $total = $total->plus($amount);
            if (! $amount->isPositive()) {
                $errors[$field.'.amount'] = 'Informe um valor maior que zero.';
            }
            $method = $methods->get((int) $line['payment_method_id']);
            $behavior = SettlementBehavior::tryFrom((string) ($method->{$flow->behaviorColumn()} ?? ''));
            if ($method === null || ! $method->active || $behavior === null || $behavior === SettlementBehavior::Withheld) {
                $errors[$field.'.payment_method_id'] = 'Selecione uma forma ativa deste lado.';

                continue;
            }
            $handler = null;
            foreach ($this->handlers as $candidate) {
                if (($cards || $behavior === SettlementBehavior::Direct) && $candidate->supports($flow, $behavior)) {
                    $handler = $candidate;
                }
            }
            if ($handler === null) {
                $errors[$field.'.payment_method_id'] = 'A baixa ainda não está disponível para esta forma.';

                continue;
            }
            try {
                $accountId = $handler->account($context, $line, $amount, $on, $field);
                $payments[] = new SettlementPayment(
                    amount: $amount,
                    methodName: $method->name,
                    behavior: $behavior,
                    methodId: (int) $method->id,
                    financialAccountId: $accountId,
                    accountName: $accounts->get($accountId),
                    reference: $line['reference'] ?? null,
                    handler: $handler,
                    line: $line,
                );
            } catch (ValidationException $exception) {
                $errors += array_map(static fn (array $messages): string => (string) $messages[0], $exception->errors());
            }
        }

        return ['payments' => $payments, 'errors' => $errors, 'total' => $total];
    }
}
