<?php

namespace App\Services\Nomina;

use App\Models\Nomina\SerieTurno;
use App\Models\Nomina\SerieTurnoDia;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Alta, edición y serialización de series de turnos.
 *
 * La serie es una plantilla reutilizable: no guarda vínculo con los turnos ya
 * aplicados, por lo que editarla o eliminarla no altera el histórico.
 */
final class SerieTurnoService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listar(): array
    {
        return SerieTurno::query()
            ->with('dias')
            ->orderBy('nombre')
            ->get()
            ->map(fn (SerieTurno $serie): array => $this->payload($serie))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos, ?User $usuario): SerieTurno
    {
        return DB::transaction(function () use ($datos, $usuario): SerieTurno {
            $serie = SerieTurno::query()->create([
                'nombre' => (string) $datos['nombre'],
                'descripcion' => $this->textoONulo($datos['descripcion'] ?? null),
                'created_by' => $usuario?->id,
                'updated_by' => $usuario?->id,
            ]);

            $this->guardarDias($serie, (array) $datos['dias']);

            return $serie->load('dias');
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(SerieTurno $serie, array $datos, ?User $usuario): SerieTurno
    {
        return DB::transaction(function () use ($serie, $datos, $usuario): SerieTurno {
            $serie->update([
                'nombre' => (string) $datos['nombre'],
                'descripcion' => $this->textoONulo($datos['descripcion'] ?? null),
                'updated_by' => $usuario?->id,
            ]);

            $serie->dias()->delete();
            $this->guardarDias($serie, (array) $datos['dias']);

            return $serie->fresh('dias');
        });
    }

    public function eliminar(SerieTurno $serie): void
    {
        $serie->delete();
    }

    /**
     * Estructura que consume el editor Alpine de la grilla.
     *
     * @return array<string, mixed>
     */
    public function payload(SerieTurno $serie): array
    {
        $serie->loadMissing('dias');

        return [
            'id' => $serie->id,
            'nombre' => (string) $serie->nombre,
            'descripcion' => (string) ($serie->descripcion ?? ''),
            'dias' => $serie->dias
                ->map(fn (SerieTurnoDia $dia): array => [
                    'descanso' => (bool) $dia->descanso,
                    'entrada1' => $this->horaONulo($dia->entrada1),
                    'salida1' => $this->horaONulo($dia->salida1),
                    'entrada2' => $this->horaONulo($dia->entrada2),
                    'salida2' => $this->horaONulo($dia->salida2),
                    'notas' => (string) ($dia->notas ?? ''),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $dias
     */
    private function guardarDias(SerieTurno $serie, array $dias): void
    {
        foreach (array_values($dias) as $indice => $dia) {
            $descanso = (bool) ($dia['descanso'] ?? false);

            $serie->dias()->create([
                'orden' => $indice + 1,
                'descanso' => $descanso,
                'entrada1' => $descanso ? null : $this->horaONulo($dia['entrada1'] ?? null),
                'salida1' => $descanso ? null : $this->horaONulo($dia['salida1'] ?? null),
                'entrada2' => $descanso ? null : $this->horaONulo($dia['entrada2'] ?? null),
                'salida2' => $descanso ? null : $this->horaONulo($dia['salida2'] ?? null),
                'notas' => $descanso ? null : $this->textoONulo($dia['notas'] ?? null),
            ]);
        }
    }

    private function horaONulo(mixed $valor): ?string
    {
        $texto = trim((string) $valor);

        return $texto === '' ? null : substr($texto, 0, 5);
    }

    private function textoONulo(mixed $valor): ?string
    {
        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }
}
