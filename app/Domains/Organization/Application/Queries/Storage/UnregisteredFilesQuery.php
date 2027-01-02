<?php

declare(strict_types=1);

namespace App\Domains\Organization\Application\Queries\Storage;

use App\Domains\Finance\Domain\Models\FinancialEntryAttachment;
use App\Domains\Organization\Domain\Models\DocumentSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Arquivos na pasta da conta sem registro no sistema. A pasta da mídia é comum a todas as contas e fica de fora. */
final readonly class UnregisteredFilesQuery
{
    /** @return array{files:int,bytes:int} */
    public function execute(int $accountId): array
    {
        $known = [
            FinancialEntryAttachment::DISK => DB::table('financial_entry_attachments')->where('account_id', $accountId)->pluck('path'),
            DocumentSettings::DISK => DB::table('document_settings')->where('account_id', $accountId)
                ->whereNotNull('logo_path')->pluck('logo_path'),
        ];
        $sizes = [];
        foreach ($known as $name => $paths) {
            $disk = Storage::disk($name);
            foreach (array_diff($disk->allFiles((string) $accountId), $paths->all()) as $path) {
                $sizes[] = $disk->size($path);
            }
        }

        return ['files' => count($sizes), 'bytes' => array_sum($sizes)];
    }
}
