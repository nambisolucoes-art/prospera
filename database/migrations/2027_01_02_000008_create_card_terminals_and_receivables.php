<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Maquinetas, venda no cartão e agenda dos repasses (plano 005, F12). */
return new class extends Migration
{
    private const TABLES = [
        'card_receivable_revisions', 'card_receivables', 'card_transactions', 'card_terminal_rates', 'card_terminals',
    ];

    public function up(): void
    {
        Schema::create('card_terminals', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $table->string('name', 50);
            $table->string('normalized_name', 50);
            $table->string('number', 40)->nullable();
            $table->unsignedBigInteger('financial_account_id')->unique();
            $table->unsignedBigInteger('settlement_account_id')->index();
            $table->unsignedSmallInteger('debit_days');
            $table->string('first_unit', 6);
            $table->unsignedSmallInteger('first_count');
            $table->string('next_unit', 6);
            $table->unsignedSmallInteger('next_count');
            $table->boolean('fees_enabled')->default(false);
            $table->decimal('fixed_fee', 14, 2)->default(0);
            $table->unsignedBigInteger('supplier_id')->nullable()->index();
            $table->unsignedBigInteger('fee_item_id')->nullable()->index();
            $table->unsignedBigInteger('fee_method_id')->nullable()->index();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'normalized_name']);
            $table->unique(['id', 'company_id', 'account_id']);
            foreach (['financial_account_id', 'settlement_account_id'] as $column) {
                $table->foreign([$column, 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
                    ->on('financial_accounts')->restrictOnDelete();
            }
            $this->feeSource($table);
        });

        Schema::create('card_terminal_rates', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('terminal_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('company_id');
            $table->string('modality', 12);
            $table->unsignedSmallInteger('installments_from');
            $table->unsignedSmallInteger('installments_to');
            $table->unsignedInteger('basis_points');
            $table->unique(['terminal_id', 'modality', 'installments_from']);
            $table->foreign(['terminal_id', 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
                ->on('card_terminals')->cascadeOnDelete();
        });

        Schema::create('card_transactions', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $table->foreignId('payment_id')->unique()->constrained('financial_settlement_payments')->restrictOnDelete();
            $table->unsignedBigInteger('terminal_id')->index();
            $table->string('terminal_name', 50);
            $table->unsignedBigInteger('financial_account_id')->index();
            $table->date('sold_on');
            $table->string('modality', 12);
            $table->string('receipt', 120)->nullable();
            $table->unsignedSmallInteger('installments');
            $table->decimal('gross', 14, 2);
            // Retrato da maquineta na venda: mudar a maquineta não altera vendas antigas.
            $table->unsignedInteger('basis_points');
            $table->decimal('fixed_fee', 14, 2);
            $table->json('terms');
            $table->unsignedBigInteger('supplier_id')->nullable()->index();
            $table->unsignedBigInteger('fee_item_id')->nullable()->index();
            $table->unsignedBigInteger('fee_method_id')->nullable()->index();
            $table->foreignId('reversal_operation_id')->nullable()->constrained('financial_operations')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['id', 'company_id', 'account_id']);
            $table->foreign(['terminal_id', 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
                ->on('card_terminals')->restrictOnDelete();
            $table->foreign(['financial_account_id', 'company_id', 'account_id'])
                ->references(['id', 'company_id', 'account_id'])->on('financial_accounts')->restrictOnDelete();
            $this->feeSource($table);
        });

        Schema::create('card_receivables', function (Blueprint $table): void {
            $table->id();
            $this->transaction($table);
            $table->unsignedSmallInteger('sequence');
            $table->date('due_on');
            $table->decimal('gross', 14, 2);
            $table->decimal('fee', 14, 2);
            // Parte fixa da taxa, dentro de `fee`.
            $table->decimal('fixed_fee', 14, 2)->default(0);
            $table->decimal('cleared_amount', 14, 2)->default(0);
            // Parte já compensada de uma venda estornada que a operadora descontou de outros depósitos.
            $table->decimal('adjusted_amount', 14, 2)->default(0);
            $table->unique(['transaction_id', 'sequence']);
            $table->index(['company_id', 'due_on', 'id']);
        });

        Schema::create('card_receivable_revisions', function (Blueprint $table): void {
            $table->id();
            $this->transaction($table);
            $table->json('before');
            $table->json('after');
            $table->string('reason', 500);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index('transaction_id');
        });

        $this->protect();
    }

    public function down(): void
    {
        if (DB::table('card_terminals')->exists()) {
            throw new RuntimeException('Há maquinetas cadastradas. Restaure um backup para reverter.');
        }
        foreach (self::TABLES as $name) {
            Schema::drop($name);
        }
    }

    private function scope(Blueprint $table): void
    {
        $table->unsignedBigInteger('account_id');
        $table->unsignedBigInteger('company_id');
        $table->foreign(['company_id', 'account_id'])->references(['id', 'account_id'])->on('companies')
            ->restrictOnDelete();
    }

    private function transaction(Blueprint $table): void
    {
        $table->unsignedBigInteger('transaction_id');
        $table->unsignedBigInteger('account_id');
        $table->unsignedBigInteger('company_id');
        $table->foreign(['transaction_id', 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
            ->on('card_transactions')->restrictOnDelete();
    }

    /** Quem cobra a taxa, o item de despesa e a forma que a quita. */
    private function feeSource(Blueprint $table): void
    {
        $table->foreign(['supplier_id', 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
            ->on('suppliers')->restrictOnDelete();
        $table->foreign(['fee_item_id', 'account_id'])->references(['id', 'account_id'])->on('items')->restrictOnDelete();
        $table->foreign(['fee_method_id', 'account_id'])->references(['id', 'account_id'])->on('payment_methods')
            ->restrictOnDelete();
    }

    private function protect(): void
    {
        $name = 'card_receivable_revisions';
        if (DB::getDriverName() !== 'pgsql') {
            foreach (['UPDATE', 'DELETE'] as $event) {
                DB::unprepared("CREATE TRIGGER {$name}_immutable_{$event} BEFORE {$event} ON {$name}
                    BEGIN SELECT RAISE(ABORT, 'Registro financeiro imutável'); END");
            }

            return;
        }
        $modality = "modality IN ('debit', 'credit', 'installments')";
        foreach ([
            'card_terminals' => "first_unit IN ('days', 'months') AND next_unit IN ('days', 'months') AND first_count > 0
                AND next_count > 0 AND fixed_fee >= 0 AND financial_account_id <> settlement_account_id",
            'card_terminal_rates' => $modality.' AND installments_from BETWEEN 1 AND installments_to
                AND basis_points BETWEEN 0 AND 9999',
            'card_transactions' => $modality.' AND installments > 0 AND gross > 0 AND fixed_fee >= 0
                AND basis_points BETWEEN 0 AND 9999',
            'card_receivables' => 'gross > 0 AND fixed_fee >= 0 AND fee BETWEEN fixed_fee AND gross AND cleared_amount >= 0
                AND adjusted_amount >= 0 AND cleared_amount <= gross',
        ] as $table => $rule) {
            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_values_check CHECK ({$rule})");
        }
        DB::unprepared("CREATE TRIGGER {$name}_immutable BEFORE UPDATE OR DELETE ON {$name}
            FOR EACH ROW EXECUTE FUNCTION refuse_financial_change()");
    }
};
