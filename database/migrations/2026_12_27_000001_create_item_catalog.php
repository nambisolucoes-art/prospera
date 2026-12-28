<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('clients')->restrictOnDelete();
            $table->string('description', 180);
            $table->string('unit', 12);
            $table->timestamps();
            $table->unique(['id', 'account_id']);
        });

        Schema::create('item_financial_references', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id');
            $table->foreignId('company_id');
            $table->string('kind', 12);
            $table->string('name', 120);
            $table->timestamps();
            $table->foreign(['company_id', 'account_id'])->references(['id', 'account_id'])->on('companies');
            $table->unique(['id', 'company_id', 'account_id']);
            $table->unique(['company_id', 'kind', 'name'], 'item_financial_reference_name_unique');
        });

        Schema::create('company_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id');
            $table->foreignId('company_id');
            $table->foreignId('catalog_item_id');
            $table->string('code', 60)->nullable();
            $table->decimal('sale_price', 14, 2)->default(0);
            $table->decimal('reference_cost', 14, 2)->default(0);
            $table->boolean('revenue')->default(false);
            $table->boolean('expense')->default(false);
            $table->boolean('controls_stock')->default(false);
            $table->boolean('active')->default(true);
            $table->foreignId('revenue_plan_id')->nullable();
            $table->foreignId('expense_plan_id')->nullable();
            $table->timestamps();
            $table->foreign(['company_id', 'account_id'])->references(['id', 'account_id'])->on('companies');
            $table->foreign(['catalog_item_id', 'account_id'])->references(['id', 'account_id'])->on('catalog_items');
            foreach (['revenue_plan_id', 'expense_plan_id'] as $column) {
                $table->foreign([$column, 'company_id', 'account_id'])
                    ->references(['id', 'company_id', 'account_id'])->on('item_financial_references');
            }
            $table->unique(['company_id', 'catalog_item_id']);
            $table->unique(['company_id', 'code']);
            $table->unique(['id', 'company_id', 'account_id']);
        });

        Schema::create('company_item_establishments', function (Blueprint $table): void {
            $table->foreignId('company_item_id');
            $table->foreignId('account_id');
            $table->foreignId('company_id');
            $table->foreignId('establishment_id');
            $table->primary(['company_item_id', 'establishment_id'], 'company_item_establishments_pk');
            $table->foreign(['company_item_id', 'company_id', 'account_id'], 'item_unit_company_item_fk')
                ->references(['id', 'company_id', 'account_id'])->on('company_items');
            $table->foreign(['establishment_id', 'company_id', 'account_id'], 'item_unit_establishment_fk')
                ->references(['id', 'company_id', 'account_id'])->on('establishments');
        });

        Schema::create('company_item_allocations', function (Blueprint $table): void {
            $table->foreignId('company_item_id');
            $table->foreignId('account_id');
            $table->foreignId('company_id');
            $table->foreignId('center_id');
            $table->string('kind', 12);
            $table->unsignedSmallInteger('basis_points');
            $table->primary(['company_item_id', 'kind', 'center_id'], 'company_item_allocations_pk');
            $table->foreign(['company_item_id', 'company_id', 'account_id'], 'item_allocation_company_item_fk')
                ->references(['id', 'company_id', 'account_id'])->on('company_items');
            $table->foreign(['center_id', 'company_id', 'account_id'], 'item_allocation_center_fk')
                ->references(['id', 'company_id', 'account_id'])->on('item_financial_references');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_item_allocations');
        Schema::dropIfExists('company_item_establishments');
        Schema::dropIfExists('company_items');
        Schema::dropIfExists('item_financial_references');
        Schema::dropIfExists('catalog_items');
    }
};
