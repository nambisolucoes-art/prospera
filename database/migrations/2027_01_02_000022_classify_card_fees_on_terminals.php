<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A maquineta guarda o plano de contas e o centro de custos da taxa, e a venda guarda os da época. O item e a forma ficam
 * só nas maquinetas e vendas anteriores, com a classificação que já tinham (plano 005, seção 8.1).
 */
return new class extends Migration
{
    private const TABLES = ['card_terminals', 'card_transactions'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                foreach (['fee_plan_id', 'fee_center_id'] as $column) {
                    $table->unsignedBigInteger($column)->nullable()->index();
                    $table->foreign([$column, 'account_id'])->references(['id', 'account_id'])->on('item_financial_references')
                        ->restrictOnDelete();
                }
            });
        }
        Schema::table('financial_entry_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('item_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('financial_entry_items')->whereNull('item_id')->exists()
            || DB::table('card_terminals')->whereNotNull('fee_plan_id')->exists()
            || DB::table('card_transactions')->whereNotNull('fee_plan_id')->exists()) {
            throw new RuntimeException('Há taxas classificadas em maquinetas ou vendas. Restaure um backup para reverter.');
        }
        Schema::table('financial_entry_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('item_id')->nullable(false)->change();
        });
        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                foreach (['fee_plan_id', 'fee_center_id'] as $column) {
                    $table->dropForeign([$column, 'account_id']);
                    $table->dropIndex([$column]);
                    $table->dropColumn($column);
                }
            });
        }
    }
};
