<?php

namespace App\Services\Nomina;

use App\Models\Nomina\ProgramacionTurno;
use App\Models\Nomina\Turno;
use App\Models\Nomina\TurnoProgramacion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Programaciones con nombre de turnos por mes.
 *
 * Cada programación agrupa a empleados programados de un periodo. Un empleado
 * solo puede estar en una programación por mes (la unicidad la garantiza
 * `nomina_turnos_programacion`).
 */
final class ProgramacionTurnoService
{
    private const ZONA = 'America/Bogota';

    /**
     * @return list<array<string, mixed>>
     */
    public function listar(int $anio, int $mes, ?string $areaKey = null): array
    {
        $query = ProgramacionTurno::query()
            ->periodo($anio, $mes)
            ->withCount('empleados')
            ->orderBy('nombre');

        // El listado del editor de series respeta el área del usuario.
        if ($areaKey !== null && $areaKey !== '') {
            $query->where('area_key', $areaKey);
        }

        return $query->get()
            ->map(fn (ProgramacionTurno $programacion): array => [
                'id' => $programacion->id,
                'nombre' => (string) $programacion->nombre,
                'notas' => (string) ($programacion->notas ?? ''),
                'anio' => $programacion->anio,
                'mes' => $programacion->mes,
                'empleados' => (int) ($programacion->empleados_count ?? 0),
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos, ?User $usuario, ?string $areaKey = null): ProgramacionTurno
    {
        // La programación hereda el área de quien la crea.
        $areaKey = $areaKey ?? ($usuario !== null ? trim((string) ($usuario->area_key ?? '')) : null);

        return ProgramacionTurno::query()->create([
            'area_key' => $areaKey !== '' ? $areaKey : null,
            'nombre' => (string) $datos['nombre'],
            'anio' => (int) $datos['anio'],
            'mes' => (int) $datos['mes'],
            'notas' => $this->textoONulo($datos['notas'] ?? null),
            'created_by' => $usuario?->id,
            'updated_by' => $usuario?->id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(ProgramacionTurno $programacion, array $datos, ?User $usuario): ProgramacionTurno
    {
        $programacion->update([
            'nombre' => (string) $datos['nombre'],
            'notas' => $this->textoONulo($datos['notas'] ?? null),
            'updated_by' => $usuario?->id,
        ]);

        return $programacion->fresh();
    }

    /**
     * Elimina la programación junto con los turnos y programados del mes.
     *
     * El usuario confirmó que borrar una programación con turnos elimina
     * también esos turnos del periodo. No toca otros meses ni otras
     * programaciones.
     *
     * @return array{nombre:string, anio:int, mes:int, empleados:int, turnos:int}
     */
    public function eliminar(ProgramacionTurno $programacion): array
    {
        $nombre = (string) $programacion->nombre;
        $anio = $programacion->anio;
        $mes = $programacion->mes;

        return DB::transaction(function () use ($programacion, $nombre, $anio, $mes): array {
            $inicio = CarbonImmutable::create($anio, $mes, 1, 0, 0, 0, self::ZONA);
            $fin = $inicio->endOfMonth();

            $empleadoIds = TurnoProgramacion::query()
                ->where('programacion_id', $programacion->id)
                ->pluck('empleado_id')
                ->all();

            $turnos = 0;

            if ($empleadoIds !== []) {
                $turnos = Turno::query()
                    ->whereIn('empleado_id', $empleadoIds)
                    ->whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()])
                    ->delete();

                TurnoProgramacion::query()
                    ->where('programacion_id', $programacion->id)
                    ->delete();
            }

            $programacion->delete();

            return [
                'nombre' => $nombre,
                'anio' => $anio,
                'mes' => $mes,
                'empleados' => count($empleadoIds),
                'turnos' => $turnos,
            ];
        });
    }

    /**
     * Devuelve (o crea) la programación GENERAL de un periodo.
     *
     * Es por área: cada área tiene su propia GENERAL del mes.
     */
    public function asegurarGeneral(int $anio, int $mes, ?int $userId = null, ?string $areaKey = null): ProgramacionTurno
    {
        $areaKey = $areaKey !== null ? trim($areaKey) : null;

        return ProgramacionTurno::query()->firstOrCreate(
            [
                'anio' => $anio,
                'mes' => $mes,
                'nombre' => 'GENERAL',
                'area_key' => $areaKey !== '' ? $areaKey : null,
            ],
            ['created_by' => $userId, 'updated_by' => $userId],
        );
    }

    /**
     * Incluye a un empleado en la programación indicada.
     *
     * Si ya estaba programado en el mes dentro de otra programación, se mueve
     * (un empleado solo pertenece a una programación por mes).
     *
     * @return 'creado'|'movido'|'sin_cambios'
     */
    public function incluirEmpleado(int $empleadoId, ProgramacionTurno $programacion, ?int $userId): string
    {
        $registro = TurnoProgramacion::query()->firstOrNew([
            'empleado_id' => $empleadoId,
            'anio' => $programacion->anio,
            'mes' => $programacion->mes,
        ]);

        $estado = 'sin_cambios';

        if (! $registro->exists) {
            $registro->orden = (int) TurnoProgramacion::query()
                ->periodo($programacion->anio, $programacion->mes)
                ->max('orden') + 1;
            $registro->created_by = $userId;
            $estado = 'creado';
        } elseif ($registro->programacion_id !== $programacion->id) {
            $estado = 'movido';
        }

        if ($estado !== 'sin_cambios' || $registro->programacion_id === null) {
            $registro->programacion_id = $programacion->id;
            $registro->save();
        }

        return $estado;
    }

    private function textoONulo(mixed $valor): ?string
    {
        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }
}
