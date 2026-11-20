<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_transfer_requests', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('cash_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('counterparty_branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('direction', 8);
            $table->decimal('amount', 18, 2);
            $table->string('reference', 100);
            $table->uuid('idempotency_key')->unique();
            $table->string('status', 16)->default('pending');
            $table->foreignId('paired_request_id')->nullable()->constrained('cash_transfer_requests')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_transfer_requests');
    }
};
