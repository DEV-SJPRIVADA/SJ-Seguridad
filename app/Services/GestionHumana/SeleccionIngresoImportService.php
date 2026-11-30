<?php

namespace App\Services\GestionHumana;

use App\Models\CommercialClient;
use App\Models\PayrollCatalogItem;
use App\Models\RequisitionUniform;
use App\Models\SeleccionIngreso;
use App\Models\User;
use App\Support\ImportFailureRow;
use App\Support\SpreadsheetCellReader;
use App\Support\UppercaseFormText;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReader;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Carga masiva de ingresos en modo append: valida todas las filas, inserta solo las
 * válidas y nunca elimina ni actualiza registros existentes.
 *
 * Resolución de valores:
 * - Ciudad, cargo, estado, RH y jefe operativo: catálogos de Selección; si el valor
 *   del archivo no existe se crea (mismo criterio que Cliente interno).
 * - Cliente y tipo de dotación: deben existir previamente (viven en Comercial y
 *   Requisiciones, no se crean desde Selección).
 */
class SeleccionIngresoImportService
{
    private const MESES_ES = [
        'enero' => 1,
        'febrero' => 2,
        'marzo' => 3,
        'abril' => 4,
        'mayo' => 5,
        'junio' => 6,
        'julio' => 7,
        'agosto' => 8,
        'septiembre' => 9,
        'setiembre' => 9,
        'octubre' => 10,
        'noviembre' => 11,
        'diciembre' => 12,
    ];

    public function __construct(
        private readonly SeleccionCatalogService $catalogService,
        private readonly SeleccionAuditLogService $auditLogService,
    ) {}

    /**
     * @return array{
     *     imported: int,
     *     empty_rows: int,
     *     failures: list<array<string, mixed>>,
     *     errors: list<string>,
     *     catalogos_created: int
     * }
     */
    public function import(string $path, ?int $userId = null): array
    {
        if (! is_readable($path)) {
            throw new \InvalidArgumentException('No se puede leer el archivo: '.$path);
        }

        @ini_set('memory_limit', (string) config('seleccion.ingreso_import.memory_limit', '512M'));
        @set_time_limit((int) config('seleccion.ingreso_import.time_limit', 300));

        $chunkSize = max(1, (int) config('seleccion.ingreso_import.chunk_size', 200));
        $maxRows = max(1, (int) config('seleccion.ingreso_import.max_rows', 5000));

        $spreadsheet = $this->loadSpreadsheet($path);
        $sheet = $spreadsheet->getActiveSheet();
        $headers = $this->readHeaders($sheet);
        $columns = $this->resolveColumns($headers);

        $maxRow = (int) $sheet->getHighestDataRow();
        $dataRowCount = max(0, $maxRow - 1);

        if ($dataRowCount > $maxRows) {
            $this->releaseSpreadsheet($spreadsheet);

            throw new \RuntimeException(
                "El archivo tiene demasiadas filas de datos ({$dataRowCount}). El máximo permitido es {$maxRows}."
            );
        }

        $responsables = $this->responsableLookup();
        $estadoLookup = $this->buildCatalogLookup('ingreso_estado');
        $cityLookup = $this->buildCatalogLookup('city');
        $positionLookup = $this->buildCatalogLookup('position');
        $bloodLookup = $this->buildCatalogLookup('blood_type');
        $jefeLookup = $this->buildCatalogLookup('jefe_operativo');
        $catalogsCreated = 0;

        $rows = [];
        $emptyRows = 0;
        /** @var list<array<string, mixed>> $failures */
        $failures = [];

        for ($row = 2; $row <= $maxRow; $row++) {
            $data = $this->readRow($sheet, $row, $columns);

            if ($this->rowIsEmpty($data)) {
                $emptyRows++;

                continue;
            }

            // Cédula como texto: el número de fila del Excel es la referencia útil del reporte.
            $identifier = trim((string) ($data['document_number'] ?? ''));

            try {
                $payload = $this->mapValidatedRow(
                    $data,
                    $responsables,
                    $estadoLookup,
                    $cityLookup,
                    $positionLookup,
                    $bloodLookup,
                    $jefeLookup,
                    $catalogsCreated,
                    (int) $userId,
                );

                // Append: una cédula repetida en el archivo se inserta igual (la tabla lo permite).
                $rows[] = $payload;
            } catch (\Throwable $e) {
                $failures[] = ImportFailureRow::make(
                    $row,
                    $identifier !== '' ? $identifier : null,
                    'Cédula',
                    ImportFailureRow::SEVERITY_ERROR,
                    $e->getMessage(),
                    $data,
                );
            }
        }

        $this->releaseSpreadsheet($spreadsheet);

        if ($rows === [] && $failures === []) {
            throw new \RuntimeException(
                'El archivo no contiene filas de datos. No se registró ningún ingreso.'
            );
        }

        // Solo se insertan las filas válidas: un archivo con errores no bloquea el resto.
        $imported = 0;
        $now = now();

        if ($rows !== []) {
            DB::transaction(function () use ($rows, $now, $userId, $chunkSize, &$imported): void {
                foreach (array_chunk($rows, $chunkSize) as $chunk) {
                    $payload = array_map(
                        static fn (array $row): array => [
                            ...$row,
                            'created_by' => $userId,
                            'updated_by' => $userId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ],
                        $chunk,
                    );

                    SeleccionIngreso::query()->insert($payload);
                    $imported += count($payload);
                }
            });
        }

        $errors = array_map(
            static fn (array $failure): string => ImportFailureRow::message($failure),
            $failures,
        );

        $stats = [
            'imported' => $imported,
            'empty_rows' => $emptyRows,
            'failures' => $failures,
            'errors' => $errors,
            'catalogos_created' => $catalogsCreated,
        ];

        if ($imported > 0) {
            $this->auditLogService->logEvent(
                eventType: 'seleccion_ingreso',
                action: 'import',
                metadata: [
                    'imported' => $imported,
                    'empty_rows' => $emptyRows,
                    'failures_count' => count($failures),
                    'catalogos_created' => $catalogsCreated,
                ],
                userId: $userId,
            );
        }

        return $stats;
    }

    /**
     * Encabezados de la plantilla (fila 1) normalizados.
     *
     * @return array<string, int> clave interna => índice de columna (1..n)
     */
    private function readHeaders(Worksheet $sheet): array
    {
        $headers = [];
        $maxCol = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());

        for ($col = 1; $col <= $maxCol; $col++) {
            $label = $this->normalizeLabel(SpreadsheetCellReader::stringValue($sheet, $col, 1));
            if ($label !== '') {
                $headers[$label] = $col;
            }
        }

        return $headers;
    }

    /**
     * Mapea cada clave del config a su columna del archivo y exige las obligatorias.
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
        $labels = config('seleccion.ingreso_import.columns', []);
        /** @var list<string> $required */
        $required = config('seleccion.ingreso_import.required_columns', []);
        $columns = [];
        $missing = [];

        foreach ($labels as $key => $label) {
            $normalized = $this->normalizeLabel($label);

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

        foreach (array_keys(config('seleccion.ingreso_import.columns', [])) as $key) {
            $col = $columns[$key] ?? null;
            $data[$key] = $col !== null ? SpreadsheetCellReader::rawValue($sheet, $col, $row) : null;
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
     * @param  array<string, mixed>  $data
     * @param  array<string, int>  $responsables
     * @param  array<string, int>  $estadoLookup
     * @param  array<string, int>  $cityLookup
     * @param  array<string, int>  $positionLookup
     * @param  array<string, int>  $bloodLookup
     * @param  array<string, int>  $jefeLookup
     * @return array<string, mixed>
     */
    private function mapValidatedRow(
        array $data,
        array $responsables,
        array &$estadoLookup,
        array &$cityLookup,
        array &$positionLookup,
        array &$bloodLookup,
        array &$jefeLookup,
        int &$catalogsCreated,
        int $userId,
    ): array {
        $documentNumber = trim((string) ($data['document_number'] ?? ''));
        $fullName = $this->cleanText($data['full_name'] ?? null);
        $email = trim((string) ($data['email'] ?? ''));
        $phone = trim((string) ($data['phone'] ?? ''));

        if ($documentNumber === '') {
            throw new \InvalidArgumentException('La cédula es obligatoria.');
        }

        if ($fullName === '') {
            throw new \InvalidArgumentException('Los apellidos y nombre son obligatorios.');
        }

        if ($phone === '') {
            throw new \InvalidArgumentException('El teléfono es obligatorio.');
        }

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('El correo electrónico no es válido.');
        }

        $estadoRaw = $this->cleanText($data['estado'] ?? null);
        if ($estadoRaw === '') {
            throw new \InvalidArgumentException('El estado es obligatorio.');
        }

        $estado = $this->resolveOrCreateCatalog('ingreso_estado', $estadoRaw, $estadoLookup, $catalogsCreated);

        $cityRaw = $this->cleanText($data['city'] ?? null);
        if ($cityRaw === '') {
            throw new \InvalidArgumentException('La ciudad es obligatoria.');
        }
        $city = $this->resolveOrCreateCatalog('city', $cityRaw, $cityLookup, $catalogsCreated);

        $positionRaw = $this->cleanText($data['position'] ?? null);
        if ($positionRaw === '') {
            throw new \InvalidArgumentException('El cargo es obligatorio.');
        }
        $position = $this->resolveOrCreateCatalog('position', $positionRaw, $positionLookup, $catalogsCreated);

        $responsableRaw = $this->cleanText($data['responsable'] ?? null);
        if ($responsableRaw === '') {
            throw new \InvalidArgumentException('El responsable es obligatorio.');
        }
        $responsableId = $this->resolveResponsableId($responsableRaw, $responsables);

        if ($responsableId === null) {
            throw new \InvalidArgumentException(
                "El responsable \"{$responsableRaw}\" no es un reclutador activo de Gestión Humana."
            );
        }

        $fechaAsistencia = null;
        if (trim((string) ($data['fecha_asistencia'] ?? '')) !== '') {
            $fechaAsistencia = $this->parseDate($data['fecha_asistencia']);
            if ($fechaAsistencia === null) {
                throw new \InvalidArgumentException('La fecha de asistencia no es válida.');
            }
        }

        $contratado = SeleccionIngreso::estadoRequiresHiringData($estado['code']);

        // Campos de contratación: obligatorios solo con estado CONTRATADO (igual que el formulario).
        $clientId = null;
        $uniformId = null;
        $blood = null;
        $fechaIngreso = null;
        $shirtSize = $this->cleanText($data['shirt_size'] ?? null);
        $pantsSize = $this->cleanText($data['pants_size'] ?? null);
        $shoesSize = $this->cleanText($data['shoes_size'] ?? null);

        $clientRaw = $this->cleanText($data['client'] ?? null);
        if ($clientRaw !== '') {
            $clientId = $this->resolveClientId($clientRaw);
            if ($clientId === null) {
                throw new \InvalidArgumentException(
                    "El cliente \"{$clientRaw}\" no existe en Comercial. Regístrelo antes de importar."
                );
            }
        } elseif ($contratado) {
            throw new \InvalidArgumentException('El cliente es obligatorio cuando el estado es Contratado.');
        }

        $uniformRaw = $this->cleanText($data['uniform'] ?? null);
        if ($uniformRaw !== '') {
            $uniformId = $this->resolveUniformId($uniformRaw);
            if ($uniformId === null) {
                throw new \InvalidArgumentException(
                    "El tipo de dotación \"{$uniformRaw}\" no existe o está inactivo. Regístrelo antes de importar."
                );
            }
        } elseif ($contratado) {
            throw new \InvalidArgumentException('El tipo de dotación es obligatorio cuando el estado es Contratado.');
        }

        $bloodRaw = $this->cleanText($data['blood_type'] ?? null);
        if ($bloodRaw !== '') {
            $blood = $this->resolveOrCreateCatalog('blood_type', $bloodRaw, $bloodLookup, $catalogsCreated);
        } elseif ($contratado) {
            throw new \InvalidArgumentException('El RH es obligatorio cuando el estado es Contratado.');
        }

        if (trim((string) ($data['fecha_ingreso'] ?? '')) !== '') {
            $fechaIngreso = $this->parseDate($data['fecha_ingreso']);
            if ($fechaIngreso === null) {
                throw new \InvalidArgumentException('La fecha de ingreso no es válida.');
            }
        } elseif ($contratado) {
            throw new \InvalidArgumentException('La fecha de ingreso es obligatoria cuando el estado es Contratado.');
        }

        if ($contratado) {
            foreach (['camisa' => $shirtSize, 'pantalón' => $pantsSize, 'zapatos' => $shoesSize] as $label => $value) {
                if ($value === '') {
                    throw new \InvalidArgumentException("La talla de {$label} es obligatoria cuando el estado es Contratado.");
                }
            }
        }

        $jefeOperativo = null;
        $jefeRaw = $this->cleanText($data['jefe_operativo'] ?? null);
        if ($jefeRaw !== '') {
            $jefeOperativo = $this->resolveOrCreateCatalog('jefe_operativo', $jefeRaw, $jefeLookup, $catalogsCreated);
        }

        // Textos libres normalizados a MAYÚSCULAS UTF-8 (criterio de persistencia del proyecto).
        // Los snapshots de catálogo (city_name, position_name, estado_name, blood_type_name,
        // jefe_ope) se conservan tal como están en el catálogo para no romper la coherencia
        // con los registros creados desde el formulario.
        $payload = UppercaseFormText::apply([
            'document_number' => $documentNumber,
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone,
            'city_code' => $city['code'],
            'city_name' => $city['name'],
            'position_code' => $position['code'],
            'position_name' => $position['name'],
            'commercial_client_id' => $clientId,
            'shirt_size' => $shirtSize !== '' ? $shirtSize : null,
            'pants_size' => $pantsSize !== '' ? $pantsSize : null,
            'shoes_size' => $shoesSize !== '' ? $shoesSize : null,
            'requisition_uniform_id' => $uniformId,
            'fecha_ingreso' => $fechaIngreso?->toDateString(),
            'fecha_asistencia' => $fechaAsistencia?->toDateString(),
            'estado_code' => $estado['code'],
            'estado_name' => $estado['name'],
            'blood_type_code' => $blood['code'] ?? null,
            'blood_type_name' => $blood['name'] ?? null,
            'reemplaza_cedula' => $this->cleanText($data['reemplaza_cedula'] ?? null) ?: null,
            'reemplaza_a' => $this->cleanText($data['reemplaza_a'] ?? null) ?: null,
            'responsable_user_id' => $responsableId,
            'referido' => $this->cleanText($data['referido'] ?? null),
            'jefe_ope_code' => $jefeOperativo['code'] ?? null,
            'jefe_ope' => $jefeOperativo['name'] ?? '',
            'observaciones' => $this->cleanText($data['observaciones'] ?? null) ?: null,
        ], [
            // Snapshots de catálogo: se persisten igual que en el formulario (nombre tal cual del catálogo).
            'city_name',
            'position_name',
            'estado_name',
            'blood_type_name',
            'jefe_ope',
        ]);

        // Columnas NOT NULL sin valor en el archivo: se persiste cadena vacía (no null).
        $payload['email'] = (string) ($payload['email'] ?? '');
        $payload['jefe_ope'] = (string) ($payload['jefe_ope'] ?? '');
        $payload['reemplaza_a'] = (string) ($payload['reemplaza_a'] ?? '');
        $payload['referido'] = (string) ($payload['referido'] ?? '');

        return $payload;
    }

    /**
     * Resuelve el catálogo por código o nombre; si no existe, lo crea al final.
     *
     * @param  array<string, int>  $lookup
     * @return array{code: string, name: string}
     */
    private function resolveOrCreateCatalog(string $type, string $raw, array &$lookup, int &$created): array
    {
        $key = $this->normalizeKey($raw);
        $id = $lookup[$key] ?? null;

        if ($id !== null) {
            /** @var PayrollCatalogItem $item */
            $item = PayrollCatalogItem::query()->find($id);

            return ['code' => (string) $item->code, 'name' => (string) $item->name];
        }

        $name = mb_substr($raw, 0, 150);
        $code = $this->catalogService->makeUniqueCode($type, $name);

        $item = PayrollCatalogItem::query()->create([
            'catalog_type' => $type,
            'code' => $code,
            'name' => $name,
            'is_active' => true,
            'sort_order' => $this->catalogService->nextSortOrder($type),
        ]);

        $this->registerCatalogInLookup($lookup, (int) $item->id, (string) $item->code, (string) $item->name);
        $created++;

        return ['code' => (string) $item->code, 'name' => (string) $item->name];
    }

    /**
     * @return array<string, int> clave normalizada (código y nombre) => id
     */
    private function buildCatalogLookup(string $type): array
    {
        $lookup = [];

        $items = PayrollCatalogItem::query()
            ->ofType($type)
            ->get(['id', 'code', 'name']);

        foreach ($items as $item) {
            $this->registerCatalogInLookup($lookup, (int) $item->id, (string) $item->code, (string) $item->name);
        }

        return $lookup;
    }

    /**
     * @param  array<string, int>  $lookup
     */
    private function registerCatalogInLookup(array &$lookup, int $id, string $code, string $name): void
    {
        foreach ([$code, $name] as $value) {
            $key = $this->normalizeKey($value);
            if ($key !== '') {
                $lookup[$key] = $id;
            }
        }
    }

    private function resolveClientId(string $raw): ?int
    {
        $value = trim($raw);
        if ($value === '') {
            return null;
        }

        // Acepta el id numérico (columna interna), el nombre o el NIT.
        if (ctype_digit($value)) {
            $byId = CommercialClient::query()->whereKey((int) $value)->value('id');
            if ($byId !== null) {
                return (int) $byId;
            }
        }

        // Comparación en PHP: UPPER() de SQLite no normaliza tildes («Dotación» ≠ «DOTACIÓN»).
        $needle = $this->normalizeKey($value);

        foreach (CommercialClient::query()->get(['id', 'name', 'nit']) as $client) {
            if ($this->normalizeKey((string) $client->name) === $needle
                || trim((string) $client->nit) === $value) {
                return (int) $client->id;
            }
        }

        return null;
    }

    private function resolveUniformId(string $raw): ?int
    {
        $value = trim($raw);
        if ($value === '') {
            return null;
        }

        $uniforms = RequisitionUniform::query()
            ->where('is_active', true)
            ->get(['id', 'name']);

        if (ctype_digit($value)) {
            $byId = $uniforms->firstWhere('id', (int) $value);
            if ($byId !== null) {
                return (int) $byId->id;
            }
        }

        $needle = $this->normalizeKey($value);

        foreach ($uniforms as $uniform) {
            if ($this->normalizeKey((string) $uniform->name) === $needle) {
                return (int) $uniform->id;
            }
        }

        return null;
    }

    /**
     * Responsables válidos: usuarios activos de Gestión Humana con `requisitions.selection_officer`.
     *
     * @return array<string, int> nombre, correo o id normalizado => id
     */
    private function responsableLookup(): array
    {
        $users = User::query()
            ->where('is_active', true)
            ->where('area_key', 'gestion_humana')
            ->permission('requisitions.selection_officer')
            ->get(['id', 'name', 'email']);

        $lookup = [];

        foreach ($users as $user) {
            $lookup[(string) $user->id] = (int) $user->id;

            foreach ([$user->name, $user->email] as $value) {
                $key = $this->normalizeKey((string) $value);
                if ($key !== '') {
                    $lookup[$key] = (int) $user->id;
                }
            }
        }

        return $lookup;
    }

    /**
     * @param  array<string, int>  $responsables
     */
    private function resolveResponsableId(string $raw, array $responsables): ?int
    {
        $value = trim($raw);

        // Acepta «123» (columna interna) antes de normalizar el nombre.
        if (ctype_digit($value) && isset($responsables[$value])) {
            return $responsables[$value];
        }

        $key = $this->normalizeKey($value);

        return $key !== '' ? ($responsables[$key] ?? null) : null;
    }

    /**
     * Acepta serial de Excel, Y-m-d, d/m/Y y texto largo en español.
     */
    private function parseDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::parse($value)->startOfDay();
        }

        if (is_numeric($value)) {
            try {
                return Carbon::instance(Date::excelToDateTimeObject((float) $value))->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1) {
            try {
                return Carbon::createFromFormat('Y-m-d', $raw)->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        }

        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $raw, $matches) === 1) {
            $a = (int) $matches[1];
            $b = (int) $matches[2];
            $year = (int) $matches[3];

            try {
                // Ambiguo (ambos ≤ 12): día/mes, formato habitual de Colombia.
                if ($a > 12 && $b <= 12) {
                    return Carbon::createFromDate($year, $b, $a)->startOfDay();
                }

                return Carbon::createFromDate($year, $a, $b)->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        }

        $spanish = $this->parseSpanishDate($raw);
        if ($spanish !== null) {
            return $spanish;
        }

        try {
            return Carbon::parse($raw)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseSpanishDate(string $raw): ?Carbon
    {
        $normalized = mb_strtolower($raw, 'UTF-8');
        $normalized = trim((string) preg_replace('/\s+/', ' ', $normalized));

        $normalized = (string) preg_replace(
            '/^(lunes|martes|miércoles|miercoles|jueves|viernes|sábado|sabado|domingo)\s*,\s*/u',
            '',
            $normalized,
        );
        $normalized = trim((string) preg_replace('/,?\s*\d{1,2}:\d{2}(?::\d{2})?\s*$/u', '', $normalized));

        if (preg_match('/^(\d{1,2})\s+de\s+([a-záéíóúñ]+)\s+de\s+(\d{4})$/u', $normalized, $matches) !== 1) {
            return null;
        }

        $month = self::MESES_ES[$matches[2]] ?? null;
        if ($month === null) {
            return null;
        }

        try {
            return Carbon::createFromDate((int) $matches[3], $month, (int) $matches[1])->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function loadSpreadsheet(string $path): Spreadsheet
    {
        $reader = IOFactory::createReaderForFile($path);

        if (method_exists($reader, 'setReadDataOnly')) {
            $reader->setReadDataOnly(true);
        }

        if (method_exists($reader, 'setReadEmptyCells')) {
            $reader->setReadEmptyCells(false);
        }

        /** @var IReader $reader */
        return $reader->load($path);
    }

    private function releaseSpreadsheet(Spreadsheet $spreadsheet): void
    {
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);
    }

    /**
     * Texto libre normalizado: sin espacios sobrantes y con mayúsculas UTF-8.
     */
    private function cleanText(mixed $value): string
    {
        $text = trim((string) ($value ?? ''));
        $text = (string) preg_replace('/\s+/', ' ', $text);

        return $text === '' ? '' : mb_strtoupper($text, 'UTF-8');
    }

    /**
     * Compara etiquetas de encabezado sin tildes, mayúsculas ni signos.
     */
    private function normalizeLabel(string $label): string
    {
        return $this->normalizeKey($label);
    }

    private function normalizeKey(string $value): string
    {
        // Str::ascii quita tildes: «CÉDULA» y «CEDULA» comparan igual.
        $value = Str::ascii(trim($value));
        $value = mb_strtoupper($value, 'UTF-8');
        $value = (string) preg_replace('/[^A-Z0-9]+/', ' ', $value);

        return trim((string) preg_replace('/\s+/', ' ', $value));
    }
}
