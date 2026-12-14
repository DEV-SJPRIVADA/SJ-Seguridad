<?php

namespace App\Http\Requests\Nomina;

use App\Enums\Nomina\ModoCalculo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CalcularNominaRequest extends FormRequest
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
        $porProgramacion = $this->input('tipo_liquidacion', 'empleado') === 'programacion';

        return [
            'tipo_liquidacion' => ['required', 'string', Rule::in(['empleado', 'programacion'])],
            'empleado_id' => [
                Rule::requiredIf(! $porProgramacion),
                'nullable',
                'integer',
                Rule::exists('nomina_empleados', 'id'),
            ],
            'programacion_id' => [
                Rule::requiredIf($porProgramacion),
                'nullable',
                'integer',
                Rule::exists('nomina_programaciones', 'id'),
            ],
            'anio' => ['required', 'integer', 'min:2020', 'max:2100'],
            'mes' => ['required', 'integer', 'min:1', 'max:12'],
            'modo' => ['required', 'string', Rule::in(array_keys(ModoCalculo::options()))],
            'tvf_primera' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'tvf_segunda' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'area_key' => ['nullable', 'string', Rule::in(array_keys(config('access.areas', [])))],
            'guardar' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'programacion_id.required' => 'Seleccione la programación que desea liquidar.',
            'programacion_id.exists' => 'La programación seleccionada ya no existe. Elija otra.',
            'empleado_id.required' => 'Seleccione el empleado que desea liquidar.',
            'empleado_id.exists' => 'El empleado seleccionado ya no existe. Elija otro.',
            'tipo_liquidacion.required' => 'Indique qué desea liquidar: un empleado o una programación.',
            'modo.in' => 'El modo de cálculo seleccionado no es válido.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $tipo = trim((string) $this->input('tipo_liquidacion', ''));

        $this->merge([
            // Las validaciones de un solo empleado siguen funcionando sin el campo.
            'tipo_liquidacion' => in_array($tipo, ['empleado', 'programacion'], true) ? $tipo : 'empleado',
        ]);

        if ($this->input('tvf_primera') === '') {
            $this->merge(['tvf_primera' => 0]);
        }

        if ($this->input('tvf_segunda') === '') {
            $this->merge(['tvf_segunda' => 0]);
        }
    }
}
