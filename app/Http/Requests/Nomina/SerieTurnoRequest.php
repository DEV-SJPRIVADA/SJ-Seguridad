<?php

namespace App\Http\Requests\Nomina;

use App\Models\Nomina\SerieTurno;
use App\Services\Nomina\Dto\TurnoNomina;
use App\Services\Nomina\ValidadorTurnos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Alta y edición de series de turnos.
 *
 * Cada día de la serie puede ser de descanso o tener hasta dos turnos con las
 * mismas reglas de hora militar y solapes que un turno real. El nombre se
 * normaliza a mayúsculas antes de validar para que la unicidad se comporte
 * igual en MySQL y SQLite.
 */
class SerieTurnoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('nomina.parametros') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $dias = $this->input('dias');

        if (is_array($dias)) {
            foreach ($dias as $indice => $dia) {
                if (! is_array($dia)) {
                    continue;
                }

                $descanso = filter_var($dia['descanso'] ?? false, FILTER_VALIDATE_BOOLEAN);

                $dias[$indice] = [
                    'descanso' => $descanso,
                    'entrada1' => $descanso ? null : $this->horaMilitar($dia['entrada1'] ?? null),
                    'salida1' => $descanso ? null : $this->horaMilitar($dia['salida1'] ?? null),
                    'entrada2' => $descanso ? null : $this->horaMilitar($dia['entrada2'] ?? null),
                    'salida2' => $descanso ? null : $this->horaMilitar($dia['salida2'] ?? null),
                    'notas' => $descanso
                        ? null
                        : mb_strtoupper(trim((string) ($dia['notas'] ?? '')), 'UTF-8'),
                ];
            }
        }

        $this->merge([
            'nombre' => mb_strtoupper(trim((string) $this->input('nombre')), 'UTF-8'),
            'descripcion' => mb_strtoupper(trim((string) $this->input('descripcion')), 'UTF-8'),
            'dias' => $dias,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var SerieTurno|null $serie */
        $serie = $this->route('serie');

        return [
            'nombre' => [
                'required',
                'string',
                'max:80',
                Rule::unique('nomina_series_turnos', 'nombre')->ignore($serie?->id),
            ],
            'descripcion' => ['nullable', 'string', 'max:255'],
            'dias' => ['required', 'array', 'min:1', 'max:60'],
            'dias.*.descanso' => ['required', 'boolean'],
            'dias.*.entrada1' => ['nullable', 'date_format:H:i'],
            'dias.*.salida1' => ['nullable', 'date_format:H:i'],
            'dias.*.entrada2' => ['nullable', 'date_format:H:i'],
            'dias.*.salida2' => ['nullable', 'date_format:H:i'],
            'dias.*.notas' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'Indique un nombre para la serie.',
            'nombre.unique' => 'Ya existe una serie con ese nombre.',
            'dias.required' => 'Agregue al menos un día a la serie.',
            'dias.min' => 'Agregue al menos un día a la serie.',
            'dias.max' => 'La serie admite máximo 60 días.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $dias = (array) $this->input('dias', []);
            $validador = app(ValidadorTurnos::class);
            $diasNoDescanso = 0;

            foreach ($dias as $indice => $dia) {
                if (! empty($dia['descanso'])) {
                    continue;
                }

                $diasNoDescanso++;

                $entrada1 = (string) ($dia['entrada1'] ?? '');
                $salida1 = (string) ($dia['salida1'] ?? '');

                if ($entrada1 === '' || $salida1 === '') {
                    $validator->errors()->add(
                        "dias.{$indice}.entrada1",
                        'Complete entrada y salida del primer turno.',
                    );

                    continue;
                }

                $errores = $validador->validarTurno($entrada1, $salida1);

                if ($errores !== []) {
                    foreach ($errores as $error) {
                        $validator->errors()->add("dias.{$indice}.entrada1", $error);
                    }

                    continue;
                }

                $turnos = [new TurnoNomina('2000-01-01', $entrada1, $salida1, 1)];

                $entrada2 = (string) ($dia['entrada2'] ?? '');
                $salida2 = (string) ($dia['salida2'] ?? '');

                if ($entrada2 !== '' || $salida2 !== '') {
                    if ($entrada2 === '' || $salida2 === '') {
                        $validator->errors()->add(
                            "dias.{$indice}.entrada2",
                            'Complete entrada y salida del segundo turno.',
                        );

                        continue;
                    }

                    $errores = $validador->validarTurno($entrada2, $salida2);

                    if ($errores !== []) {
                        foreach ($errores as $error) {
                            $validator->errors()->add("dias.{$indice}.entrada2", $error);
                        }

                        continue;
                    }

                    $turnos[] = new TurnoNomina('2000-01-01', $entrada2, $salida2, 2);
                }

                foreach ($validador->validarDia($turnos) as $error) {
                    $validator->errors()->add("dias.{$indice}.entrada1", $error);
                }
            }

            if ($diasNoDescanso === 0) {
                $validator->errors()->add('dias', 'La serie debe incluir al menos un día con turnos.');
            }
        });
    }

    /**
     * Normaliza `6`, `6:5` o `06:00:00` a `HH:MM`. Si el valor no se reconoce
     * se devuelve intacto para que la regla `date_format:H:i` lo marque.
     */
    private function horaMilitar(mixed $valor): mixed
    {
        $texto = trim((string) $valor);

        if ($texto === '') {
            return null;
        }

        if (preg_match('/[ap]\.?\s?m\.?/i', $texto) === 1) {
            return $valor;
        }

        if (preg_match('/^(\d{1,2})(?::(\d{1,2}))?(?::\d{1,2})?$/', $texto, $partes) !== 1) {
            return $valor;
        }

        return sprintf('%02d:%02d', (int) $partes[1], (int) ($partes[2] ?? 0));
    }
}
