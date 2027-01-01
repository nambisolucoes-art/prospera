<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Attachments;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\Models\FinancialEntryAttachment;
use Illuminate\Support\Facades\Auth;

/** Tira o anexo da ficha. O arquivo e a linha continuam guardados, com autor e data. */
final readonly class RemoveAttachmentAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
    ) {}

    public function execute(AccessNode $node, EntryDirection $direction, int $entryId, int $id): void
    {
        $this->authorize->execute($direction, 'update', $node);

        AuditLog::transaction(function () use ($node, $direction, $entryId, $id): void {
            $context = $this->findContext->require($node->accountId);
            $entry = FinancialEntry::query()->where('company_id', $context->companyId)->where('direction', $direction)
                ->lockForUpdate()->findOrFail($entryId);
            $entry->ensureActive();
            $attachment = FinancialEntryAttachment::query()->where('entry_id', $entry->id)->whereNull('removed_at')
                ->findOrFail($id);
            $attachment->remove((int) Auth::id());
            $attachment->saveOrFail();
            $entry->bringToTop();
        });
    }
}
