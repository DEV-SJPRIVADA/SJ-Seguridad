<?php

namespace App\Services\Nomina;

use App\Models\Nomina\Empleado;
use App\Models\User;
use App\Services\Access\NominaAccessService;
use Illuminate\Database\Eloquent\Builder;

/**
 * Visibilidad por área del simulador de nómina.
 *
 * Regla única del módulo: cada usuario opera solo los datos de su área
 * (`users.area_key`); un administrador (`manage.users`) no recibe filtro.
 * Un usuario con permiso de nómina pero sin área asignada no ve registros:
 * el módulo falla cerrado antes que exponer datos de otras áreas.
 *
 * El alcance se resuelve por el empleado (origen del dato). Turnos, novedades,
 * programados y liquidaciones heredan el filtro mediante `empleado_id` o su
 * propia columna `area_key`.
 */
final class NominaVisibility
{
    private function __construct(
        private readonly bool $sinRestriccion,
        private readonly ?string $areaKey,
    ) {}

    public static function forUser(?User $user): self
    {
        if (! $user instanceof User) {
            return new self(false, null);
        }

        $acceso = app(NominaAccessService::class);

        if ($acceso->isAdminBypass($user)) {
            return new self(true, null);
        }

        $area = trim((string) ($user->area_key ?? ''));

        return new self(false, $area !== '' ? $area : null);
    }

    /**
     * Área propia del usuario (null si ve todas o no tiene área).
     */
    public function areaKey(): ?string
    {
        return $this->areaKey;
    }

    /**
     * Indica si el usuario opera sin filtro de área (administrador).
     */
    public function sinRestriccion(): bool
    {
        return $this->sinRestriccion;
    }

    /**
     * Indica si el usuario puede operar datos de alguna área.
     *
     * Falso para un usuario sin área asignada: se le muestra un aviso en vez
     * del catálogo completo.
     */
    public function tieneAlcance(): bool
    {
        return $this->sinRestriccion || $this->areaKey !== null;
    }

    /**
     * Aplica el alcance sobre empleados de nómina.
     *
     * @param  Builder<Empleado>  $query
     * @return Builder<Empleado>
     */
    public function empleados(Builder $query): Builder
    {
        if ($this->sinRestriccion) {
            return $query;
        }

        if ($this->areaKey === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('area_key', $this->areaKey);
    }

    /**
     * Aplica el alcance sobre programaciones de turnos del mes.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function programaciones(Builder $query): Builder
    {
        if ($this->sinRestriccion) {
            return $query;
        }

        if ($this->areaKey === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('area_key', $this->areaKey);
    }

    /**
     * Aplica el alcance sobre liquidaciones (guardan su propia área).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function liquidaciones(Builder $query): Builder
    {
        if ($this->sinRestriccion) {
            return $query;
        }

        if ($this->areaKey === null) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where('area_key', $this->areaKey);
    }

    /**
     * Restringe cualquier tabla que cuelgue de un empleado (turnos, novedades,
     * programados).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function porEmpleado(Builder $query): Builder
    {
        if ($this->sinRestriccion) {
            return $query;
        }

        return $query->whereIn('empleado_id', $this->empleadosVisibles());
    }

    /**
     * Subconsulta con los identificadores de empleados visibles.
     *
     * @return Builder<Empleado>
     */
    public function empleadosVisibles(): Builder
    {
        return $this->empleados(Empleado::query())->select('id');
    }

    /**
     * Verifica que un empleado esté dentro del alcance del usuario.
     */
    public function puedeOperarEmpleado(Empleado $empleado): bool
    {
        if ($this->sinRestriccion) {
            return true;
        }

        return $this->areaKey !== null
            && (string) ($empleado->area_key ?? '') === $this->areaKey;
    }
}
