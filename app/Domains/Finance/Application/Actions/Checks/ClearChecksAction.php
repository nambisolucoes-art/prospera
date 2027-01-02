<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\PostFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Checks\ClearChecksData;
use App\Domains\Finance\Application\Queries\Checks\CheckAccountsQuery;
use App\Domains\Finance\Application\Queries\Checks\CheckPositionQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\CheckAccount;
use App\Domains\Finance\Domain\Enums\CheckKind;
use App\Domains\Finance\Domain\Enums\CheckOccurrence;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialCheck;
use App\Domains\Finance\Domain\ValueObjects\MovementDraft;
use App\Domains\Finance\Domain\ValueObjects\OperationDraft;
use Illuminate\Support\Facades\Gate;

/** O banco confirmou: só agora o dinheiro entra na conta do depósito, ou sai da conta do cheque próprio. */
final readonly class ClearChecksAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockChecksAction $lock,
        private ForEachCheckAction $each,
        private PostFinancialOperationAction $post,
        private RecordCheckOccurrenceAction $record,
        private CheckAccountsQuery $accounts,
        private CheckPositionQuery $position,
        private EnsureFinancialBalancesAction $ensureBalances,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(ClearChecksData $data, AccessNode $node, array $payload): array
    {
        Gate::authorize('account.checks.clear', $node);

        return $this->submit->execute($node->accountId, $data->batch->submissionKey, 'clear-checks', $payload,
            function (int $submissionId) use ($data, $node): array {
                $context = $this->findContext->require($node->accountId);
                $checks = $this->lock->execute($context, $data->batch->ids);
                $accounts = $this->accounts->execute($context);

                $operations = $this->each->execute($checks, function (FinancialCheck $check) use (
                    $context, $data, $accounts, $submissionId,
                ): array {
                    $check->ensureStatus([CheckStatus::Deposited, CheckStatus::Issued], 'compensado');
                    $check->ensureDate($data->effectiveOn, $context->today);
                    $own = $check->kind === CheckKind::Own;
                    $bank = $own ? $check->financial_account_id : (int) $check->deposit_account_id;
                    $transit = $accounts[($own ? CheckAccount::Issued : CheckAccount::Deposit)->value];
                    $value = $own ? $check->money()->negated() : $check->money();
                    $operation = $this->post->execute($context, new OperationDraft(
                        kind: OperationKind::CheckClearing,
                        effectiveOn: $data->effectiveOn,
                        movements: [new MovementDraft($transit, $value->negated()), new MovementDraft($bank, $value)],
                        documentNumber: $data->reference ?? $check->number,
                        description: $check->describe(),
                        submissionId: $submissionId,
                        acknowledged: $data->batch->acknowledged,
                    ), checkBalances: false);

                    $from = $check->status;
                    $check->clearing_operation_id = $operation->id;
                    $check->moveTo(CheckStatus::Cleared, $data->effectiveOn);
                    $this->record->execute(
                        $check,
                        CheckOccurrence::Cleared,
                        $from,
                        $data->effectiveOn,
                        $operation->id,
                        fromAccountId: $own ? $bank : null,
                        toAccountId: $own ? null : $bank,
                        reference: $data->reference,
                    );

                    return [$operation->id];
                });
                $this->position->ensure($operations);
                $this->ensureBalances->execute($operations, '_form', 'effective_on');

                return ['count' => count($checks), 'operation_ids' => $operations];
            });
    }
}
