<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('clients', 'registered_by')) {
            Schema::table('clients', function (Blueprint $table): void {
                $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('clients', 'registered_branch_id')) {
            Schema::table('clients', function (Blueprint $table): void {
                $table->foreignId('registered_branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            });
        }

        if (Schema::hasTable('audit_logs')) {
            $creatorByClient = [];
            foreach (DB::table('audit_logs')
                ->where('action', 'cliente_creado')
                ->whereNotNull('user_id')
                ->orderBy('created_at')
                ->orderBy('id')
                ->get(['entity_id', 'user_id']) as $entry) {
                $creatorByClient[(string) $entry->entity_id] ??= (int) $entry->user_id;
            }

            foreach ($creatorByClient as $clientId => $userId) {
                DB::table('clients')->where('id', $clientId)->whereNull('registered_by')->update(['registered_by' => $userId]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('clients', 'registered_branch_id')) {
            Schema::table('clients', fn (Blueprint $table) => $table->dropConstrainedForeignId('registered_branch_id'));
        }

        if (Schema::hasColumn('clients', 'registered_by')) {
            Schema::table('clients', fn (Blueprint $table) => $table->dropConstrainedForeignId('registered_by'));
        }
    }
};
