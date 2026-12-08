<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL commits DDL before a later step can fail. Keep completed schema steps on retry.
        if (! Schema::hasTable('clients')) {
            Schema::create('clients', function (Blueprint $table): void {
                $table->id();
                $table->string('given_names', 150);
                $table->string('paternal_surname', 100);
                $table->string('maternal_surname', 100);
                $table->string('ci', 60)->nullable()->unique();
                $table->string('phone', 40);
                $table->string('department', 80);
                $table->string('municipality', 120);
                $table->string('association', 160)->nullable();
                $table->string('activity', 32);
                $table->text('observations')->nullable();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
                $table->softDeletes();
                $table->index(['paternal_surname', 'given_names']);
                $table->index('phone');
                $table->index(['municipality', 'department']);
            });
        }

        if (! Schema::hasColumn('cash_receipts', 'client_id')) {
            Schema::table('cash_receipts', function (Blueprint $table): void {
                $table->foreignId('client_id')->nullable()->after('recorded_by')->constrained('clients')->restrictOnDelete();
            });
        } elseif (! collect(Schema::getForeignKeys('cash_receipts'))->contains(
            fn (array $key): bool => $key['columns'] === ['client_id']
                && $key['foreign_table'] === 'clients'
                && $key['foreign_columns'] === ['id'],
        )) {
            Schema::table('cash_receipts', function (Blueprint $table): void {
                $table->foreign('client_id')->references('id')->on('clients')->restrictOnDelete();
            });
        }

        if (! Schema::hasIndex('cash_receipts', 'cash_receipts_client_created_index')) {
            Schema::table('cash_receipts', function (Blueprint $table): void {
                $table->index(['client_id', 'created_at'], 'cash_receipts_client_created_index');
            });
        }

        if (! Schema::hasColumn('cash_receipt_items', 'material')) {
            Schema::table('cash_receipt_items', function (Blueprint $table): void {
                $table->string('material', 32)->nullable()->after('cash_receipt_id');
            });
        }

        if (Schema::hasTable('roles')) {
            $worker = DB::table('roles')->where('code', 'trabajador')->first();
            if ($worker) {
                $permissions = json_decode((string) $worker->permissions, true) ?: [];
                if (! in_array('clientes.ver', $permissions, true)) {
                    $permissions[] = 'clientes.ver';
                    DB::table('roles')->where('code', 'trabajador')->update(['permissions' => json_encode($permissions)]);
                }
            }
        }
    }

    public function down(): void
    {
        $worker = DB::table('roles')->where('code', 'trabajador')->first();
        if ($worker) {
            $permissions = array_values(array_filter(json_decode((string) $worker->permissions, true) ?: [], fn (string $permission): bool => $permission !== 'clientes.ver'));
            DB::table('roles')->where('code', 'trabajador')->update(['permissions' => json_encode($permissions)]);
        }
        Schema::table('cash_receipt_items', function (Blueprint $table): void {
            $table->dropColumn('material');
        });
        Schema::table('cash_receipts', function (Blueprint $table): void {
            $table->dropIndex('cash_receipts_client_created_index');
            $table->dropConstrainedForeignId('client_id');
        });
        Schema::dropIfExists('clients');
    }
};
