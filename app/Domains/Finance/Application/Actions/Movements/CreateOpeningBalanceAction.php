<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Movements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\EnsureFinancialBalancesAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\PostFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Movements\CreateOpeningBalanceData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Finance\Domain\ValueObjects\MovementDraft;
use App\Domains\Finance\Domain\ValueObjects\OperationDraft;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class CreateOpeningBalanceAction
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
    public function execute(CreateOpeningBalanceData $data, AccessNode $node): array
    {
        Gate::authorize('account.opening-balances.create', $node);
        if ($data->replacesId !== null) {
            $this->undo->authorize($node, $data->replacesId);
        }
        $payload = [
            'account' => $data->financialAccountId, 'amount' => $data->amount->decimal(),
            'on' => $data->effectiveOn->toDateString(), 'document' => $data->documentNumber,
            'description' => $data->description, 'replaces' => $data->replacesId,
        ];

        return $this->submit->execute($node->accountId, $data->submissionKey, 'opening-balance', $payload,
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
                $account = FinancialAccount::query()->where('company_id', $context->companyId)
                    ->where('system_managed', false)->lockForUpdate()->find($data->financialAccountId);
                if ($account === null || ! $account->active) {
                    throw ValidationException::withMessages(['financial_account_id' => 'Selecione uma conta ativa.']);
                }
                if ($account->opening_operation_id !== null) {
                    throw ValidationException::withMessages([
                        'financial_account_id' => 'Esta conta já tem saldo inicial. Corrija o registro existente.',
                    ]);
                }
                if ($data->amount->isNegative() && ! $account->allows_negative) {
                    throw ValidationException::withMessages(['direction' => 'Esta conta não aceita saldo negativo.']);
                }
                $first = DB::table('financial_movements')->where('financial_account_id', $account->id)
                    ->whereNull('reverses_movement_id')
                    ->whereNotExists(fn ($query) => $query->from('financial_movements as reversed')
                        ->whereColumn('reversed.reverses_movement_id', 'financial_movements.id'))
                    ->min('effective_on');
                if ($first !== null && $data->effectiveOn->toDateString() >= substr((string) $first, 0, 10)) {
                    throw ValidationException::withMessages([
                        'effective_on' => 'A data precisa ser anterior ao primeiro movimento, de '
                            .date('d/m/Y', (int) strtotime((string) $first)).'.',
                    ]);
                }
                $draft = new OperationDraft(
                    kind: OperationKind::OpeningBalance,
                    effectiveOn: $data->effectiveOn,
                    movements: $data->amount->isZero() ? [] : [new MovementDraft($account->id, $data->amount)],
                    documentNumber: $data->documentNumber,
                    description: $data->description,
                    replacesId: $data->replacesId,
                    submissionId: $submissionId,
                    acknowledged: $data->acknowledged,
                );
                $operation = $this->post->execute($context, $draft, checkBalances: false);
                $account->openAt($operation->id, $data->effectiveOn->toDateString());
                $account->saveOrFail();
                $this->ensureBalances->execute([...$posted, $operation->id], 'amount', 'amount');

                return ['operation_id' => $operation->id];
            });
    }
}
