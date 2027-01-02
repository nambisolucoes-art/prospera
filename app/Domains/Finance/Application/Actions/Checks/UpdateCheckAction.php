<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Checks;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Data\Checks\UpdateCheckData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\FinancialCheck;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Só o cheque cadastrado, sem baixa vigente, aceita edição. */
final readonly class UpdateCheckAction
{
    public function __construct(private FindFinanceContextQuery $findContext, private StoreCheckAction $store) {}

    public function execute(UpdateCheckData $data, AccessNode $node, int $id): FinancialCheck
    {
        Gate::authorize('account.checks.update', $node);

        return AuditLog::transaction(function () use ($data, $node, $id): FinancialCheck {
            Client::query()->sharedLock()->findOrFail($node->accountId);
            $context = $this->findContext->require($node->accountId);
            $check = FinancialCheck::query()->where('company_id', $context->companyId)->lockForUpdate()->findOrFail($id);
            if ($check->version !== $data->version) {
                throw new ConflictHttpException('Este cheque mudou. Recarregue antes de salvar.');
            }

            return $this->store->execute($context, $data->check, $check);
        });
    }
}
