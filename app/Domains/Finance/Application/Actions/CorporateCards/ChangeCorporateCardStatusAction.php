<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\CorporateCards;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Models\CorporateCard;
use App\Domains\Platform\Domain\Models\Client;
use Illuminate\Support\Facades\Gate;

/** Inativo não recebe compras e continua faturando e pagando até zerar. */
final readonly class ChangeCorporateCardStatusAction
{
    public function __construct(private FindFinanceContextQuery $findContext) {}

    public function execute(AccessNode $node, int $id, bool $active): void
    {
        if ($active) {
            Gate::authorize('account.corporate-cards.activate', $node);
        } else {
            Gate::authorize('account.corporate-cards.deactivate', $node);
        }

        AuditLog::transaction(function () use ($node, $id, $active): void {
            Client::query()->lockForUpdate()->findOrFail($node->accountId);
            $context = $this->findContext->require($node->accountId);
            $card = CorporateCard::query()->where('company_id', $context->companyId)->lockForUpdate()->findOrFail($id);
            if ($card->active !== $active) {
                $card->active = $active;
                $card->saveOrFail();
            }
        });
    }
}
