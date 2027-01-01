<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Settlements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\ReverseLaterAdjustmentsAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Data\Settlements\ReverseSettlementData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;

final readonly class ReverseSettlementAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
        private RunFinancialSubmissionAction $submit,
        private LockFinancialResourcesAction $lock,
        private UndoSettlementAction $undo,
        private ReverseLaterAdjustmentsAction $reverseAdjustments,
        private EnsureFinancialBalancesAction $ensureBalances,
    ) {}

    /** @return array<string,mixed> */
    public function execute(
        ReverseSettlementData $data,
        AccessNode $node,
        EntryDirection $direction,
        int $entryId,
        int $operationId,
    ): array {
        $this->authorize->execute($direction, 'reverse', $node);
        $payload = ['entry' => $entryId, 'operation' => $operationId, 'reason' => $data->reason, 'version' => $data->version,
            'adjustments' => $data->withAdjustments];

        return $this->submit->execute($node->accountId, $data->submissionKey, 'reverse-settlement', $payload,
            function (int $submissionId) use ($data, $node, $direction, $entryId, $operationId): array {
                $context = $this->findContext->require($node->accountId);
                $entry = FinancialEntry::lockVersion($context->companyId, $direction, $entryId, $data->version);
                $this->lock->execute($context, [$operationId], withAdjustments: $data->withAdjustments);
                $reversal = $this->undo->execute(
                    $context,
                    $entry,
                    $operationId,
                    $data->reason,
                    $data->acknowledged || $data->withAdjustments,
                    checkBalances: false,
                    submissionId: $submissionId,
                );
                $this->undo->ensureRefundsCovered($entry);
                $adjustments = $data->withAdjustments
                    ? $this->reverseAdjustments->execute($context, $reversal, $data->reason, $submissionId) : [];
                $this->ensureBalances->execute([$reversal->id, ...$adjustments]);

                return ['operation_id' => $reversal->id, 'entry_id' => $entry->id];
            });
    }
}
