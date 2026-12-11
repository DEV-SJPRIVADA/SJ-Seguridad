<?php

namespace App\Http\Controllers\GestionHumana;

use App\Exports\ReportesNovedadesPermisosExport;
use App\Exports\ReportesNovedadesPermisosImportTemplateExport;
use App\Http\Controllers\Concerns\HandlesImportFailureReports;
use App\Http\Controllers\Controller;
use App\Http\Controllers\GestionHumana\Concerns\RedirectsReportesNovedadesList;
use App\Http\Requests\GestionHumana\ReportesNovedades\ImportPermisosRequest;
use App\Http\Requests\GestionHumana\ReportesNovedades\ReviewPermisoRequest;
use App\Http\Requests\GestionHumana\ReportesNovedades\StorePermisoRequest;
use App\Http\Requests\GestionHumana\ReportesNovedades\UpdatePermisoRequest;
use App\Models\ReportesNovedadesPermiso;
use App\Services\Access\ReportesNovedadesAccessService;
use App\Services\GestionHumana\NovedadesOverlapService;
use App\Services\GestionHumana\ReportesNovedadesAuditLogService;
use App\Services\GestionHumana\ReportesNovedadesHistorialService;
use App\Services\GestionHumana\ReportesNovedadesPermisosDatatableService;
use App\Services\GestionHumana\ReportesNovedadesPermisosImportService;
use App\Support\ImportFailureRow;
use App\Support\ReportesNovedadesPeriodFilter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportesNovedadesPermisosController extends Controller
{
    use HandlesImportFailureReports;
    use RedirectsReportesNovedadesList;

    private const SHEET = 'permisos';

    private const GH_FIELDS = [
        'document_number',
        'employee_name',
        'tipo',
        'cargo',
        'novedad',
        'dias_novedad',
        'fecha_inicio',
        'fecha_fin',
        'marca_gh',
    ];

    public function __construct(
        private readonly ReportesNovedadesAccessService $access,
        private readonly ReportesNovedadesPermisosDatatableService $datatableService,
        private readonly ReportesNovedadesAuditLogService $auditLogService,
        private readonly ReportesNovedadesHistorialService $historialService,
        private readonly ReportesNovedadesPermisosExport $export,
        private readonly NovedadesOverlapService $overlaps,
        private readonly ReportesNovedadesPermisosImportService $importService,
        private readonly ReportesNovedadesPermisosImportTemplateExport $importTemplateExport,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($this->access->canAccessSheet(auth()->user(), self::SHEET), 403);

        $filters = $this->filtersFromRequest($request);
        $activeFilterQuery = ReportesNovedadesPeriodFilter::activeListQueryParams($filters);
        $canEdit = $this->access->canEdit(auth()->user(), self::SHEET);
        $canReview = $this->access->canReview(auth()->user(), self::SHEET);
        $canExport = $this->access->canExport(auth()->user(), self::SHEET);

        return view('areas.gestion_humana.reportes_novedades.permisos', [
            'subTabs' => $this->subTabs($activeFilterQuery),
            'activeFilterQuery' => $activeFilterQuery,
            'activeSheet' => self::SHEET,
            'canEdit' => $canEdit,
            'canReview' => $canReview,
            'canExport' => $canExport,
            'filters' => $filters,
            'datatableUrl' => route('gestion-humana.reportes-novedades.permisos.datatable', $activeFilterQuery),
            'exportUrl' => route('gestion-humana.reportes-novedades.permisos.export', $activeFilterQuery),
            'historialUrl' => route('gestion-humana.reportes-novedades.permisos.historial'),
            'lookupUrl' => route('gestion-humana.reportes-novedades.lookup'),
            'overlapsUrl' => route('gestion-humana.reportes-novedades.overlaps'),
            'storeUrl' => route('gestion-humana.reportes-novedades.permisos.store'),
            // Carga masiva (Excel): plantilla, alta y confirmación de cruces.
            'importTemplateUrl' => route('gestion-humana.reportes-novedades.permisos.import-template'),
            'importUrl' => route('gestion-humana.reportes-novedades.permisos.import'),
            'importConfirmUrl' => route('gestion-humana.reportes-novedades.permisos.import-confirm'),
            'importMaxRows' => (int) config('reportes_novedades.permisos_import.max_rows', 1000),
            'importColumns' => array_values((array) config('reportes_novedades.permisos_import.columns', [])),
            'showImportModal' => $canEdit && (
                $request->session()->has('permisos_import_conflicts')
                || $request->session()->get('permisos_import_error') === true
                // Error de validación del archivo (extensión, tamaño): reabre el modal con el mensaje.
                || optional($request->session()->get('errors'))->has('import_file')
            ),
            'novedadOptions' => $this->catalogOptions('permisos_novedad'),
            'showCreateModal' => $canEdit && $request->session()->get('errors') !== null
                && ! $request->session()->hasOldInput('_method')
                && $request->session()->get('permisos_import_error') !== true
                && ! optional($request->session()->get('errors'))->has('import_file'),
        ]);
    }

    public function datatable(Request $request): JsonResponse
    {
        abort_unless($this->access->canAccessSheet(auth()->user(), self::SHEET), 403);

        return $this->datatableService->respond(
            $request,
            $this->filtersFromRequest($request),
            $this->access->canEdit(auth()->user(), self::SHEET),
            $this->access->canReview(auth()->user(), self::SHEET),
        );
    }

    public function store(StorePermisoRequest $request): RedirectResponse
    {
        $payload = $request->validated();

        // Cruce con novedades de otras hojas: exige confirmación explícita antes de crear.
        $conflicts = $this->overlaps->assertAcknowledged(
            (string) $payload['document_number'],
            (string) $payload['fecha_inicio'],
            $payload['fecha_fin'] ?? null,
            self::SHEET,
            $request->boolean('novedad_conflict_ack'),
        );

        unset($payload['novedad_conflict_ack']);

        $row = ReportesNovedadesPermiso::query()->create([
            ...$payload,
            'marca_gh' => (bool) ($payload['marca_gh'] ?? false),
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $this->auditLogService->logEvent(
            eventType: 'permisos_novedad',
            action: 'create',
            metadata: [
                'sheet' => self::SHEET,
                'id' => $row->id,
                'document_number' => $row->document_number,
                // Solo se agrega cuando el usuario aprobó un cruce detectado.
                ...($conflicts !== [] ? $this->overlaps->approvalAuditMetadata($conflicts) : []),
            ],
            model: $row,
            userId: (int) auth()->id(),
        );

        return $this->redirectToReportesNovedadesIndex($request, 'gestion-humana.reportes-novedades.permisos')
            ->with('status', 'Registro de permisos creado correctamente.');
    }

    public function update(UpdatePermisoRequest $request, ReportesNovedadesPermiso $permiso): RedirectResponse
    {
        $before = $permiso->only(self::GH_FIELDS);
        $payload = $request->validated();

        $permiso->update([
            ...$payload,
            'marca_gh' => (bool) ($payload['marca_gh'] ?? false),
            'updated_by' => auth()->id(),
        ]);

        $this->auditLogService->logModelChange(
            eventType: 'permisos_novedad',
            action: 'update',
            model: $permiso,
            before: $before,
            after: $permiso->only(self::GH_FIELDS),
            metadata: [
                'sheet' => self::SHEET,
                'id' => $permiso->id,
                'document_number' => $permiso->document_number,
            ],
            userId: (int) auth()->id(),
        );

        return $this->redirectToReportesNovedadesIndex($request, 'gestion-humana.reportes-novedades.permisos')
            ->with('status', 'Registro de permisos actualizado correctamente.');
    }

    public function toggleMarcaGh(Request $request, ReportesNovedadesPermiso $permiso): JsonResponse
    {
        abort_unless($this->access->canEdit(auth()->user(), self::SHEET), 403);

        $validated = $request->validate([
            'marca_gh' => ['required', 'boolean'],
        ]);

        $before = $permiso->only(['marca_gh']);
        $permiso->update([
            'marca_gh' => (bool) $validated['marca_gh'],
            'updated_by' => auth()->id(),
        ]);

        $this->auditLogService->logModelChange(
            eventType: 'permisos_novedad',
            action: 'update',
            model: $permiso,
            before: $before,
            after: $permiso->only(['marca_gh']),
            metadata: [
                'sheet' => self::SHEET,
                'id' => $permiso->id,
                'document_number' => $permiso->document_number,
                'field' => 'marca_gh',
            ],
            userId: (int) auth()->id(),
        );

        return response()->json([
            'ok' => true,
            'marca_gh' => (bool) $permiso->marca_gh,
        ]);
    }

    public function review(ReviewPermisoRequest $request, ReportesNovedadesPermiso $permiso): RedirectResponse
    {
        $before = $permiso->only(['observacion_nomina']);
        $payload = $request->validated();

        $permiso->update([
            ...$payload,
            'updated_by' => auth()->id(),
        ]);

        $this->auditLogService->logModelChange(
            eventType: 'permisos_novedad',
            action: 'review',
            model: $permiso,
            before: $before,
            after: $permiso->only(['observacion_nomina']),
            metadata: [
                'sheet' => self::SHEET,
                'id' => $permiso->id,
                'document_number' => $permiso->document_number,
            ],
            userId: (int) auth()->id(),
        );

        return $this->redirectToReportesNovedadesIndex($request, 'gestion-humana.reportes-novedades.permisos')
            ->with('status', 'Observación de Nómina actualizada.');
    }

    public function destroy(Request $request, ReportesNovedadesPermiso $permiso): RedirectResponse
    {
        abort_unless($this->access->canEdit(auth()->user(), self::SHEET), 403);

        $metadata = [
            'sheet' => self::SHEET,
            'id' => $permiso->id,
            'document_number' => $permiso->document_number,
        ];

        $permiso->delete();

        $this->auditLogService->logEvent(
            eventType: 'permisos_novedad',
            action: 'delete',
            metadata: $metadata,
            userId: (int) auth()->id(),
        );

        return $this->redirectToReportesNovedadesIndex($request, 'gestion-humana.reportes-novedades.permisos')
            ->with('status', 'Registro de permisos eliminado.');
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless($this->access->canExport(auth()->user(), self::SHEET), 403);
        $filters = $this->filtersFromRequest($request);
        $rows = $this->datatableService->filteredQuery($filters)->get();

        $this->auditLogService->logEvent(
            eventType: 'export',
            action: 'permisos_excel',
            metadata: [
                'sheet' => self::SHEET,
                'rows' => $rows->count(),
                'filters' => $filters,
            ],
            userId: (int) auth()->id(),
        );

        return $this->export->download($rows, $this->datatableService->exportColumns());
    }

    public function historial(Request $request): JsonResponse
    {
        abort_unless($this->access->canAccessSheet(auth()->user(), self::SHEET), 403);

        $rowId = $request->query('id');
        $rowId = $rowId !== null && $rowId !== '' ? (int) $rowId : null;
        $filters = $rowId === null ? $this->historialService->filtersFromRequest($request) : [];

        return response()->json([
            'data' => $this->historialService->forSheet(
                self::SHEET,
                ReportesNovedadesPermiso::class,
                $rowId,
                filters: $filters,
            ),
        ]);
    }

    /**
     * Descarga la plantilla vacía de la carga masiva de Permisos.
     */
    public function importTemplate(): StreamedResponse
    {
        abort_unless($this->access->canEdit(auth()->user(), self::SHEET), 403);

        return $this->importTemplateExport->download();
    }

    /**
     * Paso 1 de la carga masiva: lee y valida el Excel sin persistir nada.
     *
     * Si hay cruces con otras hojas y el usuario no los confirmó, las filas válidas
     * quedan en caché y se muestra el aviso de cruce; el paso 2 (`importConfirm`)
     * inserta esas filas solo cuando el usuario aprueba.
     */
    public function import(ImportPermisosRequest $request): RedirectResponse
    {
        $path = $request->file('import_file')?->getRealPath();

        if ($path === false || $path === null) {
            return back()
                ->withErrors(['import_file' => 'No se pudo leer el archivo subido.'])
                ->with('permisos_import_error', true)
                ->withInput();
        }

        try {
            $preview = $this->importService->preview($path);
        } catch (\Throwable $e) {
            return back()
                ->withErrors(['import_file' => $e->getMessage()])
                ->with('permisos_import_error', true)
                ->withInput();
        }

        $rows = $preview['rows'];

        // Sin filas válidas no hay nada que cargar: se informa el motivo y el detalle.
        if ($rows === []) {
            $failures = (array) ($preview['failures'] ?? []);
            $importResult = $this->buildImportResultPayload(
                $request->user(),
                [
                    'imported' => 0,
                    'skipped' => count($failures),
                    'duplicates' => (int) ($preview['duplicates'] ?? 0),
                    'empty_rows' => (int) ($preview['empty_rows'] ?? 0),
                    'skipped_label' => 'Omitidas',
                    'failures' => $failures,
                ],
                'permisos_novedades',
                'Permisos — Reportes de novedades',
                [
                    'Agregados' => 0,
                    'Duplicadas omitidas' => (int) ($preview['duplicates'] ?? 0),
                    'Con error / omitidas' => count($failures),
                    'Filas vacías' => (int) ($preview['empty_rows'] ?? 0),
                ],
                array_keys((array) config('reportes_novedades.permisos_import.columns', [])),
                'reporte_importacion_permisos',
            );

            return $this->redirectToReportesNovedadesIndex($request, 'gestion-humana.reportes-novedades.permisos')
                ->with('status', 'La carga masiva no agregó registros nuevos: revise el detalle.')
                ->with('import_done', true)
                ->with('import_result', $importResult)
                ->with('import_failures', array_slice($failures, 0, 50));
        }

        // Cruces de todas las filas válidas en una sola pasada por hoja.
        $conflictsByRow = $this->overlaps->findOverlapsForBatch(
            array_map(static fn (array $row): array => [
                'document_number' => (string) $row['document_number'],
                'fecha_inicio' => $row['fecha_inicio'],
                'fecha_fin' => $row['fecha_fin'],
            ], $rows),
            self::SHEET,
        );

        $conflictRows = [];
        foreach ($conflictsByRow as $index => $conflicts) {
            if ($conflicts === [] || ! isset($rows[$index])) {
                continue;
            }

            $conflictRows[] = [
                'row' => (int) $rows[$index]['row'],
                'document_number' => (string) $rows[$index]['document_number'],
                'employee_name' => (string) $rows[$index]['employee_name'],
                'fecha_inicio' => (string) $rows[$index]['fecha_inicio'],
                'fecha_fin' => (string) $rows[$index]['fecha_fin'],
                'conflicts' => array_map(
                    static fn (array $conflict): array => [
                        'sheet_label' => $conflict['sheet_label'],
                        'detail' => $conflict['detail'],
                    ],
                    $conflicts,
                ),
            ];
        }

        // Sin cruces o con confirmación explícita: se inserta de inmediato.
        if ($conflictRows === [] || $request->acknowledged()) {
            $rowsWithConflicts = $request->acknowledged()
                ? $this->rowConflictsPayload($rows, $conflictsByRow)
                : $rows;

            return $this->persistImport(
                $request,
                $rowsWithConflicts,
                (int) $preview['empty_rows'],
                (int) $preview['duplicates'],
                (array) $preview['failures'],
            );
        }

        // Con cruces sin confirmar: se guarda el lote y se pide confirmación.
        $token = Str::uuid()->toString();
        Cache::put(self::importCacheKey($token), [
            'user_id' => (int) auth()->id(),
            'rows' => $this->rowConflictsPayload($rows, $conflictsByRow),
            'empty_rows' => $preview['empty_rows'],
            'duplicates' => $preview['duplicates'],
            'failures' => $preview['failures'],
        ], now()->addHour());

        return $this->redirectToReportesNovedadesIndex($request, 'gestion-humana.reportes-novedades.permisos')
            ->with('permisos_import_conflicts', $conflictRows)
            ->with('permisos_import_token', $token);
    }

    /**
     * Paso 2 de la carga masiva: confirma los cruces y persiste el lote en caché.
     */
    public function importConfirm(Request $request): RedirectResponse
    {
        abort_unless($this->access->canEdit(auth()->user(), self::SHEET), 403);

        $token = trim((string) $request->input('token'));

        $payload = $token !== '' ? Cache::get(self::importCacheKey($token)) : null;

        if (! is_array($payload) || (int) ($payload['user_id'] ?? 0) !== (int) auth()->id()) {
            return $this->redirectToReportesNovedadesIndex($request, 'gestion-humana.reportes-novedades.permisos')
                ->with('error', 'La carga masiva expiró o no es válida. Vuelva a subir el archivo.');
        }

        Cache::forget(self::importCacheKey($token));

        /** @var list<array<string, mixed>> $rows */
        $rows = (array) ($payload['rows'] ?? []);

        return $this->persistImport(
            $request,
            $rows,
            (int) ($payload['empty_rows'] ?? 0),
            (int) ($payload['duplicates'] ?? 0),
            (array) ($payload['failures'] ?? []),
        );
    }

    /**
     * Descarga el reporte de filas con error de la última carga masiva.
     */
    public function importReport(Request $request, string $token): StreamedResponse
    {
        abort_unless($this->access->canEdit(auth()->user(), self::SHEET), 403);

        return $this->downloadImportFailureReport($request->user(), $token, 'permisos_novedades');
    }

    /**
     * Persiste el lote validado, audita cada registro y arma el resumen de la carga.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $previousFailures
     */
    private function persistImport(
        Request $request,
        array $rows,
        int $emptyRows,
        int $duplicates,
        array $previousFailures,
    ): RedirectResponse {
        $result = $this->importService->commit($rows, (int) auth()->id());

        // Auditoría por registro: el historial de cada fila queda igual que en el alta manual.
        foreach ($result['created'] as $created) {
            /** @var ReportesNovedadesPermiso $model */
            $model = $created['model'];
            /** @var array<string, mixed> $row */
            $row = $created['row'];
            /** @var list<array<string, mixed>> $rowConflicts */
            $rowConflicts = (array) ($row['conflicts'] ?? []);

            $this->auditLogService->logEvent(
                eventType: 'permisos_novedad',
                action: 'create',
                metadata: [
                    'sheet' => self::SHEET,
                    'id' => (int) $model->id,
                    'document_number' => $model->document_number,
                    'source' => 'import',
                    'import_row' => (int) ($row['row'] ?? 0),
                    ...($rowConflicts !== [] ? $this->overlaps->approvalAuditMetadata($rowConflicts) : []),
                ],
                model: $model,
                userId: (int) auth()->id(),
            );
        }

        $failures = array_merge($previousFailures, $result['failures']);

        // Los duplicados son omisiones esperadas: se informan aparte de las filas con error.
        $errorFailures = array_values(array_filter(
            $failures,
            static fn (array $failure): bool => ($failure['severity'] ?? '') !== ImportFailureRow::SEVERITY_DUPLICATE,
        ));
        $duplicatesTotal = $duplicates + (int) $result['duplicates'];
        $skipped = count($errorFailures);
        $imported = (int) $result['imported'];

        $this->auditLogService->logEvent(
            eventType: 'import',
            action: 'permisos_import',
            metadata: [
                'sheet' => self::SHEET,
                'imported' => $imported,
                'skipped' => $skipped,
                'duplicates' => $duplicatesTotal,
                'empty_rows' => $emptyRows,
            ],
            userId: (int) auth()->id(),
        );

        $message = sprintf('Carga masiva de permisos finalizada: %d registro(s) agregado(s).', $imported);

        if ($duplicatesTotal > 0) {
            $message .= sprintf(' %d duplicado(s) omitido(s).', $duplicatesTotal);
        }

        if ($emptyRows > 0) {
            $message .= sprintf(' %d fila(s) vacía(s) ignorada(s).', $emptyRows);
        }

        if ($skipped > 0) {
            $message .= sprintf(' %d fila(s) con error (revise el detalle).', $skipped);
        }

        $importResult = $this->buildImportResultPayload(
            $request->user(),
            [
                'imported' => $imported,
                // Para el modal: todas las omisiones (incluye duplicadas) con su etiqueta.
                'skipped' => count($failures),
                'duplicates' => $duplicatesTotal,
                'empty_rows' => $emptyRows,
                'skipped_label' => 'Omitidas',
                'failures' => $failures,
            ],
            'permisos_novedades',
            'Permisos — Reportes de novedades',
            [
                'Agregados' => $imported,
                'Duplicadas omitidas' => $duplicatesTotal,
                'Con error / omitidas' => $skipped,
                'Filas vacías' => $emptyRows,
            ],
            array_keys((array) config('reportes_novedades.permisos_import.columns', [])),
            'reporte_importacion_permisos',
        );

        return $this->redirectToReportesNovedadesIndex($request, 'gestion-humana.reportes-novedades.permisos')
            ->with('status', $message)
            ->with('import_done', true)
            ->with('import_result', $importResult)
            // El detalle del modal marca las duplicadas para no confundirlas con errores de digitación.
            ->with('import_failures', array_slice(array_map(
                static fn (array $failure): array => ($failure['severity'] ?? '') === ImportFailureRow::SEVERITY_DUPLICATE
                    ? [...$failure, 'reason' => 'Duplicada — '.($failure['reason'] ?? '')]
                    : $failure,
                $failures,
            ), 0, 50));
    }

    /**
     * Adjunta a cada fila su lista de cruces para el lote en caché.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<list<array<string, mixed>>>  $conflictsByRow
     * @return list<array<string, mixed>>
     */
    private function rowConflictsPayload(array $rows, array $conflictsByRow): array
    {
        $out = [];

        foreach ($rows as $index => $row) {
            $row['conflicts'] = $conflictsByRow[$index] ?? [];
            $out[] = $row;
        }

        return $out;
    }

    private static function importCacheKey(string $token): string
    {
        return 'permisos_import_batch_'.$token;
    }

    /**
     * @return array{
     *     q: string,
     *     mes: string,
     *     quincena: string,
     *     fecha_desde: string,
     *     fecha_hasta: string,
     *     period_active: bool,
     *     period_desde: string|null,
     *     period_hasta: string|null
     * }
     */
    private function filtersFromRequest(Request $request): array
    {
        return ReportesNovedadesPeriodFilter::resolveFromRequest($request);
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function catalogOptions(string $key): array
    {
        return collect(config('reportes_novedades.catalogos.'.$key, []))
            ->map(fn (string $value): array => ['value' => $value, 'label' => $value])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, string>  $queryParams
     * @return array<int, array{label: string, url: string, active: bool}>
     */
    private function subTabs(array $queryParams = []): array
    {
        $visible = $this->access->visibleTabsFor(auth()->user());
        $labels = config('access.reportes_novedades_tabs', []);

        return collect($visible)
            ->map(fn (string $key): array => [
                'label' => (string) ($labels[$key] ?? $key),
                'url' => route('gestion-humana.reportes-novedades.'.$key, $queryParams),
                'active' => $key === self::SHEET,
            ])
            ->values()
            ->all();
    }
}
