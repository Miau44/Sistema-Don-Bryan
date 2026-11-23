<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_receipt_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cash_receipt_id')->constrained('cash_receipts')->restrictOnDelete();
            $table->foreignId('cash_session_id')->constrained()->restrictOnDelete();
            $table->foreignId('cash_movement_id')->unique()->constrained('cash_movements')->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->string('payment_type', 16);
            $table->decimal('amount', 18, 2);
            $table->uuid('idempotency_key')->unique();
            $table->timestamp('paid_at');
            $table->timestamps();
            $table->index(['cash_receipt_id', 'paid_at', 'id'], 'receipt_payment_receipt_paid_index');
            $table->index(['cash_session_id', 'paid_at'], 'receipt_payment_session_paid_index');
        });

        DB::table('cash_receipts as receipts')
            ->join('cash_movements as movements', 'movements.id', '=', 'receipts.cash_movement_id')
            ->where('receipts.operation_type', 'purchase')
            ->where('receipts.currency_code', 'BOB')
            ->select([
                'receipts.id as receipt_id',
                'movements.cash_session_id',
                'movements.id as movement_id',
                'movements.created_by',
                'movements.amount',
                'movements.idempotency_key',
                'movements.occurred_at',
                'movements.created_at',
                'movements.updated_at',
            ])
            ->orderBy('receipts.id')
            ->chunk(500, function ($rows): void {
                foreach ($rows as $row) {
                    DB::table('cash_receipt_payments')->insert([
                        'cash_receipt_id' => $row->receipt_id,
                        'cash_session_id' => $row->cash_session_id,
                        'cash_movement_id' => $row->movement_id,
                        'recorded_by' => $row->created_by,
                        'payment_type' => 'initial',
                        'amount' => $row->amount,
                        'idempotency_key' => $row->idempotency_key,
                        'paid_at' => $row->occurred_at,
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_receipt_payments');
    }
};
