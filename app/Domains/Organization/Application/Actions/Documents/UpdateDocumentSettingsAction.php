<?php

declare(strict_types=1);

namespace App\Domains\Organization\Application\Actions\Documents;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Organization\Application\Data\Documents\UpdateDocumentSettingsData;
use App\Domains\Organization\Application\Queries\Documents\ReportIdentityQuery;
use App\Domains\Organization\Domain\Models\DocumentSettings;
use App\Domains\Organization\Domain\ValueObjects\ReceiptText;
use Illuminate\Support\Facades\Gate;

final readonly class UpdateDocumentSettingsAction
{
    public function __construct(private ReportIdentityQuery $identity) {}

    public function execute(UpdateDocumentSettingsData $data, AccessNode $node): void
    {
        Gate::authorize('account.document-settings.update', $node);
        // Texto igual ao padrão continua acompanhando o padrão, como o endereço da empresa quando muda.
        $standard = implode("\n", $this->identity->standard($node->accountId)->lines);
        AuditLog::transaction(function () use ($data, $node, $standard): void {
            $settings = DocumentSettings::query()->lockForUpdate()->firstOrNew(['account_id' => $node->accountId]);
            $settings->fill([
                'header' => $data->header === $standard ? null : $data->header,
                'receipt_text' => $data->receiptText === ReceiptText::DEFAULT ? null : $data->receiptText,
            ]);
            if ($settings->exists ? $settings->isDirty() : $settings->header !== null || $settings->receipt_text !== null) {
                $settings->saveOrFail();
            }
        });
    }
}
