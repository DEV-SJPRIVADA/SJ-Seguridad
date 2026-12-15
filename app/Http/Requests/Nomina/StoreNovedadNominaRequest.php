<?php

namespace App\Http\Requests\Nomina;

use App\Http\Requests\Concerns\UppercasesValidatedText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreNovedadNominaRequest extends FormRequest
{
    // Las notas son texto libre: se persisten en MAYÚSCULAS.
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
            'tipo_novedad_id' => ['required', 'integer', Rule::exists('nomina_tipos_novedad', 'id')],
            'fecha_desde' => ['required', 'date'],
            'fecha_hasta' => ['required', 'date', 'after_or_equal:fecha_desde'],
            'notas' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $desde = strtotime((string) $this->input('fecha_desde'));
            $hasta = strtotime((string) $this->input('fecha_hasta'));

            if ($desde === false || $hasta === false) {
                return;
            }

            $dias = (int) floor(($hasta - $desde) / 86400) + 1;

            if ($dias > 62) {
                $validator->errors()->add('fecha_hasta', 'El rango de novedad no puede superar 62 días.');
            }
        });
    }
}
