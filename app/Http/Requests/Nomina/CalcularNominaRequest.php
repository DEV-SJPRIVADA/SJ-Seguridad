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
        return [
            'empleado_id' => ['required', 'integer', Rule::exists('nomina_empleados', 'id')],
            'anio' => ['required', 'integer', 'min:2020', 'max:2100'],
            'mes' => ['required', 'integer', 'min:1', 'max:12'],
            'modo' => ['required', 'string', Rule::in(array_keys(ModoCalculo::options()))],
            'tvf_primera' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'tvf_segunda' => ['nullable', 'integer', 'min:0', 'max:999999999'],
            'area_key' => ['nullable', 'string', Rule::in(array_keys(config('access.areas', [])))],
            'guardar' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('tvf_primera') === '') {
            $this->merge(['tvf_primera' => 0]);
        }

        if ($this->input('tvf_segunda') === '') {
            $this->merge(['tvf_segunda' => 0]);
        }
    }
}
