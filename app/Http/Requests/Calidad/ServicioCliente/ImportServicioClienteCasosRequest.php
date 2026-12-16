<?php

namespace App\Http\Requests\Calidad\ServicioCliente;

use App\Services\Access\ServicioClienteAccessService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Carga del archivo Excel para la alta masiva de casos FO-GI-22.
 */
class ImportServicioClienteCasosRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && app(ServicioClienteAccessService::class)->canImportFoGi22($user);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'import_file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:20480'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'import_file.required' => 'Seleccione el archivo a importar.',
            'import_file.mimes' => 'El archivo debe ser Excel (.xlsx, .xls) o CSV.',
            'import_file.max' => 'El archivo no puede superar 20 MB.',
        ];
    }
}
