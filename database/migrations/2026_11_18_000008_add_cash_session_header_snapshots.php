<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_sessions', function (Blueprint $table): void {
            $table->string('branch_code_snapshot', 20)->after('cash_drawer_id');
            $table->string('branch_name_snapshot', 150)->after('branch_code_snapshot');
            $table->string('cash_drawer_code_snapshot', 32)->after('branch_name_snapshot');
            $table->string('cash_drawer_name_snapshot', 100)->after('cash_drawer_code_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('cash_sessions', function (Blueprint $table): void {
            $table->dropColumn(['branch_code_snapshot', 'branch_name_snapshot', 'cash_drawer_code_snapshot', 'cash_drawer_name_snapshot']);
        });
    }
};
