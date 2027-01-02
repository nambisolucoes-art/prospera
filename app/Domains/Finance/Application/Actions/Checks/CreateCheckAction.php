<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Checks\CreateCheckData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\FinancialCheck;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\Gate;

/** Cadastro sem efeito financeiro. Repetir o envio é recusado pela identificação do cheque. */
final readonly class CreateCheckAction
{
    public function __construct(private FindFinanceContextQuery $findContext, private StoreCheckAction $store) {}

    public function execute(CreateCheckData $data, AccessNode $node): FinancialCheck
    {
        Gate::authorize('account.checks.create', $node);

        return AuditLog::transaction(function () use ($data, $node): FinancialCheck {
            Client::query()->sharedLock()->findOrFail($node->accountId);

            return $this->store->execute($this->findContext->require($node->accountId), $data->check);
        });
    }
}
