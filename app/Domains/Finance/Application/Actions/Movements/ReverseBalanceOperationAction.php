<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Movements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\ReverseLaterAdjustmentsAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Movements\ReverseOperationData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;

final readonly class ReverseBalanceOperationAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockFinancialResourcesAction $lock,
        private UndoBalanceOperationAction $undo,
        private ReverseLaterAdjustmentsAction $reverseAdjustments,
        private EnsureFinancialBalancesAction $ensureBalances,
    ) {}

    /** @return array<string,mixed> */
    public function execute(ReverseOperationData $data, AccessNode $node, int $operationId): array
    {
        $this->undo->authorize($node, $operationId);
        $payload = ['operation' => $operationId, 'reason' => $data->reason, 'adjustments' => $data->withAdjustments];

        return $this->submit->execute($node->accountId, $data->submissionKey, 'reverse-balance-operation', $payload,
            function (int $submissionId) use ($data, $node, $operationId): array {
                $context = $this->findContext->require($node->accountId);
                $this->lock->execute($context, [$operationId], withAdjustments: $data->withAdjustments);
                $reversal = $this->undo->execute(
                    $context,
                    $operationId,
                    $data->reason,
                    $data->acknowledged || $data->withAdjustments,
                    checkBalances: false,
                    submissionId: $submissionId,
                );
                $adjustments = $data->withAdjustments
                    ? $this->reverseAdjustments->execute($context, $reversal, $data->reason, $submissionId) : [];
                $this->ensureBalances->execute([$reversal->id, ...$adjustments]);

                return ['operation_id' => $reversal->id];
            });
    }
}
