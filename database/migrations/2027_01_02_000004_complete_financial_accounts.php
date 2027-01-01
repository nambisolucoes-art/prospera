<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Finalidade das contas transitórias e vínculo protegido entre movimento e plano de contas (plano 005, 7.2 e 4.3). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_accounts', function (Blueprint $table): void {
            $table->string('purpose', 160)->nullable();
        });
        Schema::table('financial_movements', function (Blueprint $table): void {
            $table->index(['plan_id', 'account_id']);
        });
        // O SQLite recriaria a tabela e perderia os gatilhos de imutabilidade.
        if (DB::getDriverName() === 'pgsql') {
            Schema::table('financial_movements', function (Blueprint $table): void {
                $table->foreign(['plan_id', 'account_id'])->references(['id', 'account_id'])
                    ->on('item_financial_references')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            Schema::table('financial_movements', function (Blueprint $table): void {
                $table->dropForeign(['plan_id', 'account_id']);
            });
        }
        Schema::table('financial_movements', function (Blueprint $table): void {
            $table->dropIndex(['plan_id', 'account_id']);
        });
        Schema::table('financial_accounts', function (Blueprint $table): void {
            $table->dropColumn('purpose');
        });
    }
};
