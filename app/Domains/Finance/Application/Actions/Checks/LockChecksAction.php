<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Queries\Checks\CheckAccountsQuery;
use App\Domains\Finance\Domain\Models\FinancialCheck;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Trava os cheques de uma operação na ordem do motor: lançamentos, operações, cheques e contas. Interna. Os vínculos lidos
 * antes da trava são conferidos depois dela.
 */
final readonly class LockChecksAction
{
    private const LINKS = ['receipt_payment_id', 'issue_payment_id', 'deposit_operation_id', 'clearing_operation_id'];

    public function __construct(private LockFinancialResourcesAction $lock, private CheckAccountsQuery $accounts) {}

    /**
     * @param  list<int>  $ids
     * @param  list<int>  $financialAccountIds  Contas do registro novo
     * @param  bool  $undoing  Trava também as baixas e operações vigentes, que serão estornadas
     * @return list<FinancialCheck> Na ordem de `$ids`
     */
    public function execute(FinanceContext $context, array $ids, array $financialAccountIds = [], bool $undoing = false): array
    {
        $before = FinancialCheck::query()->where('company_id', $context->companyId)->whereIn('id', $ids)->get()->keyBy('id');
        abort_if($before->count() !== count($ids), 404);

        $operations = [];
        $accounts = $financialAccountIds;
        if ($undoing) {
            $settlements = DB::table('financial_settlement_payments as payment')
                ->join('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
                ->whereIn('payment.id', [...$before->pluck('receipt_payment_id')->filter(), ...$before->pluck('issue_payment_id')->filter()])
                ->get(['settlement.entry_id', 'settlement.operation_id']);
            FinancialEntry::query()->where('company_id', $context->companyId)->whereIn('id', $settlements->pluck('entry_id')->unique())
                ->orderBy('id')->lockForUpdate()->pluck('id');
            $operations = [
                ...$settlements->pluck('operation_id'), ...$before->pluck('deposit_operation_id')->filter(),
                ...$before->pluck('clearing_operation_id')->filter(),
            ];
        } else {
            $accounts = [...$accounts, ...array_values($this->accounts->execute($context))];
            foreach ($before as $check) {
                $accounts[] = $check->deposit_account_id ?? $check->financial_account_id;
            }
        }
        $this->lock->execute(
            $context,
            array_values(array_map(intval(...), $operations)),
            array_values(array_unique($accounts)),
            checkIds: $ids,
        );

        $locked = FinancialCheck::query()->whereIn('id', $ids)->get()->keyBy('id');
        $checks = [];
        foreach ($ids as $id) {
            $check = $locked->get($id) ?? abort(404);
            if ($check->only(self::LINKS) !== $before->get($id)?->only(self::LINKS)) {
                throw new ConflictHttpException('O '.$check->title().' mudou durante a gravação. Atualize a listagem e tente de novo.');
            }
            $checks[] = $check;
        }

        return $checks;
    }
}
