<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_sessions', function (Blueprint $table): void {
            $table->dropUnique('cash_session_drawer_work_date_unique');
        });
    }

    public function down(): void
    {
        $hasRepeatedDays = DB::table('cash_sessions')
            ->select('cash_drawer_id', 'work_date')
            ->groupBy('cash_drawer_id', 'work_date')
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if ($hasRepeatedDays) {
            throw new \RuntimeException('No se puede restaurar el límite de una jornada diaria: ya existen varias jornadas de una misma caja en un día.');
        }

        Schema::table('cash_sessions', function (Blueprint $table): void {
            $table->unique(['cash_drawer_id', 'work_date'], 'cash_session_drawer_work_date_unique');
        });
    }
};
