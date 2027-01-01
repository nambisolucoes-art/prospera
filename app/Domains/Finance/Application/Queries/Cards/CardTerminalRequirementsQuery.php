<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Cards;

use App\Domains\Accounting\Domain\Enums\AccountingModule;
use App\Domains\Platform\Domain\Models\Client;

/** O que a configuração contábil exige da maquineta. A taxa é uma conta a pagar, e o centro dela segue a exigência de lá. */
final readonly class CardTerminalRequirementsQuery
{
    /** @return array{plan:bool,center:bool} */
    public function execute(int $accountId): array
    {
        $client = Client::query()->findOrFail($accountId);

        return [
            'plan' => $client->accountingRequirements(AccountingModule::CardTerminals)->planRequired,
            'center' => $client->accountingRequirements(AccountingModule::Payables)->costCenterRequired,
        ];
    }
}
