<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Movements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\PostFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Movements\CreateTransferData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\ValueObjects\MovementDraft;
use App\Domains\Finance\Domain\ValueObjects\OperationDraft;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CreateTransferAction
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
    public function execute(CreateTransferData $data, AccessNode $node): array
    {
        Gate::authorize('account.financial-transfers.create', $node);
        if ($data->replacesId !== null) {
            $this->undo->authorize($node, $data->replacesId);
        }
        $payload = [
            'source' => $data->sourceId, 'target' => $data->targetId, 'amount' => $data->amount->decimal(),
            'on' => $data->effectiveOn->toDateString(), 'document' => $data->documentNumber,
            'description' => $data->description, 'replaces' => $data->replacesId,
        ];

        return $this->submit->execute($node->accountId, $data->submissionKey, 'transfer', $payload,
            function (int $submissionId) use ($data, $node): array {
                $context = $this->findContext->require($node->accountId);
                $posted = [];
                if ($data->replacesId !== null) {
                    $this->lock->execute($context, [$data->replacesId], [$data->sourceId, $data->targetId]);
                    $posted[] = $this->undo->execute(
                        $context,
                        $data->replacesId,
                        (string) $data->replaceReason,
                        $data->acknowledged,
                        checkBalances: false,
                        submissionId: $submissionId,
                    )->id;
                }
                if (! $data->amount->isPositive()) {
                    throw ValidationException::withMessages(['amount' => 'Informe um valor maior que zero.']);
                }
                $transferable = DB::table('financial_accounts')
                    ->join('financial_account_types', 'financial_account_types.id', '=', 'financial_accounts.type_id')
                    ->where('financial_accounts.company_id', $context->companyId)
                    ->where('financial_accounts.system_managed', false)->where('financial_accounts.active', true)
                    ->pluck('financial_accounts.id')->map(intval(...))->all();
                foreach (['source_id' => $data->sourceId, 'target_id' => $data->targetId] as $field => $id) {
                    if (! in_array($id, $transferable, true)) {
                        throw ValidationException::withMessages([$field => 'Selecione uma conta ativa.']);
                    }
                }
                $draft = new OperationDraft(
                    kind: OperationKind::Transfer,
                    effectiveOn: $data->effectiveOn,
                    movements: [
                        new MovementDraft($data->sourceId, $data->amount->negated()),
                        new MovementDraft($data->targetId, $data->amount),
                    ],
                    documentNumber: $data->documentNumber,
                    description: $data->description,
                    replacesId: $data->replacesId,
                    submissionId: $submissionId,
                    acknowledged: $data->acknowledged,
                );
                $operation = $this->post->execute($context, $draft, checkBalances: false);
                $this->ensureBalances->execute([...$posted, $operation->id], 'source_id', 'effective_on');

                return ['operation_id' => $operation->id];
            });
    }
}
