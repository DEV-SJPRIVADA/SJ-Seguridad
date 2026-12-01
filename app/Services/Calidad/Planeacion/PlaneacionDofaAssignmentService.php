<?php

namespace App\Services\Calidad\Planeacion;

use App\Models\QualityPlanning\QualityPlanningDofa;
use App\Models\QualityPlanning\QualityPlanningDofaAssignee;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

/**
 * Comparte el DOFA institucional a directores para que diligencien su aporte.
 */
class PlaneacionDofaAssignmentService
{
    /**
     * @var list<string>
     */
    public const FILL_PERMISSIONS = [
        'view.board.calidad.planeacion_estrategica',
        'planeacion.estrategia.view',
        'planeacion.estrategia.edit',
    ];

    /**
     * @var list<string>
     */
    public const NEVER_REVOKE = [
        'planeacion.view_all',
    ];

    public function __construct(
        private readonly PlaneacionAuditLogService $audit,
    ) {}

    /**
     * @param  list<int>  $userIds
     */
    public function sync(QualityPlanningDofa $dofa, array $userIds, int $actorId): QualityPlanningDofa
    {
        return DB::transaction(function () use ($dofa, $userIds, $actorId): QualityPlanningDofa {
            $previous = $dofa->assignees()->get()->keyBy('user_id');
            $incomingIds = [];
            $affectedUserIds = $previous->keys()->map(fn ($id): int => (int) $id)->all();

            foreach ($userIds as $userId) {
                $userId = (int) $userId;
                if ($userId < 1) {
                    continue;
                }

                $incomingIds[] = $userId;
                $affectedUserIds[] = $userId;

                QualityPlanningDofaAssignee::query()->updateOrCreate(
                    [
                        'dofa_id' => $dofa->id,
                        'user_id' => $userId,
                    ],
                    [],
                );

                $user = User::query()->findOrFail($userId);
                $this->grantMinimum($user);
            }

            $removedIds = $previous->keys()->diff($incomingIds);
            if ($removedIds->isNotEmpty()) {
                $dofa->assignees()->whereIn('user_id', $removedIds->all())->delete();
            }

            foreach (array_unique($affectedUserIds) as $userId) {
                $this->revokeUnused((int) $userId);
            }

            $this->audit->logModelChange(
                eventType: 'strategy',
                action: 'dofa_share',
                model: $dofa,
                before: [
                    'assignees' => $previous->keys()->map(fn ($id): int => (int) $id)->values()->all(),
                ],
                after: [
                    'assignees' => array_values(array_unique($incomingIds)),
                ],
                userId: $actorId,
            );

            return $dofa->fresh(['assignees.user']) ?? $dofa;
        });
    }

    public function grantMinimum(User $user): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->ensurePermissionsExist(self::FILL_PERMISSIONS);
        $user->givePermissionTo(self::FILL_PERMISSIONS);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function revokeUnused(int $userId): void
    {
        $user = User::query()->find($userId);
        if (! $user instanceof User) {
            return;
        }

        foreach (self::NEVER_REVOKE as $permission) {
            if ($user->can($permission)) {
                return;
            }
        }

        if (QualityPlanningDofaAssignee::query()->where('user_id', $userId)->exists()) {
            return;
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user->revokePermissionTo(self::FILL_PERMISSIONS);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * @param  list<string>  $permissions
     */
    private function ensurePermissionsExist(array $permissions): void
    {
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }
    }
}
