<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Engine;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Queries\Movements\LaterAdjustmentsQuery;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/** Estorna os ajustes que a contagem fez por causa de uma operação agora estornada. Interna: quem chama já travou. */
final readonly class ReverseLaterAdjustmentsAction
{
    public function __construct(
        private LaterAdjustmentsQuery $laterAdjustments,
        private ReverseFinancialOperationAction $reverse,
    ) {}

    /** @return list<int> Estornos registrados */
    public function execute(FinanceContext $context, FinancialOperation $reversal, string $reason, int $submissionId): array
    {
        $node = AccessNode::tenant($context->accountId);
        Gate::authorize('account.balance-adjustments.reverse', $node);
        Gate::authorize('account.financial-balances.view', $node);
        $accounts = DB::table('financial_movements')->where('operation_id', $reversal->id)
            ->pluck('financial_account_id')->map(intval(...))->all();
        $ids = $this->laterAdjustments
            ->execute(array_values($accounts), $reversal->effective_on, $reversal->reversal_of_id)
            ->pluck('id')->unique();

        $reversals = [];
        foreach ($ids as $id) {
            $reversals[] = $this->reverse->execute(
                $context,
                FinancialOperation::query()->whereKey($id)->sole(),
                $reason,
                acknowledged: true,
                checkBalances: false,
                submissionId: $submissionId,
            )->id;
        }

        return $reversals;
    }
}
