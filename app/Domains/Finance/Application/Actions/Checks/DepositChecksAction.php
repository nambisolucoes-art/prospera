<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\PostFinancialOperationAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Checks\DepositChecksData;
use App\Domains\Finance\Application\Queries\Checks\CheckAccountsQuery;
use App\Domains\Finance\Application\Queries\Checks\CheckPositionQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\CheckAccount;
use App\Domains\Finance\Domain\Enums\CheckOccurrence;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialCheck;
use App\Domains\Finance\Domain\ValueObjects\MovementDraft;
use App\Domains\Finance\Domain\ValueObjects\OperationDraft;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Leva os cheques da carteira para a compensação. O valor fica em Cheques depositados, fora do banco, até compensar. */
final readonly class DepositChecksAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockChecksAction $lock,
        private ForEachCheckAction $each,
        private PostFinancialOperationAction $post,
        private RecordCheckOccurrenceAction $record,
        private CheckAccountsQuery $accounts,
        private CheckPositionQuery $position,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(DepositChecksData $data, AccessNode $node, array $payload): array
    {
        Gate::authorize('account.checks.deposit', $node);

        return $this->submit->execute($node->accountId, $data->batch->submissionKey, 'deposit-checks', $payload,
            function (int $submissionId) use ($data, $node): array {
                $context = $this->findContext->require($node->accountId);
                $checks = $this->lock->execute($context, $data->batch->ids, [$data->financialAccountId]);
                $bank = DB::table('financial_accounts as account')
                    ->join('financial_account_types as type', 'type.id', '=', 'account.type_id')
                    ->where('account.company_id', $context->companyId)->where('account.active', true)
                    ->where('account.system_managed', false)->where('type.nature', FinancialAccountNature::Institution->value)
                    ->where('account.id', $data->financialAccountId)->exists();
                if (! $bank) {
                    throw ValidationException::withMessages(['financial_account_id' => 'Selecione uma conta bancária ativa.']);
                }
                $accounts = $this->accounts->execute($context);

                $operations = $this->each->execute($checks, function (FinancialCheck $check) use (
                    $context, $data, $accounts, $submissionId,
                ): array {
                    $check->ensureStatus([CheckStatus::InHand], 'depositado');
                    $check->ensureDate($data->effectiveOn, $context->today);
                    $operation = $this->post->execute($context, new OperationDraft(
                        kind: OperationKind::CheckDeposit,
                        effectiveOn: $data->effectiveOn,
                        movements: [
                            new MovementDraft($accounts[CheckAccount::Portfolio->value], $check->money()->negated()),
                            new MovementDraft($accounts[CheckAccount::Deposit->value], $check->money()),
                        ],
                        documentNumber: $data->reference ?? $check->number,
                        description: $check->describe(),
                        submissionId: $submissionId,
                        acknowledged: $data->batch->acknowledged,
                    ), checkBalances: false);

                    $from = $check->status;
                    $check->deposit_operation_id = $operation->id;
                    $check->deposit_account_id = $data->financialAccountId;
                    $check->moveTo(CheckStatus::Deposited, $data->effectiveOn);
                    $this->record->execute(
                        $check,
                        CheckOccurrence::Deposited,
                        $from,
                        $data->effectiveOn,
                        $operation->id,
                        fromAccountId: $check->financial_account_id,
                        toAccountId: $data->financialAccountId,
                        reference: $data->reference,
                    );

                    return [$operation->id];
                });
                $this->position->ensure($operations);

                return ['count' => count($checks), 'operation_ids' => $operations];
            });
    }
}
