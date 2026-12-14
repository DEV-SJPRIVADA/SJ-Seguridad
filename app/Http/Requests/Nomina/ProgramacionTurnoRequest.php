<?php

namespace App\Http\Requests\Nomina;

use App\Models\Nomina\ProgramacionTurno;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta y edición de programaciones con nombre de turnos.
 *
 * El nombre y las notas se normalizan a mayúsculas antes de validar para que
 * la unicidad por periodo se comporte igual en MySQL y SQLite.
 */
class ProgramacionTurnoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('nomina.calcular') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'nombre' => mb_strtoupper(trim((string) $this->input('nombre')), 'UTF-8'),
            'notas' => mb_strtoupper(trim((string) $this->input('notas')), 'UTF-8'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var ProgramacionTurno|null $programacion */
        $programacion = $this->route('programacion');

        $anio = $programacion?->anio ?? (int) $this->input('anio');
        $mes = $programacion?->mes ?? (int) $this->input('mes');

        return [
            'nombre' => [
                'required',
                'string',
                'max:80',
                Rule::unique('nomina_programaciones', 'nombre')
                    ->where(fn ($query) => $query->where('anio', $anio)->where('mes', $mes))
                    ->ignore($programacion?->id),
            ],
            'notas' => ['nullable', 'string', 'max:255'],
            'anio' => [$programacion ? 'sometimes' : 'required', 'integer', 'min:2020', 'max:2100'],
            'mes' => [$programacion ? 'sometimes' : 'required', 'integer', 'min:1', 'max:12'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'Indique un nombre para la programación.',
            'nombre.max' => 'El nombre de la programación admite máximo 80 caracteres.',
            'nombre.unique' => 'Ya existe una programación con ese nombre en el mes.',
            'notas.max' => 'Las notas admiten máximo 255 caracteres.',
            'anio.required' => 'Indique el año de la programación.',
            'mes.required' => 'Indique el mes de la programación.',
        ];
    }
}
