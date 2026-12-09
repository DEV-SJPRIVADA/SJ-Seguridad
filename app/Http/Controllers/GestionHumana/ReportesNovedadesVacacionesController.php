<?php

namespace App\Http\Controllers\GestionHumana;

use App\Exports\ReportesNovedadesVacacionesExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\GestionHumana\Concerns\RedirectsReportesNovedadesList;
use App\Http\Requests\GestionHumana\ReportesNovedades\ReviewVacacionRequest;
use App\Http\Requests\GestionHumana\ReportesNovedades\StoreVacacionRequest;
use App\Http\Requests\GestionHumana\ReportesNovedades\UpdateVacacionRequest;
use App\Models\PayrollCatalogItem;
use App\Models\ReportesNovedadesVacacion;
use App\Services\Access\ReportesNovedadesAccessService;
use App\Services\GestionHumana\ClienteInternoCartasVacacionesGeneratorService;
use App\Services\GestionHumana\NovedadesOverlapService;
use App\Services\GestionHumana\ReportesNovedadesAuditLogService;
use App\Services\GestionHumana\ReportesNovedadesHistorialService;
use App\Services\GestionHumana\ReportesNovedadesVacacionesDatatableService;
use App\Support\ColombiaHolidays;
use App\Support\ReportesNovedadesPeriodFilter;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportesNovedadesVacacionesController extends Controller
{
    use RedirectsReportesNovedadesList;

    private const SHEET = 'vacaciones';

    private const GH_FIELDS = [
        'document_number',
        'employee_name',
        'cargo',
        'destino',
        'novedad',
        'dias_novedad',
        'fecha_inicio',
        'fecha_fin',
        'fecha_reintegro',
        'periodos',
        'signatory_id',
        'observaciones',
    ];

    public function __construct(
        private readonly ReportesNovedadesAccessService $access,
        private readonly ReportesNovedadesVacacionesDatatableService $datatableService,
        private readonly ReportesNovedadesAuditLogService $auditLogService,
        private readonly ReportesNovedadesHistorialService $historialService,
        private readonly ReportesNovedadesVacacionesExport $export,
        private readonly ColombiaHolidays $colombiaHolidays,
        private readonly ClienteInternoCartasVacacionesGeneratorService $cartasVacacionesGenerator,
        private readonly NovedadesOverlapService $overlaps,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($this->access->canAccessSheet(auth()->user(), self::SHEET), 403);

        $filters = $this->filtersFromRequest($request);
        $activeFilterQuery = ReportesNovedadesPeriodFilter::activeListQueryParams($filters);
        $canEdit = $this->access->canEdit(auth()->user(), self::SHEET);
        $canReview = $this->access->canReview(auth()->user(), self::SHEET);
        $canExport = $this->access->canExport(auth()->user(), self::SHEET);
        $year = (int) now()->year;

        return view('areas.gestion_humana.reportes_novedades.vacaciones', [
            'subTabs' => $this->subTabs($activeFilterQuery),
            'activeFilterQuery' => $activeFilterQuery,
            'activeSheet' => self::SHEET,
            'canEdit' => $canEdit,
            'canReview' => $canReview,
            'canExport' => $canExport,
            'filters' => $filters,
            'datatableUrl' => route('gestion-humana.reportes-novedades.vacaciones.datatable', $activeFilterQuery),
            'exportUrl' => route('gestion-humana.reportes-novedades.vacaciones.export', $activeFilterQuery),
            'historialUrl' => route('gestion-humana.reportes-novedades.vacaciones.historial'),
            'lookupUrl' => route('gestion-humana.reportes-novedades.lookup'),
            'overlapsUrl' => route('gestion-humana.reportes-novedades.overlaps'),
            'storeUrl' => route('gestion-humana.reportes-novedades.vacaciones.store'),
            'novedadOptions' => $this->catalogOptions('vacaciones_novedad'),
            'signatoryOptions' => ($canEdit || $canReview) ? $this->signatoryOptions() : [],
            // Festivos CO para sugerir fecha fin en el modal de alta (rango amplio; cruza años).
            'holidayDates' => $this->colombiaHolidays->isoDatesForYears($year - 2, $year + 4),
            'showCreateModal' => $canEdit && $request->session()->get('errors') !== null
                && ! $request->session()->hasOldInput('_method'),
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

    public function store(StoreVacacionRequest $request): RedirectResponse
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

        $row = ReportesNovedadesVacacion::query()->create([
            ...$payload,
            'created_by' => auth()->id(),
            'updated_by' => auth()->id(),
        ]);

        $this->auditLogService->logEvent(
            eventType: 'vacaciones_novedad',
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

        return $this->redirectToReportesNovedadesIndex($request, 'gestion-humana.reportes-novedades.vacaciones')
            ->with('status', 'Registro de vacaciones creado correctamente.');
    }

    public function update(UpdateVacacionRequest $request, ReportesNovedadesVacacion $vacacion): RedirectResponse
    {
        $before = $vacacion->only(self::GH_FIELDS);
        $payload = $request->validated();

        $vacacion->update([
            ...$payload,
            'updated_by' => auth()->id(),
        ]);

        $this->auditLogService->logModelChange(
            eventType: 'vacaciones_novedad',
            action: 'update',
            model: $vacacion,
            before: $before,
            after: $vacacion->only(self::GH_FIELDS),
            metadata: [
                'sheet' => self::SHEET,
                'id' => $vacacion->id,
                'document_number' => $vacacion->document_number,
            ],
            userId: (int) auth()->id(),
        );

        return $this->redirectToReportesNovedadesIndex($request, 'gestion-humana.reportes-novedades.vacaciones')
            ->with('status', 'Registro de vacaciones actualizado correctamente.');
    }

    public function review(ReviewVacacionRequest $request, ReportesNovedadesVacacion $vacacion): RedirectResponse
    {
        $before = $vacacion->only(['observacion_nomina']);
        $payload = $request->validated();

        $vacacion->update([
            ...$payload,
            'updated_by' => auth()->id(),
        ]);

        $this->auditLogService->logModelChange(
            eventType: 'vacaciones_novedad',
            action: 'review',
            model: $vacacion,
            before: $before,
            after: $vacacion->only(['observacion_nomina']),
            metadata: [
                'sheet' => self::SHEET,
                'id' => $vacacion->id,
                'document_number' => $vacacion->document_number,
            ],
            userId: (int) auth()->id(),
        );

        return $this->redirectToReportesNovedadesIndex($request, 'gestion-humana.reportes-novedades.vacaciones')
            ->with('status', 'Observación de Nómina actualizada.');
    }

    public function downloadCarta(Request $request, ReportesNovedadesVacacion $vacacion): BinaryFileResponse|RedirectResponse
    {
        abort_unless($this->access->canEdit(auth()->user(), self::SHEET), 403);

        try {
            $result = $this->cartasVacacionesGenerator->generateFromVacacionRecord($vacacion);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->first()
                ?? 'No se pudo generar la carta de vacaciones.';

            return $this->redirectToReportesNovedadesIndex($request, 'gestion-humana.reportes-novedades.vacaciones')
                ->with('error', $message);
        }

        $this->auditLogService->logEvent(
            eventType: 'vacaciones_carta_word',
            action: 'download',
            metadata: [
                'sheet' => self::SHEET,
                'id' => $vacacion->id,
                'document_number' => $vacacion->document_number,
                'template_id' => $result['template_id'],
            ],
            model: $vacacion,
            userId: (int) auth()->id(),
        );

        return response()
            ->download($result['absolute_path'], $result['download_name'])
            ->deleteFileAfterSend(true);
    }

    public function destroy(Request $request, ReportesNovedadesVacacion $vacacion): RedirectResponse
    {
        abort_unless($this->access->canEdit(auth()->user(), self::SHEET), 403);

        $metadata = [
            'sheet' => self::SHEET,
            'id' => $vacacion->id,
            'document_number' => $vacacion->document_number,
        ];

        $vacacion->delete();

        $this->auditLogService->logEvent(
            eventType: 'vacaciones_novedad',
            action: 'delete',
            metadata: $metadata,
            userId: (int) auth()->id(),
        );

        return $this->redirectToReportesNovedadesIndex($request, 'gestion-humana.reportes-novedades.vacaciones')
            ->with('status', 'Registro de vacaciones eliminado.');
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless($this->access->canExport(auth()->user(), self::SHEET), 403);

        $filters = $this->filtersFromRequest($request);
        $rows = $this->datatableService->filteredQuery($filters)->get();

        $this->auditLogService->logEvent(
            eventType: 'export',
            action: 'vacaciones_excel',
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
                ReportesNovedadesVacacion::class,
                $rowId,
                filters: $filters,
            ),
        ]);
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
     * @return list<array{value: string, label: string}>
     */
    private function signatoryOptions(): array
    {
        return PayrollCatalogItem::query()
            ->ofType('firmas')
            ->active()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->map(static fn (PayrollCatalogItem $item): array => [
                'value' => (string) $item->id,
                'label' => $item->name.' — '.$item->code,
            ])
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
