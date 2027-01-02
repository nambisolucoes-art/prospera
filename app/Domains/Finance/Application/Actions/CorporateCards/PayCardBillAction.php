<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Settlements\PostSettlementAction;
use App\Domains\Finance\Application\Data\Settlements\SettlementInput;
use App\Domains\Finance\Application\Queries\Cards\CardPositionQuery;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\CardBillPosting;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Paga a fatura pela baixa do título dela: a saída de cada conta e o abatimento na conta do cartão ficam na mesma operação
 * (plano 005, seção 9.6).
 */
final readonly class PayCardBillAction
{
    public function __construct(private PostSettlementAction $settle, private CardPositionQuery $position) {}

    /**
     * Grava o pagamento. Interna: quem chama autoriza, abre a transação e trava as contas.
     *
     * @param  array<string,int>  $references
     */
    public function record(
        FinanceContext $context,
        int $billId,
        FinancialEntry $entry,
        CardBillPosting $posting,
        SettlementInput $settlement,
        array $references,
        int $submissionId,
        bool $acknowledged,
    ): int {
        $operation = $this->settle->execute($context, $entry, $settlement, $submissionId, $acknowledged, $references, bill: $posting);
        $paid = DB::table('financial_settlement_payments as payment')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
            ->where('settlement.operation_id', $operation->id)->groupBy('payment.financial_account_id', 'payment.account_name')
            ->orderBy('payment.financial_account_id')
            ->get(['payment.financial_account_id', 'payment.account_name', DB::raw('SUM(payment.amount) as amount')]);
        DB::table('corporate_card_bill_payments')->insert($paid->map(static fn (\stdClass $row): array => [
            'account_id' => $context->accountId, 'company_id' => $context->companyId, 'operation_id' => $operation->id,
            'bill_id' => $billId, 'financial_account_id' => $row->financial_account_id, 'account_name' => $row->account_name,
            'amount' => Money::of($row->amount)->decimal(),
        ])->all());
        $this->position->ensure([$posting->cardAccountId]);
        AuditLog::record('card-bill', $billId, $context->accountId, 'bill-paid', $posting->label, [
            'amount' => ['label' => 'Valor pago', 'before' => null, 'after' => Money::sum($paid
                ->map(static fn (\stdClass $row): Money => Money::of($row->amount))->all())->formatted()],
            'account' => ['label' => 'Conta', 'before' => null, 'after' => $paid->pluck('account_name')->implode(', ')],
            'operation' => ['label' => 'Operação', 'before' => null, 'after' => (string) $operation->number],
        ], $context->companyId);

        return $operation->id;
    }
}
