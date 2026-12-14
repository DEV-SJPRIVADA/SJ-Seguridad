<?php

namespace App\Services\Nomina;

use App\Models\Nomina\Empleado;
use App\Models\Nomina\ProgramacionTurno;
use App\Models\Nomina\SerieTurno;
use App\Models\Nomina\SerieTurnoDia;
use App\Models\Nomina\Turno;
use App\Models\Nomina\TurnoProgramacion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aplica una serie de turnos sobre un empleado desde una fecha.
 *
 * El ciclo se repite hasta el final del mes o del año según el alcance. Los
 * días del rango se reemplazan completos: un día de descanso de la serie deja
 * ese día sin turnos. También garantiza la programación del empleado en todos
 * los meses alcanzados para que la grilla los muestre.
 */
final class AplicadorSerieTurnos
{
    private const ZONA = 'America/Bogota';

    public function __construct(
        private readonly ProgramacionTurnoService $programaciones = new ProgramacionTurnoService,
    ) {}

    /**
     * Calcula el resumen de la aplicación sin escribir en la base de datos.
     *
     * @return array<string, mixed>
     */
    public function resumen(SerieTurno $serie, Empleado $empleado, string $fecha, string $alcance): array
    {
        return $this->resumenDePlan($serie, $empleado, $this->plan($serie, $fecha, $alcance), $alcance);
    }

    /**
     * Reemplaza los turnos del rango por los del ciclo y asegura la programación.
     *
     * @return array<string, mixed> Resumen de lo aplicado.
     */
    public function aplicar(
        SerieTurno $serie,
        Empleado $empleado,
        string $fecha,
        string $alcance,
        ?int $userId,
        ?int $programacionId = null,
    ): array {
        $plan = $this->plan($serie, $fecha, $alcance);
        $resumen = $this->resumenDePlan($serie, $empleado, $plan, $alcance);

        $inicio = (string) $resumen['desde'];
        $fin = (string) $resumen['hasta'];

        DB::transaction(function () use ($plan, $resumen, $empleado, $inicio, $fin, $userId, $programacionId): void {
            // Reemplazo total del rango: los descansos también borran lo previo.
            Turno::query()
                ->where('empleado_id', $empleado->id)
                ->whereBetween('fecha', [$inicio, $fin])
                ->delete();

            $ahora = now();
            $filas = [];

            foreach ($plan as $dia) {
                foreach ($dia['turnos'] as $turno) {
                    $filas[] = [
                        'empleado_id' => $empleado->id,
                        'fecha' => $dia['fecha'],
                        'orden' => $turno['orden'],
                        'entrada' => $turno['entrada'],
                        'salida' => $turno['salida'],
                        'notas' => $turno['notas'],
                        'created_by' => $userId,
                        'updated_by' => $userId,
                        'created_at' => $ahora,
                        'updated_at' => $ahora,
                    ];
                }
            }

            foreach (array_chunk($filas, 100) as $chunk) {
                Turno::query()->insert($chunk);
            }

            foreach ($resumen['meses'] as $mes) {
                $programacion = $programacionId !== null
                    ? ProgramacionTurno::query()->find($programacionId)
                    : null;

                if (! $programacion instanceof ProgramacionTurno
                    || $programacion->anio !== (int) $mes['anio']
                    || $programacion->mes !== (int) $mes['mes']) {
                    $programacion = $this->programaciones->asegurarGeneral(
                        (int) $mes['anio'],
                        (int) $mes['mes'],
                        $userId,
                        // La GENERAL se crea en el área del empleado.
                        (string) ($empleado->area_key ?? ''),
                    );
                }

                $registro = TurnoProgramacion::query()->firstOrNew([
                    'empleado_id' => $empleado->id,
                    'anio' => $mes['anio'],
                    'mes' => $mes['mes'],
                ]);

                if (! $registro->exists) {
                    $registro->orden = (int) TurnoProgramacion::query()
                        ->periodo($mes['anio'], $mes['mes'])
                        ->max('orden') + 1;
                    $registro->created_by = $userId;
                    $registro->programacion_id = $programacion->id;
                    $registro->save();

                    continue;
                }

                if ($programacionId !== null || $registro->programacion_id === null) {
                    $registro->programacion_id = $programacion->id;
                    $registro->save();
                }
            }
        });

        return $resumen;
    }

    /**
     * Construye el calendario resultante del ciclo.
     *
     * @return list<array{fecha: string, descanso: bool, turnos: list<array{orden: int, entrada: string, salida: string, notas: ?string}>}>
     */
    private function plan(SerieTurno $serie, string $fecha, string $alcance): array
    {
        $diasSerie = $serie->dias()->orderBy('orden')->get();

        if ($diasSerie->isEmpty()) {
            throw ValidationException::withMessages([
                'serie' => 'La serie no tiene días configurados.',
            ]);
        }

        $inicio = CarbonImmutable::parse($fecha, self::ZONA)->startOfDay();

        $fin = match ($alcance) {
            'mes' => $inicio->endOfMonth(),
            'anio' => $inicio->endOfYear(),
            default => throw ValidationException::withMessages([
                'alcance' => 'El alcance debe ser «mes» o «año».',
            ]),
        };

        $plan = [];
        $cursor = $inicio;
        $indice = 0;
        $total = $diasSerie->count();

        while ($cursor->lessThanOrEqualTo($fin)) {
            /** @var SerieTurnoDia $modelo */
            $modelo = $diasSerie[$indice % $total];

            if ($modelo->descanso) {
                $plan[] = [
                    'fecha' => $cursor->toDateString(),
                    'descanso' => true,
                    'turnos' => [],
                ];
            } else {
                $entrada1 = $this->hora($modelo->entrada1);
                $salida1 = $this->hora($modelo->salida1);

                if ($entrada1 === null || $salida1 === null) {
                    throw ValidationException::withMessages([
                        'serie' => 'La serie tiene un día sin turno completo.',
                    ]);
                }

                $notas = $this->textoONulo($modelo->notas);
                $turnos = [
                    ['orden' => 1, 'entrada' => $entrada1, 'salida' => $salida1, 'notas' => $notas],
                ];

                $entrada2 = $this->hora($modelo->entrada2);
                $salida2 = $this->hora($modelo->salida2);

                if ($entrada2 !== null && $salida2 !== null) {
                    $turnos[] = ['orden' => 2, 'entrada' => $entrada2, 'salida' => $salida2, 'notas' => $notas];
                }

                $plan[] = [
                    'fecha' => $cursor->toDateString(),
                    'descanso' => false,
                    'turnos' => $turnos,
                ];
            }

            $cursor = $cursor->addDay();
            $indice++;
        }

        return $plan;
    }

    /**
     * @param  list<array{fecha: string, descanso: bool, turnos: list<array{orden: int, entrada: string, salida: string, notas: ?string}>}>  $plan
     * @return array<string, mixed>
     */
    private function resumenDePlan(SerieTurno $serie, Empleado $empleado, array $plan, string $alcance): array
    {
        $inicio = $plan[0]['fecha'];
        $fin = $plan[count($plan) - 1]['fecha'];

        $diasConTurnos = 0;
        $totalTurnos = 0;

        foreach ($plan as $dia) {
            if ($dia['turnos'] !== []) {
                $diasConTurnos++;
            }

            $totalTurnos += count($dia['turnos']);
        }

        $diasExistentes = Turno::query()
            ->where('empleado_id', $empleado->id)
            ->whereBetween('fecha', [$inicio, $fin])
            ->distinct()
            ->count('fecha');

        $turnosExistentes = (int) Turno::query()
            ->where('empleado_id', $empleado->id)
            ->whereBetween('fecha', [$inicio, $fin])
            ->count();

        $meses = $this->mesesRango($inicio, $fin);

        $clavesProgramadas = TurnoProgramacion::query()
            ->where('empleado_id', $empleado->id)
            ->where('anio', '>=', (int) substr($inicio, 0, 4))
            ->where('anio', '<=', (int) substr($fin, 0, 4))
            ->get(['anio', 'mes'])
            ->map(fn (TurnoProgramacion $programacion): string => sprintf(
                '%04d-%02d',
                $programacion->anio,
                $programacion->mes,
            ))
            ->all();

        $mesesFaltantes = array_values(array_filter(
            $meses,
            fn (array $mes): bool => ! in_array($mes['clave'], $clavesProgramadas, true),
        ));

        return [
            'serie' => (string) $serie->nombre,
            'empleado' => (string) $empleado->nombre,
            'empleado_cedula' => (string) $empleado->cedula,
            'desde' => $inicio,
            'hasta' => $fin,
            'alcance' => $alcance,
            'dias_totales' => count($plan),
            'dias_con_turnos' => $diasConTurnos,
            'dias_descanso' => count($plan) - $diasConTurnos,
            'turnos' => $totalTurnos,
            'dias_existentes' => (int) $diasExistentes,
            'turnos_existentes' => $turnosExistentes,
            'meses' => $meses,
            'meses_faltantes' => $mesesFaltantes,
        ];
    }

    /**
     * @return list<array{anio: int, mes: int, clave: string, etiqueta: string}>
     */
    private function mesesRango(string $inicio, string $fin): array
    {
        $cursor = CarbonImmutable::parse($inicio, self::ZONA)->startOfMonth();
        $ultimo = CarbonImmutable::parse($fin, self::ZONA)->startOfMonth();
        $meses = [];

        while ($cursor->lessThanOrEqualTo($ultimo)) {
            $meses[] = [
                'anio' => $cursor->year,
                'mes' => $cursor->month,
                'clave' => $cursor->format('Y-m'),
                'etiqueta' => ucfirst($cursor->locale('es')->monthName).' '.$cursor->year,
            ];

            $cursor = $cursor->addMonth();
        }

        return $meses;
    }

    private function hora(mixed $valor): ?string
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
