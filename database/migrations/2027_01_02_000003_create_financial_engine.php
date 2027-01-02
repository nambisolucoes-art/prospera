<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Contas financeiras e motor de movimentações (plano 005, F5 e F6). Operações e movimentos são imutáveis. */
return new class extends Migration
{
    private const IMMUTABLE = ['financial_operations', 'financial_movements', 'financial_period_locks'];

    public function up(): void
    {
        Schema::create('financial_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('clients')->restrictOnDelete();
            $table->string('key', 64);
            $table->string('action', 60);
            $table->string('request_hash', 64);
            $table->json('result')->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['account_id', 'key']);
        });

        Schema::create('financial_counters', function (Blueprint $table): void {
            $table->unsignedBigInteger('company_id')->primary();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('last_operation')->default(0);
            $table->unsignedBigInteger('last_entry')->default(0);
            $table->unsignedBigInteger('last_bill')->default(0);
            $table->foreign(['company_id', 'account_id'])->references(['id', 'account_id'])->on('companies')
                ->restrictOnDelete();
        });

        Schema::create('financial_accounts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('type_id');
            $table->foreignId('bank_id')->nullable()->constrained('banks')->restrictOnDelete();
            $table->string('name', 80);
            $table->string('normalized_name', 80);
            $table->string('branch', 10)->nullable();
            $table->string('branch_digit', 2)->nullable();
            $table->string('number', 20)->nullable();
            $table->string('number_digit', 2)->nullable();
            $table->unsignedBigInteger('plan_id')->nullable();
            $table->boolean('allows_negative')->default(false);
            $table->boolean('system_managed')->default(false);
            $table->string('technical_key', 20)->nullable();
            $table->unsignedBigInteger('opening_operation_id')->nullable();
            $table->date('opening_on')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'normalized_name']);
            $table->unique(['company_id', 'technical_key']);
            $table->unique(['id', 'company_id', 'account_id']);
            $table->index(['plan_id', 'account_id']);
            $table->index(['type_id', 'account_id']);
            $table->foreign(['company_id', 'account_id'])->references(['id', 'account_id'])->on('companies')
                ->restrictOnDelete();
            $table->foreign(['type_id', 'account_id'])->references(['id', 'account_id'])
                ->on('financial_account_types')->restrictOnDelete();
            $table->foreign(['plan_id', 'account_id'])->references(['id', 'account_id'])
                ->on('item_financial_references')->restrictOnDelete();
        });

        Schema::create('financial_operations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('company_id');
            $table->foreignId('submission_id')->nullable()->constrained('financial_submissions')->restrictOnDelete();
            $table->string('kind', 24);
            $table->unsignedBigInteger('number');
            $table->date('effective_on');
            $table->string('document_number', 60)->nullable();
            $table->string('description', 255)->nullable();
            $table->string('reason', 500)->nullable();
            $table->foreignId('reversal_of_id')->nullable()->unique()->constrained('financial_operations')
                ->restrictOnDelete();
            $table->foreignId('replaces_operation_id')->nullable()->constrained('financial_operations')
                ->restrictOnDelete();
            $table->decimal('counted_balance', 14, 2)->nullable();
            $table->decimal('computed_balance', 14, 2)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['company_id', 'number']);
            $table->unique(['id', 'company_id', 'account_id']);
            $table->index(['company_id', 'effective_on', 'id']);
            $table->foreign(['company_id', 'account_id'])->references(['id', 'account_id'])->on('companies')
                ->restrictOnDelete();
        });

        Schema::create('financial_movements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('operation_id');
            $table->unsignedSmallInteger('position');
            $table->unsignedBigInteger('financial_account_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('company_id');
            $table->date('effective_on');
            $table->decimal('amount', 14, 2);
            $table->string('role', 12)->default('principal');
            $table->string('description', 255)->nullable();
            $table->unsignedBigInteger('plan_id')->nullable();
            $table->string('plan_code', 240)->nullable();
            $table->string('plan_name', 120)->nullable();
            $table->foreignId('reverses_movement_id')->nullable()->unique()->constrained('financial_movements')
                ->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['operation_id', 'position']);
            $table->index(['financial_account_id', 'effective_on', 'id']);
            $table->foreign(['operation_id', 'company_id', 'account_id'])
                ->references(['id', 'company_id', 'account_id'])->on('financial_operations')->restrictOnDelete();
            $table->foreign(['financial_account_id', 'company_id', 'account_id'])
                ->references(['id', 'company_id', 'account_id'])->on('financial_accounts')->restrictOnDelete();
        });

        Schema::create('financial_period_locks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('company_id');
            $table->date('locked_through')->nullable();
            $table->string('reason', 500);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index(['company_id', 'id']);
            $table->foreign(['company_id', 'account_id'])->references(['id', 'account_id'])->on('companies')
                ->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE financial_accounts ADD CONSTRAINT financial_accounts_opening_foreign
                FOREIGN KEY (opening_operation_id) REFERENCES financial_operations (id) ON DELETE RESTRICT');
            DB::statement('ALTER TABLE financial_movements ADD CONSTRAINT financial_movements_amount_check
                CHECK (amount <> 0)');
            DB::statement("ALTER TABLE financial_operations ADD CONSTRAINT financial_operations_reversal_check
                CHECK ((kind = 'reversal') = (reversal_of_id IS NOT NULL) AND (kind <> 'reversal' OR reason IS NOT NULL))");
            DB::unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION refuse_financial_change() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    RAISE EXCEPTION 'Registro financeiro imutável: %', TG_TABLE_NAME;
                END $$;
                SQL);
        }
        foreach (self::IMMUTABLE as $table) {
            if (DB::getDriverName() === 'pgsql') {
                DB::unprepared("CREATE TRIGGER {$table}_immutable BEFORE UPDATE OR DELETE ON {$table}
                    FOR EACH ROW EXECUTE FUNCTION refuse_financial_change()");

                continue;
            }
            foreach (['UPDATE', 'DELETE'] as $event) {
                DB::unprepared("CREATE TRIGGER {$table}_immutable_{$event} BEFORE {$event} ON {$table}
                    BEGIN SELECT RAISE(ABORT, 'Registro financeiro imutável'); END");
            }
        }
    }

    public function down(): void
    {
        if (DB::table('financial_operations')->exists()) {
            throw new RuntimeException('Há operações financeiras gravadas. Restaure um backup para reverter.');
        }
        foreach ([
            'financial_period_locks', 'financial_movements', 'financial_accounts', 'financial_operations',
            'financial_counters', 'financial_submissions',
        ] as $name) {
            if ($name === 'financial_operations' && DB::getDriverName() === 'pgsql') {
                DB::statement('DROP TABLE financial_operations CASCADE');

                continue;
            }
            Schema::drop($name);
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP FUNCTION refuse_financial_change()');
        }
    }
};
