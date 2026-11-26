<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_movements', function (Blueprint $table): void {
            $table->string('movement_reason', 32)->nullable();
            $table->foreignId('counterparty_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('counterparty_name', 160)->nullable();
            $table->index(['cash_session_id', 'movement_reason', 'occurred_at'], 'cash_movement_reason_history_index');
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Esta migración conserva referencias y datos de movimientos; no se permite revertirla automáticamente.');
    }
};
