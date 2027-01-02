<?php

declare(strict_types=1);

namespace App\Domains\Organization\Application\Queries\Storage;

use App\Domains\Organization\Domain\Models\DocumentSettings;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Todos os arquivos com registro da conta, um por linha. A foto de perfil é da identidade, e não da conta. */
final readonly class StorageFilesQuery
{
    public function execute(int $accountId): Builder
    {
        $files = $this->media($accountId)->unionAll($this->attachments($accountId));
        $logo = $this->logo($accountId);

        return DB::query()->fromSub($logo === null ? $files : $files->unionAll($logo), 'file');
    }

    /** As versões reduzidas entram no tamanho da imagem de origem. */
    private function media(int $accountId): Builder
    {
        return DB::table('media_assets as media')->where('media.account_id', $accountId)
            ->select(['media.id', 'media.purpose as nature', 'media.alt_text as name', 'media.width', 'media.height'])
            ->selectRaw('media.bytes + (select coalesce(sum(variant.bytes), 0) from media_variants as variant '
                .'where variant.media_asset_id = media.id) as bytes')
            ->addSelect(['media.company_id', 'media.uploaded_by', 'media.created_at'])
            ->selectRaw('cast(null as bigint) as entry_id');
    }

    private function attachments(int $accountId): Builder
    {
        return DB::table('financial_entry_attachments as attachment')
            ->join('financial_entries as entry', 'entry.id', '=', 'attachment.entry_id')
            ->where('attachment.account_id', $accountId)->select('attachment.id')
            ->selectRaw("case when attachment.removed_at is null then entry.direction else 'removed' end as nature")
            ->addSelect('attachment.name')->selectRaw('cast(null as integer) as width, cast(null as integer) as height')
            ->addSelect([
                'attachment.bytes', 'attachment.company_id', 'attachment.uploaded_by', 'attachment.created_at', 'attachment.entry_id',
            ]);
    }

    /** O tamanho do logo não fica no banco: vem do arquivo. */
    private function logo(int $accountId): ?Builder
    {
        $path = DocumentSettings::query()->where('account_id', $accountId)->value('logo_path');
        $disk = Storage::disk(DocumentSettings::DISK);
        if (! is_string($path) || ! $disk->exists($path)) {
            return null;
        }

        return DB::table('document_settings')->where('account_id', $accountId)->select('id')
            ->selectRaw("'report_logo' as nature")->addSelect('logo_name as name')
            ->selectRaw('cast(null as integer) as width, cast(null as integer) as height, cast(? as bigint) as bytes', [$disk->size($path)])
            ->selectRaw('cast(null as bigint) as company_id, cast(null as bigint) as uploaded_by')->addSelect('updated_at as created_at')
            ->selectRaw('cast(null as bigint) as entry_id');
    }
}
