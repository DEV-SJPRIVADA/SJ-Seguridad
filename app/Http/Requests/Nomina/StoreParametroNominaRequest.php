<?php

namespace App\Http\Requests\Nomina;

use App\Http\Requests\Concerns\UppercasesValidatedText;
use App\Models\Nomina\Parametro;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreParametroNominaRequest extends FormRequest
{
    // Las notas son texto libre: se guardan en mayúsculas como el resto del sistema.
    use UppercasesValidatedText;

    public function authorize(): bool
    {
        return $this->user()?->can('nomina.parametros') ?? false;
    }

    /**
     * Vigencia que se está editando (null en el alta).
     *
     * La reutiliza `UpdateParametroNominaRequest` para no chocar con su propia fila.
     */
    protected function parametroEnEdicion(): ?Parametro
    {
        $parametro = $this->route('parametro');

        return $parametro instanceof Parametro ? $parametro : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $ignorarId = $this->parametroEnEdicion()?->id;

        return [
            'vigente_desde' => [
                'required',
                'date',
                // whereDate compara solo el día: MySQL guarda DATE y SQLite TEXT con hora.
                function (string $attribute, mixed $value, Closure $fail) use ($ignorarId): void {
                    $duplicada = Parametro::query()
                        ->whereDate('vigente_desde', (string) $value)
                        ->when($ignorarId, fn ($query) => $query->whereKeyNot($ignorarId))
                        ->exists();

                    if ($duplicada) {
                        $fail('Ya existe una vigencia de parámetros con esa fecha.');
                    }
                },
            ],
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
