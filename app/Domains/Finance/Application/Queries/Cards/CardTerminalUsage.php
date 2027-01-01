<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use App\Domains\Finance\Domain\Contracts\FinancialAccountDependency;
use Illuminate\Support\Facades\DB;

/** Uma conta que recebe o dinheiro de uma maquineta não pode ser inativada nem excluída. */
final readonly class CardTerminalUsage implements FinancialAccountDependency
{
    public function deactivationBlock(int $financialAccountId): ?string
    {
        $name = DB::table('card_terminals')->where('settlement_account_id', $financialAccountId)->orderBy('name')->value('name');

        return $name === null ? null : 'a maquineta '.$name.' deposita nela. Troque a conta na maquineta antes';
    }
}
