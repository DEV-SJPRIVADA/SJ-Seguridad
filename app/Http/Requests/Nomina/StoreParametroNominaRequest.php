<?php

namespace App\Http\Requests\Nomina;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreParametroNominaRequest extends FormRequest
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
            'vigente_desde' => ['required', 'date', Rule::unique('nomina_parametros', 'vigente_desde')],
            'vigente_hasta' => ['nullable', 'date', 'after_or_equal:vigente_desde'],
            'dias_base_quincena' => ['required', 'integer', 'min:1', 'max:31'],
            'horas_base_semana_1' => ['required', 'integer', 'min:1', 'max:168'],
            'horas_base_semana_2' => ['required', 'integer', 'min:1', 'max:168'],
            'horas_base_semana_3' => ['required', 'integer', 'min:1', 'max:168'],
            'horas_base_semana_4' => ['required', 'integer', 'min:1', 'max:168'],
            'horas_base_dia_suelto' => ['required', 'integer', 'min:1', 'max:24'],
            'divisor_horas' => ['required', 'integer', 'min:1', 'max:1000'],
            'divisor_dias' => ['required', 'integer', 'min:1', 'max:31'],
            'nocturno_inicio' => ['required', 'integer', 'min:0', 'max:23'],
            'nocturno_fin' => ['required', 'integer', 'min:0', 'max:23'],
            'smmlv' => ['required', 'integer', 'min:0'],
            'auxilio_transporte' => ['required', 'integer', 'min:0'],
            'pct_rn' => ['required', 'numeric', 'min:0', 'max:500'],
            'pct_rfd' => ['required', 'numeric', 'min:0', 'max:500'],
            'pct_rfn' => ['required', 'numeric', 'min:0', 'max:500'],
            'pct_hed' => ['required', 'numeric', 'min:0', 'max:500'],
            'pct_hen' => ['required', 'numeric', 'min:0', 'max:500'],
            'pct_hefd' => ['required', 'numeric', 'min:0', 'max:500'],
            'pct_hefn' => ['required', 'numeric', 'min:0', 'max:500'],
            'pct_salud' => ['required', 'numeric', 'min:0', 'max:100'],
            'pct_pension' => ['required', 'numeric', 'min:0', 'max:100'],
            'ibc_piso_smmlv' => ['required', 'numeric', 'min:0', 'max:100'],
            'ibc_tope_smmlv' => ['required', 'numeric', 'min:1', 'max:100'],
            'tvf_constitutivo_salario' => ['sometimes', 'boolean'],
            'notas' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
