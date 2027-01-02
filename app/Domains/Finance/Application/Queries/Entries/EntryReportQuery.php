<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Domains\Finance\Application\Data\Entries\ListEntriesData;
use App\Domains\Finance\Application\Reports\EntryReportRow;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\ValueObjects\Competence;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\Contacts\ContactList;
use App\Support\Money;
use App\Support\TaxDocument;
use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Parcelas da exportação, por contraparte e vencimento. Saem em blocos, para a memória não crescer com o relatório. */
final readonly class EntryReportQuery
{
    private const CHUNK = 1000;

    public function __construct(private EntryInstallmentSource $source) {}

    public function count(FinanceContext $context, EntryDirection $direction, ListEntriesData $filters): int
    {
        return $this->source->filtered($context, $direction, $filters)->count();
    }

    /** @return Generator<int,EntryReportRow> */
    public function rows(FinanceContext $context, EntryDirection $direction, ListEntriesData $filters): Generator
    {
        $query = $this->source->filtered($context, $direction, $filters)
            ->orderBy('person.name')->orderBy('person.id')->orderBy('installment.due_on')->orderBy('installment.id')
            ->select([
                'installment.id', 'installment.entry_id', 'installment.sequence', 'installment.due_on', 'installment.amount',
                'installment.settled_amount', 'installment.renegotiated_amount', 'installment.description', 'installment.document_number as installment_document',
                'entry.number', 'entry.description as title', 'entry.document_number', 'entry.issued_on', 'entry.competence', 'entry.canceled_at',
                'entry.last_sequence', 'person.id as person_id', 'person.name as counterparty', 'person.document',
                'method.name as method',
            ])->selectRaw('CASE WHEN '.EntryInstallmentSource::BILLED.' THEN 1 ELSE 0 END as billed');

        foreach ($query->cursor()->chunk(self::CHUNK) as $chunk) {
            $rows = $chunk->collect();
            $ids = $rows->pluck('id');
            $sums = $this->source->settled($context, $direction)->whereIn('part.installment_id', $ids)
                ->groupBy('part.installment_id')->addSelect('part.installment_id')->get()->keyBy('installment_id');
            $accounts = $this->accounts($ids);
            $titles = EntryInstallmentSource::itemTitles($rows->whereNull('title')->pluck('entry_id'));
            $phones = DB::table('people')->whereIn('id', $rows->pluck('person_id')->unique())->pluck('contacts', 'id');

            foreach ($rows as $row) {
                $sum = $sums->get($row->id);
                $canceled = $row->canceled_at !== null;
                $amount = Money::of($row->amount);
                $settled = Money::of($row->settled_amount);
                $renegotiated = Money::of($row->renegotiated_amount);
                $balance = $canceled ? Money::zero() : $amount->minus($settled)->minus($renegotiated);
                $contacts = json_decode((string) ($phones[$row->person_id] ?? ''), true);
                $document = (string) $row->document;

                yield new EntryReportRow(
                    personId: (int) $row->person_id,
                    counterparty: (string) $row->counterparty,
                    counterpartyDocument: (TaxDocument::cnpj($document) ?? TaxDocument::cpf($document))?->formatted() ?? '',
                    phone: ContactList::formatPhone(ContactList::primaryPhone(is_array($contacts) ? $contacts : []) ?? ''),
                    number: (int) $row->number,
                    installment: $row->sequence.'/'.$row->last_sequence,
                    description: ($row->title ?? $titles->get($row->entry_id, '')).($row->description === null ? '' : ', '.$row->description),
                    document: (string) ($row->installment_document ?? $row->document_number),
                    issuedOn: substr((string) $row->issued_on, 0, 10),
                    competence: Competence::text((int) $row->competence),
                    dueOn: substr((string) $row->due_on, 0, 10),
                    settledOn: $sum?->last_on === null ? null : substr((string) $sum->last_on, 0, 10),
                    accounts: $accounts->get($row->id)?->pluck('label')->unique()->implode(', ') ?? '',
                    method: (string) $row->method,
                    amount: $amount,
                    charges: $canceled ? Money::zero() : Money::of($sum?->charges),
                    discount: $canceled ? Money::zero() : Money::of($sum?->discount),
                    paid: $canceled ? Money::zero() : Money::of($sum?->paid),
                    renegotiated: $canceled ? Money::zero() : $renegotiated,
                    balance: $balance,
                    canceled: $canceled,
                    billed: (bool) $row->billed,
                    status: ListEntriesQuery::status($canceled, $amount, $settled, $renegotiated),
                );
            }
        }
    }

    /**
     * Caixas e bancos das baixas que continuam valendo, com agência e conta.
     *
     * @param  Collection<array-key,mixed>  $ids
     * @return Collection<array-key,Collection<int,\stdClass>>
     */
    private function accounts(Collection $ids): Collection
    {
        return DB::table('financial_settlement_installments as part')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'part.settlement_id')
            ->join('financial_settlement_payments as payment', 'payment.settlement_id', '=', 'settlement.id')
            ->leftJoin('financial_accounts as account', 'account.id', '=', 'payment.financial_account_id')
            ->leftJoin('financial_check_occurrences as used', fn (JoinClause $join) => $join
                ->on('used.operation_id', '=', 'settlement.operation_id')->whereIn('used.kind', ['received', 'issued', 'endorsed']))
            ->leftJoin('financial_checks as checks', 'checks.id', '=', 'used.check_id')
            ->whereIn('part.installment_id', $ids)->where('settlement.purpose', 'settlement')
            ->whereNotNull('payment.account_name')
            ->whereNotExists(fn (Builder $reversal) => $reversal->from('financial_settlements as reversal')
                ->whereColumn('reversal.reverses_settlement_id', 'settlement.id'))
            ->orderBy('payment.id')
            ->get(['part.installment_id', 'payment.account_name', 'account.branch', 'account.branch_digit', 'account.number', 'account.number_digit',
                'checks.number as check_number'])
            ->each(static function (\stdClass $row): void {
                $row->label = $row->account_name
                    .(filled($row->branch) ? ' Ag.: '.$row->branch.(filled($row->branch_digit) ? '-'.$row->branch_digit : '') : '')
                    .(filled($row->number) ? ' C.: '.$row->number.(filled($row->number_digit) ? '-'.$row->number_digit : '') : '')
                    .($row->check_number === null ? '' : ' nº '.$row->check_number);
            })->groupBy('installment_id');
    }
}
