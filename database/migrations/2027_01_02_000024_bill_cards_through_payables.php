<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O faturamento do cartão passa a gerar um título em Contas a pagar (plano 005, seção 9.5). O cartão guarda o item do
 * título, a fatura guarda o título e a parcela, e um pagamento pode sair de várias contas.
 */
return new class extends Migration
{
    private const PAYMENTS = 'corporate_card_bill_payments';

    public function up(): void
    {
        Schema::table('corporate_cards', function (Blueprint $table): void {
            // Nulo nos cartões anteriores: sem item, o cartão não fatura.
            $table->unsignedBigInteger('item_id')->nullable()->index();
            $table->foreign(['item_id', 'account_id'])->references(['id', 'account_id'])->on('items')->restrictOnDelete();
        });
        Schema::table('corporate_card_bills', function (Blueprint $table): void {
            // Nulos nas faturas anteriores, pagas sem título.
            $table->unsignedBigInteger('entry_id')->nullable()->unique();
            $table->unsignedBigInteger('installment_id')->nullable()->unique();
            $table->foreign(['entry_id', 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
                ->on('financial_entries')->restrictOnDelete();
            $table->foreign(['installment_id', 'account_id'])->references(['id', 'account_id'])
                ->on('financial_installments')->restrictOnDelete();
        });
        Schema::table(self::PAYMENTS, function (Blueprint $table): void {
            $table->dropUnique(['operation_id', 'bill_id']);
            $table->unique(['operation_id', 'bill_id', 'financial_account_id'], 'corporate_card_bill_payments_account_unique');
        });
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE corporate_card_bills ADD CONSTRAINT corporate_card_bills_entry_check
                CHECK ((entry_id IS NULL) = (installment_id IS NULL))');
            $this->natures("'regular', 'carried', 'card_bill'");
        }
    }

    public function down(): void
    {
        if (DB::table('corporate_card_bills')->whereNotNull('entry_id')->exists()) {
            throw new RuntimeException('Há títulos gerados por faturamento de cartão. Restaure um backup para reverter.');
        }
        if (DB::getDriverName() === 'pgsql') {
            $this->natures("'regular', 'carried'");
            DB::statement('ALTER TABLE corporate_card_bills DROP CONSTRAINT corporate_card_bills_entry_check');
        }
        Schema::table(self::PAYMENTS, function (Blueprint $table): void {
            $table->dropUnique('corporate_card_bill_payments_account_unique');
            $table->unique(['operation_id', 'bill_id']);
        });
        Schema::table('corporate_card_bills', function (Blueprint $table): void {
            $table->dropForeign(['entry_id', 'company_id', 'account_id']);
            $table->dropForeign(['installment_id', 'account_id']);
            $table->dropUnique(['entry_id']);
            $table->dropUnique(['installment_id']);
            $table->dropColumn(['entry_id', 'installment_id']);
        });
        Schema::table('corporate_cards', function (Blueprint $table): void {
            $table->dropForeign(['item_id', 'account_id']);
            $table->dropIndex(['item_id']);
            $table->dropColumn('item_id');
        });
    }

    private function natures(string $allowed): void
    {
        DB::statement('ALTER TABLE financial_entry_items DROP CONSTRAINT financial_entry_items_nature_check');
        DB::statement("ALTER TABLE financial_entry_items ADD CONSTRAINT financial_entry_items_nature_check CHECK (nature IN ({$allowed}))");
    }
};
