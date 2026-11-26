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
            $table->foreignId('cash_session_id')->nullable()->change();
            $table->foreignId('cash_movement_id')->nullable()->change();
            $table->string('external_reference', 100)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('cash_receipt_payments')->where('payment_type', 'management')->exists()) {
            throw new \RuntimeException('No se puede revertir: existen pagos directos de Gerencia auditados.');
        }

        Schema::table('cash_receipt_payments', function (Blueprint $table): void {
            $table->dropColumn('external_reference');
            $table->foreignId('cash_session_id')->nullable(false)->change();
            $table->foreignId('cash_movement_id')->nullable(false)->change();
        });
    }
};
