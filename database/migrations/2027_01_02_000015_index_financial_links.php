<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Ligações do financeiro que eram percorridas por inteiro a cada ficha, estorno ou compensação. */
return new class extends Migration
{
    private const LINKS = [
        'financial_entries' => ['refund_of_entry_id', 'related_entry_id'],
        'financial_settlement_payments' => ['movement_id'],
        'card_transactions' => ['reversal_operation_id'],
        'card_clearing_items' => ['receivable_id'],
        'card_receivable_cancellations' => ['receivable_id'],
        'corporate_card_purchases' => ['reversal_operation_id'],
        'corporate_card_charges' => ['reversal_operation_id'],
        'corporate_card_charge_cancellations' => ['charge_id'],
        'corporate_card_charge_revisions' => ['purchase_id'],
        'corporate_card_credit_refunds' => ['charge_id'],
    ];

    public function up(): void
    {
        foreach (self::LINKS as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns): void {
                foreach ($columns as $column) {
                    $table->index($column);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::LINKS as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns): void {
                foreach ($columns as $column) {
                    $table->dropIndex([$column]);
                }
            });
        }
    }
};
