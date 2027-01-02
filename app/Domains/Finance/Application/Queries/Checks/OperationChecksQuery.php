<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Checks;

use App\Domains\Finance\Domain\Enums\CheckOccurrence;
use Illuminate\Support\Facades\DB;

/**
 * O cheque de cada baixa, depósito ou compensação. Lido pelas ocorrências, porque o cheque só guarda os vínculos
 * vigentes e a operação estornada também precisa mostrar o dela.
 */
final readonly class OperationChecksQuery
{
    private const KINDS = [
        CheckOccurrence::Received, CheckOccurrence::Issued, CheckOccurrence::Endorsed, CheckOccurrence::Deposited, CheckOccurrence::Cleared,
    ];

    public function __construct(private CheckSourceQuery $source, private CheckPresenter $presenter) {}

    /**
     * @param  list<int>  $operations
     * @return array<int,array{id:int,number:string,bank:?string,holder:string,good_on:string,amount:string,status_label:string}>
     */
    public function execute(int $companyId, array $operations): array
    {
        if ($operations === []) {
            return [];
        }

        return $this->source->execute($companyId)
            ->join('financial_check_occurrences as used', 'used.check_id', '=', 'checks.id')
            ->whereIn('used.operation_id', $operations)->whereIn('used.kind', array_column(self::KINDS, 'value'))
            ->get([...CheckSourceQuery::columns(), 'used.operation_id'])
            ->mapWithKeys(function (\stdClass $row): array {
                $check = $this->presenter->row($row, []);

                return [(int) $row->operation_id => [
                    'id' => $check['id'], 'number' => $check['number'], 'bank' => $check['bank'], 'holder' => $check['holder'],
                    'good_on' => $check['good_on'], 'amount' => $check['amount'], 'status_label' => $check['status_label'],
                ]];
            })->all();
    }

    /**
     * Título que o cheque quitava quando foi depositado ou compensado.
     *
     * @param  list<int>  $operations
     * @return array<int,array{name:string,number:int,direction:string,installment_id:int}>
     */
    public function titles(int $companyId, array $operations): array
    {
        if ($operations === []) {
            return [];
        }

        return DB::table('financial_check_occurrences as used')
            ->join('financial_settlements as settlement', 'settlement.operation_id', '=', DB::raw("(SELECT MAX(origin.operation_id)
                FROM financial_check_occurrences origin
                WHERE origin.check_id = used.check_id AND origin.id < used.id AND origin.kind IN ('received', 'issued'))"))
            ->join('financial_settlement_installments as part', 'part.settlement_id', '=', 'settlement.id')
            ->join('financial_entries as entry', 'entry.id', '=', 'settlement.entry_id')
            ->leftJoin('customers', 'customers.id', '=', 'entry.customer_id')
            ->leftJoin('suppliers', 'suppliers.id', '=', 'entry.supplier_id')
            ->join('people as person', 'person.id', '=', DB::raw('COALESCE(customers.person_id, suppliers.person_id)'))
            ->where('used.company_id', $companyId)->whereIn('used.operation_id', $operations)
            ->whereIn('used.kind', [CheckOccurrence::Deposited->value, CheckOccurrence::Cleared->value])
            ->groupBy('used.operation_id', 'settlement.direction', 'entry.number', 'person.name')
            ->get(['used.operation_id', 'settlement.direction', 'entry.number', 'person.name', DB::raw('MIN(part.installment_id) as installment_id')])
            ->mapWithKeys(static fn (\stdClass $row): array => [(int) $row->operation_id => [
                'name' => (string) $row->name, 'number' => (int) $row->number, 'direction' => (string) $row->direction,
                'installment_id' => (int) $row->installment_id,
            ]])->all();
    }

    /** @param array{number:string,bank:?string,holder:string} $check */
    public static function text(array $check): string
    {
        return implode(', ', array_filter(['nº '.$check['number'], $check['bank'], $check['holder']]));
    }
}
