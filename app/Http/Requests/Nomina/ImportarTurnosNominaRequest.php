<?php

namespace App\Http\Requests\Nomina;

use Illuminate\Foundation\Http\FormRequest;

class ImportarTurnosNominaRequest extends FormRequest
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
            'archivo' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
            'empleado_id' => ['nullable', 'integer', 'min:0'],
            'anio' => ['nullable', 'integer', 'min:2020', 'max:2100'],
            'mes' => ['nullable', 'integer', 'min:1', 'max:12'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'archivo.required' => 'Seleccione el archivo de turnos.',
            'archivo.mimes' => 'El archivo debe ser Excel (.xlsx/.xls) o CSV.',
            'archivo.max' => 'El archivo no puede superar 5 MB.',
        ];
    }
}
