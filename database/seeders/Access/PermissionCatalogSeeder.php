<?php

namespace Database\Seeders\Access;

use App\Domains\Access\Application\Actions\SyncPermissionsAction;
use Illuminate\Database\Seeder;

/** Catálogo de permissões descoberto no código, o mesmo do comando permissions:sync. */
final class PermissionCatalogSeeder extends Seeder
{
    public function run(SyncPermissionsAction $sync): void
    {
        $sync->execute();
    }
}
