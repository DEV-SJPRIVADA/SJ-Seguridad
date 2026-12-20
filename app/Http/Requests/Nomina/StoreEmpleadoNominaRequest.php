<?php

namespace App\Http\Requests\Nomina;

use App\Http\Requests\Concerns\UppercasesValidatedText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmpleadoNominaRequest extends FormRequest
{
    use UppercasesValidatedText;

    public function authorize(): bool
    {
        return $this->user()?->can('nomina.parametros') ?? false;
    }

    /**
     * `area_key` es una clave técnica: no se pasa a mayúsculas.
     *
     * @return list<string>
     */
    protected function uppercaseExceptKeys(): array
    {
        return ['area_key'];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Solo el administrador puede elegir el área; el resto hereda la suya.
            // Si el administrador la deja vacía, el empleado queda visible solo
            // para administradores (útil para registros de prueba).
            'area_key' => [
                'nullable',
                'string',
                Rule::in(array_keys((array) config('access.areas', []))),
            ],
            'cedula' => [
                'required',
                'string',
                'max:30',
                Rule::unique('nomina_empleados', 'cedula')->ignore($this->route('empleado')?->id),
            ],
            'nombre' => ['required', 'string', 'max:160'],
            'salario' => ['required', 'integer', 'min:0', 'max:999999999'],
            'deducciones_fijas_quincena' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'vigente_desde' => ['required', 'date'],
            'notas' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'area_key.in' => 'El área seleccionada no es válida.',
            'cedula.unique' => 'Esa cédula ya está registrada en el módulo de nómina.',
        ];
    }
}
