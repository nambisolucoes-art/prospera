<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\AssertFinancialPeriodOpenAction;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Checks\ReturnChecksData;
use App\Domains\Finance\Application\Queries\Checks\CheckPositionQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\CheckKind;
use App\Domains\Finance\Domain\Enums\CheckOccurrence;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Finance\Domain\Models\FinancialCheck;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Cheque que voltou. Pode ficar na carteira, para reapresentar, ou reabrir o título. O dinheiro volta sempre pelo motor de
 * estorno, da operação mais recente para a mais antiga, cada uma na data original.
 */
final readonly class ReturnChecksAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockChecksAction $lock,
        private ForEachCheckAction $each,
        private UndoCheckStepAction $undo,
        private RecordCheckOccurrenceAction $record,
        private CheckPositionQuery $position,
        private EnsureFinancialBalancesAction $ensureBalances,
        private AssertFinancialPeriodOpenAction $assertPeriod,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(ReturnChecksData $data, AccessNode $node, array $payload): array
    {
        Gate::authorize('account.checks.return', $node);

        return $this->submit->execute($node->accountId, $data->batch->submissionKey, 'return-checks', $payload,
            function (int $submissionId) use ($data, $node): array {
                $context = $this->findContext->require($node->accountId);
                $this->assertPeriod->execute($context, $data->effectiveOn, 'effective_on');
                $checks = $this->lock->execute($context, $data->batch->ids, undoing: true);

                $operations = $this->each->execute($checks, function (FinancialCheck $check) use (
                    $context, $data, $submissionId,
                ): array {
                    $check->ensureStatus($data->toPortfolio ? [CheckStatus::Deposited, CheckStatus::Cleared, CheckStatus::Endorsed]
                        : [CheckStatus::Registered, CheckStatus::InHand, CheckStatus::Deposited, CheckStatus::Cleared,
                            CheckStatus::Endorsed, CheckStatus::Issued], $data->toPortfolio ? 'levado à carteira' : 'devolvido');
                    if ($data->toPortfolio && $check->kind === CheckKind::Own) {
                        throw ValidationException::withMessages(['_form' => 'Cheque próprio não fica em carteira. Reabra o título.']);
                    }
                    $check->ensureDate($data->effectiveOn, $context->today);
                    if ($data->toPortfolio && ! FinancialAccount::query()->whereKey($check->financial_account_id)->value('active')) {
                        throw ValidationException::withMessages(['_form' => 'O caixa do '.$check->title().' está inativo. Reative-o antes.']);
                    }

                    $from = $check->status;
                    $target = $data->toPortfolio ? CheckStatus::InHand : CheckStatus::Registered;
                    $reversals = [];
                    while ($check->status !== $target) {
                        $reversals[] = $this->undo->execute(
                            $context,
                            $check,
                            $data->reason,
                            $data->effectiveOn,
                            $data->batch->acknowledged,
                            $submissionId,
                        );
                    }
                    $check->moveTo($data->toPortfolio ? CheckStatus::InHand : CheckStatus::Returned, $data->effectiveOn);
                    $this->record->execute($check, CheckOccurrence::Returned, $from, $data->effectiveOn, reason: $data->reason);

                    return $reversals;
                });
                $this->position->ensure($operations);
                $this->ensureBalances->execute($operations);

                return ['count' => count($checks), 'operation_ids' => $operations];
            });
    }
}
