<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Quien ya edita indicadores o estrategia (Calidad) recibe el alcance de todo el tablero.
 */
return new class extends Migration
{
    private const TARGET = 'planeacion.view_all';

    /**
     * @var list<string>
     */
    private const SOURCES = [
        'planeacion.indicadores.edit',
        'planeacion.estrategia.edit',
    ];

    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $target = Permission::findOrCreate(self::TARGET, 'web');

        foreach (self::SOURCES as $sourceName) {
            $source = Permission::query()
                ->where('name', $sourceName)
                ->where('guard_name', 'web')
                ->first();

            if ($source === null) {
                continue;
            }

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
        $roleIds = DB::table('role_has_permissions')
            ->where('permission_id', $sourcePermissionId)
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
