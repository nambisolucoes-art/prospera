<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Uma forma que passa pela maquineta pode ser só débito ou só crédito. Vazio pergunta na venda. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_methods', function (Blueprint $table): void {
            $table->string('card_kind', 8)->nullable();
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE payment_methods ADD CONSTRAINT payment_methods_card_kind_check
                CHECK (card_kind IS NULL OR (card_kind IN ('debit', 'credit') AND receipt_behavior = 'acquirer'))");
        }
    }

    public function down(): void
    {
        Schema::table('payment_methods', function (Blueprint $table): void {
            $table->dropColumn('card_kind');
        });
    }
};
