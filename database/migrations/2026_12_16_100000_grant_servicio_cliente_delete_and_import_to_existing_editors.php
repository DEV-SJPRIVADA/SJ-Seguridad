<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Eliminar y cargar masivamente casos FO-GI-22 pasan a ser permisos propios.
 * Quien hoy puede editar conserva ambas capacidades (no se pierde funcionalidad);
 * el rol `administrador` se excluye: se asigna a mano desde Admin.
 */
return new class extends Migration
{
    private const SOURCE = 'servicio_cliente.fo_gi_22.edit';

    /**
     * @var list<string>
     */
    private const TARGETS = [
        'servicio_cliente.fo_gi_22.delete',
        'servicio_cliente.fo_gi_22.import',
    ];

    /**
     * Roles que no reciben el permiso por migración (solo por asignación manual).
     *
     * @var list<string>
     */
    private const EXCLUDED_ROLES = [
        'super-admin',
        'administrador',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $source = Permission::findOrCreate(self::SOURCE, 'web');

        // La clave debe existir aunque nadie tenga todavía el permiso de editar.
        $targets = collect(self::TARGETS)
            ->map(fn (string $name): Permission => Permission::findOrCreate($name, 'web'));

        foreach ($targets as $target) {
            $this->grantToUsersWithPermission((int) $source->id, (int) $target->id);
            $this->grantToRolesWithPermission((int) $source->id, (int) $target->id);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function grantToUsersWithPermission(int $sourcePermissionId, int $targetPermissionId): void
    {
        $userIds = DB::table('model_has_permissions')
            ->where('permission_id', $sourcePermissionId)
            ->where('model_type', 'App\\Models\\User')
            ->pluck('model_id');

        foreach ($userIds as $userId) {
            $hasTarget = DB::table('model_has_permissions')
                ->where('permission_id', $targetPermissionId)
                ->where('model_type', 'App\\Models\\User')
                ->where('model_id', $userId)
                ->exists();

            if (! $hasTarget) {
                DB::table('model_has_permissions')->insert([
                    'permission_id' => $targetPermissionId,
                    'model_type' => 'App\\Models\\User',
                    'model_id' => $userId,
                ]);
            }
        }
    }

    private function grantToRolesWithPermission(int $sourcePermissionId, int $targetPermissionId): void
    {
        $excludedRoleIds = Role::query()
            ->whereIn('name', self::EXCLUDED_ROLES)
            ->pluck('id')
            ->all();

        $roleIds = DB::table('role_has_permissions')
            ->where('permission_id', $sourcePermissionId)
            ->when($excludedRoleIds !== [], fn ($query) => $query->whereNotIn('role_id', $excludedRoleIds))
            ->pluck('role_id');

        foreach ($roleIds as $roleId) {
            $hasTarget = DB::table('role_has_permissions')
                ->where('permission_id', $targetPermissionId)
                ->where('role_id', $roleId)
                ->exists();

            if (! $hasTarget) {
                DB::table('role_has_permissions')->insert([
                    'permission_id' => $targetPermissionId,
                    'role_id' => $roleId,
                ]);
            }
        }
    }

    public function down(): void
    {
        // Migración de datos; no reversible de forma segura.
    }
};
