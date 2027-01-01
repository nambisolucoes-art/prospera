<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\PostFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\CorporateCards\RefundCardCreditData;
use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\ValueObjects\MovementDraft;
use App\Domains\Finance\Domain\ValueObjects\OperationDraft;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Reembolso do emissor: o crédito cai em conta, sem receita, e deixa de abater faturas (plano 005, seção 9.7). */
final readonly class RefundCardCreditAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockFinancialResourcesAction $lock,
        private PostFinancialOperationAction $post,
        private SplitCardCreditAction $split,
        private CardPositionQuery $position,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(RefundCardCreditData $data, AccessNode $node, int $chargeId, array $payload): array
    {
        Gate::authorize('account.card-bills.refund-credit', $node);

        return $this->submit->execute($node->accountId, $data->submissionKey, 'refund-card-credit', [...$payload, 'charge' => $chargeId],
            function (int $submissionId) use ($data, $node, $chargeId): array {
                $context = $this->findContext->require($node->accountId);
                $find = static fn (): ?\stdClass => CorporateChargeQuery::open()
                    ->join('corporate_cards as card', 'card.id', '=', 'charge.card_id')->where('charge.company_id', $context->companyId)
                    ->where('charge.id', $chargeId)->where('charge.direction', 'credit')
                    ->first(['charge.*', 'card.financial_account_id', 'purchase.card_name']);
                $card = DB::table('corporate_card_charges as charge')->join('corporate_cards as card', 'card.id', '=', 'charge.card_id')
                    ->where('charge.company_id', $context->companyId)->where('charge.id', $chargeId)->where('charge.direction', 'credit')
                    ->value('card.financial_account_id');
                abort_if($card === null, 404);
                $this->lock->execute($context, [], [(int) $card, $data->financialAccountId]);
                $credit = $find();
                if ($credit === null) {
                    throw ValidationException::withMessages(['_form' => 'Este crédito já entrou em fatura, foi reembolsado ou estornado.']);
                }
                $limit = Money::of($credit->amount);
                $errors = [
                    ...(! $data->amount->isPositive() ? ['amount' => 'Informe um valor maior que zero.'] : []),
                    ...($data->amount->cents > $limit->cents ? ['amount' => 'Passa do crédito, de '.$limit->formatted().'.'] : []),
                    ...($data->effectiveOn->toDateString() < substr((string) $credit->posted_on, 0, 10)
                        ? ['effective_on' => 'O depósito não pode ser anterior ao crédito.'] : []),
                ];
                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }
                PayCardBillsAction::account($context, $data->financialAccountId);
                if ($data->amount->cents < $limit->cents) {
                    $this->split->execute(
                        $credit,
                        $data->amount,
                        substr((string) $credit->closing_on, 0, 10),
                        substr((string) $credit->due_on, 0, 10),
                    );
                }
                $label = 'Reembolso do emissor, '.$credit->card_name;
                $operation = $this->post->execute($context, new OperationDraft(
                    kind: OperationKind::CardCreditRefund,
                    effectiveOn: $data->effectiveOn,
                    movements: [
                        new MovementDraft($data->financialAccountId, $data->amount, $label),
                        new MovementDraft((int) $credit->financial_account_id, $data->amount->negated(), $label),
                    ],
                    documentNumber: $data->reference,
                    description: $label,
                    submissionId: $submissionId,
                    acknowledged: $data->acknowledged,
                ), checkBalances: false);
                DB::table('corporate_card_credit_refunds')->insert([
                    'account_id' => $context->accountId, 'company_id' => $context->companyId, 'operation_id' => $operation->id,
                    'charge_id' => $chargeId, 'amount' => $data->amount->decimal(),
                ]);
                $this->position->ensure([(int) $credit->financial_account_id]);
                AuditLog::record('corporate-purchase', (int) $credit->purchase_id, $context->accountId, 'credit-refunded', $label, [
                    'amount' => ['label' => 'Valor depositado', 'before' => null, 'after' => $data->amount->formatted()],
                    'operation' => ['label' => 'Operação', 'before' => null, 'after' => (string) $operation->number],
                ], $context->companyId);

                return ['operation_id' => $operation->id];
            });
    }
}
