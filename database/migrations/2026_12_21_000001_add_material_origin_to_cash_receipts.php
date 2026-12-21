<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('cash_receipts', 'material_origin')) {
            Schema::table('cash_receipts', function (Blueprint $table): void {
                $table->string('material_origin', 160)->nullable()->after('origin');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('cash_receipts', 'material_origin')) {
            Schema::table('cash_receipts', function (Blueprint $table): void {
                $table->dropColumn('material_origin');
            });
        }
    }
};
