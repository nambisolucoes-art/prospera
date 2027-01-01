<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Índices que a medição com volume mostrou faltar em Movimentações: registros posteriores a uma contagem e substituições. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_movements', fn (Blueprint $table) => $table->index(['financial_account_id', 'operation_id']));
        Schema::table('financial_operations', fn (Blueprint $table) => $table->index('replaces_operation_id'));
    }

    public function down(): void
    {
        Schema::table('financial_movements', fn (Blueprint $table) => $table->dropIndex(['financial_account_id', 'operation_id']));
        Schema::table('financial_operations', fn (Blueprint $table) => $table->dropIndex(['replaces_operation_id']));
    }
};
