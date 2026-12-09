<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')->where('code', '!=', 'administrador')->orderBy('code')->get()->each(function (object $role): void {
            $permissions = json_decode((string) $role->permissions, true) ?: [];
            $restricted = array_values(array_diff($permissions, ['clientes.ver', 'clientes.administrar']));
            if ($restricted !== $permissions) {
                DB::table('roles')->where('code', $role->code)->update(['permissions' => json_encode($restricted)]);
            }
        });
    }

    public function down(): void
    {
        // Do not restore directory access to non-administrator roles on rollback.
    }
};
