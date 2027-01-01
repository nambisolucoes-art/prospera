<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Histórico imutável das mudanças de vencimento (plano 005, seção 6.8). */
return new class extends Migration
{
    private const NAME = 'financial_installment_reschedules';

    public function up(): void
    {
        Schema::create(self::NAME, function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('installment_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedSmallInteger('sequence');
            $table->string('kind', 12);
            $table->date('previous_due_on');
            $table->date('new_due_on');
            $table->decimal('balance', 14, 2);
            $table->string('reason', 500);
            // Última baixa da parcela na hora da mudança: outra depois dela impede desfazer.
            $table->unsignedBigInteger('last_settlement_id')->nullable();
            $table->foreignId('undoes_id')->nullable()->unique()->constrained(self::NAME)->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->unique(['installment_id', 'sequence']);
            $table->foreign(['installment_id', 'account_id'])->references(['id', 'account_id'])
                ->on('financial_installments')->restrictOnDelete();
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE '.self::NAME.' ADD CONSTRAINT financial_reschedules_kind_check CHECK ('
                ."kind IN ('reschedule', 'correction', 'undo') AND (kind = 'undo') = (undoes_id IS NOT NULL)"
                .' AND previous_due_on <> new_due_on AND balance > 0)');
            DB::unprepared('CREATE TRIGGER '.self::NAME.'_immutable BEFORE UPDATE OR DELETE ON '.self::NAME
                .' FOR EACH ROW EXECUTE FUNCTION refuse_financial_change()');

            return;
        }
        foreach (['UPDATE', 'DELETE'] as $event) {
            DB::unprepared('CREATE TRIGGER '.self::NAME."_immutable_{$event} BEFORE {$event} ON ".self::NAME
                ." BEGIN SELECT RAISE(ABORT, 'Registro financeiro imutável'); END");
        }
    }

    public function down(): void
    {
        if (DB::table(self::NAME)->exists()) {
            throw new RuntimeException('Há reparcelamentos gravados. Restaure um backup para reverter.');
        }
        Schema::drop(self::NAME);
    }
};
