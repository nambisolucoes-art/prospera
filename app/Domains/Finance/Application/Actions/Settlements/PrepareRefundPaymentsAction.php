<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Settlements;

use App\Domains\Finance\Application\Actions\Cards\AcquirerCancellationHandler;
use App\Domains\Finance\Application\Actions\CorporateCards\CorporateCardRefundHandler;
use App\Domains\Finance\Application\Data\Settlements\CreateRefundData;
use App\Domains\Finance\Application\Queries\Cards\CardRefundQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateRefundQuery;
use App\Domains\Finance\Domain\Enums\SettlementBehavior;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Finance\Domain\ValueObjects\SettlementPayment;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Como o dinheiro de uma devolução volta: direto de caixa ou banco, cancelado na operadora ou descontado
 * por ela depois, ou, na compra, por parcela cancelada ou crédito no cartão da empresa.
 * Interna: nada é gravado aqui.
 */
final readonly class PrepareRefundPaymentsAction
{
    public function __construct(
        private PreparePaymentsAction $prepare,
        private AcquirerCancellationHandler $cancellation,
        private CardRefundQuery $cards,
        private CorporateCardRefundHandler $corporate,
        private CorporateRefundQuery $purchases,
    ) {}

    /** @return array{payments:list<SettlementPayment>,errors:array<string,string>,total:Money,withheld:Money,sale_id:?int} */
    public function execute(FinanceContext $context, FinancialEntry $entry, CreateRefundData $data): array
    {
        $direct = array_filter($data->payments, static fn (array $line): bool => $line['kind'] === CreateRefundData::DIRECT);
        $prepared = $this->prepare->execute(
            $context,
            $entry->direction->opposite(),
            $direct,
            $data->effectiveOn,
            'payments',
            cards: false,
        );
        ['payments' => $payments, 'errors' => $errors, 'total' => $total] = $prepared;
        $limits = $this->cards->limits($entry->id);
        $purchaseLimits = $this->purchases->limits($entry->id);
        $withheld = Money::zero();
        $saleId = null;
        $cancelled = [];
        $uncharged = [];
        foreach ($data->payments as $index => $line) {
            if ($line['kind'] === CreateRefundData::DIRECT) {
                continue;
            }
            $field = "payments.{$index}";
            $amount = Money::of($line['amount']);
            $total = $total->plus($amount);
            if (in_array($line['kind'], [CorporateCardRefundHandler::CANCEL, CorporateCardRefundHandler::CREDIT], true)) {
                if ($line['kind'] === CorporateCardRefundHandler::CANCEL) {
                    if (isset($uncharged[$line['purchase_id']])) {
                        $errors[$field.'.amount'] = 'Esta compra já está em outra linha de cancelamento. Some os valores em uma só.';

                        continue;
                    }
                    $uncharged[$line['purchase_id']] = true;
                }
                $payment = $this->corporate($context, $line, $amount, $data->effectiveOn, $field, $purchaseLimits, $errors);
                if ($payment !== null) {
                    $payments[] = $payment;
                }

                continue;
            }
            abort_if(! isset($limits[$line['sale_id']]), 404);
            if (! $amount->isPositive()) {
                $errors[$field.'.amount'] = 'Informe um valor maior que zero.';
            }
            $limits[$line['sale_id']] = $limits[$line['sale_id']]->minus($amount);
            if ($limits[$line['sale_id']]->isNegative()) {
                $errors[$field.'.amount'] = 'Passa do que esta venda no cartão ainda pode devolver, de '
                    .$limits[$line['sale_id']]->plus($amount)->formatted().'.';
            }
            if ($line['kind'] === CreateRefundData::WITHHOLD) {
                if ($data->outcome === CreateRefundData::OWED) {
                    $errors[$field.'.kind'] = 'Com a dívida mantida, a operadora não desconta. Use outra forma.';
                } elseif ($saleId !== null) {
                    $errors[$field.'.kind'] = 'Informe uma só linha a descontar pela operadora.';
                }
                $withheld = $amount;
                $saleId = (int) $line['sale_id'];

                continue;
            }
            if (isset($cancelled[$line['sale_id']])) {
                $errors[$field.'.amount'] = 'Esta venda já está em outra linha de cancelamento. Some os valores em uma só.';

                continue;
            }
            $cancelled[$line['sale_id']] = true;
            try {
                $accountId = $this->cancellation->account($context, $line, $amount, $data->effectiveOn, $field);
            } catch (ValidationException $exception) {
                $errors += array_map(static fn (array $messages): string => (string) $messages[0], $exception->errors());

                continue;
            }
            $payments[] = new SettlementPayment(
                amount: $amount,
                methodName: AcquirerCancellationHandler::NAME,
                behavior: SettlementBehavior::Acquirer,
                financialAccountId: $accountId,
                accountName: DB::table('financial_accounts')->where('id', $accountId)->value('name'),
                reference: $line['reference'] ?? null,
                handler: $this->cancellation,
                line: $line,
            );
        }

        return ['payments' => $payments, 'errors' => $errors, 'total' => $total, 'withheld' => $withheld, 'sale_id' => $saleId];
    }

    /**
     * Até o que foi pago nesta compra pelo cartão, menos cancelamentos e créditos já dados.
     *
     * @param  array<string,mixed>  $line
     * @param  array<int,Money>  $limits
     * @param  array<string>  $errors
     */
    private function corporate(
        FinanceContext $context,
        array $line,
        Money $amount,
        CarbonImmutable $on,
        string $field,
        array &$limits,
        array &$errors,
    ): ?SettlementPayment {
        $purchase = (int) $line['purchase_id'];
        abort_if(! isset($limits[$purchase]), 404);
        if (! $amount->isPositive()) {
            $errors[$field.'.amount'] = 'Informe um valor maior que zero.';
        }
        $limits[$purchase] = $limits[$purchase]->minus($amount);
        if ($limits[$purchase]->isNegative()) {
            $errors[$field.'.amount'] = 'Passa do que ainda pode voltar por este cartão, de '
                .$limits[$purchase]->plus($amount)->formatted().'.';
        }
        try {
            $accountId = $this->corporate->account($context, $line, $amount, $on, $field);
        } catch (ValidationException $exception) {
            $errors += array_map(static fn (array $messages): string => (string) $messages[0], $exception->errors());

            return null;
        }

        return new SettlementPayment(
            amount: $amount,
            methodName: CorporateCardRefundHandler::name($line['kind']),
            behavior: SettlementBehavior::CorporateCard,
            financialAccountId: $accountId,
            accountName: DB::table('financial_accounts')->where('id', $accountId)->value('name'),
            reference: $line['reference'] ?? null,
            handler: $this->corporate,
            line: $line,
        );
    }
}
