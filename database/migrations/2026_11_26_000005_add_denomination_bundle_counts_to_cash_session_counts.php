<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_session_counts', function (Blueprint $table): void {
            $table->json('denomination_bundles')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cash_session_counts', function (Blueprint $table): void {
            $table->dropColumn('denomination_bundles');
        });
    }
};
