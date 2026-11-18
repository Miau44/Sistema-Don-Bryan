<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cash_session_id')->constrained()->restrictOnDelete();
            $table->char('currency_code', 3)->constrained('currencies', 'code')->restrictOnDelete();
            $table->string('direction', 8);
            $table->decimal('amount', 18, 2);
            $table->string('concept', 255);
            $table->string('reference', 100)->nullable();
            $table->uuid('idempotency_key')->unique();
            $table->timestamp('occurred_at');
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->string('source_type', 100)->nullable();
            $table->string('source_id', 64)->nullable();
            $table->timestamps();
            $table->index(['cash_session_id', 'currency_code', 'id'], 'cash_movement_session_currency_id_index');
            $table->index(['source_type', 'source_id'], 'cash_movement_source_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_movements');
    }
};
