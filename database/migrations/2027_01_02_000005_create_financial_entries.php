<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lançamentos a receber e a pagar, parcelas de cobrança e baixas (planos 004 e 005, F7, F7A e F8). */
return new class extends Migration
{
    private const IMMUTABLE = [
        'financial_settlements', 'financial_settlement_installments', 'financial_settlement_payments',
        'financial_settlement_apportionments',
    ];

    public function up(): void
    {
        Schema::create('financial_entries', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $table->string('direction', 12);
            $table->string('origin', 12)->default('manual');
            $table->unsignedBigInteger('number');
            $table->foreignId('submission_id')->nullable()->constrained('financial_submissions')->restrictOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('document_number', 60)->nullable();
            $table->date('issued_on');
            $table->unsignedInteger('competence');
            $table->decimal('gross_amount', 14, 2);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('charges_amount', 14, 2)->default(0);
            $table->decimal('net_amount', 14, 2);
            $table->json('charge_modes')->nullable();
            $table->string('freight_mode', 12)->default('none');
            $table->string('freight_treatment', 12)->nullable();
            $table->decimal('freight_included', 14, 2)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('related_entry_id')->nullable()->constrained('financial_entries')->restrictOnDelete();
            $table->foreignId('refund_of_entry_id')->nullable()->constrained('financial_entries')->restrictOnDelete();
            $table->string('refund_scope', 10)->nullable();
            $table->timestamp('sequence_locked_at')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->foreignId('canceled_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'number']);
            $table->unique(['id', 'company_id', 'account_id']);
            $table->index(['company_id', 'direction', 'competence']);
            foreach (['customer' => 'customers', 'supplier' => 'suppliers'] as $column => $foreign) {
                $table->index($column.'_id');
                $table->foreign([$column.'_id', 'company_id', 'account_id'])
                    ->references(['id', 'company_id', 'account_id'])->on($foreign)->restrictOnDelete();
            }
        });

        Schema::create('financial_entry_items', function (Blueprint $table): void {
            $table->id();
            $this->entry($table);
            $table->unsignedSmallInteger('position');
            $table->unsignedBigInteger('item_id');
            $table->string('description', 180);
            $table->string('unit', 12);
            $table->string('unit_label', 12);
            $table->string('document_number', 60)->nullable();
            $table->string('complement', 255)->nullable();
            $table->unsignedBigInteger('seller_id')->nullable();
            $table->decimal('quantity', 15, 4);
            $table->decimal('unit_price', 16, 4);
            $table->decimal('gross_amount', 14, 2);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('charges_amount', 14, 2)->default(0);
            $table->decimal('net_amount', 14, 2);
            $this->plan($table);
            $this->plan($table, 'discount_');
            $table->unique(['id', 'account_id']);
            $table->index(['entry_id', 'position']);
            $table->index(['item_id', 'account_id']);
            $table->foreign(['item_id', 'account_id'])->references(['id', 'account_id'])->on('items')->restrictOnDelete();
            $table->foreign(['seller_id', 'company_id', 'account_id'])
                ->references(['id', 'company_id', 'account_id'])->on('employees')->restrictOnDelete();
        });

        // Uma linha por item ou acréscimo e centro. Sem rateio, uma linha só, sem centro.
        Schema::create('financial_entry_lines', function (Blueprint $table): void {
            $table->id();
            $this->entry($table);
            $table->unsignedBigInteger('entry_item_id');
            $table->string('type', 16);
            $this->plan($table);
            $this->center($table);
            $table->unsignedSmallInteger('basis_points');
            $table->decimal('net_amount', 14, 2);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->index(['entry_item_id', 'type']);
            $table->index('entry_id');
            $table->foreign(['entry_item_id', 'account_id'])->references(['id', 'account_id'])
                ->on('financial_entry_items')->cascadeOnDelete();
        });

        Schema::create('financial_installments', function (Blueprint $table): void {
            $table->id();
            $this->entry($table);
            $table->string('direction', 12);
            $table->integer('sequence');
            $table->date('due_on');
            $table->date('original_due_on');
            $table->decimal('amount', 14, 2);
            $table->decimal('settled_amount', 14, 2)->default(0);
            $table->string('description', 255)->nullable();
            $table->string('document_number', 60)->nullable();
            $table->unsignedBigInteger('payment_method_id')->nullable();
            $table->unique(['entry_id', 'sequence']);
            $table->unique(['id', 'account_id']);
            $table->index(['company_id', 'direction', 'due_on', 'id']);
            $table->index(['payment_method_id', 'account_id']);
            $table->foreign(['payment_method_id', 'account_id'])->references(['id', 'account_id'])
                ->on('payment_methods')->restrictOnDelete();
        });

        Schema::create('financial_settlements', function (Blueprint $table): void {
            $table->id();
            $this->entry($table);
            $table->foreignId('operation_id')->constrained('financial_operations')->restrictOnDelete();
            $table->string('direction', 12);
            $table->string('purpose', 12);
            $table->smallInteger('sign');
            $table->date('effective_on');
            $table->string('notes', 1000)->nullable();
            $table->foreignId('reverses_settlement_id')->nullable()->unique()->constrained('financial_settlements')
                ->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['operation_id', 'entry_id']);
            $table->unique(['id', 'account_id']);
            $table->index('entry_id');
        });

        Schema::create('financial_settlement_installments', function (Blueprint $table): void {
            $table->id();
            $this->settlement($table);
            $table->unsignedBigInteger('installment_id');
            foreach (['principal', 'discount', 'interest', 'fine'] as $column) {
                $table->decimal($column, 14, 2)->default(0);
            }
            $table->unique(['settlement_id', 'installment_id']);
            $table->index(['installment_id', 'account_id']);
            $table->foreign(['installment_id', 'account_id'])->references(['id', 'account_id'])
                ->on('financial_installments')->restrictOnDelete();
        });

        Schema::create('financial_settlement_payments', function (Blueprint $table): void {
            $table->id();
            $this->settlement($table);
            $table->unsignedSmallInteger('position');
            $table->unsignedBigInteger('payment_method_id')->nullable();
            $table->string('method_name', 80);
            $table->string('behavior', 20);
            $table->foreignId('financial_account_id')->nullable()->constrained('financial_accounts')->restrictOnDelete();
            $table->string('account_name', 80)->nullable();
            $table->foreignId('movement_id')->nullable()->constrained('financial_movements')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->string('reference', 120)->nullable();
            $table->unique(['settlement_id', 'position']);
            $table->index(['payment_method_id', 'account_id']);
            $table->foreign(['payment_method_id', 'account_id'])->references(['id', 'account_id'])
                ->on('payment_methods')->restrictOnDelete();
        });

        Schema::create('financial_settlement_apportionments', function (Blueprint $table): void {
            $table->id();
            $this->settlement($table);
            $table->unsignedBigInteger('entry_item_id')->nullable();
            $table->string('type', 16)->nullable();
            $table->string('component', 12);
            $this->plan($table);
            $this->center($table);
            $table->decimal('amount', 14, 2);
            $table->index('settlement_id');
            $table->index(['entry_item_id', 'type']);
            $table->foreign(['entry_item_id', 'account_id'])->references(['id', 'account_id'])
                ->on('financial_entry_items')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ([
                'financial_entries' => [
                    'net' => 'net_amount > 0 AND net_amount = gross_amount - discount_amount + charges_amount',
                    'competence' => 'competence % 100 BETWEEN 1 AND 12',
                    'party' => "origin = 'refund' OR (direction = 'receivable' AND customer_id IS NOT NULL AND supplier_id IS NULL)"
                        ." OR (direction = 'payable' AND supplier_id IS NOT NULL AND customer_id IS NULL)",
                    'cancel' => '(canceled_at IS NULL) = (cancel_reason IS NULL)',
                ],
                'financial_entry_items' => [
                    'net' => 'net_amount = gross_amount - discount_amount + charges_amount',
                    'discount' => 'discount_amount BETWEEN 0 AND gross_amount', 'quantity' => 'quantity > 0',
                ],
                'financial_installments' => ['settled' => 'amount > 0 AND settled_amount BETWEEN 0 AND amount'],
                'financial_settlements' => ['sign' => 'sign IN (-1, 1)'],
                'financial_settlement_installments' => [
                    'amounts' => 'principal > 0 AND discount >= 0 AND interest >= 0 AND fine >= 0 AND discount <= principal',
                ],
                'financial_settlement_payments' => ['amount' => 'amount > 0'],
            ] as $name => $checks) {
                foreach ($checks as $check => $rule) {
                    DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_{$check}_check CHECK ({$rule})");
                }
            }
        }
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
    }

    public function down(): void
    {
        if (DB::table('financial_entries')->exists()) {
            throw new RuntimeException('Há lançamentos financeiros gravados. Restaure um backup para reverter.');
        }
        foreach ([
            'financial_settlement_apportionments', 'financial_settlement_payments', 'financial_settlement_installments',
            'financial_settlements', 'financial_installments', 'financial_entry_lines', 'financial_entry_items',
            'financial_entries',
        ] as $name) {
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

    private function entry(Blueprint $table): void
    {
        $table->unsignedBigInteger('entry_id');
        $table->unsignedBigInteger('account_id');
        $table->unsignedBigInteger('company_id');
        $table->foreign(['entry_id', 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
            ->on('financial_entries')->restrictOnDelete();
    }

    private function settlement(Blueprint $table): void
    {
        $table->unsignedBigInteger('settlement_id');
        $table->unsignedBigInteger('account_id');
        $table->foreign(['settlement_id', 'account_id'])->references(['id', 'account_id'])
            ->on('financial_settlements')->restrictOnDelete();
    }

    private function plan(Blueprint $table, string $prefix = ''): void
    {
        $table->unsignedBigInteger($prefix.'plan_id')->nullable();
        $table->string($prefix.'plan_code', 240)->nullable();
        $table->string($prefix.'plan_name', 120)->nullable();
        $table->index([$prefix.'plan_id', 'account_id']);
        $table->foreign([$prefix.'plan_id', 'account_id'])->references(['id', 'account_id'])
            ->on('item_financial_references')->restrictOnDelete();
    }

    private function center(Blueprint $table): void
    {
        $table->unsignedBigInteger('center_id')->nullable();
        $table->string('center_code', 240)->nullable();
        $table->string('center_name', 120)->nullable();
        $table->index(['center_id', 'account_id']);
        $table->foreign(['center_id', 'account_id'])->references(['id', 'account_id'])
            ->on('item_financial_references')->restrictOnDelete();
    }
};
