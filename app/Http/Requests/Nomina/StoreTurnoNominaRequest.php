<?php

namespace App\Http\Requests\Nomina;

use App\Services\Nomina\Dto\TurnoNomina;
use App\Services\Nomina\ValidadorTurnos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreTurnoNominaRequest extends FormRequest
{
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
