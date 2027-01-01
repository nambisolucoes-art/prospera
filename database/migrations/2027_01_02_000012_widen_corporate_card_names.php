<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** O nome do cartão tem até 50 caracteres, e " final 1234" soma mais 11. O SQLite não limita o tamanho. */
return new class extends Migration
{
    public function up(): void
    {
        $this->resize(80);
    }

    public function down(): void
    {
        $this->resize(60);
    }

    private function resize(int $length): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        foreach (['corporate_card_purchases', 'corporate_card_bills'] as $table) {
            DB::statement("ALTER TABLE {$table} ALTER COLUMN card_name TYPE VARCHAR({$length})");
        }
    }
};
