<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_receipts', function (Blueprint $table): void {
            $table->string('customer_name', 160)->nullable();
            $table->string('origin', 160)->nullable();
            $table->decimal('subtotal', 18, 2)->nullable();
            $table->decimal('advance_amount', 18, 2)->default(0);
        });

        Schema::table('cash_session_balances', function (Blueprint $table): void {
            $table->decimal('inherited_amount', 18, 2)->nullable();
            $table->decimal('opening_difference', 18, 2)->default(0);
            $table->string('opening_observations', 500)->nullable();
        });

        Schema::table('cash_session_counts', function (Blueprint $table): void {
            $table->json('denomination_counts')->nullable();
            $table->string('handed_by_name', 160)->nullable();
            $table->string('handed_by_document', 40)->nullable();
            $table->string('received_by_name', 160)->nullable();
            $table->string('received_by_document', 40)->nullable();
        });

        Schema::table('branches', function (Blueprint $table): void {
            $table->decimal('cash_warning_threshold', 18, 2)->default(500);
            $table->decimal('cash_critical_threshold', 18, 2)->default(100);
        });
    }

    public function down(): void
    {
        Schema::table('branches', fn (Blueprint $table) => $table->dropColumn(['cash_warning_threshold', 'cash_critical_threshold']));
        Schema::table('cash_session_counts', fn (Blueprint $table) => $table->dropColumn(['denomination_counts', 'handed_by_name', 'handed_by_document', 'received_by_name', 'received_by_document']));
        Schema::table('cash_session_balances', fn (Blueprint $table) => $table->dropColumn(['inherited_amount', 'opening_difference', 'opening_observations']));
        Schema::table('cash_receipts', fn (Blueprint $table) => $table->dropColumn(['customer_name', 'origin', 'subtotal', 'advance_amount']));
    }
};
