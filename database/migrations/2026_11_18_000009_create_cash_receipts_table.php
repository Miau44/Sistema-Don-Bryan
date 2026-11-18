<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_receipts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('internal_identifier_id')->unique()->constrained('internal_identifiers')->restrictOnDelete();
            $table->foreignId('cash_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('operation_type', 16);
            $table->char('currency_code', 3)->constrained('currencies', 'code')->restrictOnDelete();
            $table->decimal('weight_total', 18, 6);
            $table->decimal('price_per_gram', 18, 6);
            $table->decimal('cancelled_total', 18, 2);
            $table->decimal('gold_purity', 9, 6);
            $table->uuid('idempotency_key')->unique();
            $table->string('status', 16)->default('confirmed');
            $table->foreignId('cash_movement_id')->nullable()->unique()->constrained('cash_movements')->restrictOnDelete();
            $table->timestamps();
            $table->index(['cash_session_id', 'id'], 'cash_receipt_session_id_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_receipts');
    }
};
