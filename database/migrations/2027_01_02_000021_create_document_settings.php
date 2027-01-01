<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Cabeçalho dos PDFs e texto do recibo por conta. Campo nulo usa o padrão. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_settings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('account_id')->unique()->constrained('clients')->restrictOnDelete();
            $table->string('header', 500)->nullable();
            $table->string('receipt_text', 1000)->nullable();
            $table->string('logo_path', 120)->nullable();
            $table->string('logo_name', 150)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_settings');
    }
};
