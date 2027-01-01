<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Engine;

use App\Domains\Finance\Application\Queries\Movements\LaterAdjustmentsQuery;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\Finance\Domain\ValueObjects\OperationDraft;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Porta única do motor: nenhuma outra classe insere operações ou movimentos (plano 005, seção 4.4).
 *
 * Roda dentro da transação da Action que a chama, que já autorizou e já travou o que vem antes das contas.
 */
final readonly class PostFinancialOperationAction
{
    public function __construct(
        private AssertFinancialPeriodOpenAction $assertPeriodOpen,
        private EnsureFinancialBalancesAction $ensureBalances,
        private LaterAdjustmentsQuery $laterAdjustments,
        private AddDailyTotalsAction $addDailyTotals,
    ) {}

    public function execute(FinanceContext $context, OperationDraft $draft, bool $checkBalances = true): FinancialOperation
    {
        $this->assertPeriodOpen->execute($context, $draft->effectiveOn, $draft->dateField);
        if ($draft->effectiveOn->greaterThan($context->today)) {
            throw ValidationException::withMessages([$draft->dateField => 'A data não pode ser futura.']);
        }

        $accounts = DB::table('financial_accounts')->where('company_id', $context->companyId)
            ->whereIn('id', $draft->accountIds())->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($accounts->count() !== count($draft->accountIds())) {
            throw ValidationException::withMessages(['_form' => 'Selecione contas financeiras desta empresa.']);
        }
        if ($draft->kind === OperationKind::Transfer && ! $draft->total()->isZero()) {
            throw new \LogicException('Transferência com soma diferente de zero.');
        }

        $openingRelated = $draft->kind === OperationKind::OpeningBalance || ($draft->reversalOfId !== null
            && DB::table('financial_operations')->where('id', $draft->reversalOfId)
                ->where('kind', OperationKind::OpeningBalance->value)->exists());
        foreach ($accounts as $account) {
            if (! $account->active) {
                throw ValidationException::withMessages(['_form' => 'A conta '.$account->name.' está inativa. Ative em Contas financeiras para continuar.']);
            }
            if (! $openingRelated && $account->opening_on !== null
                && $draft->effectiveOn->toDateString() <= substr((string) $account->opening_on, 0, 10)) {
                throw ValidationException::withMessages([
                    $draft->dateField => 'Use uma data depois do saldo inicial da conta '.$account->name.'.',
                ]);
            }
        }

        if (! $draft->acknowledged) {
            $adjustments = $this->laterAdjustments
                ->execute($draft->accountIds(), $draft->effectiveOn, $draft->reversalOfId);
            if ($adjustments->isNotEmpty()) {
                $list = $adjustments->map(fn ($row): string => $row->name.' em '
                    .date('d/m/Y', (int) strtotime((string) $row->effective_on)))->unique()->implode(', ');
                throw ValidationException::withMessages([
                    'acknowledged' => 'Já houve ajuste por contagem nesta data ou depois: '.$list
                        .'. Confirme para continuar.',
                ]);
            }
        }

        DB::table('financial_counters')->insertOrIgnore([
            'company_id' => $context->companyId, 'account_id' => $context->accountId,
        ]);
        $number = (int) DB::table('financial_counters')->where('company_id', $context->companyId)->lockForUpdate()
            ->value('last_operation') + 1;
        DB::table('financial_counters')->where('company_id', $context->companyId)->update(['last_operation' => $number]);

        $now = now();
        $operation = new FinancialOperation([
            'account_id' => $context->accountId, 'company_id' => $context->companyId,
            'submission_id' => $draft->submissionId, 'kind' => $draft->kind, 'number' => $number,
            'effective_on' => $draft->effectiveOn->toDateString(), 'document_number' => $draft->documentNumber,
            'description' => $draft->description, 'reason' => $draft->reason, 'reversal_of_id' => $draft->reversalOfId,
            'replaces_operation_id' => $draft->replacesId, 'counted_balance' => $draft->countedBalance?->decimal(),
            'computed_balance' => $draft->computedBalance?->decimal(), 'user_id' => Auth::id(), 'created_at' => $now,
        ]);
        $operation->saveOrFail();

        $plans = DB::table('item_financial_references')
            ->whereIn('id', $accounts->pluck('plan_id')->filter()->unique()->values())->get(['id', 'code', 'name'])
            ->keyBy('id');
        $rows = [];
        foreach ($draft->movements as $position => $movement) {
            $plan = $plans->get($accounts->get($movement->financialAccountId)->plan_id ?? 0);
            $rows[] = [
                'operation_id' => $operation->id, 'position' => $position + 1,
                'financial_account_id' => $movement->financialAccountId, 'account_id' => $context->accountId,
                'company_id' => $context->companyId, 'effective_on' => $draft->effectiveOn->toDateString(),
                'amount' => $movement->amount->decimal(), 'role' => $movement->role,
                'description' => $movement->description, 'plan_id' => $plan?->id, 'plan_code' => $plan?->code,
                'plan_name' => $plan?->name, 'reverses_movement_id' => $movement->reversesMovementId,
                'created_at' => $now,
            ];
        }
        DB::table('financial_movements')->insert($rows);
        if ($rows !== []) {
            $this->addDailyTotals->execute($rows);
        }

        if ($checkBalances) {
            $this->ensureBalances->execute([$operation->id]);
        }

        return $operation;
    }
}
