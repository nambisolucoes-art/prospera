<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Movements;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Engine\ReverseFinancialOperationAction;
use App\Domains\Finance\Domain\Enums\OperationKind;
use App\Domains\Finance\Domain\Models\FinancialAccount;
use App\Domains\Finance\Domain\Models\FinancialOperation;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Estorno das operações da tela Movimentações, com a permissão de cada tipo. Interna às Actions deste módulo. */
final readonly class UndoBalanceOperationAction
{
    public function __construct(private ReverseFinancialOperationAction $reverse) {}

    public function execute(
        FinanceContext $context,
        int $operationId,
        string $reason,
        bool $acknowledged,
        bool $checkBalances,
        int $submissionId,
    ): FinancialOperation {
        $operation = $this->authorize(AccessNode::tenant($context->accountId), $operationId);
        $reversal = $this->reverse->execute($context, $operation, $reason, $acknowledged, $checkBalances, $submissionId);

        if ($operation->kind === OperationKind::OpeningBalance) {
            $account = FinancialAccount::query()->where('company_id', $context->companyId)
                ->where('opening_operation_id', $operation->id)->lockForUpdate()->first();
            if ($account !== null) {
                $account->clearOpening();
                $account->saveOrFail();
            }
        }

        return $reversal;
    }

    /** Permissão do tipo da operação. Chamada também antes de reconhecer a repetição de envio. */
    public function authorize(AccessNode $node, int $operationId): FinancialOperation
    {
        $operation = FinancialOperation::query()->where('account_id', $node->accountId)->findOrFail($operationId);
        if ($operation->kind === OperationKind::Transfer) {
            Gate::authorize('account.financial-transfers.reverse', $node);
        } elseif ($operation->kind === OperationKind::OpeningBalance) {
            Gate::authorize('account.opening-balances.reverse', $node);
        } elseif ($operation->kind === OperationKind::Adjustment) {
            Gate::authorize('account.balance-adjustments.reverse', $node);
            Gate::authorize('account.financial-balances.view', $node);
        } else {
            throw ValidationException::withMessages([
                '_form' => 'Esta operação é estornada na tela em que foi registrada.',
            ]);
        }

        return $operation;
    }
}
