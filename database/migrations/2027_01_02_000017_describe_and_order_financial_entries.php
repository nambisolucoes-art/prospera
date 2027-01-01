<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Nome do lançamento e a data da última alteração de cada parcela, que ordena as listagens. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_entries', function (Blueprint $table): void {
            $table->string('description', 180)->nullable();
        });
        Schema::table('financial_installments', function (Blueprint $table): void {
            $table->timestamp('changed_at')->nullable();
        });
        DB::statement('UPDATE financial_installments SET changed_at = (SELECT entry.updated_at FROM financial_entries entry
            WHERE entry.id = financial_installments.entry_id)');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('UPDATE financial_installments SET changed_at = CURRENT_TIMESTAMP WHERE changed_at IS NULL');
            DB::statement('ALTER TABLE financial_installments ALTER COLUMN changed_at SET NOT NULL');
        }
        Schema::table('financial_installments', function (Blueprint $table): void {
            $table->index(['company_id', 'direction', 'changed_at', 'entry_id'], 'financial_installments_recent_index');
        });
    }

    public function down(): void
    {
        Schema::table('financial_installments', function (Blueprint $table): void {
            $table->dropIndex('financial_installments_recent_index');
            $table->dropColumn('changed_at');
        });
        Schema::table('financial_entries', function (Blueprint $table): void {
            $table->dropColumn('description');
        });
    }
};
