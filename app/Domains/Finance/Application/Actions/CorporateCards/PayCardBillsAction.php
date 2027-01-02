<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\PostFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\CorporateCards\PayCardBillsData;
use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Finance\Domain\ValueObjects\MovementDraft;
use App\Domains\Finance\Domain\ValueObjects\OperationDraft;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Registra uma saída que paga uma ou mais faturas: um movimento no banco e um por cartão (plano 005, seção 9.6). */
final readonly class PayCardBillsAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockFinancialResourcesAction $lock,
        private PostFinancialOperationAction $post,
        private EnsureFinancialBalancesAction $ensureBalances,
        private CardPositionQuery $position,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(PayCardBillsData $data, AccessNode $node, array $payload): array
    {
        Gate::authorize('account.card-bills.pay', $node);

        return $this->submit->execute($node->accountId, $data->submissionKey, 'pay-card-bills', $payload,
            function (int $submissionId) use ($data, $node): array {
                $context = $this->findContext->require($node->accountId);
                $bills = fn (): Collection => DB::table('corporate_card_bills as bill')
                    ->join('corporate_cards as card', 'card.id', '=', 'bill.card_id')->where('bill.company_id', $context->companyId)
                    ->whereIn('bill.id', array_column($data->bills, 'id'))->select(['bill.*', 'card.financial_account_id'])
                    ->selectRaw(CorporateChargeQuery::PAID.' as paid')->get()->keyBy('id');
                $known = $bills();
                abort_if($known->count() !== count($data->bills), 404);
                $cards = array_values($known->pluck('financial_account_id')->unique()->map(intval(...))->all());
                $this->lock->execute($context, [], [...$cards, $data->financialAccountId]);
                $known = $bills();
                $account = self::account($context, $data->financialAccountId);
                $this->validate($data, $known);

                $total = Money::sum(array_column($data->bills, 'amount'));
                $shares = [];
                $names = [];
                foreach ($data->bills as $row) {
                    $bill = $known->get($row['id']);
                    $shares[(int) $bill->financial_account_id][] = $row['amount'];
                    $names[] = CorporateChargeQuery::month($bill->reference_month).' do '.$bill->card_name;
                }
                ksort($shares);
                // Só nomes inteiros, e o resto como quantidade: a composição lista todas.
                $shown = $names;
                do {
                    $rest = count($names) - count($shown);
                    $label = (count($names) === 1 ? 'Fatura ' : 'Faturas ').implode(', ', $shown).($rest > 0 ? " e mais {$rest}" : '');
                } while (mb_strlen($label) > 200 && array_pop($shown) !== null);
                $movements = [new MovementDraft($data->financialAccountId, $total->negated(), $label)];
                foreach ($shares as $card => $amounts) {
                    $movements[] = new MovementDraft($card, Money::sum($amounts), $label);
                }
                $operation = $this->post->execute($context, new OperationDraft(
                    kind: OperationKind::CardBillPayment,
                    effectiveOn: $data->effectiveOn,
                    movements: $movements,
                    documentNumber: $data->reference,
                    description: $label,
                    submissionId: $submissionId,
                    acknowledged: $data->acknowledged,
                ), checkBalances: false);
                $this->ensureBalances->execute([$operation->id], 'financial_account_id', 'effective_on');
                DB::table('corporate_card_bill_payments')->insert(array_map(static fn (array $row): array => [
                    'account_id' => $context->accountId, 'company_id' => $context->companyId, 'operation_id' => $operation->id,
                    'bill_id' => $row['id'], 'financial_account_id' => $data->financialAccountId, 'account_name' => $account,
                    'amount' => $row['amount']->decimal(), 'notes' => $data->notes,
                ], $data->bills));
                $this->position->ensure($cards);
                foreach ($data->bills as $row) {
                    $bill = $known->get($row['id']);
                    AuditLog::record('card-bill', $row['id'], $context->accountId, 'bill-paid',
                        'Fatura '.CorporateChargeQuery::month($bill->reference_month).' do '.$bill->card_name, [
                            'amount' => ['label' => 'Valor pago', 'before' => null, 'after' => $row['amount']->formatted()],
                            'account' => ['label' => 'Conta', 'before' => null, 'after' => $account],
                            'operation' => ['label' => 'Operação', 'before' => null, 'after' => (string) $operation->number],
                        ], $context->companyId);
                }

                return ['operation_id' => $operation->id];
            });
    }

    /** Caixa ou banco ativo da empresa, pelo nome. */
    public static function account(FinanceContext $context, int $id): string
    {
        $name = DB::table('financial_accounts as account')->join('financial_account_types as type', 'type.id', '=', 'account.type_id')
            ->where('account.company_id', $context->companyId)->where('account.active', true)->where('account.system_managed', false)
            ->whereIn('type.nature', ['cash', 'institution'])->where('account.id', $id)->value('account.name');
        if ($name === null) {
            throw ValidationException::withMessages(['financial_account_id' => 'Selecione um caixa ou banco ativo.']);
        }

        return (string) $name;
    }

    /** @param Collection<array-key,\stdClass> $bills */
    private function validate(PayCardBillsData $data, Collection $bills): void
    {
        $paidOn = $data->effectiveOn->toDateString();
        // Dívida trazida por carga só existe a partir da data de início dela.
        $openings = DB::table('corporate_card_bill_charges as billed')
            ->join('corporate_card_charges as charge', 'charge.id', '=', 'billed.charge_id')
            ->join('corporate_card_purchases as purchase', 'purchase.id', '=', 'charge.purchase_id')
            ->join('financial_operations as operation', 'operation.id', '=', 'purchase.operation_id')
            ->whereIn('billed.bill_id', $bills->keys())->whereNull('billed.released_at')
            ->groupBy('billed.bill_id')->selectRaw('billed.bill_id, MAX(operation.effective_on) as day')->pluck('day', 'bill_id');
        $errors = [];
        foreach ($data->bills as $index => $row) {
            $bill = $bills->get($row['id']);
            $open = Money::of($bill->total)->minus(Money::of($bill->paid));
            if ($bill->reopened_at !== null) {
                $errors["bills.{$index}.amount"] = 'O fechamento desta fatura foi desfeito. Atualize a lista.';
            } elseif (! $row['amount']->isPositive()) {
                $errors["bills.{$index}.amount"] = 'Informe um valor maior que zero.';
            } elseif ($row['amount']->cents > $open->cents) {
                $errors["bills.{$index}.amount"] = $open->isZero() ? 'Esta fatura já está paga.'
                    : 'Passa do que falta pagar, de '.$open->formatted().'.';
            }
            $first = max(substr((string) $bill->closed_on, 0, 10), substr((string) $openings->get($bill->id), 0, 10));
            if ($paidOn < $first) {
                $errors['effective_on'] = 'O pagamento não pode ser anterior a '.CarbonImmutable::parse($first)->format('d/m/Y')
                    .', quando a fatura do '.$bill->card_name.' passou a existir.';
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }
}
