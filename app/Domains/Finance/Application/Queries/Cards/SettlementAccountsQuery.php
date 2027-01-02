<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use App\Domains\Finance\Application\Data\Settlements\SettlementInput;
use App\Domains\Finance\Domain\ValueObjects\FinanceContext;
use Illuminate\Support\Facades\DB;

/** Contas financeiras que uma baixa vai movimentar, incluindo as das maquinetas e dos cartões de crédito, para travar na ordem. */
final readonly class SettlementAccountsQuery
{
    /** @return list<int> */
    public function execute(FinanceContext $context, SettlementInput $input): array
    {
        $cards = DB::table('card_terminals')->where('company_id', $context->companyId)
            ->whereIn('id', $input->cardTerminalIds())->pluck('financial_account_id')->map(intval(...))->all();
        $corporate = DB::table('corporate_cards')->where('company_id', $context->companyId)
            ->whereIn('id', $input->corporateCardIds())->pluck('financial_account_id')->map(intval(...))->all();
        $ids = array_values(array_unique([...$input->financialAccountIds(), ...$cards, ...$corporate]));
        sort($ids);

        return $ids;
    }
}
