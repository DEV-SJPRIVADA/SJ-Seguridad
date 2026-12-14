<?php

namespace App\Services\Access;

use App\Models\User;

/**
 * Acceso al módulo Nómina.
 *
 * Módulo transversal: cualquier área puede recibir los permisos. No usa
 * tableros ni `board.*`; el gating es exclusivamente por permisos `nomina.*`.
 */
class NominaAccessService
{
    public function isAdminBypass(User $user): bool
    {
        return $user->can('manage.users');
    }

    /**
     * Entrar al módulo y consultar liquidaciones.
     */
    public function canView(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('nomina.view')
            || $user->can('nomina.validar')
            || $user->can('nomina.parametros.edit')
            || $user->can('nomina.liquidar');
    }

    /**
     * Calcular y guardar validaciones.
     */
    public function canValidate(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('nomina.validar');
    }

    /**
     * Administrar parámetros, festivos, tipos de novedad y empleados del módulo.
     */
    public function canEditParameters(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('nomina.parametros.edit');
    }

    public function canExport(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        // Se consulta Spatie directamente: el gate se llama igual que el permiso
        // (`nomina.exportar`) y `$user->can()` reentraría en el gate en bucle.
        return $user->hasPermissionTo('nomina.exportar');
    }

    /**
     * Liquidación oficial (reservada al módulo futuro de Admin y Financiero).
     */
    public function canLiquidate(User $user): bool
    {
        if ($this->isAdminBypass($user)) {
            return true;
        }

        return $user->can('nomina.liquidar');
    }

    /**
     * Áreas que el usuario puede registrar como "área que valida".
     *
     * @return array<string, string>
     */
    public function allowedAreas(User $user): array
    {
        /** @var array<string, string> $areas */
        $areas = config('access.areas', []);

        if ($this->isAdminBypass($user)) {
            return $areas;
        }

        $propia = (string) ($user->area_key ?? '');

        if ($propia !== '' && isset($areas[$propia])) {
            return [$propia => $areas[$propia]];
        }

        return [];
    }

    /**
     * @return list<string>
     */
    public function visibleTabsFor(User $user): array
    {
        if (! $this->canView($user)) {
            return [];
        }

        $tabs = ['calculadora'];

        if ($this->canValidate($user)) {
            $tabs[] = 'turnos';
            $tabs[] = 'novedades';
        }

        if ($this->canEditParameters($user)) {
            $tabs[] = 'empleados';
            $tabs[] = 'parametros';
        }

        return $tabs;
    }
}
