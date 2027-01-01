<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Movements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\PostFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Movements\CreateBalanceAdjustmentData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Finance\Domain\ValueObjects\MovementDraft;
use App\Domains\Finance\Domain\ValueObjects\OperationDraft;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CreateBalanceAdjustmentAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockFinancialResourcesAction $lock,
        private UndoBalanceOperationAction $undo,
        private PostFinancialOperationAction $post,
        private EnsureFinancialBalancesAction $ensureBalances,
    ) {}

    /** @return array<string,mixed> */
    public function execute(CreateBalanceAdjustmentData $data, AccessNode $node): array
    {
        Gate::authorize('account.balance-adjustments.create', $node);
        Gate::authorize('account.financial-balances.view', $node);
        if ($data->replacesId !== null) {
            $this->undo->authorize($node, $data->replacesId);
        }
        $payload = [
            'account' => $data->financialAccountId, 'counted' => $data->countedBalance->decimal(),
            'reason' => $data->reason,
            'on' => $data->effectiveOn->toDateString(), 'document' => $data->documentNumber,
            'description' => $data->description, 'replaces' => $data->replacesId,
        ];

        return $this->submit->execute($node->accountId, $data->submissionKey, 'balance-adjustment', $payload,
            function (int $submissionId) use ($data, $node): array {
                $context = $this->findContext->require($node->accountId);
                $posted = [];
                if ($data->replacesId !== null) {
                    $this->lock->execute($context, [$data->replacesId], [$data->financialAccountId]);
                    $posted[] = $this->undo->execute(
                        $context,
                        $data->replacesId,
                        (string) $data->replaceReason,
                        $data->acknowledged,
                        checkBalances: false,
                        submissionId: $submissionId,
                    )->id;
                }
                $account = FinancialAccount::query()->where('company_id', $context->companyId)
                    ->where('system_managed', false)->lockForUpdate()->find($data->financialAccountId);
                if ($account === null || ! $account->active) {
                    throw ValidationException::withMessages(['financial_account_id' => 'Selecione uma conta ativa.']);
                }
                $computed = Money::of(DB::table('financial_daily_totals')->where('financial_account_id', $account->id)
                    ->where('effective_on', '<=', $data->effectiveOn->toDateString())->sum(DB::raw('inflow + outflow')));
                $difference = $data->countedBalance->minus($computed);
                if ($difference->isZero()) {
                    throw ValidationException::withMessages([
                        'counted_balance' => 'O saldo contado é igual ao do sistema. Não há o que ajustar.',
                    ]);
                }
                $draft = new OperationDraft(
                    kind: OperationKind::Adjustment,
                    effectiveOn: $data->effectiveOn,
                    movements: [new MovementDraft($account->id, $difference, role: 'adjustment')],
                    documentNumber: $data->documentNumber,
                    description: $data->description,
                    reason: $data->reason,
                    replacesId: $data->replacesId,
                    countedBalance: $data->countedBalance,
                    computedBalance: $computed,
                    submissionId: $submissionId,
                    acknowledged: $data->acknowledged,
                );
                $operation = $this->post->execute($context, $draft, checkBalances: false);
                $this->ensureBalances->execute([...$posted, $operation->id]);

                return ['operation_id' => $operation->id];
            });
    }
}
