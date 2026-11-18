<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_drawers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('code', 32);
            $table->string('name');
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->unique(['branch_id', 'code']);
        });

        Schema::create('cash_drawer_currencies', function (Blueprint $table): void {
            $table->foreignId('cash_drawer_id')->constrained()->cascadeOnDelete();
            $table->char('currency_code', 3)->constrained('currencies', 'code')->restrictOnDelete();
            $table->primary(['cash_drawer_id', 'currency_code']);
        });

        Schema::create('cash_drawer_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cash_drawer_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['cash_drawer_id', 'ends_at']);
            $table->index(['user_id', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_drawer_assignments');
        Schema::dropIfExists('cash_drawer_currencies');
        Schema::dropIfExists('cash_drawers');
    }
};
