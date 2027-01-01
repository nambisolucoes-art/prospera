<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A renegociação passa a valer para as parcelas escolhidas, e guarda quanto saiu de cada linha do título (plano 005, seção 6.8). */
return new class extends Migration
{
    private const NAME = 'financial_renegotiation_apportionments';

    private const STANDING = 'financial_renegotiations_standing_unique';

    public function up(): void
    {
        // O mesmo título pode ter mais de um acordo vigente, cada um sobre as suas parcelas.
        DB::statement('DROP INDEX '.self::STANDING);
        Schema::create(self::NAME, function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('renegotiation_id');
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('entry_item_id');
            $table->string('type', 16);
            $table->unsignedBigInteger('center_id')->nullable();
            $table->decimal('amount', 14, 2);
            $table->index('renegotiation_id');
            $table->index(['entry_item_id', 'type']);
            $table->foreign(['renegotiation_id', 'account_id'], self::NAME.'_deal_foreign')->references(['id', 'account_id'])
                ->on('financial_renegotiations')->restrictOnDelete();
            $table->foreign(['entry_item_id', 'account_id'], self::NAME.'_item_foreign')->references(['id', 'account_id'])
                ->on('financial_entry_items')->restrictOnDelete();
        });
        // Os acordos anteriores levaram o saldo inteiro: a parte de cada linha é o que faltava nela.
        DB::statement('INSERT INTO '.self::NAME." (renegotiation_id, account_id, entry_item_id, type, center_id, amount)
            SELECT missing.deal_id, missing.account_id, missing.entry_item_id, missing.type, missing.center_id, missing.amount FROM (
                SELECT deal.id AS deal_id, deal.account_id, line.id AS line_id, line.entry_item_id, line.type, line.center_id,
                    line.net_amount - COALESCE((SELECT SUM(part.amount * settlement.sign) FROM financial_settlement_apportionments part
                        JOIN financial_settlements settlement ON settlement.id = part.settlement_id
                        WHERE settlement.entry_id = deal.original_entry_id AND part.component = 'principal' AND part.entry_item_id = line.entry_item_id
                            AND part.type = line.type AND COALESCE(part.center_id, 0) = COALESCE(line.center_id, 0)), 0) AS amount
                FROM financial_renegotiations deal JOIN financial_entry_lines line ON line.entry_id = deal.original_entry_id
                WHERE deal.undone_at IS NULL
            ) missing WHERE missing.amount > 0 ORDER BY missing.deal_id, missing.line_id");

        // O acordo cita as parcelas pelo número, que deixa de mudar.
        DB::statement('UPDATE financial_entries SET sequence_locked_at = CURRENT_TIMESTAMP WHERE sequence_locked_at IS NULL
            AND EXISTS (SELECT 1 FROM financial_renegotiations deal WHERE deal.original_entry_id = financial_entries.id)');

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE '.self::NAME.' ADD CONSTRAINT '.self::NAME.'_amount_check CHECK (amount > 0)');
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
            throw new RuntimeException('Há renegociações gravadas. Restaure um backup para reverter.');
        }
        Schema::drop(self::NAME);
        DB::statement('CREATE UNIQUE INDEX '.self::STANDING.' ON financial_renegotiations (original_entry_id) WHERE undone_at IS NULL');
    }
};
