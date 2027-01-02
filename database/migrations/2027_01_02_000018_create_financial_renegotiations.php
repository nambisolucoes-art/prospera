<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Renegociação do título: encerra o saldo sem baixa e liga o título original ao gerado (plano 005, seção 6.8). */
return new class extends Migration
{
    private const NAME = 'financial_renegotiations';

    private const PARTS = 'financial_renegotiation_installments';

    /** O que o estorno preenche, uma única vez. */
    private const UNDO = ['undone_at', 'undone_by', 'undo_reason'];

    private const FIXED = [
        'id', 'account_id', 'company_id', 'direction', 'original_entry_id', 'generated_entry_id', 'submission_id', 'renegotiated_on',
        'reason', 'settled_amount', 'carried_amount', 'correction_amount', 'correction_percent', 'interest_amount', 'fine_amount',
        'discount_amount', 'discount_percent', 'items_amount', 'total_amount', 'user_id', 'created_at',
    ];

    public function up(): void
    {
        Schema::table('financial_installments', function (Blueprint $table): void {
            $table->decimal('renegotiated_amount', 14, 2)->default(0);
        });
        Schema::table('financial_entry_items', function (Blueprint $table): void {
            $table->string('nature', 12)->default('regular');
        });

        Schema::create(self::NAME, function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('company_id');
            $table->string('direction', 12);
            $table->unsignedBigInteger('original_entry_id');
            $table->unsignedBigInteger('generated_entry_id')->unique();
            $table->foreignId('submission_id')->constrained('financial_submissions')->restrictOnDelete();
            $table->date('renegotiated_on');
            $table->string('reason', 500);
            // Recebido ou pago no título original até a data.
            $table->decimal('settled_amount', 14, 2);
            $table->decimal('carried_amount', 14, 2);
            $table->decimal('correction_amount', 14, 2)->default(0);
            $table->decimal('correction_percent', 6, 2)->nullable();
            $table->decimal('interest_amount', 14, 2)->default(0);
            $table->decimal('fine_amount', 14, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('discount_percent', 6, 2)->nullable();
            $table->decimal('items_amount', 14, 2)->default(0);
            $table->decimal('total_amount', 14, 2);
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->timestamp('undone_at')->nullable();
            $table->foreignId('undone_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('undo_reason', 500)->nullable();
            $table->unique(['id', 'account_id']);
            $table->index('original_entry_id');
            $table->index(['company_id', 'direction', 'renegotiated_on']);
            foreach (['original', 'generated'] as $side) {
                $table->foreign([$side.'_entry_id', 'company_id', 'account_id'], self::NAME.'_'.$side.'_foreign')
                    ->references(['id', 'company_id', 'account_id'])->on('financial_entries')->restrictOnDelete();
            }
        });
        // Uma renegociação vigente por título.
        DB::statement('CREATE UNIQUE INDEX financial_renegotiations_standing_unique ON '.self::NAME
            .' (original_entry_id) WHERE undone_at IS NULL');

        Schema::create(self::PARTS, function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('renegotiation_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('installment_id');
            $table->unsignedInteger('sequence');
            $table->date('due_on');
            $table->decimal('amount', 14, 2);
            $table->decimal('settled_amount', 14, 2);
            $table->decimal('carried_amount', 14, 2);
            $table->unique(['renegotiation_id', 'installment_id']);
            $table->index(['installment_id', 'account_id']);
            $table->foreign(['renegotiation_id', 'account_id'])->references(['id', 'account_id'])
                ->on(self::NAME)->restrictOnDelete();
            $table->foreign(['installment_id', 'account_id'])->references(['id', 'account_id'])
                ->on('financial_installments')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE financial_installments ADD CONSTRAINT financial_installments_renegotiated_check CHECK ('
                .'renegotiated_amount >= 0 AND settled_amount + renegotiated_amount <= amount)');
            DB::statement("ALTER TABLE financial_entry_items ADD CONSTRAINT financial_entry_items_nature_check CHECK (nature IN ('regular', 'carried'))");
            DB::statement('ALTER TABLE '.self::NAME.' ADD CONSTRAINT financial_renegotiations_values_check CHECK ('
                .'carried_amount > 0 AND settled_amount >= 0 AND correction_amount >= 0 AND interest_amount >= 0 AND fine_amount >= 0'
                .' AND discount_amount BETWEEN 0 AND carried_amount AND items_amount >= 0 AND total_amount > 0'
                .' AND total_amount = carried_amount + correction_amount + interest_amount + fine_amount - discount_amount + items_amount'
                .' AND original_entry_id <> generated_entry_id'
                .' AND (undone_at IS NULL) = (undone_by IS NULL) AND (undone_at IS NULL) = (undo_reason IS NULL))');
            DB::statement('ALTER TABLE '.self::PARTS.' ADD CONSTRAINT financial_renegotiation_installments_values_check CHECK ('
                .'carried_amount > 0 AND amount = settled_amount + carried_amount)');
            $undo = implode("' - '", self::UNDO);
            DB::unprepared('CREATE OR REPLACE FUNCTION refuse_renegotiation_change() RETURNS trigger LANGUAGE plpgsql AS $$
                BEGIN
                    IF TG_OP = \'DELETE\' OR OLD.undone_at IS NOT NULL
                        OR (to_jsonb(NEW) - \''.$undo.'\') <> (to_jsonb(OLD) - \''.$undo.'\') THEN
                        RAISE EXCEPTION \'Registro financeiro imutável\';
                    END IF;
                    RETURN NEW;
                END $$');
            DB::unprepared('CREATE TRIGGER financial_renegotiations_immutable BEFORE UPDATE OR DELETE ON '.self::NAME
                .' FOR EACH ROW EXECUTE FUNCTION refuse_renegotiation_change()');
            DB::unprepared('CREATE TRIGGER financial_renegotiation_installments_immutable BEFORE UPDATE OR DELETE ON '.self::PARTS
                .' FOR EACH ROW EXECUTE FUNCTION refuse_financial_change()');

            return;
        }
        $refuse = " BEGIN SELECT RAISE(ABORT, 'Registro financeiro imutável'); END";
        DB::unprepared('CREATE TRIGGER financial_renegotiations_fixed BEFORE UPDATE OF '.implode(', ', self::FIXED).' ON '.self::NAME.$refuse);
        DB::unprepared('CREATE TRIGGER financial_renegotiations_undone BEFORE UPDATE ON '.self::NAME.' WHEN OLD.undone_at IS NOT NULL'.$refuse);
        DB::unprepared('CREATE TRIGGER financial_renegotiations_kept BEFORE DELETE ON '.self::NAME.$refuse);
        foreach (['UPDATE', 'DELETE'] as $event) {
            DB::unprepared('CREATE TRIGGER '.self::PARTS."_immutable_{$event} BEFORE {$event} ON ".self::PARTS.$refuse);
        }
    }

    public function down(): void
    {
        if (DB::table(self::NAME)->exists()) {
            throw new RuntimeException('Há renegociações gravadas. Restaure um backup para reverter.');
        }
        Schema::drop(self::PARTS);
        Schema::drop(self::NAME);
        if (DB::getDriverName() === 'pgsql') {
            DB::unprepared('DROP FUNCTION refuse_renegotiation_change()');
            DB::statement('ALTER TABLE financial_installments DROP CONSTRAINT financial_installments_renegotiated_check');
            DB::statement('ALTER TABLE financial_entry_items DROP CONSTRAINT financial_entry_items_nature_check');
        }
        Schema::table('financial_entry_items', fn (Blueprint $table) => $table->dropColumn('nature'));
        Schema::table('financial_installments', fn (Blueprint $table) => $table->dropColumn('renegotiated_amount'));
    }
};
