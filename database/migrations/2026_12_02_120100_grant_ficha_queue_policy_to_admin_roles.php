<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Asigna el permiso del interruptor de apertura de colas a los roles de administración.
 *
 * No copia el permiso a quien solo agrega empleados a la ficha: la clave nace
 * únicamente en super-admin y administrador.
 */
return new class extends Migration
{
    private const PERMISSION = 'ficha_empleados.policy';

    /**
     * @var list<string>
     */
    private const ROLES = ['super-admin', 'administrador'];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permission = Permission::findOrCreate(self::PERMISSION, 'web');

        foreach (self::ROLES as $roleName) {
            $role = Role::query()->where('name', $roleName)->where('guard_name', 'web')->first();

            if ($role === null) {
                continue;
            }

            $hasPermission = DB::table('role_has_permissions')
                ->where('permission_id', $permission->id)
                ->where('role_id', $role->id)
                ->exists();

            if (! $hasPermission) {
                DB::table('role_has_permissions')->insert([
                    'permission_id' => $permission->id,
                    'role_id' => $role->id,
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Migración de datos: no se revoca el permiso para no dejar la política sin dueño.
    }
};
