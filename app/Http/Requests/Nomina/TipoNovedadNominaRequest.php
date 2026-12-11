<?php

namespace App\Http\Requests\Nomina;

use App\Models\Nomina\TipoNovedad;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta y edición de tipos de novedad.
 *
 * Las banderas definen el efecto de la novedad sobre el cálculo:
 * `descuenta_auxilio` reduce el auxilio de transporte, `afecta_salario`
 * descuenta días del salario base y `afecta_base_horas` libera la base de horas
 * del día. Los cambios solo aplican a novedades nuevas: las ya registradas
 * conservan la copia de banderas que se guardó con ellas.
 */
class TipoNovedadNominaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('nomina.parametros') ?? false;
    }

    protected function prepareForValidation(): void
    {
        // Se normaliza antes de validar para que el código y la unicidad
        // funcionen igual en MySQL y SQLite.
        $this->merge([
            'codigo' => mb_strtoupper(trim((string) $this->input('codigo')), 'UTF-8'),
            'nombre' => mb_strtoupper(trim((string) $this->input('nombre')), 'UTF-8'),
            'descuenta_auxilio' => $this->boolean('descuenta_auxilio'),
            'afecta_salario' => $this->boolean('afecta_salario'),
            'afecta_base_horas' => $this->boolean('afecta_base_horas'),
            'activo' => $this->boolean('activo'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var TipoNovedad|null $tipo */
        $tipo = $this->route('tipo');

        return [
            'codigo' => [
                'required',
                'string',
                'max:40',
                'regex:/^[A-Z0-9_]+$/',
                Rule::unique('nomina_tipos_novedad', 'codigo')->ignore($tipo?->id),
            ],
            'nombre' => ['required', 'string', 'max:120'],
            'descuenta_auxilio' => ['boolean'],
            'afecta_salario' => ['boolean'],
            'afecta_base_horas' => ['boolean'],
            'activo' => ['boolean'],
            'orden' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'codigo.regex' => 'El código solo admite letras, números y guion bajo.',
            'codigo.unique' => 'Ya existe un tipo de novedad con ese código.',
        ];
    }
}
