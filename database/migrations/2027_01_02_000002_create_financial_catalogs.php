<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Cadastros do financeiro (plano 005, F3 e F4): formas, bancos, tipos de conta e parâmetros de classificação. */
return new class extends Migration
{
    private const TABLES = [
        'financial_parameter_allocations', 'financial_parameters', 'financial_account_types', 'banks', 'payment_methods',
    ];

    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('clients')->restrictOnDelete();
            $table->string('name', 80);
            $table->string('normalized_name', 80);
            $table->string('receipt_behavior', 20)->nullable();
            $table->string('payment_behavior', 20)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['account_id', 'normalized_name']);
            $table->unique(['id', 'account_id']);
        });

        Schema::create('banks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->nullable()->constrained('clients')->restrictOnDelete();
            $table->string('code', 3)->nullable();
            $table->string('ispb', 8)->nullable();
            $table->string('name', 160);
            $table->string('short_name', 80)->nullable();
            $table->string('source', 12);
            $table->string('source_status', 12)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['account_id', 'active', 'code']);
        });
        DB::statement('CREATE UNIQUE INDEX banks_catalog_ispb_unique ON banks (ispb) WHERE account_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX banks_own_name_unique ON banks (account_id, name) WHERE account_id IS NOT NULL');

        Schema::create('financial_account_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('clients')->restrictOnDelete();
            $table->string('name', 80);
            $table->string('normalized_name', 80);
            $table->string('nature', 20);
            $table->boolean('requires_branch')->default(false);
            $table->boolean('requires_number')->default(false);
            $table->string('technical_key', 20)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['account_id', 'normalized_name']);
            $table->unique(['account_id', 'technical_key']);
            $table->unique(['id', 'account_id']);
        });

        Schema::create('financial_parameters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('clients')->restrictOnDelete();
            $table->string('parameter', 40);
            $table->unsignedBigInteger('plan_id');
            $table->string('allocation_mode', 10)->default('inherit');
            $table->timestamps();
            $table->unique(['account_id', 'parameter']);
            $table->unique(['id', 'account_id']);
            $table->index(['plan_id', 'account_id']);
            $table->foreign(['plan_id', 'account_id'])->references(['id', 'account_id'])
                ->on('item_financial_references')->restrictOnDelete();
        });

        Schema::create('financial_parameter_allocations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('financial_parameter_id');
            $table->unsignedBigInteger('center_id');
            $table->unsignedInteger('basis_points');
            $table->unique(['financial_parameter_id', 'center_id']);
            $table->index(['center_id', 'account_id']);
            $table->foreign(['financial_parameter_id', 'account_id'], 'financial_parameter_allocations_parameter_foreign')
                ->references(['id', 'account_id'])->on('financial_parameters')->cascadeOnDelete();
            $table->foreign(['center_id', 'account_id'])->references(['id', 'account_id'])
                ->on('item_financial_references')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE payment_methods ADD CONSTRAINT payment_methods_behavior_check
                CHECK (receipt_behavior IS NOT NULL OR payment_behavior IS NOT NULL)');
            DB::statement('ALTER TABLE financial_parameter_allocations ADD CONSTRAINT financial_parameter_points_check
                CHECK (basis_points BETWEEN 1 AND 10000)');
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            $query = DB::table($name);
            if ($name === 'banks') {
                $query->whereNotNull('account_id');
            }
            if ($query->exists()) {
                throw new RuntimeException("A tabela {$name} tem registros. Restaure um backup para reverter.");
            }
        }
        foreach (self::TABLES as $name) {
            Schema::drop($name);
        }
    }
};
