<?php

namespace App\Http\Requests\Nomina;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Parámetros para previsualizar o aplicar una serie de turnos.
 */
class AplicarSerieTurnoRequest extends FormRequest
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
            'empleado_id' => [
                'required',
                'integer',
                Rule::exists('nomina_empleados', 'id'),
            ],
            'fecha' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:2020-01-01',
                'before_or_equal:2100-12-31',
            ],
            'alcance' => [
                'required',
                Rule::in(['mes', 'anio']),
            ],
            'programacion_id' => [
                'nullable',
                'integer',
                Rule::exists('nomina_programaciones', 'id'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'empleado_id.required' => 'Seleccione el empleado.',
            'empleado_id.exists' => 'El empleado no existe en el catálogo de nómina.',
            'fecha.required' => 'Seleccione el día desde el que se aplicará la serie.',
            'fecha.date_format' => 'La fecha debe tener el formato AAAA-MM-DD.',
            'alcance.required' => 'Indique si la serie se aplica al mes o al año.',
            'alcance.in' => 'El alcance debe ser «mes» o «año».',
        ];
    }
}
