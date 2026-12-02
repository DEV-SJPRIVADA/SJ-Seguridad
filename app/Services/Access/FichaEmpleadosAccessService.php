<?php

namespace App\Services\Access;

use App\Models\User;

class FichaEmpleadosAccessService
{
    public function isAdminBypass(User $user): bool
    {
        return $user->can('manage.users');
    }

    public function canViewFichaEmpleadosBoard(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        if ($user->can('view.board.gestion_humana.ficha_empleados')) {
            return true;
        }

        return false;
    }

    public function canView(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('ficha_empleados.view')
            || $user->can('ficha_empleados.manage')
            || $user->can('ficha_empleados.policy');
    }

    public function canManage(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('ficha_empleados.manage');
    }

    /**
     * Puede definir el parámetro de apertura de colas (Ficha → Catálogos).
     * No lo hereda quien solo agrega empleados a la ficha.
     */
    public function canConfigurePolicy(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('ficha_empleados.policy');
    }

    public function canTerminate(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('ficha_empleados.terminate');
    }

    /**
     * @return array<int, string>
     */
    public function visibleTabsFor(User $user): array
    {
        if (! $this->canView($user)) {
            return [];
        }

        $tabs = array_keys(config('access.ficha_empleados_tabs', []));

        // Catálogos: visible con gestión de ficha o con el permiso de apertura de colas.
        if (! $this->canManage($user) && ! $this->canConfigurePolicy($user)) {
            $tabs = array_values(array_filter($tabs, fn (string $tab): bool => $tab !== 'catalogos'));
        }

        return $tabs;
    }
}
