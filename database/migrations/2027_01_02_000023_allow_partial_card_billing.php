<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Faturar só parte das parcelas permite outra fatura do mesmo cartão na mesma data. A parcela continua em uma fatura
 * vigente só, pelo índice `corporate_card_bill_charges_active`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('DROP INDEX corporate_card_bills_active');
    }

    public function down(): void
    {
        $repeated = DB::table('corporate_card_bills')->whereNull('reopened_at')->groupBy('card_id', 'closed_on')
            ->havingRaw('COUNT(*) > 1')->select('card_id')->exists();
        if ($repeated) {
            throw new RuntimeException('Há mais de uma fatura do mesmo cartão na mesma data. Desfaça uma delas para reverter.');
        }
        DB::statement('CREATE UNIQUE INDEX corporate_card_bills_active ON corporate_card_bills (card_id, closed_on)
            WHERE reopened_at IS NULL');
    }
};
