<?php

namespace App\Http\Requests\Nomina;

use App\Models\Nomina\Festivo;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreFestivoNominaRequest extends FormRequest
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
            'fecha' => [
                'required',
                'date',
                function (string $attribute, mixed $value, Closure $fail): void {
                    // whereDate funciona igual en MySQL (DATE) y SQLite (TEXT con hora).
                    if (Festivo::query()->whereDate('fecha', (string) $value)->exists()) {
                        $fail('Esa fecha ya está registrada como festivo.');
                    }
                },
            ],
            'nombre' => ['required', 'string', 'max:120'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $fecha = (string) $this->input('fecha');

        if ($fecha !== '') {
            $this->merge(['anio' => (int) substr($fecha, 0, 4)]);
        }
    }
}
