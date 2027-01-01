<?php

declare(strict_types=1);

namespace App\Domains\Finance\Application\Queries\Attachments;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Anexos atuais de um lançamento que quem chama já localizou no escopo da conta. */
final readonly class ListAttachmentsQuery
{
    /** @return list<array<string,mixed>> */
    public function execute(int $entryId): array
    {
        return array_values(DB::table('financial_entry_attachments as attachment')
            ->join('users', 'users.id', '=', 'attachment.uploaded_by')
            ->where('attachment.entry_id', $entryId)->whereNull('attachment.removed_at')->orderBy('attachment.id')
            ->get(['attachment.id', 'attachment.name', 'attachment.bytes', 'attachment.created_at', 'users.name as user'])
            ->map(static fn (\stdClass $row): array => [
                'id' => $row->id, 'name' => $row->name, 'bytes' => $row->bytes, 'user' => $row->user,
                'at' => Carbon::parse($row->created_at)->toIso8601ZuluString(),
            ])->all());
    }
}
