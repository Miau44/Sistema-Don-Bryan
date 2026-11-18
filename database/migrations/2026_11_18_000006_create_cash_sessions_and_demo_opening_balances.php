<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_demo_opening_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cash_drawer_id')->constrained()->restrictOnDelete();
            $table->char('currency_code', 3)->constrained('currencies', 'code')->restrictOnDelete();
            $table->decimal('amount', 18, 2);
            $table->string('source', 32)->default('saldo_inicial_demo');
            $table->unique(['cash_drawer_id', 'currency_code'], 'cash_demo_opening_drawer_currency_unique');
        });

        Schema::create('cash_sessions', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('cash_drawer_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('work_date');
            $table->string('status', 16)->default('open')->index();
            $table->uuid('opening_idempotency_key')->unique();
            $table->uuid('closing_idempotency_key')->nullable()->unique();
            $table->timestamp('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('close_observations', 1000)->nullable();
            $table->string('photo_path', 500)->nullable();
            $table->timestamps();
            $table->unique(['cash_drawer_id', 'work_date'], 'cash_session_drawer_work_date_unique');
            $table->index(['cash_drawer_id', 'status', 'work_date'], 'cash_session_drawer_status_date_index');
        });

        Schema::create('cash_session_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cash_session_id')->constrained()->restrictOnDelete();
            $table->char('currency_code', 3)->constrained('currencies', 'code')->restrictOnDelete();
            $table->decimal('opening_amount', 18, 2);
            $table->string('opening_source', 32);
            $table->foreignId('previous_session_id')->nullable()->constrained('cash_sessions')->restrictOnDelete();
            $table->unique(['cash_session_id', 'currency_code'], 'cash_session_balance_currency_unique');
        });

        Schema::create('cash_session_counts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cash_session_id')->constrained()->restrictOnDelete();
            $table->char('currency_code', 3)->constrained('currencies', 'code')->restrictOnDelete();
            $table->decimal('theoretical_amount', 18, 2);
            $table->decimal('counted_amount', 18, 2);
            $table->decimal('difference_amount', 18, 2);
            $table->unique(['cash_session_id', 'currency_code'], 'cash_session_count_currency_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_session_counts');
        Schema::dropIfExists('cash_session_balances');
        Schema::dropIfExists('cash_sessions');
        Schema::dropIfExists('cash_demo_opening_balances');
    }
};
