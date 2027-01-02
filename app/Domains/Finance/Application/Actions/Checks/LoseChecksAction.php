<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\AssertFinancialPeriodOpenAction;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Checks\LoseChecksData;
use App\Domains\Finance\Application\Queries\Checks\CheckPositionQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\CheckOccurrence;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use App\Domains\Finance\Domain\Models\FinancialCheck;
use Illuminate\Support\Facades\Gate;

/** Cheque extraviado. Se quitava um título, a baixa é estornada e a cobrança ou a dívida reabre. */
final readonly class LoseChecksAction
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
    public function execute(LoseChecksData $data, AccessNode $node, array $payload): array
    {
        Gate::authorize('account.checks.lose', $node);

        return $this->submit->execute($node->accountId, $data->batch->submissionKey, 'lose-checks', $payload,
            function (int $submissionId) use ($data, $node): array {
                $context = $this->findContext->require($node->accountId);
                $this->assertPeriod->execute($context, $data->effectiveOn, 'effective_on');
                $checks = $this->lock->execute($context, $data->batch->ids, undoing: true);

                $operations = $this->each->execute($checks, function (FinancialCheck $check) use (
                    $context, $data, $submissionId,
                ): array {
                    $check->ensureStatus([CheckStatus::Registered, CheckStatus::InHand, CheckStatus::Issued], 'marcado como perdido');
                    $check->ensureDate($data->effectiveOn, $context->today);

                    $from = $check->status;
                    $reversals = $from === CheckStatus::Registered ? [] : [$this->undo->execute(
                        $context,
                        $check,
                        $data->reason,
                        $data->effectiveOn,
                        $data->batch->acknowledged,
                        $submissionId,
                    )];
                    $check->moveTo(CheckStatus::Lost, $data->effectiveOn);
                    $this->record->execute($check, CheckOccurrence::Lost, $from, $data->effectiveOn, reason: $data->reason);

                    return $reversals;
                });
                $this->position->ensure($operations);
                $this->ensureBalances->execute($operations);

                return ['count' => count($checks), 'operation_ids' => $operations];
            });
    }
}
