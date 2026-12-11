<?php

namespace App\Services\GestionHumana;

use App\Models\EmployeeFichaProfile;
use App\Models\ReportesNovedadesPermiso;
use App\Support\ImportFailureRow;
use App\Support\SpreadsheetCellReader;
use App\Support\UppercaseFormText;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Carga masiva de la hoja Permisos (MT-GH-04) desde Excel.
 *
 * Reglas de negocio acordadas:
 * - Append: solo inserta registros nuevos; nunca actualiza ni borra existentes.
 * - Duplicado (cédula + fecha inicio + novedad ya registrados) → la fila se omite
 *   y se reporta como duplicada, sin tocar el registro existente.
 * - Cruces con Vacaciones / Incapacidades / Retiros → se devuelven como aviso y el
 *   controlador exige la confirmación explícita del usuario antes de persistir.
 * - Los textos libres se guardan en MAYÚSCULAS UTF-8 (regla del proyecto).
 */
class ReportesNovedadesPermisosImportService
{
    /**
     * Lee y valida el archivo sin persistir nada.
     *
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     failures: list<array<string, mixed>>,
     *     empty_rows: int,
     *     duplicates: int
     * }
     */
    public function preview(string $path): array
    {
        return $this->parse($path);
    }

    /**
     * Inserta las filas válidas del archivo.
     *
     * Cada fila puede traer `conflicts` (cruces ya confirmados por el usuario) para
     * que el controlador las deje auditadas. Los duplicados que aparecieron entre la
     * previsualización y la confirmación se omiten aquí, no se actualizan.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{
     *     created: list<array{model: ReportesNovedadesPermiso, row: array<string, mixed>}>,
     *     imported: int,
     *     duplicates: int,
     *     failures: list<array<string, mixed>>,
     *     errors: list<string>
     * }
     */
    public function commit(array $rows, ?int $userId = null): array
    {
        /** @var list<array{model: ReportesNovedadesPermiso, row: array<string, mixed>}> $created */
        $created = [];
        /** @var list<array<string, mixed>> $failures */
        $failures = [];
        $duplicates = 0;

        if ($rows !== []) {
            DB::transaction(function () use ($rows, $userId, &$created, &$failures, &$duplicates): void {
                foreach ($rows as $row) {
                    if ($this->existsDuplicate($row)) {
                        $duplicates++;
                        $failures[] = ImportFailureRow::make(
                            (int) ($row['row'] ?? 0),
                            (string) $row['document_number'],
                            'Cédula',
                            ImportFailureRow::SEVERITY_DUPLICATE,
                            'Ya existe un registro de permisos con esa cédula, fecha inicio y novedad.',
                            is_array($row['raw'] ?? null) ? $row['raw'] : [],
                        );

                        continue;
                    }

                    $model = ReportesNovedadesPermiso::query()->create([
                        'document_number' => $row['document_number'],
                        'employee_name' => $row['employee_name'],
                        'tipo' => $row['tipo'],
                        'cargo' => $row['cargo'],
                        'novedad' => $row['novedad'],
                        'dias_novedad' => $row['dias_novedad'],
                        'fecha_inicio' => $row['fecha_inicio'],
                        'fecha_fin' => $row['fecha_fin'],
                        'marca_gh' => $row['marca_gh'],
                        'created_by' => $userId,
                        'updated_by' => $userId,
                    ]);

                    $created[] = ['model' => $model, 'row' => $row];
                }
            });
        }

        $errors = array_map(
            static fn (array $failure): string => ImportFailureRow::message($failure),
            $failures,
        );

        return [
            'created' => $created,
            'imported' => count($created),
            'duplicates' => $duplicates,
            'failures' => $failures,
            'errors' => $errors,
        ];
    }

    /**
     * Encabezados (fila 1) → claves internas, tolerando tildes y mayúsculas.
     *
     * @return array{rows: list<array<string, mixed>>, failures: list<array<string, mixed>>, empty_rows: int, duplicates: int}
     */
    private function parse(string $path): array
    {
        if (! is_readable($path)) {
            throw new \InvalidArgumentException('No se puede leer el archivo: '.$path);
        }

        @set_time_limit((int) config('reportes_novedades.permisos_import.time_limit', 300));

        $maxRows = max(1, (int) config('reportes_novedades.permisos_import.max_rows', 1000));

        $spreadsheet = IOFactory::load($path);
        // Siempre la primera hoja: el archivo puede traer hojas de ayuda adicionales.
        $sheet = $spreadsheet->getSheet(0);
        $columns = $this->resolveColumns($this->readHeaders($sheet));

        $maxRow = (int) $sheet->getHighestDataRow();
        $dataRowCount = max(0, $maxRow - 1);

        if ($dataRowCount > $maxRows) {
            throw new \RuntimeException(
                "El archivo tiene demasiadas filas de datos ({$dataRowCount}). El máximo permitido es {$maxRows}."
            );
        }

        $catalog = $this->novedadCatalog();
        $rows = [];
        $failures = [];
        $emptyRows = 0;
        $duplicates = 0;
        /** @var array<string, true> $seenInFile */
        $seenInFile = [];

        for ($row = 2; $row <= $maxRow; $row++) {
            $data = $this->readRow($sheet, $row, $columns);

            if ($this->rowIsEmpty($data)) {
                $emptyRows++;

                continue;
            }

            $documentNumber = trim((string) ($data['document_number'] ?? ''));

            try {
                $payload = $this->mapRow($data, $catalog);

                // Duplicado dentro del mismo archivo: se omite para no duplicar un error de digitación.
                $signature = $payload['document_number'].'|'.$payload['fecha_inicio'].'|'.$payload['novedad'];
                if (isset($seenInFile[$signature])) {
                    $duplicates++;
                    $failures[] = ImportFailureRow::make(
                        $row,
                        $payload['document_number'],
                        'Cédula',
                        ImportFailureRow::SEVERITY_DUPLICATE,
                        'Duplicada en el archivo: misma cédula, fecha inicio y novedad en otra fila.',
                        $data,
                    );

                    continue;
                }

                // Duplicado contra la base: no se actualiza nada, la fila se omite y se reporta.
                if ($this->existsDuplicate($payload)) {
                    $duplicates++;
                    $failures[] = ImportFailureRow::make(
                        $row,
                        $payload['document_number'],
                        'Cédula',
                        ImportFailureRow::SEVERITY_DUPLICATE,
                        'Ya existe un registro de permisos con esa cédula, fecha inicio y novedad.',
                        $data,
                    );

                    continue;
                }

                $seenInFile[$signature] = true;
                $payload['row'] = $row;
                $payload['raw'] = $data;
                $rows[] = $payload;
            } catch (\Throwable $e) {
                $failures[] = ImportFailureRow::make(
                    $row,
                    $documentNumber !== '' ? $documentNumber : null,
                    'Cédula',
                    ImportFailureRow::SEVERITY_ERROR,
                    $e->getMessage(),
                    $data,
                );
            }
        }

        return [
            'rows' => $rows,
            'failures' => $failures,
            'empty_rows' => $emptyRows,
            'duplicates' => $duplicates,
        ];
    }

    /**
     * Valida y normaliza una fila del Excel.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $catalog
     * @return array<string, mixed>
     */
    private function mapRow(array $data, array $catalog): array
    {
        $documentNumber = trim((string) ($data['document_number'] ?? ''));
        if ($documentNumber === '') {
            throw new \InvalidArgumentException('La cédula es obligatoria.');
        }

        $fechaInicio = $this->parseDate($data['fecha_inicio'] ?? null);
        if ($fechaInicio === null) {
            throw new \InvalidArgumentException('La fecha inicio es obligatoria o no tiene un formato válido.');
        }

        $fechaFinRaw = $data['fecha_fin'] ?? null;
        $fechaFin = $this->parseDate($fechaFinRaw);
        if ($fechaFin === null) {
            $fechaFin = $fechaInicio;
        }

        if ($fechaFin < $fechaInicio) {
            throw new \InvalidArgumentException('La fecha fin debe ser igual o posterior a la fecha inicio.');
        }

        $novedadRaw = trim((string) ($data['novedad'] ?? ''));
        if ($novedadRaw === '') {
            throw new \InvalidArgumentException('La novedad es obligatoria.');
        }

        $novedad = $catalog[$this->normalizeKey($novedadRaw)] ?? null;
        if ($novedad === null) {
            throw new \InvalidArgumentException(
                "Novedad no válida para Permisos: {$novedadRaw}. Valores permitidos: ".implode(', ', array_unique($catalog)).'.'
            );
        }

        $dias = $this->parseDias($data['dias_novedad'] ?? null);
        if ($dias === null) {
            $dias = $this->daysBetween($fechaInicio, $fechaFin);
        }

        if ($dias < 0 || $dias > 65535) {
            throw new \InvalidArgumentException('Los días deben estar entre 0 y 65535.');
        }

        $employeeName = trim((string) ($data['employee_name'] ?? ''));

        // Sin nombre en el archivo se intenta resolver desde Ficha empleados.
        if ($employeeName === '') {
            $employeeName = (string) EmployeeFichaProfile::query()
                ->where('document_number', $documentNumber)
                ->value('full_name');
        }

        if (trim($employeeName) === '') {
            throw new \InvalidArgumentException(
                'El nombre es obligatorio cuando la cédula no existe en Ficha empleados.'
            );
        }

        $payload = UppercaseFormText::apply([
            'document_number' => $documentNumber,
            'employee_name' => $employeeName,
            'tipo' => $this->nullableString($data['tipo'] ?? null),
            'cargo' => $this->nullableString($data['cargo'] ?? null),
            'novedad' => $novedad,
        ]);

        return [
            ...$payload,
            'dias_novedad' => $dias,
            'fecha_inicio' => $fechaInicio,
            'fecha_fin' => $fechaFin,
            'marca_gh' => $this->parseBool($data['marca_gh'] ?? null),
        ];
    }

    /**
     * ¿Ya existe el registro con la misma cédula, fecha inicio y novedad?
     *
     * Se consulta justo antes de insertar para no perder duplicados que se
     * agregaron entre la previsualización y la confirmación.
     *
     * @param  array<string, mixed>  $payload
     */
    private function existsDuplicate(array $payload): bool
    {
        return ReportesNovedadesPermiso::query()
            ->where('document_number', $payload['document_number'])
            ->whereDate('fecha_inicio', $payload['fecha_inicio'])
            ->where('novedad', $payload['novedad'])
            ->exists();
    }

    /**
     * @return array<string, string> clave normalizada => valor canónico del catálogo
     */
    private function novedadCatalog(): array
    {
        $catalog = [];

        foreach ((array) config('reportes_novedades.catalogos.permisos_novedad', []) as $value) {
            $catalog[$this->normalizeKey((string) $value)] = (string) $value;
        }

        return $catalog;
    }

    /**
     * @return array<string, int> clave interna => índice de columna (1..n)
     */
    private function readHeaders(Worksheet $sheet): array
    {
        $headers = [];
        $maxCol = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        for ($col = 1; $col <= $maxCol; $col++) {
            $label = $this->normalizeKey(SpreadsheetCellReader::stringValue($sheet, $col, 1));
            if ($label !== '') {
                $headers[$label] = $col;
            }
        }

        return $headers;
    }

    /**
     * Mapea las claves del config a columnas del archivo y exige las obligatorias.
     *
     * @param  array<string, int>  $headers
     * @return array<string, int>
     */
    private function resolveColumns(array $headers): array
    {
        if ($headers === []) {
            throw new \RuntimeException('El archivo no tiene encabezados válidos en la fila 1.');
        }

        /** @var array<string, string> $labels */
        $labels = config('reportes_novedades.permisos_import.columns', []);
        /** @var list<string> $required */
        $required = config('reportes_novedades.permisos_import.required_columns', []);
        $columns = [];
        $missing = [];

        foreach ($labels as $key => $label) {
            $normalized = $this->normalizeKey($label);

            if (isset($headers[$normalized])) {
                $columns[$key] = $headers[$normalized];
            } elseif (in_array($key, $required, true)) {
                $missing[] = $label;
            }
        }

        if ($missing !== []) {
            throw new \RuntimeException(
                'Faltan columnas obligatorias en la fila 1: '.implode(', ', $missing).'.'
            );
        }

        return $columns;
    }

    /**
     * @param  array<string, int>  $columns
     * @return array<string, mixed>
     */
    private function readRow(Worksheet $sheet, int $row, array $columns): array
    {
        $data = [];

        foreach (array_keys(config('reportes_novedades.permisos_import.columns', [])) as $key) {
            $col = $columns[$key] ?? null;
            $data[$key] = $col !== null ? SpreadsheetCellReader::value($sheet, $col, $row) : null;
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function rowIsEmpty(array $data): bool
    {
        foreach ($data as $value) {
            if (trim((string) ($value ?? '')) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Encabezados con «*» (marcador de obligatoria en la plantilla) y tildes fuera.
     */
    private function normalizeKey(string $value): string
    {
        $value = Str::ascii(trim($value));
        $value = str_replace('*', '', $value);
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;

        return mb_strtoupper(trim($value));
    }

    private function nullableString(mixed $value): ?string
    {
        $string = trim((string) ($value ?? ''));

        return $string === '' ? null : $string;
    }

    private function parseBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $string = $this->normalizeKey((string) ($value ?? ''));

        return in_array($string, ['1', 'SI', 'SÍ', 'S', 'X', 'TRUE', 'VERDADERO'], true);
    }

    private function parseDias(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (int) round((float) $value);
        }

        $string = trim((string) $value);

        return is_numeric($string) ? (int) round((float) $string) : null;
    }

    /**
     * Días inclusivos entre dos fechas (un permiso de un día cuenta 1).
     */
    private function daysBetween(string $fechaInicio, string $fechaFin): int
    {
        return (int) Carbon::parse($fechaInicio)->diffInDays(Carbon::parse($fechaFin)) + 1;
    }

    private function parseDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            try {
                return Carbon::instance(Date::excelToDateTimeObject((float) $value))->toDateString();
            } catch (\Throwable) {
                return null;
            }
        }

        $string = trim((string) $value);
        if ($string === '') {
            return null;
        }

        // Fechas escritas como dd/mm/aaaa (uso habitual en Excel en Colombia).
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{2,4})$/', $string, $matches) === 1) {
            $day = (int) $matches[1];
            $month = (int) $matches[2];
            $year = (int) $matches[3];
            $year += $year < 100 ? 2000 : 0;

            if (checkdate($month, $day, $year)) {
                return Carbon::create($year, $month, $day)->toDateString();
            }

            return null;
        }

        try {
            return Carbon::parse($string)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
