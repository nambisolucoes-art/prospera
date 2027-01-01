<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Cards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\CardTerminal;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\Gate;

/** Inativa não recebe vendas novas e continua compensando até zerar. */
final readonly class ChangeCardTerminalStatusAction
{
    public function __construct(private FindFinanceContextQuery $findContext) {}

    public function execute(AccessNode $node, int $id, bool $active): void
    {
        if ($active) {
            Gate::authorize('account.card-terminals.activate', $node);
        } else {
            Gate::authorize('account.card-terminals.deactivate', $node);
        }

        AuditLog::transaction(function () use ($node, $id, $active): void {
            Client::query()->lockForUpdate()->findOrFail($node->accountId);
            $context = $this->findContext->require($node->accountId);
            $terminal = CardTerminal::query()->where('company_id', $context->companyId)->lockForUpdate()->findOrFail($id);
            if ($terminal->active !== $active) {
                $terminal->active = $active;
                $terminal->saveOrFail();
            }
        });
    }
}
