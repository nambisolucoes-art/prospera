<?php

declare(strict_types=1);

namespace App\Domains\People\Application\Actions;

use App\Domains\Customers\Domain\Models\Customer;
use App\Domains\Employees\Domain\Models\Employee;
use App\Domains\People\Application\Data\CommercialRelations\CommercialTagsData;
use App\Domains\Suppliers\Domain\Models\Supplier;
use App\Domains\Tags\Domain\Models\Tag;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class SyncCommercialTagsAction
{
    public function execute(CommercialTagsData $selection, string $module, Customer|Supplier|Employee $relation): void
    {
        $table = $module.'_tags';
        $scope = DB::table($table)
            ->where('account_id', $relation->account_id)
            ->where('company_id', $relation->company_id)
            ->where('relation_id', $relation->id);

        $before = (clone $scope)->orderBy('tag_id')->pluck('tag_id')->map(fn ($id): int => (int) $id)->all();
        $after = $selection->ids;
        sort($after);

        if ($before === $after) {
            return;
        }

        $added = array_diff($after, $before);
        $removed = array_diff($before, $after);
        $valid = Tag::where('account_id', $relation->account_id)
            ->where('module', $module)
            ->whereNull('system_key')
            ->where('active', true)
            ->whereIn('id', $added)
            ->lockForUpdate()
            ->get(['id']);

        if ($valid->count() !== count($added)) {
            throw ValidationException::withMessages(['tag_ids' => 'Selecione etiquetas ativas deste módulo.']);
        }

        $scope->whereIn('tag_id', $removed)->delete();

        if ($added !== []) {
            DB::table($table)->insert(array_map(fn (int $id) => [
                'relation_id' => $relation->id,
                'company_id' => $relation->company_id,
                'account_id' => $relation->account_id,
                'tag_id' => $id,
            ], $added));
        }

        $relation->recordAuditFieldChange('tag_ids', $before, $after, 'Etiquetas');
    }
}
