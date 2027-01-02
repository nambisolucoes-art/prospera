<?php

declare(strict_types=1);

namespace Database\Seeders\Finance;

use App\Domains\Finance\Application\Actions\Banks\SyncBankCatalogAction;
use Illuminate\Database\Seeder;

/** Lista de bancos do Banco Central, a mesma do comando banks:sync. */
final class BankCatalogSeeder extends Seeder
{
    public function run(SyncBankCatalogAction $sync): void
    {
        $sync->execute((string) file_get_contents(database_path('data/participantes-str.csv')));
    }
}
