<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Checks;

use App\Domains\Finance\Domain\Enums\CheckOccurrence;
use App\Domains\Finance\Domain\Enums\CheckStatus;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Ficha do cheque: dados, títulos que ele quita agora e tudo o que aconteceu com ele. */
final readonly class CheckDetailsQuery
{
    public function __construct(private CheckSourceQuery $source, private CheckPresenter $presenter) {}

    /** @return array<string,mixed> */
    public function execute(FinanceContext $context, int $id): array
    {
        $row = $this->source->execute($context->companyId)->where('checks.id', $id)->first(CheckSourceQuery::columns());
        abort_if($row === null, 404);

        return [
            ...$this->presenter->row($row, $this->presenter->allowed($context)),
            'links' => $this->links($context, $row),
            'deposit_account' => $row->deposit_account_id === null ? null : $row->account_name,
            'occurrences' => $this->occurrences($context, $id),
        ];
    }

    /** @return list<array<string,mixed>> O cheque de terceiro repassado tem dois: de quem veio e para quem foi */
    private function links(FinanceContext $context, \stdClass $check): array
    {
        $payments = array_values(array_filter([$check->receipt_payment_id, $check->issue_payment_id]));

        return array_values(DB::table('financial_settlement_payments as payment')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'payment.settlement_id')
            ->join('financial_entries as entry', 'entry.id', '=', 'settlement.entry_id')
            ->leftJoin('customers', 'customers.id', '=', 'entry.customer_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'entry.supplier_id')
            ->leftJoin('people as person', 'person.id', '=', DB::raw('COALESCE(customers.person_id, suppliers.person_id)'))
            ->where('entry.company_id', $context->companyId)->whereIn('payment.id', $payments)
            ->orderByDesc('entry.direction')->orderBy('payment.id')
            ->select('entry.direction', 'entry.number', 'person.name')
            ->selectRaw('(SELECT MIN(part.installment_id) FROM financial_settlement_installments part
                WHERE part.settlement_id = settlement.id) as installment_id')
            ->get()->map(static fn (\stdClass $row): array => [
                'label' => $row->direction === 'receivable' ? 'Recebimento' : 'Pagamento',
                'direction' => $row->direction, 'counterparty' => (string) $row->name,
                'entry_number' => (int) $row->number, 'installment_id' => (int) $row->installment_id,
            ])->all());
    }

    /** @return list<array<string,mixed>> Da mais recente para a mais antiga */
    private function occurrences(FinanceContext $context, int $id): array
    {
        $status = static fn (?string $value): ?string => $value === null ? null : CheckStatus::from($value)->label();

        return array_values(DB::table('financial_check_occurrences as occurrence')
            ->join('users', 'users.id', '=', 'occurrence.user_id')
            ->leftJoin('financial_accounts as origin', 'origin.id', '=', 'occurrence.from_account_id')
            ->leftJoin('financial_accounts as target', 'target.id', '=', 'occurrence.to_account_id')
            ->leftJoin('financial_operations as operation', 'operation.id', '=', 'occurrence.operation_id')
            ->where('occurrence.company_id', $context->companyId)->where('occurrence.check_id', $id)
            ->orderByDesc('occurrence.id')
            ->get([
                'occurrence.*', 'users.name as user', 'origin.name as from_account', 'target.name as to_account',
                'operation.number as operation',
            ])->map(static fn (\stdClass $row): array => [
                'id' => (int) $row->id, 'kind' => $row->kind, 'label' => CheckOccurrence::from($row->kind)->label(),
                'from_status' => $status($row->from_status), 'to_status' => $status($row->to_status),
                'effective_on' => CheckPresenter::day($row->effective_on),
                'from_account' => $row->from_account, 'to_account' => $row->to_account,
                'operation' => $row->operation === null ? null : (int) $row->operation,
                'reason' => $row->reason, 'reference' => $row->reference, 'user' => $row->user,
                'created_at' => CarbonImmutable::parse($row->created_at)->toIso8601String(),
            ])->all());
    }
}
