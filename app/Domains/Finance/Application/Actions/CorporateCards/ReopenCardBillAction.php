<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Cards\ReverseCardOperationData;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Desfaz o fechamento: libera as parcelas e guarda a fatura no histórico. Nenhum movimento. */
final readonly class ReopenCardBillAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockFinancialResourcesAction $lock,
    ) {}

    /** @return array<string,mixed> */
    public function execute(ReverseCardOperationData $data, AccessNode $node, int $billId): array
    {
        Gate::authorize('account.card-bills.reopen', $node);

        return $this->submit->execute($node->accountId, $data->submissionKey, 'reopen-card-bill', ['bill' => $billId, 'reason' => $data->reason],
            function () use ($data, $node, $billId): array {
                $context = $this->findContext->require($node->accountId);
                $account = DB::table('corporate_card_bills as bill')->join('corporate_cards as card', 'card.id', '=', 'bill.card_id')
                    ->where('bill.company_id', $context->companyId)->where('bill.id', $billId)->value('card.financial_account_id');
                abort_if($account === null, 404);
                $this->lock->execute($context, [], [(int) $account]);
                $bill = DB::table('corporate_card_bills as bill')->where('bill.id', $billId)->select('bill.*')
                    ->selectRaw(CorporateChargeQuery::PAID.' as paid')->sole();
                if ($bill->reopened_at !== null) {
                    throw ValidationException::withMessages(['_form' => 'O fechamento desta fatura já foi desfeito.']);
                }
                if (Money::of($bill->paid)->isPositive()) {
                    throw ValidationException::withMessages(['_form' => 'Esta fatura tem pagamento. Estorne o pagamento antes.']);
                }
                DB::table('corporate_card_bill_charges')->where('bill_id', $billId)->whereNull('released_at')
                    ->update(['released_at' => now()]);
                DB::table('corporate_card_bills')->where('id', $billId)->update([
                    'reopened_at' => now(), 'reopened_by' => Auth::id(), 'reopen_reason' => $data->reason, 'updated_at' => now(),
                ]);
                AuditLog::record('card-bill', $billId, $context->accountId, 'bill-reopened',
                    'Fatura '.CorporateChargeQuery::month($bill->reference_month).' do '.$bill->card_name, [
                        'reason' => ['label' => 'Motivo', 'before' => null, 'after' => $data->reason],
                    ], $context->companyId);

                return ['bill_id' => $billId];
            });
    }
}
