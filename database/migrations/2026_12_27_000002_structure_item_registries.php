<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_financial_references', function (Blueprint $table): void {
            $table->dropUnique('item_financial_reference_name_unique');
            $table->foreignId('parent_id')->nullable();
            $table->boolean('analytical')->default(true);
            $table->foreign(['parent_id', 'company_id', 'account_id'], 'item_reference_parent_fk')
                ->references(['id', 'company_id', 'account_id'])->on('item_financial_references');
            $table->index(['company_id', 'kind', 'parent_id'], 'item_reference_branch_index');
        });

        DB::table('item_financial_references')->whereIn('kind', ['revenue', 'expense'])->update(['kind' => 'plan']);

        Schema::create('item_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('clients')->restrictOnDelete();
            $table->string('code', 12);
            $table->string('name', 120);
            $table->string('abbreviation', 12);
            $table->timestamps();
            $table->unique(['code', 'account_id']);
            $table->unique(['account_id', 'abbreviation']);
        });

        $defaults = [
            'UN' => 'Unidade', 'KG' => 'Quilograma', 'G' => 'Grama', 'L' => 'Litro',
            'M' => 'Metro', 'H' => 'Hora', 'MES' => 'Mês', 'SERV' => 'Serviço',
        ];

        DB::table('clients')->select('id')->chunkById(200, function ($accounts) use ($defaults): void {
            $now = now();
            $rows = [];
            foreach ($accounts as $account) {
                foreach ($defaults as $code => $name) {
                    $rows[] = [
                        'account_id' => $account->id, 'code' => $code, 'abbreviation' => $code,
                        'name' => $name, 'created_at' => $now, 'updated_at' => $now,
                    ];
                }
            }
            DB::table('item_units')->insert($rows);
        });

        Schema::table('catalog_items', function (Blueprint $table): void {
            $table->foreign(['unit', 'account_id'], 'catalog_item_unit_fk')
                ->references(['code', 'account_id'])->on('item_units')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        throw new LogicException('A reversão perderia a classificação das árvores e das unidades de medida.');
    }
};
