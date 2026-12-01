<?php

use App\Services\MoneyAmount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cash_receipt_items')) {
            Schema::create('cash_receipt_items', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('cash_receipt_id')->constrained('cash_receipts')->restrictOnDelete();
                $table->unsignedInteger('position');
                $table->decimal('weight_grams', 18, 6);
                $table->decimal('gold_purity', 9, 6);
                $table->decimal('price_per_gram', 18, 6);
                $table->decimal('subtotal', 18, 2);
                $table->timestamps();
                $table->unique(['cash_receipt_id', 'position'], 'cash_receipt_items_receipt_position_unique');
            });
        }

        DB::table('cash_receipts')
            ->select(['id', 'weight_total', 'gold_purity', 'price_per_gram', 'subtotal', 'cancelled_total', 'created_at', 'updated_at'])
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('cash_receipt_items')
                    ->whereColumn('cash_receipt_items.cash_receipt_id', 'cash_receipts.id');
            })
            ->chunkById(500, function ($receipts): void {
                foreach ($receipts as $receipt) {
                    $weight = (string) $receipt->weight_total;
                    $price = (string) $receipt->price_per_gram;
                    $subtotal = $receipt->subtotal;
                    if ($subtotal === null) {
                        $subtotal = $receipt->cancelled_total
                            ?? MoneyAmount::fromCents(MoneyAmount::multiplyDecimalsToCents($weight, $price));
                    }

                    DB::table('cash_receipt_items')->insertOrIgnore([
                        'cash_receipt_id' => $receipt->id,
                        'position' => 1,
                        'weight_grams' => $weight,
                        'gold_purity' => (string) $receipt->gold_purity,
                        'price_per_gram' => $price,
                        'subtotal' => $subtotal,
                        'created_at' => $receipt->created_at ?? now(),
                        'updated_at' => $receipt->updated_at ?? now(),
                    ]);
                }
            }, 'id');
    }

    public function down(): void
    {
        if (Schema::hasTable('cash_receipt_items') && DB::table('cash_receipt_items')->exists()) {
            throw new \RuntimeException('No se puede revertir cash_receipt_items porque contiene partidas y se perderían datos. Mantén la tabla y revierte solo el código hasta preparar una migración de recuperación.');
        }

        Schema::dropIfExists('cash_receipt_items');
    }
};
