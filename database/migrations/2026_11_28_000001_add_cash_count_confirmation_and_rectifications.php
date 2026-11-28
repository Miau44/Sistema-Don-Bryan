<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_session_counts', function (Blueprint $table): void {
            $table->foreignId('difference_confirmed_by')->nullable()->after('received_by_document')->constrained('users')->restrictOnDelete();
            $table->timestamp('difference_confirmed_at')->nullable()->after('difference_confirmed_by');
        });

        Schema::create('cash_session_count_rectifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cash_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_session_count_id')->constrained('cash_session_counts')->restrictOnDelete();
            $table->decimal('previous_counted_amount', 18, 2);
            $table->decimal('corrected_counted_amount', 18, 2);
            $table->decimal('previous_difference_amount', 18, 2);
            $table->decimal('corrected_difference_amount', 18, 2);
            $table->string('reason', 1000);
            $table->foreignId('rectified_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('rectified_at');
            $table->uuid('idempotency_key')->unique();
            $table->index(['cash_session_id', 'cash_session_count_id'], 'cash_count_rectification_session_count_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_session_count_rectifications');

        Schema::table('cash_session_counts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('difference_confirmed_by');
            $table->dropColumn('difference_confirmed_at');
        });
    }
};
