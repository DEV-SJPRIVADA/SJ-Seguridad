<?php

namespace App\Http\Requests\GestionHumana\ReportesNovedades;

use App\Services\Access\ReportesNovedadesAccessService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Carga masiva de la hoja Permisos (Excel .xlsx).
 *
 * Usa `extensions` y no `mimes`: en Windows un .xlsx real llega a menudo como
 * application/octet-stream y la regla mimes lo rechaza.
 */
class ImportPermisosRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && app(ReportesNovedadesAccessService::class)->canEdit($user, 'permisos');
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $maxKb = (int) config('reportes_novedades.permisos_import.max_kilobytes', 10240);

        return [
            'import_file' => ['required', 'file', 'extensions:xlsx', 'max:'.$maxKb],
            // Confirmación de cruces detectados: solo se envía cuando el usuario aprobó.
            'novedad_conflict_ack' => ['sometimes', 'nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $maxMb = (int) config('reportes_novedades.permisos_import.max_kilobytes', 10240) / 1024;

        return [
            'import_file.required' => 'Seleccione un archivo Excel.',
            'import_file.file' => 'Seleccione un archivo Excel válido.',
            'import_file.extensions' => 'El archivo debe ser Excel (.xlsx).',
            'import_file.max' => 'El archivo no debe superar '.$maxMb.' MB.',
            'import_file.uploaded' => 'No se pudo subir el archivo. Suele deberse al límite de PHP (upload_max_filesize / post_max_size).',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'import_file' => 'archivo Excel',
        ];
    }

    public function acknowledged(): bool
    {
        return $this->boolean('novedad_conflict_ack');
    }
}
