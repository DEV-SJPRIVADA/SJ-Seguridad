<?php

namespace App\Http\Requests\GestionHumana\ReportesNovedades;

use App\Services\Access\ReportesNovedadesAccessService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Chequeo en vivo de cruces entre novedades antes de confirmar un alta.
 *
 * `retiros` no es origen válido: el alta de retiro no pide confirmación porque
 * ese flujo ya se valida desde Desvinculaciones.
 */
class CheckNovedadOverlapRequest extends FormRequest
{
    /** Hojas que pueden originar el chequeo. */
    public const ORIGIN_SHEETS = ['vacaciones', 'incapacidades', 'permisos'];

    public function authorize(): bool
    {
        $user = $this->user();
        $sheet = (string) $this->input('sheet', '');

        return $user !== null
            && in_array($sheet, self::ORIGIN_SHEETS, true)
            && app(ReportesNovedadesAccessService::class)->canEdit($user, $sheet);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sheet' => ['required', 'string', Rule::in(self::ORIGIN_SHEETS)],
            'document_number' => ['required', 'string', 'max:50'],
            'fecha_inicio' => ['required', 'date'],
            'fecha_fin' => ['nullable', 'date'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'sheet' => trim((string) $this->input('sheet')),
            'document_number' => trim((string) $this->input('document_number')),
            'fecha_inicio' => trim((string) $this->input('fecha_inicio')),
            'fecha_fin' => trim((string) $this->input('fecha_fin')) ?: null,
        ]);
    }
}
