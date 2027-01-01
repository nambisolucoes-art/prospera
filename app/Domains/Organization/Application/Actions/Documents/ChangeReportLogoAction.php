<?php

declare(strict_types=1);

namespace App\Domains\Organization\Application\Actions\Documents;

use App\Domains\Access\Domain\ValueObjects\AccessNode;
use App\Domains\Audit\Application\Actions\AuditLog;
use App\Domains\Organization\Application\Data\Documents\ReportLogoData;
use App\Domains\Organization\Domain\Models\DocumentSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/** Troca ou remove o logo dos PDFs. Sem logo próprio, vale o do Prospera. */
final readonly class ChangeReportLogoAction
{
    public function execute(AccessNode $node, ?ReportLogoData $logo): void
    {
        Gate::authorize('account.document-settings.update', $node);
        $disk = Storage::disk(DocumentSettings::DISK);
        $path = null;
        if ($logo !== null) {
            $path = $node->accountId.'/'.Str::uuid()->toString().'.png';
            $disk->put($path, $logo->png);
        }

        try {
            AuditLog::transaction(function () use ($node, $logo, $path, $disk): void {
                $settings = DocumentSettings::query()->lockForUpdate()->firstOrNew(['account_id' => $node->accountId]);
                $previous = $settings->logo_path;
                if ($previous === null && $path === null) {
                    return;
                }
                $settings->fill(['logo_path' => $path, 'logo_name' => $logo?->name])->saveOrFail();
                // O arquivo antigo só sai depois que a troca vale.
                DB::afterCommit(static fn () => $previous === null ? null : $disk->delete($previous));
            });
        } catch (Throwable $failure) {
            if ($path !== null) {
                $disk->delete($path);
            }

            throw $failure;
        }
    }
}
