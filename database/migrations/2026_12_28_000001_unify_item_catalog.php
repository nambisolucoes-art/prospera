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
        // Os registros da versão por empresa foram usados apenas para testes.
        Schema::drop('company_item_allocations');
        Schema::drop('company_item_establishments');
        Schema::drop('company_items');
        Schema::drop('catalog_items');
        Schema::drop('item_financial_references');

        Schema::create('item_financial_references', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('clients')->restrictOnDelete();
            $table->string('kind', 12);
            $table->string('name', 120);
            $table->foreignId('parent_id')->nullable();
            $table->boolean('analytical')->default(true);
            $table->timestamps();
            $table->unique(['id', 'account_id']);
            $table->foreign(['parent_id', 'account_id'])->references(['id', 'account_id'])->on('item_financial_references');
            $table->index(['account_id', 'kind', 'parent_id']);
        });

        Schema::create('items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('clients')->restrictOnDelete();
            $table->string('description', 180);
            $table->string('unit', 12);
            $table->string('code', 60)->nullable();
            $table->decimal('sale_price', 14, 2)->default(0);
            $table->decimal('reference_cost', 14, 2)->default(0);
            $table->boolean('revenue')->default(false);
            $table->boolean('expense')->default(false);
            $table->boolean('active')->default(true);
            $table->foreignId('revenue_plan_id')->nullable();
            $table->foreignId('expense_plan_id')->nullable();
            $table->timestamps();
            $table->unique(['id', 'account_id']);
            $table->unique(['account_id', 'code']);
            $table->index(['account_id', 'description', 'id']);
            $table->foreign(['unit', 'account_id'])->references(['code', 'account_id'])->on('item_units');
            foreach (['revenue_plan_id', 'expense_plan_id'] as $column) {
                $table->foreign([$column, 'account_id'])->references(['id', 'account_id'])->on('item_financial_references');
            }
        });

        Schema::create('item_allocations', function (Blueprint $table): void {
            $table->foreignId('item_id');
            $table->foreignId('account_id');
            $table->foreignId('center_id');
            $table->string('kind', 12);
            $table->unsignedSmallInteger('basis_points');
            $table->primary(['item_id', 'kind', 'center_id']);
            $table->foreign(['item_id', 'account_id'])->references(['id', 'account_id'])->on('items');
            $table->foreign(['center_id', 'account_id'])->references(['id', 'account_id'])->on('item_financial_references');
            $table->index(['account_id', 'center_id']);
        });
    }

    public function down(): void
    {
        if (DB::table('items')->exists() || DB::table('item_financial_references')->exists()) {
            throw new LogicException('O catálogo unificado contém registros. Restaure um backup para voltar ao esquema anterior.');
        }

        Schema::drop('item_allocations');
        Schema::drop('items');
        Schema::drop('item_financial_references');

        $previous = require __DIR__.'/2026_12_27_000001_create_item_catalog.php';
        $previous->up();

        Schema::table('item_financial_references', function (Blueprint $table): void {
            $table->dropUnique('item_financial_reference_name_unique');
            $table->foreignId('parent_id')->nullable();
            $table->boolean('analytical')->default(true);
            $table->foreign(['parent_id', 'company_id', 'account_id'], 'item_reference_parent_fk')
                ->references(['id', 'company_id', 'account_id'])->on('item_financial_references');
            $table->index(['company_id', 'kind', 'parent_id'], 'item_reference_branch_index');
        });

        Schema::table('catalog_items', function (Blueprint $table): void {
            $table->foreign(['unit', 'account_id'], 'catalog_item_unit_fk')
                ->references(['code', 'account_id'])->on('item_units')->restrictOnDelete();
        });
    }
};
