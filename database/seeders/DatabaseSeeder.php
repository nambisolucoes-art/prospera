<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Database\Seeders\Access\PermissionCatalogSeeder;
use Database\Seeders\Access\RoleSeeder;
use Database\Seeders\Customers\CustomerSeeder;
use Database\Seeders\Finance\BankCatalogSeeder;
use Database\Seeders\Finance\CardSeeder;
use Database\Seeders\Finance\FinancialAccountSeeder;
use Database\Seeders\Finance\FinancialCatalogSeeder;
use Database\Seeders\Finance\FinancialHistorySeeder;
use Database\Seeders\Items\ChartOfAccountsSeeder;
use Database\Seeders\Items\CostCenterSeeder;
use Database\Seeders\Items\ItemSeeder;
use Database\Seeders\Organization\CompanySeeder;
use Database\Seeders\Organization\EstablishmentSeeder;
use Database\Seeders\Organization\StoredFilesSeeder;
use Database\Seeders\Platform\PlatformAdministratorSeeder;
use Database\Seeders\Platform\TenantAccountSeeder;
use Database\Seeders\Suppliers\SupplierSeeder;
use Database\Seeders\Support\SeedCatalog;
use Database\Seeders\Support\SeedSummary;
use Database\Seeders\Tags\CommercialTagSeeder;
use Database\Seeders\Users\AccountUserSeeder;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Cenário completo de desenvolvimento, do catálogo de permissões às relações comerciais. Cada módulo é um
 * seeder próprio; a ordem abaixo só respeita o que cada um precisa encontrar no banco. Use make seed.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Os dados sintéticos de desenvolvimento não podem ser gerados em produção.');
        }

        // A conta nasce no começo do histórico: cadastros e auditoria ficam anteriores aos lançamentos.
        Carbon::setTestNow(FinancialHistorySeeder::start()->setTime(7, 0));

        try {
            $this->populate();
        } finally {
            Carbon::setTestNow();
        }

        $this->printTestUsers();
    }

    private function populate(): void
    {
        $this->call([
            PermissionCatalogSeeder::class,
            BankCatalogSeeder::class,
            PlatformAdministratorSeeder::class,
            TenantAccountSeeder::class,
            CompanySeeder::class,
            EstablishmentSeeder::class,
            CommercialTagSeeder::class,
            RoleSeeder::class,
            AccountUserSeeder::class,
            ChartOfAccountsSeeder::class,
            CostCenterSeeder::class,
            CustomerSeeder::class,
            SupplierSeeder::class,
            ItemSeeder::class,
            FinancialCatalogSeeder::class,
            FinancialAccountSeeder::class,
            CardSeeder::class,
            FinancialHistorySeeder::class,
            StoredFilesSeeder::class,
        ]);
    }

    private function printTestUsers(): void
    {
        if ($this->command === null) {
            return;
        }

        $this->command->newLine();
        $this->command->info('Usuários de teste. Senha de todos: '.SeedCatalog::PASSWORD);
        $this->command->line('Entrada: '.rtrim((string) config('app.url'), '/').'/login');
        $this->command->table(['E-mail', 'Atuação'], SeedSummary::users());
    }
}
