<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_transfer_requests', function (Blueprint $table): void {
            $table->string('counterparty_branch_name', 120)->nullable();
            $table->string('concept', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cash_transfer_requests', function (Blueprint $table): void {
            $table->dropColumn(['counterparty_branch_name', 'concept']);
        });
    }
};
