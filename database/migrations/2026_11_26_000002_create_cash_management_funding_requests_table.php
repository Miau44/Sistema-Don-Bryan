<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_management_funding_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cash_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->decimal('amount_requested', 18, 2);
            $table->string('reason', 255);
            $table->string('status', 32)->default('pending');
            $table->uuid('idempotency_key')->unique();
            $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision_note', 255)->nullable();
            $table->timestamp('requested_at');
            $table->timestamp('authorized_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamps();
            $table->index(['cash_session_id', 'status']);
            $table->index(['status', 'requested_at']);
        });
    }

    public function down(): void
    {
        if (DB::table('cash_management_funding_requests')->exists()) {
            throw new \RuntimeException('No se puede revertir: existen solicitudes y decisiones de fondos de Gerencia auditadas.');
        }

        Schema::dropIfExists('cash_management_funding_requests');
    }
};
