<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\AssertFinancialPeriodOpenAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Checks\TransferChecksData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\CheckKind;
use App\Domains\Finance\Domain\Enums\CheckOccurrence;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use App\Domains\Finance\Domain\Enums\FinancialAccountNature;
use App\Domains\Finance\Domain\Models\FinancialCheck;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Muda o caixa onde o papel está. O valor continua em Cheques em carteira, então nenhum saldo se move. */
final readonly class TransferChecksAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockChecksAction $lock,
        private ForEachCheckAction $each,
        private RecordCheckOccurrenceAction $record,
        private AssertFinancialPeriodOpenAction $assertPeriod,
    ) {}

    /**
     * @param  array<string,mixed>  $payload
     * @return array<string,mixed>
     */
    public function execute(TransferChecksData $data, AccessNode $node, array $payload): array
    {
        Gate::authorize('account.checks.transfer', $node);

        return $this->submit->execute($node->accountId, $data->batch->submissionKey, 'transfer-checks', $payload,
            function () use ($data, $node): array {
                $context = $this->findContext->require($node->accountId);
                $this->assertPeriod->execute($context, $data->effectiveOn, 'effective_on');
                $checks = $this->lock->execute($context, $data->batch->ids, [$data->financialAccountId]);
                $cash = DB::table('financial_accounts as account')
                    ->join('financial_account_types as type', 'type.id', '=', 'account.type_id')
                    ->where('account.company_id', $context->companyId)->where('account.active', true)
                    ->where('account.system_managed', false)->where('type.nature', FinancialAccountNature::Cash->value)
                    ->where('account.id', $data->financialAccountId)->exists();
                if (! $cash) {
                    throw ValidationException::withMessages(['financial_account_id' => 'Selecione um caixa ativo.']);
                }

                $this->each->execute($checks, function (FinancialCheck $check) use ($context, $data): array {
                    $check->ensureStatus([CheckStatus::Registered, CheckStatus::InHand], 'transferido');
                    $check->ensureDate($data->effectiveOn, $context->today);
                    if ($check->kind === CheckKind::Own) {
                        throw ValidationException::withMessages(['_form' => 'Cheque próprio não muda de conta.']);
                    }
                    if ($check->financial_account_id === $data->financialAccountId) {
                        throw ValidationException::withMessages(['_form' => 'O '.$check->title().' já está nesta conta.']);
                    }
                    $source = $check->financial_account_id;
                    $check->financial_account_id = $data->financialAccountId;
                    $check->moveTo($check->status, $data->effectiveOn);
                    $this->record->execute(
                        $check,
                        CheckOccurrence::Transferred,
                        $check->status,
                        $data->effectiveOn,
                        fromAccountId: $source,
                        toAccountId: $data->financialAccountId,
                    );

                    return [];
                });

                return ['count' => count($checks)];
            });
    }
}
