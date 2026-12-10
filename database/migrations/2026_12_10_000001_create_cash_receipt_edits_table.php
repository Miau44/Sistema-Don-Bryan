<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_receipt_edits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cash_receipt_id')->constrained('cash_receipts')->restrictOnDelete();
            $table->foreignId('cash_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('edited_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('cash_movement_id')->nullable()->unique()->constrained('cash_movements')->restrictOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->text('reason');
            $table->decimal('previous_subtotal', 18, 2);
            $table->decimal('new_subtotal', 18, 2);
            $table->decimal('amount_delta', 18, 2);
            $table->decimal('additional_payment_amount', 18, 2)->default('0.00');
            $table->json('before_data');
            $table->json('after_data');
            $table->timestamp('edited_at');
            $table->timestamps();
            $table->index(['cash_receipt_id', 'edited_at', 'id'], 'receipt_edit_history_index');
            $table->index(['cash_session_id', 'edited_at'], 'receipt_edit_session_time_index');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('cash_receipt_edits') && DB::table('cash_receipt_edits')->exists()) {
            throw new RuntimeException('No se puede eliminar el historial de ediciones de recibos que contiene registros.');
        }

        Schema::dropIfExists('cash_receipt_edits');
    }
};
