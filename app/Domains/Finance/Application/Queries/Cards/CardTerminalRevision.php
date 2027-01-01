<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Marca do que a ficha da maquineta mostrou, para recusar a edição feita sobre dados antigos. */
final readonly class CardTerminalRevision
{
    public function execute(int $terminalId): string
    {
        return self::of(
            DB::table('card_terminals as terminal')->join('financial_accounts as account', 'account.id', '=', 'terminal.financial_account_id')
                ->where('terminal.id', $terminalId)->sole(['terminal.*', 'account.plan_id']),
            DB::table('card_terminal_rates')->where('terminal_id', $terminalId)->orderBy('id')->get(),
        );
    }

    /** @param Collection<array-key,\stdClass> $rates */
    public static function of(\stdClass $row, Collection $rates): string
    {
        return hash('xxh128', (string) json_encode([
            $row->name, $row->number, $row->settlement_account_id, $row->plan_id, $row->debit_days, $row->first_unit,
            $row->first_count, $row->next_unit, $row->next_count, (bool) $row->fees_enabled, $row->fixed_fee,
            $row->supplier_id, $row->fee_plan_id, $row->fee_center_id, $row->fee_item_id, $row->fee_method_id,
            $rates->map(static fn (\stdClass $rate): array => [
                $rate->modality, $rate->installments_from, $rate->installments_to, $rate->basis_points,
            ])->values()->all(),
        ]));
    }
}
