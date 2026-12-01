<?php

namespace App\Services\Access;

use App\Models\QualityPlanning\QualityPlanningDofa;
use App\Models\QualityPlanning\QualityPlanningIndicator;
use App\Models\QualityPlanning\QualityPlanningObjective;
use App\Models\User;
use App\Services\Calidad\Planeacion\PlaneacionSubstitutionService;

class PlaneacionEstrategicaAccessService
{
    public function isAdminBypass(User $user): bool
    {
        return $user->can('manage.users');
    }

    public function canViewBoard(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('view.board.calidad.planeacion_estrategica');
    }

    public function canViewDashboard(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('planeacion.dashboard.view');
    }

    public function canViewIndicadores(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('planeacion.indicadores.view')
            || $user->can('planeacion.indicadores.edit');
    }

    public function canEditIndicadores(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('planeacion.indicadores.edit');
    }

    /**
     * Calidad: ve y gestiona indicadores y el DOFA de todo el tablero.
     */
    public function canViewAll(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('planeacion.view_all');
    }

    public function canViewCapture(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('planeacion.captura.view')
            || $user->can('planeacion.captura.edit');
    }

    public function canEditCapture(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('planeacion.captura.edit');
    }

    /**
     * Catálogo y ficha: dueño o Calidad. El archivado sigue visible para restablecer.
     */
    public function canConsultIndicator(User $user, QualityPlanningIndicator $indicator): bool
    {
        if ($this->canViewAll($user)) {
            return true;
        }

        if (! $this->canViewIndicadores($user)) {
            return false;
        }

        return (int) $indicator->created_by_user_id === (int) $user->id;
    }

    public function canManageIndicator(User $user, QualityPlanningIndicator $indicator): bool
    {
        if (! $this->canEditIndicadores($user)) {
            return false;
        }

        if ($this->canViewAll($user)) {
            return true;
        }

        return (int) $indicator->created_by_user_id === (int) $user->id;
    }

    public function canCaptureIndicator(User $user, QualityPlanningIndicator $indicator): bool
    {
        if (! $this->canEditCapture($user) || $indicator->isArchived()) {
            return false;
        }

        if ($this->canViewAll($user) || (int) $indicator->created_by_user_id === (int) $user->id) {
            return true;
        }

        if ($indicator->assignees()
            ->where('user_id', $user->id)
            ->where('can_capture', true)
            ->exists()) {
            return true;
        }

        if ($user->hasAssignedArea()
            && $indicator->areaAssignees()
                ->where('area_key', $user->area_key)
                ->where('can_capture', true)
                ->exists()) {
            return true;
        }

        return app(PlaneacionSubstitutionService::class)->activeFor($indicator, $user) !== null;
    }

    /**
     * Pestaña Estrategia (DOFA, objetivos, estrategias).
     */
    public function canViewEstrategia(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('planeacion.estrategia.view')
            || $user->can('planeacion.estrategia.edit');
    }

    public function canEditEstrategia(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('planeacion.estrategia.edit');
    }

    /**
     * Solo Calidad crea la cabecera (título, misión, visión) y la comparte.
     */
    public function canCreateDofa(User $user): bool
    {
        return $this->canViewAll($user) && $this->canEditEstrategia($user);
    }

    public function canManageDofaHeader(User $user): bool
    {
        return $this->canCreateDofa($user);
    }

    public function canViewDofa(User $user, QualityPlanningDofa $dofa): bool
    {
        if (! $this->canViewEstrategia($user)) {
            return false;
        }

        if ($this->canViewAll($user) || (int) $dofa->created_by_user_id === (int) $user->id) {
            return true;
        }

        return $dofa->assignees()->where('user_id', $user->id)->exists();
    }

    /**
     * Diligenciar líneas, objetivos y estrategias del DOFA compartido.
     */
    public function canFillDofa(User $user, QualityPlanningDofa $dofa): bool
    {
        if ($dofa->isArchived() || ! $this->canEditEstrategia($user)) {
            return false;
        }

        if ($this->canViewAll($user) || (int) $dofa->created_by_user_id === (int) $user->id) {
            return true;
        }

        return $dofa->assignees()->where('user_id', $user->id)->exists();
    }

    public function canManageContribution(User $user, ?int $createdByUserId): bool
    {
        if ($this->canViewAll($user)) {
            return true;
        }

        return $createdByUserId !== null && (int) $createdByUserId === (int) $user->id;
    }

    public function canAddStrategyToObjective(User $user, QualityPlanningObjective $objective): bool
    {
        $dofa = $objective->dofa;
        if (! $dofa instanceof QualityPlanningDofa) {
            return false;
        }

        return $this->canFillDofa($user, $dofa)
            && $this->canManageContribution($user, $objective->created_by_user_id !== null ? (int) $objective->created_by_user_id : null);
    }

    /**
     * Filtro de aportes: el director queda fijado a sí mismo; Calidad puede ver Todos.
     *
     * @return int|null null = todos los aportes
     */
    public function contributionFilterUserId(User $user, ?int $requested): ?int
    {
        if (! $this->canViewAll($user)) {
            return (int) $user->id;
        }

        if ($requested === null || $requested < 1) {
            return null;
        }

        return $requested;
    }

    /**
     * @return array<int, string>
     */
    public function visibleTabsFor(User $user): array
    {
        $tabs = [];

        foreach (array_keys(config('access.planeacion_tabs', [])) as $tab) {
            $allowed = match ($tab) {
                'dashboard' => $this->canViewDashboard($user),
                'indicadores' => $this->canViewIndicadores($user),
                'captura' => $this->canViewCapture($user),
                'estrategia' => $this->canViewEstrategia($user),
                default => false,
            };

            if ($allowed) {
                $tabs[] = $tab;
            }
        }

        return $tabs;
    }
}
