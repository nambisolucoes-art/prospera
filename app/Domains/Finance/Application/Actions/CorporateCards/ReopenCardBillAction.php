<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Engine\AssertFinancialPeriodOpenAction;
use App\Domains\Finance\Application\Actions\Engine\LockFinancialResourcesAction;
use App\Domains\Finance\Application\Actions\Engine\RunFinancialSubmissionAction;
use App\Domains\Finance\Application\Data\Cards\ReverseCardOperationData;
use App\Domains\Finance\Application\Queries\CorporateCards\CorporateChargeQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Contracts\InstallmentLockSource;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Container\Attributes\Tag;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Desfaz o faturamento: estorna o pagamento, cancela o título gerado, libera as parcelas e guarda tudo no histórico. Nas
 * faturas antigas, sem título, o pagamento pode ter coberto outra fatura, que volta a ter valor em aberto.
 */
final readonly class ReopenCardBillAction
{
    /** @param iterable<InstallmentLockSource> $locks */
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private RunFinancialSubmissionAction $submit,
        private LockFinancialResourcesAction $lock,
        private ReverseCardBillPaymentAction $reverse,
        private AssertFinancialPeriodOpenAction $assertPeriodOpen,
        #[Tag('finance.installment-lock')] private iterable $locks,
    ) {}

    /** @return array<string,mixed> */
    public function execute(ReverseCardOperationData $data, AccessNode $node, int $billId): array
    {
        Gate::authorize('account.card-bills.reopen', $node);

        return $this->submit->execute($node->accountId, $data->submissionKey, 'reopen-card-bill',
            ['bill' => $billId, 'reason' => $data->reason, 'extras' => $data->extras?->decimal()],
            function (int $submissionId) use ($data, $node, $billId): array {
                $context = $this->findContext->require($node->accountId);
                $account = DB::table('corporate_card_bills as bill')->join('corporate_cards as card', 'card.id', '=', 'bill.card_id')
                    ->where('bill.company_id', $context->companyId)->where('bill.id', $billId)->first(['card.financial_account_id', 'bill.entry_id']);
                abort_if($account === null, 404);
                $entry = $account->entry_id === null ? null : FinancialEntry::query()->lockForUpdate()->findOrFail((int) $account->entry_id);
                $payments = self::payments($billId);
                $this->lock->execute($context, $payments, [(int) $account->financial_account_id], $data->withAdjustments);
                $bill = DB::table('corporate_card_bills')->where('id', $billId)->sole();
                if ($bill->reopened_at !== null) {
                    throw ValidationException::withMessages(['_form' => 'O faturamento já foi desfeito.']);
                }
                if ($entry !== null) {
                    $this->ensureCancelable($context, $entry, Money::of($bill->total), $data->extras);
                }
                foreach ($payments as $operationId) {
                    $this->reverse->record($context, $data, $operationId, $submissionId, $entry);
                }
                if (self::payments($billId) !== []) {
                    throw ValidationException::withMessages(['_form' => 'A fatura recebeu outro pagamento. Atualize a lista.']);
                }
                if ($entry !== null) {
                    $entry->cancel($data->reason, (int) Auth::id());
                    $entry->saveOrFail();
                    $entry->bringToTop();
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

    /** O que foi acrescentado ao título depois do faturamento precisa estar livre, e a pessoa precisa ter visto quanto é. */
    private function ensureCancelable(FinanceContext $context, FinancialEntry $entry, Money $billed, ?Money $confirmed): void
    {
        $this->assertPeriodOpen->execute($context, $entry->issued_on, '_form');
        $extras = Money::of($entry->net_amount)->minus($billed);
        $freight = DB::table('financial_entries')->where('related_entry_id', $entry->id)->whereNull('canceled_at')->value('number');
        $ids = DB::table('financial_installments')->where('entry_id', $entry->id)->pluck('id')->map(intval(...))->all();
        $reason = match (true) {
            $entry->hasMovedExtras() => "O lançamento {$entry->number} tem outra parcela com baixa ou renegociação. Estorne antes, em Contas a pagar.",
            $freight !== null => "O lançamento {$entry->number} tem a despesa de frete {$freight} ligada. Retire o frete na ficha dele antes.",
            $extras->cents !== ($confirmed->cents ?? 0) => "O lançamento {$entry->number} tem ".$extras->formatted()
                .' em itens acrescentados depois do faturamento, e eles são cancelados junto. Abra de novo para conferir.',
            default => null,
        };
        foreach ($reason === null ? $this->locks : [] as $source) {
            $reason ??= array_first($source->reasons(array_values($ids)));
        }
        if ($reason !== null) {
            throw ValidationException::withMessages(['_form' => $reason]);
        }
    }

    /** @return list<int> Pagamentos da fatura que ainda valem, do mais recente ao mais antigo */
    private static function payments(int $billId): array
    {
        return array_values(DB::table('corporate_card_bill_payments as payment')->where('payment.bill_id', $billId)
            ->whereNotExists(fn ($query) => $query->from('financial_operations as reversal')
                ->whereColumn('reversal.reversal_of_id', 'payment.operation_id'))
            ->distinct()->orderByDesc('payment.operation_id')->pluck('payment.operation_id')->map(intval(...))->all());
    }
}
