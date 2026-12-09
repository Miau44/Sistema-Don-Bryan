<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            if (! Schema::hasColumn('clients', 'merma_reference')) {
                $table->string('merma_reference', 40)->nullable()->after('activity');
            }
            if (! Schema::hasColumn('clients', 'material_reference')) {
                $table->string('material_reference', 32)->nullable()->after('merma_reference');
            }
        });
    }

    public function down(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            $columns = array_values(array_filter(['merma_reference', 'material_reference'], fn (string $column): bool => Schema::hasColumn('clients', $column)));
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
