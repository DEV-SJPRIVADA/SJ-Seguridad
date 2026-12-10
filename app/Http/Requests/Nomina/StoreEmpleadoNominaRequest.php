<?php

namespace App\Http\Requests\Nomina;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEmpleadoNominaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('nomina.parametros') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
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
}
