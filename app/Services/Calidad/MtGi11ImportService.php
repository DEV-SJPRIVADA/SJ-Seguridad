<?php

namespace App\Services\Calidad;

use App\Exports\MtGi11ImportTemplateExport;
use App\Models\Calidad\MtGi11CargoResponsable;
use App\Models\Calidad\MtGi11Catalog;
use App\Models\Calidad\MtGi11Estado;
use App\Models\Calidad\MtGi11Proceso;
use App\Models\Calidad\MtGi11Solicitud;
use App\Models\Calidad\MtGi11TipoDocumento;
use App\Models\Calidad\MtGi11TipoSolicitud;
use App\Models\User;
use App\Services\Access\MtGi11AccessService;
use App\Support\ImportFailureRow;
use App\Support\UppercaseFormText;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Carga masiva de solicitudes MT-GI-11 desde Excel/CSV (alta o actualización).
 *
 * Reglas acordadas:
 * - Si la fila trae `id` válido y el usuario puede gestionarla, se actualiza.
 * - Si no hay `id`, se busca por consecutivo + versión actualizada + tipo de
 *   solicitud + nombre del documento (en el alcance del usuario). Si hay
 *   varias coincidencias se actualiza la de mayor `id`.
 * - Sin coincidencia se crea. El consecutivo NO es único: versiones distintas
 *   del mismo documento pueden repetirlo.
 * - Sin `view_all` solo se actualizan solicitudes propias.
 * - Los catálogos se resuelven por nombre (sin distinguir mayúsculas).
 * - Las filas con error se reportan y no se guardan; el resto se importa.
 * - Todo texto libre se normaliza a MAYÚSCULAS antes de persistir.
 */
final class MtGi11ImportService
{
    public function __construct(
        private readonly MtGi11AccessService $access,
    ) {}

    /**
     * @return array{
     *     imported: int,
     *     updated: int,
     *     skipped: int,
     *     empty_rows: int,
     *     errors: list<string>,
     *     failures: list<array<string, mixed>>
     * }
     */
    public function import(string $path, User $user): array
    {
        if (! is_readable($path)) {
            throw new \InvalidArgumentException('No se puede leer el archivo: '.$path);
        }

        $stats = [
            'imported' => 0,
            'updated' => 0,
            'skipped' => 0,
            'empty_rows' => 0,
            'errors' => [],
            'failures' => [],
        ];

        $spreadsheet = IOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();
        $headers = $this->readHeaders($sheet);

        if ($headers === []) {
            throw new \RuntimeException('El archivo no tiene encabezados válidos en la fila 1.');
        }

        $required = ['proceso', 'consecutivo', 'tipo_documento', 'nombre_documento', 'tipo_solicitud', 'justificacion', 'responsable_proceso', 'cargo_responsable', 'estado'];

        foreach ($required as $key) {
            if (! array_key_exists($key, $headers)) {
                throw new \RuntimeException("Falta la columna obligatoria \"{$key}\" en la fila 1.");
            }
        }

        $lookups = $this->buildLookups();
        $estadoDefault = $this->estadoIdByCode('PENDIENTE', $lookups);
        $maxRows = (int) config('mt_gi_11.import.max_rows', 5000);
        $highestRow = min((int) $sheet->getHighestDataRow(), $maxRows + 3);

        // La plantilla trae etiquetas en la fila 2; si el archivo no las tiene,
        // los datos empiezan directamente en la fila 2.
        $startRow = $this->isLabelRow($sheet, $headers, 2) ? 3 : 2;

        for ($rowNumber = $startRow; $rowNumber <= $highestRow; $rowNumber++) {
            $raw = $this->readRow($sheet, $headers, $rowNumber);

            if ($this->isEmptyRow($raw)) {
                $stats['empty_rows']++;

                continue;
            }

            try {
                $updated = $this->importRow($raw, $lookups, $estadoDefault, $user);
                if ($updated) {
                    $stats['updated']++;
                } else {
                    $stats['imported']++;
                }
            } catch (\Throwable $exception) {
                $failure = ImportFailureRow::make(
                    $rowNumber,
                    (string) ($raw['consecutivo'] ?? ''),
                    'Consecutivo',
                    ImportFailureRow::SEVERITY_ERROR,
                    $exception->getMessage(),
                    $raw,
                );

                $stats['failures'][] = $failure;
                $stats['errors'][] = ImportFailureRow::message($failure);
                $stats['skipped']++;
            }
        }

        return $stats;
    }

    /**
     * @return array<string, int>
     */
    private function readHeaders(Worksheet $sheet): array
    {
        $headers = [];
        $highestColumn = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        for ($col = 1; $col <= $highestColumn; $col++) {
            $value = trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($col).'1')->getValue());

            if ($value !== '') {
                $headers[mb_strtolower($value)] = $col;
            }
        }

        return $headers;
    }

    /**
     * Detecta la fila de etiquetas de la plantilla (fila 2) para no importarla
     * como si fueran datos.
     *
     * @param  array<string, int>  $headers
     */
    private function isLabelRow(Worksheet $sheet, array $headers, int $rowNumber): bool
    {
        $labels = array_map('mb_strtolower', array_values(MtGi11ImportTemplateExport::columns()));
        $matches = 0;
        $filled = 0;

        foreach ($headers as $key => $col) {
            $value = trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($col).$rowNumber)->getValue());

            if ($value === '') {
                continue;
            }

            $filled++;
            if (in_array(mb_strtolower($value), $labels, true)) {
                $matches++;
            }
        }

        // Etiquetas conocidas en su mayoría y sin fecha válida: es la fila guía.
        return $filled > 0 && $matches >= max(1, (int) floor($filled * 0.5));
    }

    /**
     * @param  array<string, int>  $headers
     * @return array<string, string>
     */
    private function readRow(Worksheet $sheet, array $headers, int $rowNumber): array
    {
        $row = [];

        foreach ($headers as $key => $col) {
            $cell = $sheet->getCell(Coordinate::stringFromColumnIndex($col).$rowNumber);
            $value = $cell->getValue();

            if ($value instanceof \DateTimeInterface) {
                $row[$key] = $value->format('Y-m-d');

                continue;
            }

            // Fechas capturadas como número de serie de Excel.
            if (in_array($key, ['fecha_solicitud', 'fecha_estandarizacion'], true) && is_numeric($value)) {
                $row[$key] = ExcelDate::excelToDateTimeObject((float) $value)->format('Y-m-d');

                continue;
            }

            $row[$key] = trim((string) $value);
        }

        return $row;
    }

    /**
     * @param  array<string, string>  $row
     */
    private function isEmptyRow(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, string>  $row
     * @param  array<string, array<string, int>>  $lookups
     *
     * @throws \InvalidArgumentException
     */
    private function importRow(array $row, array $lookups, ?int $estadoDefault, User $user): bool
    {
        $fechaEnArchivo = $this->parseDate($row['fecha_solicitud'] ?? '');
        $fechaSolicitud = $fechaEnArchivo ?? now()->toDateString();

        $consecutivo = trim((string) ($row['consecutivo'] ?? ''));
        if ($consecutivo === '') {
            throw new \InvalidArgumentException('El consecutivo es obligatorio.');
        }

        $procesoId = $this->lookupId($lookups['procesos'], $row['proceso'] ?? '', 'Proceso');
        $tipoDocumentoId = $this->lookupId($lookups['tipos_documento'], $row['tipo_documento'] ?? '', 'Tipo de documento');
        $tipoSolicitudId = $this->lookupId($lookups['tipos_solicitud'], $row['tipo_solicitud'] ?? '', 'Tipo de solicitud');
        $cargoId = $this->lookupId($lookups['cargos_responsable'], $row['cargo_responsable'] ?? '', 'Cargo del responsable');

        $estadoRaw = trim((string) ($row['estado'] ?? ''));
        $estadoId = $estadoRaw === ''
            ? $estadoDefault
            : $this->lookupId($lookups['estados'], $estadoRaw, 'Estado');

        if ($estadoId === null) {
            throw new \InvalidArgumentException('No hay estado PENDIENTE en el catálogo; indique el estado en la fila.');
        }

        // Con estado GESTIONADO la solicitud queda cerrada: la misma regla del
        // formulario exige también los campos de Estandarización.
        if (MtGi11Estado::isGestionadoId($estadoId)) {
            $this->assertGestionadoCompleto($row);
        }

        $nombreDocumento = trim((string) ($row['nombre_documento'] ?? ''));
        if ($nombreDocumento === '') {
            throw new \InvalidArgumentException('El nombre del documento es obligatorio.');
        }

        $justificacion = trim((string) ($row['justificacion'] ?? ''));
        if ($justificacion === '') {
            throw new \InvalidArgumentException('La justificación es obligatoria.');
        }

        if (mb_strlen($justificacion) > 2000) {
            throw new \InvalidArgumentException('La justificación supera 2000 caracteres.');
        }

        $responsable = trim((string) ($row['responsable_proceso'] ?? ''));
        if ($responsable === '') {
            throw new \InvalidArgumentException('El responsable del proceso es obligatorio.');
        }

        $fechaEstandarizacion = $this->parseDate($row['fecha_estandarizacion'] ?? '');
        if ($fechaEstandarizacion !== null && $fechaEstandarizacion < $fechaSolicitud) {
            throw new \InvalidArgumentException('La fecha de estandarización es anterior a la fecha de solicitud.');
        }

        $versionActualizada = null;
        $versionRaw = trim((string) ($row['version_actualizada'] ?? ''));
        if ($versionRaw !== '') {
            if (! is_numeric($versionRaw) || (int) $versionRaw < 0) {
                throw new \InvalidArgumentException('La versión actualizada debe ser un número entero.');
            }
            $versionActualizada = (int) $versionRaw;
        }

        $payload = UppercaseFormText::apply([
            'fecha_solicitud' => $fechaSolicitud,
            'proceso_id' => $procesoId,
            'consecutivo' => $consecutivo,
            'tipo_documento_id' => $tipoDocumentoId,
            'nombre_documento' => $nombreDocumento,
            'tipo_solicitud_id' => $tipoSolicitudId,
            'codigo_actual' => trim((string) ($row['codigo_actual'] ?? '')) ?: null,
            'version_actual' => trim((string) ($row['version_actual'] ?? '')) ?: null,
            'justificacion' => $justificacion,
            'responsable_proceso' => $responsable,
            'cargo_responsable_id' => $cargoId,
            'codigo_estandarizacion' => trim((string) ($row['codigo_estandarizacion'] ?? '')) ?: null,
            'fecha_estandarizacion' => $fechaEstandarizacion,
            'version_actualizada' => $versionActualizada,
            'estado_id' => $estadoId,
        ]);

        $existing = $this->resolveExisting($row, $payload, $user);

        DB::transaction(function () use ($payload, $user, $existing, $fechaEnArchivo): void {
            if ($existing !== null) {
                // En actualización, si el Excel no trae fecha se conserva la original.
                if ($fechaEnArchivo === null) {
                    unset($payload['fecha_solicitud']);
                }

                $existing->fill($payload + [
                    'updated_by' => (int) $user->id,
                ])->save();

                return;
            }

            MtGi11Solicitud::query()->create($payload + [
                'created_by' => (int) $user->id,
                'updated_by' => (int) $user->id,
            ]);
        });

        return $existing !== null;
    }

    /**
     * Localiza la solicitud a actualizar: primero por `id`, si no por la llave
     * de negocio en el alcance del usuario (la más reciente si hay varias).
     *
     * @param  array<string, string>  $row
     * @param  array<string, mixed>  $payload
     */
    private function resolveExisting(array $row, array $payload, User $user): ?MtGi11Solicitud
    {
        $id = $this->parseOptionalId((string) ($row['id'] ?? ''));

        if ($id !== null) {
            $existing = MtGi11Solicitud::query()->find($id);

            if ($existing === null) {
                throw new \InvalidArgumentException("No existe una solicitud con ID {$id}.");
            }

            if (! $this->access->canManageSolicitud($user, (int) $existing->created_by)) {
                throw new \InvalidArgumentException("No puedes actualizar la solicitud ID {$id}: pertenece a otro usuario.");
            }

            return $existing;
        }

        $query = MtGi11Solicitud::query()
            ->visibleTo((int) $user->id, $this->access->canViewAll($user))
            ->where('consecutivo', (string) $payload['consecutivo'])
            ->where('tipo_solicitud_id', (int) $payload['tipo_solicitud_id'])
            ->where('nombre_documento', (string) $payload['nombre_documento']);

        $version = $payload['version_actualizada'] ?? null;
        if ($version === null) {
            $query->whereNull('version_actualizada');
        } else {
            $query->where('version_actualizada', (int) $version);
        }

        return $query->orderByDesc('id')->first();
    }

    /**
     * @throws \InvalidArgumentException
     */
    private function parseOptionalId(string $raw): ?int
    {
        $raw = trim($raw);

        if ($raw === '') {
            return null;
        }

        $esEntero = preg_match('/^\d+$/', $raw) === 1
            || (is_numeric($raw) && (int) $raw == (float) $raw && (int) $raw > 0);

        if (! $esEntero) {
            throw new \InvalidArgumentException('El ID debe ser un número entero positivo.');
        }

        $id = (int) $raw;

        if ($id <= 0) {
            throw new \InvalidArgumentException('El ID debe ser un número entero positivo.');
        }

        return $id;
    }

    /**
     * Mapas nombre-normalizado => id para resolver catálogos por texto.
     *
     * @return array<string, array<string, int>>
     */
    private function buildLookups(): array
    {
        return [
            'procesos' => $this->nameMap(MtGi11Proceso::class),
            'tipos_documento' => $this->nameMap(MtGi11TipoDocumento::class),
            'tipos_solicitud' => $this->nameMap(MtGi11TipoSolicitud::class),
            'cargos_responsable' => $this->nameMap(MtGi11CargoResponsable::class),
            'estados' => $this->nameMap(MtGi11Estado::class),
        ];
    }

    /**
     * @param  class-string<MtGi11Catalog>  $class
     * @return array<string, int>
     */
    private function nameMap(string $class): array
    {
        return $class::query()
            ->get(['id', 'name'])
            ->mapWithKeys(fn ($item): array => [$this->normalize((string) $item->name) => (int) $item->id])
            ->all();
    }

    /**
     * @param  array<string, int>  $map
     *
     * @throws \InvalidArgumentException
     */
    private function lookupId(array $map, string $raw, string $label): int
    {
        $key = $this->normalize($raw);

        if ($key === '' || ! isset($map[$key])) {
            throw new \InvalidArgumentException(trim($label) === '' ? 'Valor de catálogo inválido.' : "{$label} no existe en el catálogo: \"{$raw}\".");
        }

        return $map[$key];
    }

    /**
     * @param  array<string, array<string, int>>  $lookups
     */
    private function estadoIdByCode(string $code, array $lookups): ?int
    {
        $estado = MtGi11Estado::query()->where('code', $code)->value('id');

        return $estado !== null ? (int) $estado : null;
    }

    private function normalize(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? $value;

        return mb_strtoupper($value, 'UTF-8');
    }

    /**
     * Con estado GESTIONADO todos los campos de la solicitud son obligatorios:
     * en el import se valida antes de crear la fila para no guardarla a medias.
     *
     * @param  array<string, string>  $row
     */
    private function assertGestionadoCompleto(array $row): void
    {
        $required = [
            'consecutivo' => 'El consecutivo',
            'codigo_actual' => 'El código actual',
            'version_actual' => 'La versión actual',
            'codigo_estandarizacion' => 'El código de estandarización',
            'fecha_estandarizacion' => 'La fecha de estandarización',
            'version_actualizada' => 'La versión actualizada',
        ];

        $faltantes = [];

        foreach ($required as $key => $label) {
            if (trim((string) ($row[$key] ?? '')) === '') {
                $faltantes[] = $label;
            }
        }

        if ($faltantes !== []) {
            throw new \InvalidArgumentException(
                'Con estado GESTIONADO son obligatorios: '.implode(', ', $faltantes).'.'
            );
        }
    }

    private function parseDate(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
