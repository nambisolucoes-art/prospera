<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Settlements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\ReverseLaterAdjustmentsAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Data\Settlements\ReverseBatchData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Estorna as baixas confirmadas, cada uma na data original. Ou todas são estornadas, ou nenhuma. */
final readonly class ReverseBatchAction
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
    public function execute(ReverseBatchData $data, AccessNode $node, EntryDirection $direction): array
    {
        $this->authorize->execute($direction, 'reverse', $node);
        $payload = ['direction' => $direction->value, 'operations' => $data->operationIds, 'reason' => $data->reason,
            'adjustments' => $data->withAdjustments];

        return $this->submit->execute($node->accountId, $data->submissionKey, 'reverse-batch', $payload,
            function (int $submissionId) use ($data, $node, $direction): array {
                $context = $this->findContext->require($node->accountId);
                $owners = DB::table('financial_settlements')->where('company_id', $context->companyId)
                    ->where('direction', $direction->value)->where('purpose', 'settlement')
                    ->whereIn('operation_id', $data->operationIds)->pluck('entry_id', 'operation_id');
                abort_if($owners->count() !== count($data->operationIds), 404);
                $entries = FinancialEntry::query()->where('company_id', $context->companyId)
                    ->whereIn('id', $owners->unique()->values())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $this->lock->execute($context, $data->operationIds, withAdjustments: $data->withAdjustments);

                $positions = array_flip($data->operationIds);
                $errors = [];
                $reversals = [];
                // A mais recente sai primeiro: uma baixa pode depender da anterior.
                foreach ($owners->sortKeysDesc() as $operationId => $entryId) {
                    try {
                        $reversals[] = $this->undo->execute(
                            $context,
                            $entries->get($entryId) ?? abort(404),
                            $operationId,
                            $data->reason,
                            $data->acknowledged || $data->withAdjustments,
                            checkBalances: false,
                            submissionId: $submissionId,
                        );
                    } catch (ValidationException $exception) {
                        if (isset($exception->errors()['acknowledged'])) {
                            throw $exception;
                        }
                        $errors['operations.'.$positions[$operationId]] = $exception->getMessage();
                    }
                }
                foreach ($errors === [] ? $entries : [] as $entry) {
                    try {
                        $this->undo->ensureRefundsCovered($entry);
                    } catch (ValidationException $exception) {
                        $errors['operations.'.$positions[$owners->search($entry->id)]] = $exception->getMessage();
                    }
                }
                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }

                $posted = [];
                foreach ($reversals as $reversal) {
                    $posted[] = $reversal->id;
                    if ($data->withAdjustments) {
                        array_push($posted, ...$this->reverseAdjustments->execute($context, $reversal, $data->reason, $submissionId));
                    }
                }
                $this->ensureBalances->execute($posted);

                return ['count' => count($reversals)];
            });
    }
}
