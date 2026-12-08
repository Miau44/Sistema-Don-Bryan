<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gold_pricing_settings', function (Blueprint $table): void {
            $table->id();
            $table->decimal('ounce_usd', 18, 6)->nullable();
            $table->decimal('exchange_rate', 18, 6)->nullable();
            $table->decimal('discount_percent', 9, 6)->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('gold_pricing_settings')->insert([
            'id' => 1,
            'ounce_usd' => null,
            'exchange_rate' => null,
            'discount_percent' => '0.000000',
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('cash_receipts', function (Blueprint $table): void {
            $table->decimal('ounce_usd', 18, 6)->nullable();
            $table->decimal('exchange_rate', 18, 6)->nullable();
            $table->decimal('discount_percent', 9, 6)->nullable();
            $table->timestamp('pricing_applied_at')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('cash_receipts')->whereNotNull('pricing_applied_at')->exists()) {
            throw new RuntimeException('No se pueden eliminar las cotizaciones históricas aplicadas a compras.');
        }

        Schema::table('cash_receipts', function (Blueprint $table): void {
            $table->dropColumn(['ounce_usd', 'exchange_rate', 'discount_percent', 'pricing_applied_at']);
        });
        Schema::dropIfExists('gold_pricing_settings');
    }
};
