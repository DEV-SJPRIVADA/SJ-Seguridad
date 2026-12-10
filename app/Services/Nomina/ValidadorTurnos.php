<?php

namespace App\Services\Nomina;

use App\Services\Nomina\Dto\TurnoNomina;

/**
 * Validaciones de turnos previas al motor de cálculo.
 *
 * Se mantiene fuera de los FormRequest para poder probarla sin HTTP y para que
 * la importación masiva use exactamente las mismas reglas.
 */
final class ValidadorTurnos
{
    /**
     * @return list<string>
     */
    public function validarTurno(string $entrada, string $salida): array
    {
        $errores = [];

        if (! $this->horaValida($entrada)) {
            $errores[] = "La hora de entrada «{$entrada}» no es válida.";
        }

        if (! $this->horaValida($salida)) {
            $errores[] = "La hora de salida «{$salida}» no es válida.";
        }

        if ($errores !== []) {
            return $errores;
        }

        if ($entrada === $salida) {
            $errores[] = 'La hora de entrada y salida no pueden ser iguales; use un turno partido o registre el turno en dos filas.';
        }

        return $errores;
    }

    /**
     * Valida un conjunto de turnos del mismo empleado y fecha.
     *
     * @param  list<TurnoNomina>  $turnos
     * @return list<string>
     */
    public function validarDia(array $turnos): array
    {
        $errores = [];

        $intervalos = [];

        foreach ($turnos as $turno) {
            foreach ($this->validarTurno($turno->entrada, $turno->salida) as $error) {
                $errores[] = $error;
            }

            if ($turno->entrada === $turno->salida) {
                continue;
            }

            $intervalos[] = [
                'turno' => $turno,
                'inicio' => $turno->inicio(),
                'fin' => $turno->fin(),
            ];
        }

        usort($intervalos, static fn (array $a, array $b): int => $a['inicio'] <=> $b['inicio']);

        $anterior = null;

        foreach ($intervalos as $intervalo) {
            if ($anterior !== null && $intervalo['inicio'] < $anterior['fin']) {
                $errores[] = sprintf(
                    'Los turnos %s-%s y %s-%s se superponen.',
                    $anterior['turno']->entrada,
                    $anterior['turno']->salida,
                    $intervalo['turno']->entrada,
                    $intervalo['turno']->salida,
                );
            }

            if ($anterior === null || $intervalo['fin'] > $anterior['fin']) {
                $anterior = $intervalo;
            }
        }

        return $errores;
    }

    private function horaValida(string $hora): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $hora) === 1;
    }
}
