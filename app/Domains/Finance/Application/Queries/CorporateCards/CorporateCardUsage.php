<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\CorporateCards;

use App\Domains\Finance\Domain\Contracts\FinancialAccountDependency;
use Illuminate\Support\Facades\DB;

/** A conta sugerida para pagar a fatura de um cartão não pode ser inativada nem excluída. */
final readonly class CorporateCardUsage implements FinancialAccountDependency
{
    public function deactivationBlock(int $financialAccountId): ?string
    {
        $name = DB::table('corporate_cards')->where('payment_account_id', $financialAccountId)->orderBy('name')->value('name');

        return $name === null ? null : 'o cartão '.$name.' paga a fatura por ela. Troque a conta no cartão antes';
    }
}
