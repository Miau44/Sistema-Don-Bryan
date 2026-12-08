<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'permissions', 'requires_cash_assignment', 'is_system', 'is_active'])]
class Role extends Model
{
    /** @var array<string, string> */
    public const PERMISSIONS = [
        'sucursales.ver_todas' => 'Ver todas las sucursales',
        'sucursales.ver_asignada' => 'Ver solo sucursales asignadas',
        'sucursales.administrar' => 'Crear, editar y activar sucursales',
        'cajas.ver_todas' => 'Ver todas las cajas',
        'cajas.ver_asignada' => 'Ver solo cajas asignadas',
        'cajas.administrar' => 'Crear, editar y activar cajas',
        'usuarios.administrar' => 'Administrar usuarios y asignaciones',
        'auditoria.ver' => 'Consultar la auditoría',
        'operaciones.administrar' => 'Administrar tipos y series internas',
        'roles.administrar' => 'Configurar cargos y permisos',
        'traslados.administrar' => 'Conciliar y confirmar traslados entre sucursales',
        'recibos.pago_directo' => 'Autorizar y registrar pagos directos de Gerencia a clientes',
        'clientes.ver' => 'Consultar clientes y sus historiales comerciales',
        'clientes.administrar' => 'Crear, editar y desactivar clientes',
        'cotizacion.administrar' => 'Guardar cotizaciones manuales del oro como valores predeterminados',
    ];

    protected function casts(): array
    {
        return ['permissions' => 'array', 'requires_cash_assignment' => 'boolean', 'is_system' => 'boolean', 'is_active' => 'boolean'];
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role', 'code');
    }
}
