<?php

namespace App\Services\Calidad;

use App\Exports\ServicioClienteImportTemplateExport;
use App\Models\CommercialClient;
use App\Models\RequisitionCity;
use App\Models\ServicioClienteCaso;
use App\Models\ServicioClienteCategoria;
use App\Models\ServicioClienteFuente;
use App\Models\ServicioClienteProceso;
use App\Models\ServicioClienteResponsable;
use App\Models\ServicioClienteTipologia;
use App\Models\User;
use App\Support\ImportFailureRow;
use App\Support\UppercaseFormText;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Carga masiva de casos FO-GI-22 desde Excel/CSV.
 *
 * Reglas acordadas:
 * - Solo altas: no se actualizan casos existentes.
 * - Los catálogos (tipología, fuente, categoría, responsable, proceso, ciudad)
 *   se resuelven por nombre sin distinguir mayúsculas.
 * - El cliente externo se resuelve por nombre en la matriz comercial.
 * - La eficacia «Cerrado» se rechaza: una carga masiva no adjunta evidencia.
 * - Las filas con error se reportan y no se guardan; el resto se importa.
 * - Todo texto libre se normaliza a MAYÚSCULAS antes de persistir.
 */
final class ServicioClienteImportService
{
    public function __construct(
        private readonly ServicioClienteCasoService $casos,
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

        $required = ['fecha_recepcion', 'tipo_cliente', 'tipologia', 'fuente', 'ciudad', 'descripcion', 'categoria', 'correccion', 'accion_realizar', 'responsable'];

        foreach ($required as $key) {
            if (! array_key_exists($key, $headers)) {
                throw new \RuntimeException("Falta la columna obligatoria \"{$key}\" en la fila 1.");
            }
        }

        $lookups = $this->buildLookups();
        $maxRows = (int) config('servicio_cliente.import.max_rows', 2000);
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
                $this->importRow($raw, $lookups, $user);
                $stats['imported']++;
            } catch (\Throwable $exception) {
                $failure = ImportFailureRow::make(
                    $rowNumber,
                    (string) ($raw['tipologia'] ?? ''),
                    'Tipología',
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
        $labels = array_map('mb_strtolower', array_values(ServicioClienteImportTemplateExport::columns()));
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
            if (in_array($key, ['fecha_recepcion', 'fecha_verificacion'], true) && is_numeric($value)) {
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
     * Valida una fila y crea el caso.
     *
     * @param  array<string, string>  $row
     * @param  array<string, mixed>  $lookups
     */
    private function importRow(array $row, array $lookups, User $user): void
    {
        $fechaRecepcion = $this->parseDate($row['fecha_recepcion'] ?? '') ?? now()->toDateString();
        $fechaVerificacion = $this->parseDate($row['fecha_verificacion'] ?? '');

        if ($fechaVerificacion !== null && $fechaVerificacion < $fechaRecepcion) {
            throw new \InvalidArgumentException('La fecha de verificación es anterior a la fecha de recepción.');
        }

        // Folio opcional: si el Excel lo trae se respeta; si viene vacío lo asigna la secuencia.
        $consecutivo = $this->parseOptionalConsecutivo($row['consecutivo'] ?? '');

        $tipoCliente = $this->parseTipoCliente($row['tipo_cliente'] ?? '');

        $tipologiaId = $this->lookupId($lookups['tipologias'], $row['tipologia'] ?? '', 'Tipología');
        $fuenteId = $this->lookupId($lookups['fuentes'], $row['fuente'] ?? '', 'Fuente');
        $categoriaId = $this->lookupId($lookups['categorias'], $row['categoria'] ?? '', 'Categoría');
        $responsableId = $this->lookupId($lookups['responsables'], $row['responsable'] ?? '', 'Responsable');
        $ciudadId = $this->lookupId($lookups['ciudades'], $row['ciudad'] ?? '', 'Ciudad');

        $procesoId = trim((string) ($row['proceso'] ?? '')) === ''
            ? null
            : $this->lookupId($lookups['procesos'], $row['proceso'], 'Proceso');

        $clienteId = null;
        if ($tipoCliente === ServicioClienteCaso::TIPO_EXTERNO) {
            $clienteId = $this->lookupCliente($lookups['clientes'], $row['cliente'] ?? '');
        }

        $eficacia = $this->parseEficacia($row['eficacia'] ?? '');

        foreach ([
            'descripcion' => 'La descripción',
            'correccion' => 'La corrección',
            'accion_realizar' => 'La acción a realizar',
        ] as $key => $label) {
            if (trim((string) ($row[$key] ?? '')) === '') {
                throw new \InvalidArgumentException("{$label} es obligatoria.");
            }
        }

        $data = UppercaseFormText::apply([
            'fecha_recepcion' => $fechaRecepcion,
            'fecha_verificacion' => $fechaVerificacion,
            'tipo_cliente' => $tipoCliente,
            'tipologia_id' => $tipologiaId,
            'fuente_id' => $fuenteId,
            'commercial_client_id' => $clienteId,
            'city_id' => $ciudadId,
            'descripcion' => trim((string) $row['descripcion']),
            'categoria_id' => $categoriaId,
            'correccion' => trim((string) $row['correccion']),
            'accion_realizar' => trim((string) $row['accion_realizar']),
            'responsable_id' => $responsableId,
            'proceso_id' => $procesoId,
            'eficacia' => $eficacia,
        ], ['tipo_cliente', 'eficacia']);

        // La carga masiva no adjunta archivos: se permite cerrado sin evidencia.
        $caso = $this->casos->create($data, [], (int) $user->id, requireEvidence: false, consecutivo: $consecutivo);

        $this->storeObservaciones($caso, (string) ($row['observaciones'] ?? ''), (int) $user->id);
    }

    /**
     * Cada observación del Excel se separa con « | » y se guarda con su autor.
     */
    private function storeObservaciones(ServicioClienteCaso $caso, string $raw, int $userId): void
    {
        $textos = array_filter(
            array_map('trim', explode('|', $raw)),
            static fn (string $texto): bool => $texto !== '',
        );

        foreach ($textos as $texto) {
            $this->casos->addObservacion($caso, $texto, $userId);
        }
    }

    /**
     * Consecutivo opcional del Excel: vacío = se asigna por secuencia.
     *
     * @throws \InvalidArgumentException
     */
    private function parseOptionalConsecutivo(string $raw): ?int
    {
        $raw = trim($raw);

        if ($raw === '') {
            return null;
        }

        // Tolera el formato "856" y variantes con espacios o separadores de miles.
        $limpio = preg_replace('/[\s.]/', '', $raw) ?? $raw;

        if (preg_match('/^\d+$/', $limpio) !== 1) {
            throw new \InvalidArgumentException("Consecutivo inválido: \"{$raw}\". Debe ser un número entero.");
        }

        $consecutivo = (int) $limpio;

        if ($consecutivo < 1) {
            throw new \InvalidArgumentException('El consecutivo debe ser un entero positivo.');
        }

        return $consecutivo;
    }

    /**
     * @throws \InvalidArgumentException
     */
    private function parseTipoCliente(string $raw): string
    {
        $key = $this->normalize($raw);

        return match ($key) {
            '', 'INTERNO' => ServicioClienteCaso::TIPO_INTERNO,
            'EXTERNO' => ServicioClienteCaso::TIPO_EXTERNO,
            default => throw new \InvalidArgumentException("Tipo de cliente inválido: \"{$raw}\". Use Interno o Externo."),
        };
    }

    /**
     * Acepta las tres eficacias del formato. Un caso «Cerrado» importado queda
     * sin evidencia: la carga masiva no sube archivos.
     *
     * @throws \InvalidArgumentException
     */
    private function parseEficacia(string $raw): string
    {
        $key = $this->normalize($raw);

        $map = [
            '' => ServicioClienteCaso::EFICACIA_ABIERTO,
            'ABIERTO' => ServicioClienteCaso::EFICACIA_ABIERTO,
            'EN PROCESO' => ServicioClienteCaso::EFICACIA_EN_PROCESO,
            'EN_PROCESO' => ServicioClienteCaso::EFICACIA_EN_PROCESO,
            'CERRADO' => ServicioClienteCaso::EFICACIA_CERRADO,
            'CERRADA' => ServicioClienteCaso::EFICACIA_CERRADO,
        ];

        if (isset($map[$key])) {
            return $map[$key];
        }

        throw new \InvalidArgumentException("Eficacia inválida: \"{$raw}\". Use Abierto, En proceso o Cerrado.");
    }

    /**
     * Mapas nombre-normalizado => id para resolver catálogos por texto.
     *
     * @return array<string, mixed>
     */
    private function buildLookups(): array
    {
        return [
            'tipologias' => $this->nameMap(ServicioClienteTipologia::class),
            'fuentes' => $this->nameMap(ServicioClienteFuente::class),
            'categorias' => $this->nameMap(ServicioClienteCategoria::class),
            'responsables' => $this->nameMap(ServicioClienteResponsable::class),
            'procesos' => $this->nameMap(ServicioClienteProceso::class),
            'ciudades' => RequisitionCity::query()
                ->where('is_active', true)
                ->get(['id', 'name'])
                ->mapWithKeys(fn ($item): array => [$this->normalize((string) $item->name) => (int) $item->id])
                ->all(),
            'clientes' => CommercialClient::query()
                ->get(['id', 'name'])
                ->mapWithKeys(fn ($item): array => [$this->normalize((string) $item->name) => (int) $item->id])
                ->all(),
        ];
    }

    /**
     * @param  class-string<Model>  $class
     * @return array<string, int>
     */
    private function nameMap(string $class): array
    {
        return $class::query()
            ->where('is_active', true)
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
            throw new \InvalidArgumentException("{$label} no existe o está inactivo en el catálogo: \"{$raw}\".");
        }

        return $map[$key];
    }

    /**
     * @param  array<string, int>  $map
     *
     * @throws \InvalidArgumentException
     */
    private function lookupCliente(array $map, string $raw): int
    {
        $key = $this->normalize($raw);

        if ($key === '') {
            throw new \InvalidArgumentException('Un caso externo requiere el nombre del cliente.');
        }

        if (! isset($map[$key])) {
            throw new \InvalidArgumentException("El cliente no existe en la matriz comercial: \"{$raw}\".");
        }

        return $map[$key];
    }

    private function normalize(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? $value;

        return mb_strtoupper($value, 'UTF-8');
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
            throw new \InvalidArgumentException("Fecha inválida: \"{$value}\". Use el formato AAAA-MM-DD.");
        }
    }
}
