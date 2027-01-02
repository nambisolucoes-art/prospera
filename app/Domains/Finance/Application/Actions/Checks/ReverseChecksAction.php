<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Checks\ReverseChecksData;
use App\Domains\Finance\Application\Queries\Checks\CheckPositionQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\CheckOccurrence;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use App\Domains\Finance\Domain\Models\FinancialCheck;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Desfaz só o último registro do cheque: compensação, depósito, devolução ou perda lançados por engano. */
final readonly class ReverseChecksAction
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
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(ReverseChecksData $data, AccessNode $node, array $payload): array
    {
        Gate::authorize('account.checks.reverse', $node);

        return $this->submit->execute($node->accountId, $data->batch->submissionKey, 'reverse-checks', $payload,
            function (int $submissionId) use ($data, $node): array {
                $context = $this->findContext->require($node->accountId);
                $checks = $this->lock->execute($context, $data->batch->ids, undoing: true);

                $operations = $this->each->execute($checks, function (FinancialCheck $check) use (
                    $context, $data, $submissionId,
                ): array {
                    if (in_array($check->status, [CheckStatus::InHand, CheckStatus::Issued, CheckStatus::Endorsed], true)) {
                        throw ValidationException::withMessages([
                            '_form' => 'O '.$check->title().' foi usado em uma baixa. Estorne no título.',
                        ]);
                    }
                    $check->ensureStatus([
                        CheckStatus::Deposited, CheckStatus::Cleared, CheckStatus::Returned, CheckStatus::Lost,
                    ], 'estornado');
                    if (! $check->status->isLoose()) {
                        return [$this->undo->execute(
                            $context,
                            $check,
                            $data->reason,
                            $context->today,
                            $data->batch->acknowledged,
                            $submissionId,
                        )];
                    }

                    $from = $check->status;
                    $check->moveTo(CheckStatus::Registered, $context->today);
                    $this->record->execute($check, CheckOccurrence::Reversed, $from, $context->today, reason: $data->reason);

                    return [];
                });
                $this->position->ensure($operations);
                $this->ensureBalances->execute($operations);

                return ['count' => count($checks), 'operation_ids' => $operations];
            });
    }
}
