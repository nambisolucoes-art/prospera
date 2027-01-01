<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Totais por conta e dia, somados pelo motor junto com os movimentos. Evitam percorrer o histórico para saber um saldo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_daily_totals', function (Blueprint $table): void {
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('company_id');
            $table->date('effective_on');
            $table->decimal('inflow', 16, 2)->default(0);
            $table->decimal('outflow', 16, 2)->default(0);
            // Parte das entradas e das saídas que é estorno.
            $table->decimal('reversal_inflow', 16, 2)->default(0);
            $table->decimal('reversal_outflow', 16, 2)->default(0);
            $table->unsignedInteger('movements')->default(0);
            $table->primary(['financial_account_id', 'effective_on']);
            $table->foreign(['financial_account_id', 'company_id', 'account_id'])
                ->references(['id', 'company_id', 'account_id'])->on('financial_accounts')->cascadeOnDelete();
        });

        DB::statement('INSERT INTO financial_daily_totals (financial_account_id, account_id, company_id, effective_on, '
            .'inflow, outflow, reversal_inflow, reversal_outflow, movements) '
            .'SELECT financial_account_id, account_id, company_id, effective_on, '
            .'SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END), SUM(CASE WHEN amount < 0 THEN amount ELSE 0 END), '
            .'SUM(CASE WHEN amount > 0 AND reverses_movement_id IS NOT NULL THEN amount ELSE 0 END), '
            .'SUM(CASE WHEN amount < 0 AND reverses_movement_id IS NOT NULL THEN amount ELSE 0 END), COUNT(*) '
            .'FROM financial_movements GROUP BY financial_account_id, account_id, company_id, effective_on');
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_daily_totals');
    }
};
