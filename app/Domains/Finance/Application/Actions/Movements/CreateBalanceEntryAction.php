<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Movements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\PostFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Movements\CreateBalanceEntryData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Finance\Domain\ValueObjects\MovementDraft;
use App\Domains\Finance\Domain\ValueObjects\OperationDraft;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CreateBalanceEntryAction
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
    public function execute(CreateBalanceEntryData $data, AccessNode $node): array
    {
        Gate::authorize('account.balance-adjustments.create', $node);
        Gate::authorize('account.financial-balances.view', $node);
        if ($data->replacesId !== null) {
            $this->undo->authorize($node, $data->replacesId);
        }
        $payload = [
            'account' => $data->financialAccountId, 'amount' => $data->amount->decimal(),
            'on' => $data->effectiveOn->toDateString(), 'document' => $data->documentNumber,
            'description' => $data->description, 'replaces' => $data->replacesId,
        ];

        return $this->submit->execute($node->accountId, $data->submissionKey, 'balance-entry', $payload,
            function (int $submissionId) use ($data, $node): array {
                $context = $this->findContext->require($node->accountId);
                $posted = [];
                if ($data->replacesId !== null) {
                    $this->lock->execute($context, [$data->replacesId], [$data->financialAccountId]);
                    $posted[] = $this->undo->execute(
                        $context,
                        $data->replacesId,
                        (string) $data->replaceReason,
                        $data->acknowledged,
                        checkBalances: false,
                        submissionId: $submissionId,
                    )->id;
                }
                if ($data->amount->isZero()) {
                    throw ValidationException::withMessages(['amount' => 'Informe um valor maior que zero.']);
                }
                $active = FinancialAccount::query()->where('company_id', $context->companyId)
                    ->where('system_managed', false)->where('active', true)->whereKey($data->financialAccountId)->exists();
                if (! $active) {
                    throw ValidationException::withMessages(['financial_account_id' => 'Selecione uma conta ativa.']);
                }
                $draft = new OperationDraft(
                    kind: OperationKind::BalanceEntry,
                    effectiveOn: $data->effectiveOn,
                    movements: [new MovementDraft($data->financialAccountId, $data->amount)],
                    documentNumber: $data->documentNumber,
                    description: $data->description,
                    replacesId: $data->replacesId,
                    submissionId: $submissionId,
                    acknowledged: $data->acknowledged,
                );
                $operation = $this->post->execute($context, $draft, checkBalances: false);
                $this->ensureBalances->execute([...$posted, $operation->id], 'amount', 'effective_on');

                return ['operation_id' => $operation->id];
            });
    }
}
