<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Entries;

use App\Domains\Access\Application\Context\EffectivePermissions;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use App\Domains\People\Domain\Enums\CommercialRole;
use App\Support\TaxDocument;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Relações ativas da empresa, com nome e documento. O documento sai mascarado para quem não consulta o cadastro. */
final readonly class SearchCounterpartiesQuery
{
    public const LIMIT = 30;

    public function __construct(private EffectivePermissions $permissions) {}

    /** @return array{options:list<array<string,mixed>>,more:bool} Uma página. `more` avisa que há outra */
    public function execute(FinanceContext $context, EntryDirection $direction, string $search, int $page, bool $withOverdue, bool $withInactive = false): array
    {
        $search = trim($search);
        $digits = preg_replace('/[^0-9A-Za-z]/', '', $search) ?? '';
        $table = $direction->counterpartyTable();
        $complete = $this->complete($context, $direction);

        $rows = DB::table($table)->join('people', 'people.id', '=', $table.'.person_id')
            ->where($table.'.company_id', $context->companyId)
            ->when(! $withInactive, fn ($query) => $query->where($table.'.active', true))
            ->when($search !== '', fn ($query) => $query->where(fn ($match) => $match->whereLike('people.name', '%'.addcslashes($search, '%_\\').'%')
                ->orWhereLike('people.trade_name', '%'.addcslashes($search, '%_\\').'%')
                ->when(strlen($digits) >= 3, fn ($document) => $document->orWhereLike('people.document', $digits.'%'))))
            ->orderBy('people.name')->orderBy($table.'.id')->offset((max(1, $page) - 1) * self::LIMIT)->limit(self::LIMIT + 1)
            ->select([$table.'.id', 'people.name', 'people.document'])
            ->when($withOverdue && $direction === EntryDirection::Receivable, fn ($query) => $query
                ->selectSub(DB::table('financial_installments as installment')
                    ->join('financial_entries as entry', 'entry.id', '=', 'installment.entry_id')
                    ->whereColumn('entry.customer_id', $table.'.id')->whereNull('entry.canceled_at')
                    ->where('installment.direction', 'receivable')
                    ->where('installment.due_on', '<', $context->today->toDateString())
                    ->whereRaw('installment.settled_amount + installment.renegotiated_amount < installment.amount')->selectRaw('COUNT(*)'), 'overdue'))
            ->get();

        return [
            'options' => array_values($rows->take(self::LIMIT)->map(static fn ($row): array => [
                'value' => (string) $row->id, 'label' => $row->name,
                'document' => $complete ? self::format($row->document) : self::mask($row->document),
                'overdue' => (int) ($row->overdue ?? 0) > 0,
            ])->all()),
            'more' => $rows->count() > self::LIMIT,
        ];
    }

    /** O documento como este usuário pode ver. */
    public function document(FinanceContext $context, EntryDirection $direction, ?string $document): ?string
    {
        return $this->complete($context, $direction) ? self::format($document) : self::mask($document);
    }

    /** Documento inteiro, telefone e endereço só para quem consulta o cadastro. */
    public function complete(FinanceContext $context, EntryDirection $direction): bool
    {
        $role = $direction === EntryDirection::Receivable ? CommercialRole::Customer : CommercialRole::Supplier;
        $user = Auth::user();

        return $user !== null && $role->allows($this->permissions, $user, 'view', $context->companyId);
    }

    /** Mostra só o miolo do CPF ou a raiz do CNPJ, o bastante para distinguir homônimos. */
    public static function mask(?string $document): ?string
    {
        $formatted = self::format($document);
        if ($formatted === null) {
            return null;
        }

        return strlen((string) $document) === 11 ? '***'.substr($formatted, 3, 8).'-**' : substr($formatted, 0, 10).'/****-**';
    }

    private static function format(?string $document): ?string
    {
        return $document === null || $document === '' ? null
            : (TaxDocument::cpf($document) ?? TaxDocument::cnpj($document))?->formatted();
    }
}
