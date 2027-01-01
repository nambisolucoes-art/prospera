<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Maior número de parcela já usado: depois da primeira baixa, número removido não volta. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_entries', function (Blueprint $table): void {
            $table->unsignedInteger('last_sequence')->default(0);
        });
        DB::table('financial_entries')->update(['last_sequence' => DB::raw(
            '(SELECT COALESCE(MAX(sequence), 0) FROM financial_installments WHERE entry_id = financial_entries.id)',
        )]);
    }

    public function down(): void
    {
        Schema::table('financial_entries', fn (Blueprint $table) => $table->dropColumn('last_sequence'));
    }
};
