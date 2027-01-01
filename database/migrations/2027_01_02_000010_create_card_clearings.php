<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Depósitos da operadora, devoluções no cartão e recebíveis anteriores ao sistema (plano 005, F13). */
return new class extends Migration
{
    private const IMMUTABLE = ['card_clearing_items', 'card_clearings', 'card_receivable_cancellations'];

    public function up(): void
    {
        Schema::table('card_transactions', function (Blueprint $table): void {
            // Recebível anterior ao sistema nasce de uma carga, sem baixa.
            $table->unsignedBigInteger('payment_id')->nullable()->change();
            $table->foreignId('operation_id')->nullable()->index()->constrained('financial_operations')->restrictOnDelete();
            $table->string('description', 120)->nullable();
        });
        Schema::table('card_receivables', function (Blueprint $table): void {
            $table->decimal('cleared_fee', 14, 2)->default(0);
        });
        Schema::table('financial_entries', function (Blueprint $table): void {
            // Devolução que a operadora vai descontar de um depósito.
            $table->foreignId('card_transaction_id')->nullable()->index()->constrained('card_transactions')->restrictOnDelete();
        });

        Schema::create('card_clearings', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $table->foreignId('operation_id')->unique()->constrained('financial_operations')->restrictOnDelete();
            $table->unsignedBigInteger('supplier_id')->nullable()->index();
            $table->string('operator_name', 160);
            $table->unsignedBigInteger('financial_account_id')->index();
            $table->string('account_name', 80);
            $table->date('effective_on');
            $table->string('reference', 120)->nullable();
            foreach (['gross', 'fee', 'refunds', 'deposited'] as $column) {
                $table->decimal($column, 14, 2);
            }
            $table->decimal('expected_fee', 14, 2);
            $table->string('fee_reason', 500)->nullable();
            $table->foreignId('fee_entry_id')->nullable()->unique()->constrained('financial_entries')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['id', 'company_id', 'account_id']);
            $table->index(['company_id', 'effective_on', 'id']);
            $table->foreign(['supplier_id', 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
                ->on('suppliers')->restrictOnDelete();
            $table->foreign(['financial_account_id', 'company_id', 'account_id'])
                ->references(['id', 'company_id', 'account_id'])->on('financial_accounts')->restrictOnDelete();
        });

        Schema::create('card_clearing_items', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $table->unsignedBigInteger('clearing_id');
            $table->foreignId('receivable_id')->constrained('card_receivables')->restrictOnDelete();
            foreach (['gross', 'expected_fee', 'fee', 'refund', 'net', 'pending'] as $column) {
                $table->decimal($column, 14, 2);
            }
            $table->string('nature', 16)->nullable();
            $table->string('note', 500)->nullable();
            $table->unique(['clearing_id', 'receivable_id']);
            $table->foreign(['clearing_id', 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
                ->on('card_clearings')->restrictOnDelete();
        });

        Schema::create('card_receivable_cancellations', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $table->foreignId('payment_id')->constrained('financial_settlement_payments')->restrictOnDelete();
            $table->foreignId('receivable_id')->constrained('card_receivables')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->unique(['payment_id', 'receivable_id']);
        });

        $this->protect();
    }

    public function down(): void
    {
        if (DB::table('card_clearings')->exists() || DB::table('card_receivable_cancellations')->exists()
            || DB::table('card_transactions')->whereNotNull('operation_id')->exists()
            || DB::table('financial_entries')->whereNotNull('card_transaction_id')->exists()) {
            throw new RuntimeException('Há depósitos, cargas ou devoluções de cartão gravados. Restaure um backup para reverter.');
        }
        foreach (self::IMMUTABLE as $name) {
            Schema::drop($name);
        }
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE card_transactions DROP CONSTRAINT card_transactions_source_check');
            DB::statement('ALTER TABLE card_receivables DROP CONSTRAINT card_receivables_cleared_fee_check');
        }
        Schema::table('financial_entries', function (Blueprint $table): void {
            $table->dropForeign(['card_transaction_id']);
            $table->dropIndex(['card_transaction_id']);
            $table->dropColumn('card_transaction_id');
        });
        Schema::table('card_receivables', function (Blueprint $table): void {
            $table->dropColumn('cleared_fee');
        });
        Schema::table('card_transactions', function (Blueprint $table): void {
            $table->dropForeign(['operation_id']);
            $table->dropIndex(['operation_id']);
            $table->dropColumn(['operation_id', 'description']);
            $table->unsignedBigInteger('payment_id')->nullable(false)->change();
        });
    }

    private function scope(Blueprint $table): void
    {
        $table->unsignedBigInteger('account_id');
        $table->unsignedBigInteger('company_id');
        $table->foreign(['company_id', 'account_id'])->references(['id', 'account_id'])->on('companies')
            ->restrictOnDelete();
    }

    private function protect(): void
    {
        foreach (self::IMMUTABLE as $name) {
            if (DB::getDriverName() === 'pgsql') {
                DB::unprepared("CREATE TRIGGER {$name}_immutable BEFORE UPDATE OR DELETE ON {$name}
                    FOR EACH ROW EXECUTE FUNCTION refuse_financial_change()");

                continue;
            }
            foreach (['UPDATE', 'DELETE'] as $event) {
                DB::unprepared("CREATE TRIGGER {$name}_immutable_{$event} BEFORE {$event} ON {$name}
                    BEGIN SELECT RAISE(ABORT, 'Registro financeiro imutável'); END");
            }
        }
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }
        foreach ([
            'card_transactions' => ['source' => '(payment_id IS NULL) <> (operation_id IS NULL)'],
            'card_receivables' => ['cleared_fee' => 'cleared_fee BETWEEN 0 AND cleared_amount'],
            'card_clearings' => [
                'values' => 'gross > 0 AND fee >= 0 AND refunds >= 0 AND deposited >= 0 AND expected_fee >= 0
                    AND gross = fee + refunds + deposited',
                'fee' => '(fee > 0) = (fee_entry_id IS NOT NULL)',
                'reason' => 'fee = expected_fee OR fee_reason IS NOT NULL',
            ],
            'card_clearing_items' => [
                'values' => 'gross > 0 AND expected_fee >= 0 AND fee >= 0 AND refund >= 0 AND net >= 0 AND pending >= 0
                    AND gross = fee + refund + net',
                'nature' => "(pending > 0) = (nature IS NOT NULL) AND (nature IS NULL OR nature IN
                    ('partial', 'retention', 'advance', 'dispute', 'cancellation', 'unidentified'))",
            ],
            'card_receivable_cancellations' => ['amount' => 'amount > 0'],
        ] as $name => $checks) {
            foreach ($checks as $check => $rule) {
                DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_{$check}_check CHECK ({$rule})");
            }
        }
    }
};
