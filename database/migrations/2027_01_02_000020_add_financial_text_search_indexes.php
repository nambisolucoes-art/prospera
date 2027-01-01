<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Busca por trecho de texto em Contas a receber e a pagar. No SQLite dos testes não há o que indexar. */
return new class extends Migration
{
    private const COLUMNS = [
        'people_name_search_index' => ['people', 'name'],
        'financial_entries_description_search_index' => ['financial_entries', 'description'],
        'financial_entries_document_search_index' => ['financial_entries', 'document_number'],
        'financial_entry_items_description_search_index' => ['financial_entry_items', 'description'],
        'financial_installments_description_search_index' => ['financial_installments', 'description'],
        'financial_installments_document_search_index' => ['financial_installments', 'document_number'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        foreach (self::COLUMNS as $name => [$table, $column]) {
            DB::statement("CREATE INDEX {$name} ON {$table} USING gin ({$column} gin_trgm_ops)");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        // A extensão fica: outra tabela pode passar a usá-la.
        foreach (array_keys(self::COLUMNS) as $name) {
            DB::statement("DROP INDEX {$name}");
        }
    }
};
