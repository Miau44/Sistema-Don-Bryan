<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_receipt_payments', function (Blueprint $table): void {
            $table->unsignedInteger('payment_sequence')->nullable();
        });

        DB::table('cash_receipt_payments')
            ->select('cash_receipt_id')
            ->distinct()
            ->orderBy('cash_receipt_id')
            ->pluck('cash_receipt_id')
            ->each(function (int $receiptId): void {
                DB::table('cash_receipt_payments')
                    ->where('cash_receipt_id', $receiptId)
                    ->orderBy('id')
                    ->pluck('id')
                    ->values()
                    ->each(function (int $paymentId, int $offset) use ($receiptId): void {
                        DB::table('cash_receipt_payments')
                            ->where('id', $paymentId)
                            ->update(['payment_sequence' => $offset + 1]);
                    });
            });

        Schema::table('cash_receipt_payments', function (Blueprint $table): void {
            $table->unique(['cash_receipt_id', 'payment_sequence'], 'cash_receipt_payment_sequence_unique');
        });
    }

    public function down(): void
    {
        Schema::table('cash_receipt_payments', function (Blueprint $table): void {
            $table->dropUnique('cash_receipt_payment_sequence_unique');
            $table->dropColumn('payment_sequence');
        });
    }
};
