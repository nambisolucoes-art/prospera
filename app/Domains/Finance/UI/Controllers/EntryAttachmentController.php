<?php

declare(strict_types=1);

namespace App\Domains\Finance\UI\Controllers;

use App\Domains\Access\Application\Context\OrganizationContext;
use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Finance\Application\Actions\Attachments\RemoveAttachmentAction;
use App\Domains\Finance\Application\Actions\Attachments\StoreAttachmentAction;
use App\Domains\Finance\Application\Actions\Entries\AuthorizeEntryAction;
use App\Domains\Finance\Application\Data\Attachments\UploadAttachmentData;
use App\Domains\Finance\Application\Queries\Attachments\ListAttachmentsQuery;
use App\Domains\Finance\Application\Queries\FindFinanceContextQuery;
use App\Domains\Finance\Domain\Enums\EntryDirection;
use App\Domains\Finance\Domain\Models\FinancialEntry;
use App\Domains\Finance\Domain\Models\FinancialEntryAttachment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Anexos do lançamento. O arquivo só sai por aqui, depois da permissão de ver o lançamento. */
final readonly class EntryAttachmentController
{
    public function __construct(private ListAttachmentsQuery $list) {}

    public function store(Request $request, OrganizationContext $context, StoreAttachmentAction $store, int $id, string $direction): JsonResponse
    {
        $file = $request->file('file');
        $store->execute(
            UploadAttachmentData::fromFile(is_array($file) ? null : $file),
            AccessNode::tenant($context->accountId()),
            EntryDirection::from($direction),
            $id,
        );

        return $this->respond($id, 'Arquivo anexado.');
    }

    public function destroy(OrganizationContext $context, RemoveAttachmentAction $remove, int $id, int $attachment, string $direction): JsonResponse
    {
        $remove->execute(AccessNode::tenant($context->accountId()), EntryDirection::from($direction), $id, $attachment);

        return $this->respond($id, 'Anexo excluído.');
    }

    public function show(
        OrganizationContext $context,
        AuthorizeEntryAction $authorize,
        FindFinanceContextQuery $findContext,
        int $id,
        int $attachment,
        string $direction,
    ): StreamedResponse {
        $side = EntryDirection::from($direction);
        $node = AccessNode::tenant($context->accountId());
        $authorize->execute($side, 'view', $node);
        $entry = FinancialEntry::query()->where('company_id', $findContext->require($node->accountId)->companyId)
            ->where('direction', $side)->findOrFail($id);
        $file = FinancialEntryAttachment::query()->where('entry_id', $entry->id)->whereNull('removed_at')
            ->findOrFail($attachment);
        $disk = Storage::disk(FinancialEntryAttachment::DISK);
        abort_unless($disk->exists($file->path), 404);

        return $disk->response($file->path, $file->name, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            // O leitor de PDF do navegador não abre em página isolada.
            'Content-Security-Policy' => $file->mime === 'application/pdf'
                ? "default-src 'none'; style-src 'unsafe-inline'; object-src 'self'; frame-ancestors 'none'"
                : "default-src 'none'; sandbox",
        ]);
    }

    // A ficha continua aberta, então a confirmação vai nesta resposta, e não na próxima página.
    private function respond(int $id, string $message): JsonResponse
    {
        return response()->json([
            'attachments' => $this->list->execute($id), 'toast' => ['type' => 'success', 'message' => $message],
        ]);
    }
}
