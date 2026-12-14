<?php

namespace App\Http\Requests\Nomina;

use App\Http\Requests\Concerns\UppercasesValidatedText;
use App\Services\Nomina\Dto\TurnoNomina;
use App\Services\Nomina\ValidadorTurnos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTurnoNominaRequest extends FormRequest
{
    use UppercasesValidatedText;

    public function authorize(): bool
    {
        return $this->user()?->can('nomina.calcular') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'empleado_id' => ['required', 'integer', Rule::exists('nomina_empleados', 'id')],
            'fecha' => ['required', 'date'],
            'entrada1' => ['required', 'string', 'max:5'],
            'salida1' => ['required', 'string', 'max:5'],
            'entrada2' => ['nullable', 'string', 'max:5'],
            'salida2' => ['nullable', 'string', 'max:5'],
            'notas' => ['nullable', 'string', 'max:255'],
            'programacion_id' => ['nullable', 'integer', Rule::exists('nomina_programaciones', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'entrada1.required' => 'Indique la hora de entrada del primer turno.',
            'salida1.required' => 'Indique la hora de salida del primer turno.',
        ];
    }

    /**
     * Normaliza las horas a formato militar `HH:MM` antes de validar.
     *
     * La vista captura en 24 h, pero se tolera `6:00`, `6` o `06:00:00` para
     * no rechazar una captura manual rápida. Los valores con AM/PM se dejan
     * intactos para que la validación los marque como error.
     */
    protected function prepareForValidation(): void
    {
        $normalizadas = [];

        foreach (['entrada1', 'salida1', 'entrada2', 'salida2'] as $campo) {
            if (! $this->has($campo)) {
                continue;
            }

            $normalizadas[$campo] = $this->horaMilitar($this->input($campo));
        }

        $this->merge($normalizadas);
    }

    private function horaMilitar(mixed $valor): mixed
    {
        $texto = trim((string) $valor);

        if ($texto === '' || preg_match('/[ap]\.?\s?m\.?/i', $texto) === 1) {
            return $valor;
        }

        if (preg_match('/^(\d{1,2})(?::(\d{1,2}))?(?::\d{1,2})?$/', $texto, $partes) !== 1) {
            return $valor;
        }

        return sprintf('%02d:%02d', (int) $partes[1], (int) ($partes[2] ?? 0));
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $fecha = (string) $this->input('fecha');
            $validador = app(ValidadorTurnos::class);
            $turnos = [];

            $campos = [
                ['entrada' => 'entrada1', 'salida' => 'salida1', 'orden' => 1],
                ['entrada' => 'entrada2', 'salida' => 'salida2', 'orden' => 2],
            ];

            foreach ($campos as $campo) {
                $entrada = (string) $this->input($campo['entrada'], '');
                $salida = (string) $this->input($campo['salida'], '');

                if ($entrada === '' && $salida === '') {
                    continue;
                }

                if ($entrada === '' || $salida === '') {
                    $validator->errors()->add(
                        $campo['entrada'],
                        'Debe completar entrada y salida del turno.',
                    );

                    continue;
                }

                foreach ($validador->validarTurno($entrada, $salida) as $error) {
                    $validator->errors()->add($campo['entrada'], $error);
                }

                $turnos[] = new TurnoNomina($fecha, $entrada, $salida, $campo['orden']);
            }

            if ($turnos === []) {
                $validator->errors()->add('entrada1', 'Registre al menos un turno.');

                return;
            }

            foreach ($validador->validarDia($turnos) as $error) {
                $validator->errors()->add('entrada1', $error);
            }
        });
    }
}
