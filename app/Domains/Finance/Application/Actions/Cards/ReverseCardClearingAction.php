<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\ReverseLaterAdjustmentsAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Cards\ReverseCardOperationData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use Illuminate\Support\Facades\Gate;

final readonly class ReverseCardClearingAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockFinancialResourcesAction $lock,
        private UndoCardClearingAction $undo,
        private ReverseLaterAdjustmentsAction $reverseAdjustments,
        private EnsureFinancialBalancesAction $ensureBalances,
    ) {}

    /** @return array<string,mixed> */
    public function execute(ReverseCardOperationData $data, AccessNode $node, int $operationId): array
    {
        Gate::authorize('account.card-receivables.reverse', $node);
        $payload = ['operation' => $operationId, 'reason' => $data->reason, 'adjustments' => $data->withAdjustments];

        return $this->submit->execute($node->accountId, $data->submissionKey, 'reverse-card-clearing', $payload,
            function (int $submissionId) use ($data, $node, $operationId): array {
                $context = $this->findContext->require($node->accountId);
                $operation = $this->undo->find($context, $operationId);
                FinancialEntry::query()->whereIn('id', $this->undo->entryIds($operation->id))->orderBy('id')
                    ->lockForUpdate()->pluck('id');
                $this->lock->execute($context, [$operation->id], withAdjustments: $data->withAdjustments);
                $reversal = $this->undo->execute(
                    $context,
                    $operation,
                    $data->reason,
                    $data->acknowledged || $data->withAdjustments,
                    $submissionId,
                );
                $this->undo->ensureAdjustmentsCovered(operationId: $operation->id);
                $adjustments = $data->withAdjustments
                    ? $this->reverseAdjustments->execute($context, $reversal, $data->reason, $submissionId) : [];
                $this->ensureBalances->execute([$reversal->id, ...$adjustments]);

                return ['operation_id' => $reversal->id];
            });
    }
}
