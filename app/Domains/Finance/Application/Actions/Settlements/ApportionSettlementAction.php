<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Settlements;

use App\Domains\Finance\Application\Queries\Entries\EntryClassificationsQuery;
use App\Domains\Finance\Domain\Enums\FinancialParameterKey;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\ValueObjects\Classification;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Distribui a baixa por plano de contas e centro de custos (plano 005, seção 6.2). Interna: devolve as linhas a gravar. */
final readonly class ApportionSettlementAction
{
    public function __construct(private EntryClassificationsQuery $classifications) {}

    /** @return list<array<string,mixed>> */
    public function principal(FinancialEntry $entry, Money $principal): array
    {
        return $this->distribute($entry, $principal, returning: false);
    }

    /**
     * Parte que volta a ficar em aberto, tirada do que já foi baixado em cada linha.
     *
     * @return list<array<string,mixed>>
     */
    public function returned(FinancialEntry $entry, Money $principal): array
    {
        return $this->distribute($entry, $principal, returning: true);
    }

    /** @return list<array<string,mixed>> */
    private function distribute(FinancialEntry $entry, Money $principal, bool $returning): array
    {
        $done = DB::table('financial_settlement_apportionments as part')
            ->join('financial_settlements as settlement', 'settlement.id', '=', 'part.settlement_id')
            ->where('settlement.entry_id', $entry->id)->where('part.component', 'principal')
            ->groupBy('part.entry_item_id', 'part.type', 'part.center_id')
            ->get(['part.entry_item_id', 'part.type', 'part.center_id', DB::raw('SUM(part.amount * settlement.sign) as total')])
            ->mapWithKeys(fn ($row): array => [
                $row->entry_item_id.'|'.$row->type.'|'.$row->center_id => Money::of($row->total)->cents,
            ]);
        $lines = DB::table('financial_entry_lines')->where('entry_id', $entry->id)->orderBy('id')->get();
        $weights = [];
        foreach ($lines as $index => $line) {
            $key = $line->entry_item_id.'|'.$line->type.'|'.$line->center_id;
            $settled = (int) $done->get($key, 0);
            $weights[$index] = max(0, $returning ? $settled : Money::of($line->net_amount)->cents - $settled);
        }

        $rows = [];
        foreach ($principal->allocate($weights) as $index => $amount) {
            if ($amount->isZero()) {
                continue;
            }
            $line = $lines[$index];
            $rows[] = [
                'entry_item_id' => $line->entry_item_id, 'type' => $line->type, 'component' => 'principal',
                'plan_id' => $line->plan_id, 'plan_code' => $line->plan_code, 'plan_name' => $line->plan_name,
                'center_id' => $line->center_id, 'center_code' => $line->center_code, 'center_name' => $line->center_name,
                'amount' => $amount->decimal(),
            ];
        }

        return $rows;
    }

    /** @return list<array<string,mixed>> */
    public function charge(
        FinancialEntry $entry,
        string $component,
        FinancialParameterKey $key,
        Money $amount,
        string $field,
    ): array {
        if ($amount->isZero()) {
            return [];
        }
        $parameter = $this->classifications->parameter($entry->account_id, $key)
            ?? throw ValidationException::withMessages([
                $field => 'Configure '.mb_strtolower($key->label()).' em Configurações > Financeiro antes de informar este valor.',
            ]);

        $centers = [];
        $weights = [];
        if ($parameter['own'] !== null) {
            $weights = $parameter['own']->points;
            foreach ($this->classifications->references($entry->account_id, array_keys($weights)) as $center) {
                $centers[(int) $center->id] = new Classification((int) $center->id, $center->code, $center->name);
            }
        } else {
            $lines = DB::table('financial_entry_lines')->where('entry_id', $entry->id)->orderBy('id')->get();
            foreach ($lines as $line) {
                $id = (int) $line->center_id;
                $weights[$id] = ($weights[$id] ?? 0) + Money::of($line->net_amount)->cents;
                $centers[$id] = $line->center_id === null ? null
                    : new Classification($id, $line->center_code, $line->center_name);
            }
        }

        $rows = [];
        foreach ($amount->allocate($weights) as $id => $share) {
            if (! $share->isZero()) {
                $rows[] = [
                    'entry_item_id' => null, 'type' => null, 'component' => $component,
                    ...Classification::columns($parameter['plan'], 'plan'),
                    ...Classification::columns($centers[$id] ?? null, 'center'), 'amount' => $share->decimal(),
                ];
            }
        }

        return $rows;
    }
}
