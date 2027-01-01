<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Cartões da empresa, compras parceladas, créditos e faturas (plano 005, seção 9). */
return new class extends Migration
{
    private const IMMUTABLE = [
        'corporate_card_credit_refunds', 'corporate_card_bill_payments', 'corporate_card_charge_revisions',
        'corporate_card_charge_cancellations',
    ];

    public function up(): void
    {
        Schema::create('card_brands', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->constrained('clients')->restrictOnDelete();
            $table->string('name', 40);
            $table->string('normalized_name', 40);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['account_id', 'normalized_name']);
            $table->unique(['id', 'account_id']);
        });

        Schema::create('corporate_cards', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $table->string('name', 50);
            $table->string('normalized_name', 50);
            $table->string('last_digits', 4);
            $table->unsignedBigInteger('brand_id')->nullable()->index();
            $table->unsignedBigInteger('supplier_id')->index();
            $table->unsignedSmallInteger('closing_day');
            $table->unsignedSmallInteger('due_day');
            $table->unsignedBigInteger('financial_account_id')->unique();
            $table->unsignedBigInteger('payment_account_id')->nullable()->index();
            $table->string('bill_description', 120)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->unique(['company_id', 'normalized_name', 'last_digits']);
            $table->unique(['id', 'company_id', 'account_id']);
            $table->foreign(['brand_id', 'account_id'])->references(['id', 'account_id'])->on('card_brands')->restrictOnDelete();
            $table->foreign(['supplier_id', 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
                ->on('suppliers')->restrictOnDelete();
            foreach (['financial_account_id', 'payment_account_id'] as $column) {
                $table->foreign([$column, 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
                    ->on('financial_accounts')->restrictOnDelete();
            }
        });

        Schema::create('corporate_card_purchases', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $this->card($table);
            // Da baixa que a pagou, ou da carga de compras anteriores ao sistema.
            $table->foreignId('payment_id')->nullable()->unique()->constrained('financial_settlement_payments')->restrictOnDelete();
            $table->foreignId('operation_id')->nullable()->index()->constrained('financial_operations')->restrictOnDelete();
            $table->string('card_name', 60);
            $table->date('purchased_on');
            $table->string('receipt', 120)->nullable();
            $table->string('description', 120)->nullable();
            $table->unsignedSmallInteger('installments');
            $table->decimal('total', 14, 2);
            // Dias do cartão na compra: mudar o cartão não altera compras antigas.
            $table->unsignedSmallInteger('closing_day');
            $table->unsignedSmallInteger('due_day');
            $table->foreignId('reversal_operation_id')->nullable()->constrained('financial_operations')->restrictOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->unique(['id', 'company_id', 'account_id']);
        });

        Schema::create('corporate_card_charges', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $this->card($table);
            $table->unsignedBigInteger('purchase_id');
            $table->string('direction', 8);
            $table->unsignedSmallInteger('sequence');
            // Crédito: linha da devolução que o criou.
            $table->foreignId('payment_id')->nullable()->index()->constrained('financial_settlement_payments')->restrictOnDelete();
            $table->date('posted_on');
            $table->date('closing_on');
            $table->date('due_on');
            $table->decimal('amount', 14, 2);
            $table->decimal('cancelled_amount', 14, 2)->default(0);
            $table->foreignId('reversal_operation_id')->nullable()->constrained('financial_operations')->restrictOnDelete();
            $table->unique(['purchase_id', 'direction', 'sequence']);
            $table->index(['card_id', 'closing_on', 'id']);
            $table->foreign(['purchase_id', 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
                ->on('corporate_card_purchases')->restrictOnDelete();
        });

        Schema::create('corporate_card_charge_cancellations', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $table->foreignId('payment_id')->constrained('financial_settlement_payments')->restrictOnDelete();
            $table->foreignId('charge_id')->constrained('corporate_card_charges')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->unique(['payment_id', 'charge_id']);
        });

        Schema::create('corporate_card_charge_revisions', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $table->foreignId('purchase_id')->constrained('corporate_card_purchases')->restrictOnDelete();
            $table->json('before');
            $table->json('after');
            $table->string('reason', 500);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });

        Schema::create('corporate_card_bills', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $this->card($table);
            $table->string('card_name', 60);
            $table->string('reference_month', 7);
            $table->date('cycle_on');
            $table->date('closed_on');
            $table->date('due_on');
            $table->string('description', 120)->nullable();
            $table->decimal('total', 14, 2);
            // Total impresso na fatura real. A diferença é mostrada e não vira lançamento.
            $table->decimal('printed_total', 14, 2)->nullable();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('reopen_reason', 500)->nullable();
            $table->timestamps();
            $table->unique(['id', 'company_id', 'account_id']);
            $table->index(['company_id', 'due_on', 'id']);
        });

        Schema::create('corporate_card_bill_charges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bill_id')->constrained('corporate_card_bills')->restrictOnDelete();
            $table->foreignId('charge_id')->constrained('corporate_card_charges')->restrictOnDelete();
            // Crédito entra com sinal negativo.
            $table->decimal('amount', 14, 2);
            $table->timestamp('released_at')->nullable();
            $table->unique(['bill_id', 'charge_id']);
        });

        Schema::create('corporate_card_bill_payments', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $table->foreignId('operation_id')->constrained('financial_operations')->restrictOnDelete();
            $table->unsignedBigInteger('bill_id')->index();
            $table->unsignedBigInteger('financial_account_id')->index();
            $table->string('account_name', 80);
            $table->decimal('amount', 14, 2);
            $table->string('notes', 500)->nullable();
            $table->unique(['operation_id', 'bill_id']);
            $table->foreign(['bill_id', 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
                ->on('corporate_card_bills')->restrictOnDelete();
            $table->foreign(['financial_account_id', 'company_id', 'account_id'])
                ->references(['id', 'company_id', 'account_id'])->on('financial_accounts')->restrictOnDelete();
        });

        Schema::create('corporate_card_credit_refunds', function (Blueprint $table): void {
            $table->id();
            $this->scope($table);
            $table->foreignId('operation_id')->unique()->constrained('financial_operations')->restrictOnDelete();
            $table->foreignId('charge_id')->constrained('corporate_card_charges')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
        });

        // Uma parcela em uma fatura vigente, e uma fatura vigente por cartão e data de fechamento.
        DB::statement('CREATE UNIQUE INDEX corporate_card_bill_charges_active ON corporate_card_bill_charges (charge_id)
            WHERE released_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX corporate_card_bills_active ON corporate_card_bills (card_id, closed_on)
            WHERE reopened_at IS NULL');
        $this->protect();
    }

    public function down(): void
    {
        if (DB::table('corporate_cards')->exists()) {
            throw new RuntimeException('Há cartões da empresa cadastrados. Restaure um backup para reverter.');
        }
        foreach ([
            ...self::IMMUTABLE, 'corporate_card_bill_charges', 'corporate_card_bills', 'corporate_card_charges',
            'corporate_card_purchases', 'corporate_cards', 'card_brands',
        ] as $name) {
            Schema::drop($name);
        }
    }

    private function scope(Blueprint $table): void
    {
        $table->unsignedBigInteger('account_id');
        $table->unsignedBigInteger('company_id');
        $table->foreign(['company_id', 'account_id'])->references(['id', 'account_id'])->on('companies')->restrictOnDelete();
    }

    private function card(Blueprint $table): void
    {
        $table->unsignedBigInteger('card_id')->index();
        $table->foreign(['card_id', 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
            ->on('corporate_cards')->restrictOnDelete();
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
        $days = 'closing_day BETWEEN 1 AND 31 AND due_day BETWEEN 1 AND 31';
        foreach ([
            'corporate_cards' => $days." AND last_digits ~ '^[0-9]{4}$' AND (payment_account_id IS NULL
                OR payment_account_id <> financial_account_id)",
            'corporate_card_purchases' => $days.' AND total > 0 AND installments > 0
                AND (payment_id IS NULL) <> (operation_id IS NULL)',
            'corporate_card_charges' => "amount > 0 AND cancelled_amount BETWEEN 0 AND amount AND due_on >= closing_on
                AND ((direction = 'charge' AND payment_id IS NULL AND reversal_operation_id IS NULL)
                    OR (direction = 'credit' AND payment_id IS NOT NULL AND cancelled_amount = 0))",
            'corporate_card_charge_cancellations' => 'amount > 0',
            'corporate_card_bills' => 'total >= 0 AND (printed_total IS NULL OR printed_total >= 0) AND due_on >= closed_on
                AND (reopened_at IS NULL) = (reopened_by IS NULL) AND (reopened_at IS NULL) = (reopen_reason IS NULL)',
            'corporate_card_bill_charges' => 'amount <> 0',
            'corporate_card_bill_payments' => 'amount > 0',
            'corporate_card_credit_refunds' => 'amount > 0',
        ] as $name => $rule) {
            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_values_check CHECK ({$rule})");
        }
    }
};
