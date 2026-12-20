<?php

namespace App\Http\Requests\Nomina;

use App\Http\Requests\Concerns\UppercasesValidatedText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Edición de un empleado del catálogo de nómina.
 *
 * La cédula no se edita: identifica a la persona en toda la empresa. El
 * salario y la deducción fija se registran como una vigencia nueva (ver
 * `EmpleadoNominaController@update`).
 */
class UpdateEmpleadoNominaRequest extends FormRequest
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
            // Solo el administrador puede mover al empleado de área.
            'area_key' => [
                'nullable',
                'string',
                Rule::in(array_keys((array) config('access.areas', []))),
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
        ];
    }
}
