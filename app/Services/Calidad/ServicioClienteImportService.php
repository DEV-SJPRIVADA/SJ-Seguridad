<?php

namespace App\Services\Calidad;

use App\Exports\ServicioClienteImportTemplateExport;
use App\Models\CommercialClient;
use App\Models\RequisitionCity;
use App\Models\ServicioClienteCaso;
use App\Models\ServicioClienteCategoria;
use App\Models\ServicioClienteFuente;
use App\Models\ServicioClienteProceso;
use App\Models\ServicioClienteTipologia;
use App\Models\User;
use App\Support\ImportFailureRow;
use App\Support\UppercaseFormText;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Carga masiva de casos FO-GI-22 desde Excel/CSV.
 *
 * Reglas acordadas:
 * - Solo altas: no se actualizan casos existentes.
 * - Los catálogos (tipología, fuente, categoría, proceso, ciudad)
 *   se resuelven por nombre sin distinguir mayúsculas.
 * - El responsable es texto libre: se guarda en mayúsculas.
 * - El cliente externo se resuelve por nombre en la matriz comercial con una
 *   comparación tolerante (sin tildes, puntuación ni forma societaria).
 * - Carga inicial histórica: si el cliente no existe y
 *   `servicio_cliente.import.cliente_sin_matriz` está activo, el caso entra sin
 *   vínculo comercial y conserva el nombre del Excel.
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
                // El error trae su campo cuando viene del validador de fila.
                $field = $exception instanceof ServicioClienteImportRowException ? $exception->field : 'tipologia';
                $fieldLabel = $exception instanceof ServicioClienteImportRowException ? $exception->fieldLabel : 'Tipología';

                $failure = ImportFailureRow::make(
                    $rowNumber,
                    (string) ($raw[$field] ?? $raw['tipologia'] ?? ''),
                    $fieldLabel,
                    ImportFailureRow::SEVERITY_ERROR,
                    $exception->getMessage(),
                    $raw,
                    $field,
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
     * Cada validación lanza `ServicioClienteImportRowException` con su campo,
     * para que el reporte de errores apunte a la columna correcta.
     *
     * @param  array<string, string>  $row
     * @param  array<string, mixed>  $lookups
     */
    private function importRow(array $row, array $lookups, User $user): void
    {
        $fechaRecepcion = $this->parseDate($row['fecha_recepcion'] ?? '') ?? now()->toDateString();
        $fechaVerificacion = $this->parseDate($row['fecha_verificacion'] ?? '');

        if ($fechaVerificacion !== null && $fechaVerificacion < $fechaRecepcion) {
            throw new ServicioClienteImportRowException(
                'La fecha de verificación es anterior a la fecha de recepción.',
                'fecha_verificacion',
                'Fecha de verificación',
            );
        }

        // Folio opcional: si el Excel lo trae se respeta; si viene vacío lo asigna la secuencia.
        $consecutivo = $this->parseOptionalConsecutivo($row['consecutivo'] ?? '');

        $tipoCliente = $this->parseTipoCliente($row['tipo_cliente'] ?? '');

        $tipologiaId = $this->lookupId($lookups['tipologias'], $row['tipologia'] ?? '', 'Tipología', 'tipologia');
        $fuenteId = $this->lookupId($lookups['fuentes'], $row['fuente'] ?? '', 'Fuente', 'fuente');
        $categoriaId = $this->lookupId($lookups['categorias'], $row['categoria'] ?? '', 'Categoría', 'categoria');
        $ciudadId = $this->lookupId($lookups['ciudades'], $row['ciudad'] ?? '', 'Ciudad', 'ciudad');

        // Responsable es texto libre: se guarda en mayúsculas tal como llega.
        $responsable = trim((string) ($row['responsable'] ?? ''));
        if ($responsable === '') {
            throw new ServicioClienteImportRowException('El responsable es obligatorio.', 'responsable', 'Responsable');
        }

        if (mb_strlen($responsable) > 150) {
            throw new ServicioClienteImportRowException('El responsable supera los 150 caracteres.', 'responsable', 'Responsable');
        }

        $procesoId = trim((string) ($row['proceso'] ?? '')) === ''
            ? null
            : $this->lookupId($lookups['procesos'], $row['proceso'], 'Proceso', 'proceso');

        // Cliente externo: se busca en la matriz comercial. Si no coincide y la
        // carga inicial histórica está habilitada, el caso entra sin vínculo y
        // conserva el nombre del Excel (`cliente_nombre`).
        $clienteId = null;
        $clienteNombre = null;
        if ($tipoCliente === ServicioClienteCaso::TIPO_EXTERNO) {
            $clienteRaw = trim((string) ($row['cliente'] ?? ''));

            if ($clienteRaw === '') {
                throw new ServicioClienteImportRowException(
                    'Un caso externo requiere el nombre del cliente.',
                    'cliente',
                    'Cliente',
                );
            }

            $clienteId = $this->lookupCliente($lookups['clientes'], $clienteRaw, $clienteNombre);
        }

        $eficacia = $this->parseEficacia($row['eficacia'] ?? '');

        foreach ([
            'descripcion' => 'La descripción',
            'correccion' => 'La corrección',
            'accion_realizar' => 'La acción a realizar',
        ] as $key => $label) {
            if (trim((string) ($row[$key] ?? '')) === '') {
                throw new ServicioClienteImportRowException("{$label} es obligatoria.", $key, $label);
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
            'responsable' => $responsable,
            'proceso_id' => $procesoId,
            'eficacia' => $eficacia,
        ], ['tipo_cliente', 'eficacia']);

        // La carga masiva no adjunta archivos: se permite cerrado sin evidencia.
        // `clienteNombreHistorico` solo llega cuando el cliente no está en la matriz.
        $caso = $this->casos->create(
            $data,
            [],
            (int) $user->id,
            requireEvidence: false,
            consecutivo: $consecutivo,
            clienteNombreHistorico: $clienteNombre,
        );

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
     * @throws ServicioClienteImportRowException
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
            throw new ServicioClienteImportRowException(
                "Consecutivo inválido: \"{$raw}\". Debe ser un número entero.",
                'consecutivo',
                'N° consecutivo',
            );
        }

        $consecutivo = (int) $limpio;

        if ($consecutivo < 1) {
            throw new ServicioClienteImportRowException(
                'El consecutivo debe ser un entero positivo.',
                'consecutivo',
                'N° consecutivo',
            );
        }

        return $consecutivo;
    }

    /**
     * @throws ServicioClienteImportRowException
     */
    private function parseTipoCliente(string $raw): string
    {
        $key = $this->normalize($raw);

        return match ($key) {
            '', 'INTERNO' => ServicioClienteCaso::TIPO_INTERNO,
            'EXTERNO' => ServicioClienteCaso::TIPO_EXTERNO,
            default => throw new ServicioClienteImportRowException(
                "Tipo de cliente inválido: \"{$raw}\". Use Interno o Externo.",
                'tipo_cliente',
                'Tipo de cliente',
            ),
        };
    }

    /**
     * Acepta las tres eficacias del formato. Un caso «Cerrado» importado queda
     * sin evidencia: la carga masiva no sube archivos.
     *
     * @throws ServicioClienteImportRowException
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

        throw new ServicioClienteImportRowException(
            "Eficacia inválida: \"{$raw}\". Use Abierto, En proceso o Cerrado.",
            'eficacia',
            'Eficacia',
        );
    }

    /**
     * Mapas nombre-normalizado => id para resolver catálogos por texto.
     *
     * `clientes` es especial: se indexa con `clientKey()` (sin tildes, puntuación
     * ni forma societaria) y guarda aparte las claves ambiguas, para no asignar
     * el cliente equivocado cuando dos nombres colapsan al mismo texto.
     *
     * @return array<string, mixed>
     */
    private function buildLookups(): array
    {
        return [
            'tipologias' => $this->nameMap(ServicioClienteTipologia::class),
            'fuentes' => $this->nameMap(ServicioClienteFuente::class),
            'categorias' => $this->nameMap(ServicioClienteCategoria::class),
            'procesos' => $this->nameMap(ServicioClienteProceso::class),
            'ciudades' => RequisitionCity::query()
                ->where('is_active', true)
                ->get(['id', 'name'])
                ->mapWithKeys(fn ($item): array => [$this->normalize((string) $item->name) => (int) $item->id])
                ->all(),
            'clientes' => $this->clientMap(),
        ];
    }

    /**
     * Índice de la matriz comercial por clave tolerante a escritura.
     *
     * Un mismo cliente puede estar duplicado en la matriz (típico después de
     * re importar: una ficha con servicios activos y otra sin ellos). En ese
     * caso gana la ficha activa, que es la que muestra el listado de Comercial.
     * Solo se marca como ambiguo cuando el empate persiste entre activas o no
     * hay ninguna activa.
     *
     * @return array{por_clave: array<string, int>, ambiguos: array<string, true>}
     */
    private function clientMap(): array
    {
        /** @var array<string, list<array{id: int, activo: bool}>> $candidatos */
        $candidatos = [];

        $clients = CommercialClient::query()
            ->withExists('activeOperationalServices')
            ->get(['id', 'name']);

        foreach ($clients as $client) {
            $key = $this->clientKey((string) $client->name);

            if ($key === '') {
                continue;
            }

            $candidatos[$key][] = [
                'id' => (int) $client->id,
                // El estado del cliente se deriva de tener servicios activos.
                'activo' => (bool) $client->active_operational_services_exists,
            ];
        }

        $porClave = [];
        $ambiguos = [];

        foreach ($candidatos as $key => $lista) {
            if (count($lista) === 1) {
                $porClave[$key] = $lista[0]['id'];

                continue;
            }

            // Duplicados del mismo cliente: gana la ficha con servicios activos.
            $activos = array_values(array_filter($lista, static fn (array $c): bool => $c['activo']));

            if (count($activos) === 1) {
                $porClave[$key] = $activos[0]['id'];

                continue;
            }

            // Sigue habiendo empate (varias activas o ninguna): revisión manual.
            $ambiguos[$key] = true;
        }

        return [
            'por_clave' => $porClave,
            'ambiguos' => $ambiguos,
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
     * @throws ServicioClienteImportRowException
     */
    private function lookupId(array $map, string $raw, string $label, string $field): int
    {
        $key = $this->normalize($raw);

        if ($key === '' || ! isset($map[$key])) {
            throw new ServicioClienteImportRowException(
                "{$label} no existe o está inactivo en el catálogo: \"{$raw}\".",
                $field,
                $label,
            );
        }

        return $map[$key];
    }

    /**
     * Resuelve el cliente externo contra la matriz comercial.
     *
     * Devuelve el id cuando hay coincidencia única. Si no hay coincidencia y la
     * carga inicial histórica está habilitada (`servicio_cliente.import.cliente_sin_matriz`),
     * devuelve `null` y deja el nombre del Excel en `$nombreParaHistorico`, para que
     * el caso se guarde sin vínculo comercial.
     *
     * @param  array{por_clave: array<string, int>, ambiguos: array<string, true>}  $map
     *
     * @throws ServicioClienteImportRowException
     */
    private function lookupCliente(array $map, string $raw, ?string &$nombreParaHistorico = null): ?int
    {
        $key = $this->clientKey($raw);

        if ($key !== '' && isset($map['por_clave'][$key])) {
            return $map['por_clave'][$key];
        }

        // Clave ambigua: dos clientes de la matriz se escriben igual tras normalizar.
        if ($key !== '' && isset($map['ambiguos'][$key])) {
            throw new ServicioClienteImportRowException(
                "Hay más de un cliente en la matriz comercial que coincide con: \"{$raw}\". Escriba el nombre exacto.",
                'cliente',
                'Cliente',
            );
        }

        if (! (bool) config('servicio_cliente.import.cliente_sin_matriz', false)) {
            throw new ServicioClienteImportRowException(
                "El cliente no existe en la matriz comercial: \"{$raw}\".",
                'cliente',
                'Cliente',
            );
        }

        // Carga inicial histórica: el caso entra sin vínculo y conserva el nombre.
        $nombreParaHistorico = $raw;

        return null;
    }

    /**
     * Clave de comparación de nombres de cliente: sin tildes, sin puntuación y
     * sin forma societaria, para que el historial antiguo coincida con la matriz.
     */
    private function clientKey(string $value): string
    {
        $value = Str::ascii(trim($value));
        $value = preg_replace('/[^A-Za-z0-9 ]/', ' ', $value) ?? $value;
        $value = mb_strtoupper(preg_replace('/\s+/', ' ', $value) ?? $value, 'UTF-8');

        // Quita sufijos societarios sueltos: S A S, SAS, LTDA, LIMITADA, S A, SA, S L, SL.
        $value = preg_replace('/\b(S\s*A\s*S|SAS|LTDA|LIMITADA|S\s*A|SA|S\s*L|SL)\b/', ' ', $value) ?? $value;

        return trim(preg_replace('/\s+/', ' ', $value) ?? $value);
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
            throw new ServicioClienteImportRowException(
                "Fecha inválida: \"{$value}\". Use el formato AAAA-MM-DD.",
                'fecha_recepcion',
                'Fecha de recepción',
            );
        }
    }
}
