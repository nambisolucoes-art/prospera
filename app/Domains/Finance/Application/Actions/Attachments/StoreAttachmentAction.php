<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Actions\Attachments;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Data\Attachments\UploadAttachmentData;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\Models\FinancialEntryAttachment;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Grava o arquivo no disco privado e depois a linha. Falha na linha remove o arquivo. */
final readonly class StoreAttachmentAction
{
    public function __construct(
        private FindFinanceContextQuery $findContext,
        private AuthorizeEntryAction $authorize,
    ) {}

    public function execute(UploadAttachmentData $data, AccessNode $node, EntryDirection $direction, int $entryId): void
    {
        $this->authorize->execute($direction, 'update', $node);
        $context = $this->findContext->require($node->accountId);
        $entry = FinancialEntry::query()->where('company_id', $context->companyId)->where('direction', $direction)
            ->findOrFail($entryId);
        $entry->ensureActive();

        $disk = Storage::disk(FinancialEntryAttachment::DISK);
        $path = $context->accountId.'/'.Str::uuid()->toString();
        $stream = fopen($data->source, 'rb');
        if ($stream === false) {
            throw new \RuntimeException('Arquivo de envio ilegível.');
        }
        try {
            $disk->writeStream($path, $stream);
        } finally {
            fclose($stream);
        }

        try {
            AuditLog::transaction(function () use ($data, $context, $entry, $path): void {
                // A trava do lançamento serializa envios simultâneos: limite e repetição valem para todos.
                $locked = FinancialEntry::query()->lockForUpdate()->findOrFail($entry->id);
                $locked->ensureActive();
                $current = FinancialEntryAttachment::query()->where('entry_id', $entry->id)->whereNull('removed_at');
                if ((clone $current)->where('sha256', $data->sha256)->exists()) {
                    throw ValidationException::withMessages(['file' => 'Este arquivo já está anexado.']);
                }
                if ($current->count() >= FinancialEntryAttachment::MAX_PER_ENTRY) {
                    throw ValidationException::withMessages([
                        'file' => 'O lançamento já tem '.FinancialEntryAttachment::MAX_PER_ENTRY.' anexos.',
                    ]);
                }
                (new FinancialEntryAttachment([
                    'account_id' => $context->accountId, 'company_id' => $context->companyId, 'entry_id' => $entry->id,
                    'name' => $data->name, 'path' => $path, 'mime' => $data->mime, 'bytes' => $data->bytes,
                    'sha256' => $data->sha256, 'uploaded_by' => (int) Auth::id(),
                ]))->saveOrFail();
                $locked->bringToTop();
            });
        } catch (Throwable $failure) {
            $disk->delete($path);

            throw $failure;
        }
    }
}
