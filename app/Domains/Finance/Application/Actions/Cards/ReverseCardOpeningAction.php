<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\ReverseFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Cards\ReverseCardOperationData;
use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Desfaz uma carga inteira de repasses anteriores, enquanto nenhum foi compensado. */
final readonly class ReverseCardOpeningAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockFinancialResourcesAction $lock,
        private ReverseFinancialOperationAction $reverse,
        private CardPositionQuery $position,
    ) {}

    /** @return array<string,mixed> */
    public function execute(ReverseCardOperationData $data, AccessNode $node, int $operationId): array
    {
        Gate::authorize('account.card-receivables.import', $node);

        return $this->submit->execute($node->accountId, $data->submissionKey, 'reverse-card-opening',
            ['operation' => $operationId, 'reason' => $data->reason],
            function (int $submissionId) use ($data, $node, $operationId): array {
                $context = $this->findContext->require($node->accountId);
                $operation = FinancialOperation::query()->where('company_id', $context->companyId)
                    ->where('kind', OperationKind::CardOpening)->findOrFail($operationId);
                $this->lock->execute($context, [$operation->id]);
                $sales = DB::table('card_transactions')->where('operation_id', $operation->id)->get(['id', 'financial_account_id']);
                // A carga de cartão da empresa usa a mesma espécie de operação e tem estorno próprio.
                abort_if($sales->isEmpty(), 404);
                $deposits = array_unique(array_merge(...$sales->map(
                    static fn (\stdClass $sale): array => AcquirerPaymentHandler::deposits((int) $sale->id),
                )->all()));
                if ($deposits !== []) {
                    sort($deposits);
                    throw ValidationException::withMessages([
                        '_form' => 'Há repasse desta carga já compensado. Estorne antes '
                            .(count($deposits) === 1 ? 'o depósito ' : 'os depósitos ').implode(', ', $deposits).'.',
                    ]);
                }
                $reversal = $this->reverse->execute(
                    $context,
                    $operation,
                    $data->reason,
                    $data->acknowledged,
                    checkBalances: false,
                    submissionId: $submissionId,
                );
                DB::table('card_transactions')->where('operation_id', $operation->id)
                    ->update(['reversal_operation_id' => $reversal->id, 'updated_at' => now()]);
                $this->position->ensure(array_values($sales->pluck('financial_account_id')->unique()->map(intval(...))->all()));
                AuditLog::record('card-clearing', $operation->id, $context->accountId, 'clearing-reversed', (string) $operation->description, [
                    'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $data->reason],
                ], $context->companyId);

                return ['operation_id' => $reversal->id];
            });
    }
}
