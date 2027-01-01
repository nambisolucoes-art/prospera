<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Support\TaxDocument;
use Illuminate\Support\Facades\DB;

/** Relações ativas da empresa, só com nome e documento mascarado (plano 005, seção 14). */
final readonly class SearchCounterpartiesQuery
{
    public const LIMIT = 20;

    /** @return list<array<string,mixed>> */
    public function execute(FinanceContext $context, EntryDirection $direction, string $search, bool $withOverdue): array
    {
        $search = trim($search);
        if (mb_strlen($search) < 3) {
            return [];
        }
        $digits = preg_replace('/[^0-9A-Za-z]/', '', $search) ?? '';
        $table = $direction->counterpartyTable();

        return array_values(DB::table($table)->join('people', 'people.id', '=', $table.'.person_id')
            ->where($table.'.company_id', $context->companyId)->where($table.'.active', true)
            ->where(fn ($match) => $match->whereLike('people.name', '%'.addcslashes($search, '%_\\').'%')
                ->orWhereLike('people.trade_name', '%'.addcslashes($search, '%_\\').'%')
                ->when(strlen($digits) >= 3, fn ($document) => $document->orWhereLike('people.document', $digits.'%')))
            ->orderBy('people.name')->limit(self::LIMIT)
            ->select([$table.'.id', 'people.name', 'people.document'])
            ->when($withOverdue && $direction === EntryDirection::Receivable, fn ($query) => $query
                ->selectSub(DB::table('financial_installments as installment')
                    ->join('financial_entries as entry', 'entry.id', '=', 'installment.entry_id')
                    ->whereColumn('entry.customer_id', $table.'.id')->whereNull('entry.canceled_at')
                    ->where('installment.direction', 'receivable')
                    ->where('installment.due_on', '<', $context->today->toDateString())
                    ->whereColumn('installment.settled_amount', '<', 'installment.amount')->selectRaw('COUNT(*)'), 'overdue'))
            ->get()->map(static fn ($row): array => [
                'value' => (string) $row->id, 'label' => $row->name, 'document' => self::mask($row->document),
                'overdue' => (int) ($row->overdue ?? 0) > 0,
            ])->all());
    }

    /** Mostra só o miolo do CPF ou a raiz do CNPJ, o bastante para distinguir homônimos. */
    public static function mask(?string $document): ?string
    {
        if ($document === null || $document === '') {
            return null;
        }
        $formatted = (TaxDocument::cpf($document) ?? TaxDocument::cnpj($document))?->formatted();
        if ($formatted === null) {
            return null;
        }

        return strlen($document) === 11 ? '***'.substr($formatted, 3, 8).'-**' : substr($formatted, 0, 10).'/****-**';
    }
}
