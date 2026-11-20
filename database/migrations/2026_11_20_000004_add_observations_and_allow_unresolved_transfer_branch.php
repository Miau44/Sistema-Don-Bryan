<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_movements', function (Blueprint $table): void {
            $table->text('observations')->nullable();
        });

        Schema::table('cash_transfer_requests', function (Blueprint $table): void {
            $table->foreignId('counterparty_branch_id')->nullable()->change();
            $table->text('observations')->nullable();
            $table->string('status', 32)->change();
        });
    }

    public function down(): void
    {
        if (DB::table('cash_movements')->whereNotNull('observations')->exists()
            || DB::table('cash_transfer_requests')->whereNotNull('observations')->exists()) {
            throw new RuntimeException('No se puede revertir: existen observaciones guardadas que se perderían.');
        }
        if (DB::table('cash_transfer_requests')->whereNull('counterparty_branch_id')->exists()) {
            throw new RuntimeException('No se puede revertir: existen declaraciones pendientes de identificar.');
        }
        if (DB::table('cash_transfer_requests')->whereRaw('CHAR_LENGTH(status) > 16')->exists()) {
            throw new RuntimeException('No se puede revertir: existen estados que no caben en la longitud anterior.');
        }

        Schema::table('cash_transfer_requests', function (Blueprint $table): void {
            $table->foreignId('counterparty_branch_id')->nullable(false)->change();
            $table->dropColumn('observations');
            $table->string('status', 16)->change();
        });

        Schema::table('cash_movements', function (Blueprint $table): void {
            $table->dropColumn('observations');
        });
    }
};
