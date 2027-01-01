<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Anexos dos lançamentos (plano 005, F14). A remoção é lógica: a linha e o arquivo ficam, com autor e data. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_entry_attachments', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->unsignedBigInteger('company_id');
            $table->unsignedBigInteger('entry_id')->index();
            $table->string('name', 150);
            $table->string('path', 120)->unique();
            $table->string('mime', 40);
            $table->unsignedInteger('bytes');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('removed_at')->nullable();
            $table->foreignId('removed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->foreign(['entry_id', 'company_id', 'account_id'])->references(['id', 'company_id', 'account_id'])
                ->on('financial_entries')->restrictOnDelete();
        });

        DB::statement('CREATE UNIQUE INDEX financial_entry_attachments_content_unique
            ON financial_entry_attachments (entry_id, sha256) WHERE removed_at IS NULL');
        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE financial_entry_attachments ADD CONSTRAINT financial_entry_attachments_values_check
                CHECK (bytes > 0 AND mime IN ('application/pdf', 'image/jpeg', 'image/png', 'image/webp')
                    AND (removed_at IS NULL) = (removed_by IS NULL))");
        }
    }
};
