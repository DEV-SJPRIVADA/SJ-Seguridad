<?php

namespace App\Http\Controllers\GestionHumana;

use App\Exports\EmployeeFichaArchiveTemplateExport;
use App\Exports\EmployeeFichaImportTemplateExport;
use App\Exports\PlantillaMasivosExport;
use App\Http\Controllers\Concerns\HandlesImportFailureReports;
use App\Http\Controllers\Controller;
use App\Http\Requests\GestionHumana\ImportEmployeeFichaRequest;
use App\Http\Requests\GestionHumana\StoreManualEmployeeFichaRequest;
use App\Http\Requests\GestionHumana\TerminateEmployeeFichaRequest;
use App\Http\Requests\GestionHumana\UpdateEmployeeFichaProfileRequest;
use App\Models\AcreditacionAcreditado;
use App\Models\EmployeeCurso;
use App\Models\EmployeeFichaEmploymentPeriod;
use App\Models\EmployeeFichaProfile;
use App\Models\MtSt04Registro;
use App\Models\PersonalRequisitionFichaEntry;
use App\Services\Access\ArchivoAccessService;
use App\Services\Access\FichaEmpleadosAccessService;
use App\Services\GestionHumana\EmployeeAcreditacionPendingService;
use App\Services\GestionHumana\EmployeeCursoDocumentService;
use App\Services\GestionHumana\EmployeeCursoPendingService;
use App\Services\GestionHumana\EmployeeFichaAuditLogService;
use App\Services\GestionHumana\EmployeeFichaCatalogService;
use App\Services\GestionHumana\EmployeeFichaEmploymentPeriodService;
use App\Services\GestionHumana\EmployeeFichaEntryDatatableService;
use App\Services\GestionHumana\EmployeeFichaImportService;
use App\Services\GestionHumana\EmployeeFichaProfileCatalogSync;
use App\Services\GestionHumana\EmployeeFichaProfilePrefill;
use App\Services\GestionHumana\EmployeeOperationalGate;
use App\Services\GestionHumana\EmployeeTerminationFollowupService;
use App\Services\GestionHumana\FichaLetterGenerateTypesBuilder;
use App\Services\GestionHumana\PendingEmployeeFichaImportRowMapper;
use App\Services\GestionHumana\TerminationNovedadesConflictService;
use App\Traits\HasFichaEmpleadosTabs;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class FichaEmpleadosController extends Controller
{
    use HandlesImportFailureReports;
    use HasFichaEmpleadosTabs;

    public function __construct(
        private readonly FichaEmpleadosAccessService $fichaEmpleadosAccess,
        private readonly ArchivoAccessService $archivoAccess,
        private readonly PlantillaMasivosExport $plantillaMasivosExport,
        private readonly EmployeeFichaImportTemplateExport $importTemplateExport,
        private readonly EmployeeFichaArchiveTemplateExport $archiveTemplateExport,
        private readonly EmployeeFichaImportService $importService,
        private readonly EmployeeFichaProfilePrefill $profilePrefill,
        private readonly EmployeeFichaCatalogService $catalogService,
        private readonly EmployeeFichaEmploymentPeriodService $employmentPeriodService,
        private readonly EmployeeFichaAuditLogService $auditLogService,
        private readonly EmployeeFichaProfileCatalogSync $profileCatalogSync,
        private readonly EmployeeFichaEntryDatatableService $entryDatatableService,
        private readonly EmployeeTerminationFollowupService $terminationFollowupService,
        private readonly TerminationNovedadesConflictService $novedadesConflictService,
        private readonly PendingEmployeeFichaImportRowMapper $pendingImportRowMapper,
        private readonly EmployeeCursoDocumentService $cursoDocumentService,
        private readonly EmployeeCursoPendingService $cursoPendingService,
        private readonly EmployeeAcreditacionPendingService $acreditacionPendingService,
        private readonly FichaLetterGenerateTypesBuilder $letterGenerateTypesBuilder,
        private readonly EmployeeOperationalGate $operationalGate,
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeView();

        $q = trim($request->string('q')->toString());
        $estado = $this->resolveEstadoFilter($request);
        $cargo = trim($request->string('cargo')->toString());
        $cliente = trim($request->string('cliente')->toString());
        $ciudad = trim($request->string('ciudad')->toString());
        $fechaDesde = $request->date('fecha_desde')?->toDateString();
        $fechaHasta = $request->date('fecha_hasta')?->toDateString();
        [$employmentStatus, $employmentStatusMode] = $this->resolveEmploymentStatusFilter($request, $estado);

        $pendingCount = PersonalRequisitionFichaEntry::query()->pending()->count();

        $filterOptions = $estado === 'pendientes'
            ? $this->pendingFilterOptions()
            : ['cargo' => [], 'cliente' => [], 'ciudad' => []];

        return view('areas.gestion_humana.ficha-empleados.employees.index', [
            'datatableUrl' => route('gestion-humana.ficha-empleados.employees.datatable', $request->query()),
            'filters' => [
                'q' => $q,
                'estado' => $estado,
                'employment_status' => $employmentStatus,
                'employment_status_mode' => $employmentStatusMode,
                'cargo' => $cargo,
                'cliente' => $cliente,
                'ciudad' => $ciudad,
                'fecha_desde' => $fechaDesde ?? '',
                'fecha_hasta' => $fechaHasta ?? '',
            ],
            'cargoOptions' => $filterOptions['cargo'],
            'clienteOptions' => $filterOptions['cliente'],
            'ciudadOptions' => $filterOptions['ciudad'],
            'employmentStatusLabels' => self::employmentStatusFilterLabels(),
            'pendingCount' => $pendingCount,
            'canManage' => $this->canManage(),
            'canTerminate' => $this->canTerminate(),
            'canExportArchive' => $this->canExportArchive(),
            'subTabs' => $this->getFichaEmpleadosSubTabs('empleados'),
        ]);
    }

    public function datatable(Request $request): JsonResponse
    {
        $this->authorizeView();

        $q = trim($request->string('q')->toString());
        $estado = $this->resolveEstadoFilter($request);
        [$employmentStatus] = $this->resolveEmploymentStatusFilter($request, $estado);
        $cargo = trim($request->string('cargo')->toString());
        $cliente = trim($request->string('cliente')->toString());
        $ciudad = trim($request->string('ciudad')->toString());
        $fechaDesde = $request->date('fecha_desde')?->toDateString();
        $fechaHasta = $request->date('fecha_hasta')?->toDateString();

        $query = $this->entryListQuery(
            $q,
            $estado,
            $employmentStatus,
            $cargo,
            $cliente,
            $ciudad,
            $fechaDesde,
            $fechaHasta,
        );

        return $this->entryDatatableService->respond(
            $request,
            $query,
            $estado,
            $this->canManage(),
            $employmentStatus,
        );
    }

    public function exportExcel(Request $request): StreamedResponse|RedirectResponse
    {
        $this->authorizeView();

        $q = trim($request->string('q')->toString());
        $fechaDesde = $request->date('fecha_desde')?->toDateString();
        $fechaHasta = $request->date('fecha_hasta')?->toDateString();
        $hasDateRange = $fechaDesde !== null && $fechaHasta !== null;

        $query = $this->entryListQuery($q, 'en_ficha')
            ->with(['profile', 'requisition.position', 'requisition.city', 'requisition.contractType', 'requisition.client']);

        if ($hasDateRange) {
            $query->hireDateBetween($fechaDesde, $fechaHasta);
        } else {
            $query->withActiveProfile();
        }

        $entries = $query->orderByDesc('created_at')->get();

        if ($entries->isEmpty()) {
            return redirect()
                ->route('gestion-humana.ficha-empleados.employees.index')
                ->withErrors(['export' => 'No hay empleados activos en ficha para exportar con los filtros seleccionados.']);
        }

        $this->auditLogService->logEvent(
            eventType: 'export',
            action: 'masivos_excel',
            metadata: $this->masivosExportAuditMetadata($entries->count(), $hasDateRange, $fechaDesde, $fechaHasta),
        );

        return $this->plantillaMasivosExport->download(
            $entries,
            'plantilla_masivos_'.now()->format('Y-m-d').'.xlsx'
        );
    }

    public function exportPendientes(Request $request): StreamedResponse|RedirectResponse
    {
        $this->authorizeView();

        $q = trim($request->string('q')->toString());
        $cargo = trim($request->string('cargo')->toString());
        $cliente = trim($request->string('cliente')->toString());
        $ciudad = trim($request->string('ciudad')->toString());
        $fechaDesde = $request->date('fecha_desde')?->toDateString();
        $fechaHasta = $request->date('fecha_hasta')?->toDateString();

        $entries = $this->entryListQuery(
            $q,
            'pendientes',
            null,
            $cargo,
            $cliente,
            $ciudad,
            $fechaDesde,
            $fechaHasta,
        )
            ->with(['requisition.position', 'profile'])
            ->orderByDesc('created_at')
            ->get();

        if ($entries->isEmpty()) {
            return redirect()
                ->route('gestion-humana.ficha-empleados.employees.index', array_filter([
                    'estado' => 'pendientes',
                    'q' => $q !== '' ? $q : null,
                    'cargo' => $cargo !== '' ? $cargo : null,
                    'cliente' => $cliente !== '' ? $cliente : null,
                    'ciudad' => $ciudad !== '' ? $ciudad : null,
                    'fecha_desde' => $fechaDesde,
                    'fecha_hasta' => $fechaHasta,
                ]))
                ->withErrors(['export' => 'No hay pendientes para exportar con los filtros seleccionados.']);
        }

        $this->auditLogService->logEvent(
            eventType: 'export',
            action: 'pendientes_excel',
            metadata: [
                'row_count' => $entries->count(),
                'format' => 'nompr07',
                'q' => $q !== '' ? $q : null,
                'cargo' => $cargo !== '' ? $cargo : null,
                'cliente' => $cliente !== '' ? $cliente : null,
                'ciudad' => $ciudad !== '' ? $ciudad : null,
                'fecha_desde' => $fechaDesde,
                'fecha_hasta' => $fechaHasta,
            ],
        );

        // Plantilla reimportable (nompr07): perfil guardado + lo que falte desde la requisición.
        return $this->importTemplateExport->downloadWithData(
            $entries,
            'ficha_empleados_pendientes_'.now()->format('Y-m-d').'.xlsx',
            fn (PersonalRequisitionFichaEntry $entry): array => $this->pendingImportRowMapper->mapRow($entry),
        );
    }

    public function importTemplate(): StreamedResponse
    {
        abort_unless($this->canManage(), 403);

        return $this->importTemplateExport->download();
    }

    public function exportImportTemplate(Request $request): StreamedResponse|RedirectResponse
    {
        abort_unless($this->canManage(), 403);

        $q = trim($request->string('q')->toString());
        $fechaDesde = $request->date('fecha_desde')?->toDateString();
        $fechaHasta = $request->date('fecha_hasta')?->toDateString();
        $hasDateRange = $fechaDesde !== null && $fechaHasta !== null;

        $query = $this->entryListQuery($q, 'en_ficha')
            ->with(['profile', 'requisition.position', 'requisition.client']);

        if ($hasDateRange) {
            $query->hireDateBetween($fechaDesde, $fechaHasta);
        } else {
            $query->withActiveProfile();
        }

        $entries = $query->orderByDesc('created_at')->get();

        if ($entries->isEmpty()) {
            return redirect()
                ->route('gestion-humana.ficha-empleados.employees.index')
                ->withErrors(['export' => 'No hay empleados en ficha para exportar con los filtros seleccionados.']);
        }

        $this->auditLogService->logEvent(
            eventType: 'export',
            action: 'import_template_data',
            metadata: ['row_count' => $entries->count()],
        );

        return $this->importTemplateExport->downloadWithData(
            $entries,
            'plantilla_importacion_datos_'.now()->format('Y-m-d').'.xlsx'
        );
    }

    public function exportArchiveTemplate(Request $request): StreamedResponse|RedirectResponse
    {
        abort_unless($this->canExportArchive(), 403);

        $q = trim($request->string('q')->toString());
        $fechaDesde = $request->date('fecha_desde')?->toDateString();
        $fechaHasta = $request->date('fecha_hasta')?->toDateString();
        $hasDateRange = $fechaDesde !== null && $fechaHasta !== null;
        [$employmentStatus] = $this->resolveEmploymentStatusFilter($request, 'en_ficha');

        $query = $this->entryListQuery($q, 'en_ficha', $employmentStatus)
            ->with(['profile', 'requisition.position', 'requisition.client']);

        if ($hasDateRange) {
            $query->hireDateBetween($fechaDesde, $fechaHasta);
        }

        $entries = $query->orderByDesc('created_at')->get();

        if ($entries->isEmpty()) {
            return back()->withErrors([
                'export' => 'No hay empleados en ficha para exportar con los filtros seleccionados.',
            ]);
        }

        return $this->archiveTemplateExport->downloadWithData(
            $entries,
            'exportacion_archivo_empleados_'.now()->format('Y-m-d').'.xlsx'
        );
    }

    public function import(ImportEmployeeFichaRequest $request): RedirectResponse
    {
        $path = $request->file('import_file')?->getRealPath();

        if ($path === false || $path === null) {
            return back()->withErrors(['import_file' => 'No se pudo leer el archivo subido.']);
        }

        try {
            $stats = $this->importService->import($path, false, $request->user()->id);
        } catch (Throwable $e) {
            return back()->withErrors(['import_file' => $e->getMessage()]);
        }

        $message = sprintf(
            'Importacion finalizada: %d nuevos, %d actualizados.',
            $stats['imported'],
            $stats['updated'],
        );

        if ($stats['empty_rows'] > 0) {
            $message .= sprintf(' %d filas sin cedula ignoradas.', $stats['empty_rows']);
        }

        if ($stats['skipped'] > 0) {
            $message .= sprintf(' %d filas con error (revise el detalle abajo).', $stats['skipped']);
        }

        if ($stats['errors'] !== []) {
            Log::warning('Importacion ficha empleados con errores por fila.', [
                'user_id' => $request->user()->id,
                'errors_count' => count($stats['errors']),
                'errors' => array_slice($stats['errors'], 0, 200),
            ]);
        }

        $importResult = $this->buildImportResultPayload(
            $request->user(),
            $stats,
            'employee_ficha',
            'Ficha empleados',
            [
                'Filas nuevas' => $stats['imported'],
                'Filas actualizadas' => $stats['updated'],
                'Filas con error' => $stats['skipped'],
                'Filas vacias' => $stats['empty_rows'],
            ],
            array_keys(config('employee_ficha.import_columns', [])),
            'reporte_importacion_ficha_empleados',
        );

        $errorsForSession = array_slice($importResult['errors'], 0, 100);
        $importResult['failed'] = $importResult['failures_count'];
        $importResult['errors'] = $errorsForSession;
        $importResult['errors_truncated'] = ($importResult['errors_total'] ?? 0) > count($errorsForSession);

        $this->auditLogService->logEvent(
            eventType: 'import',
            action: 'profiles',
            metadata: [
                'imported' => $stats['imported'],
                'updated' => $stats['updated'],
                'skipped' => $stats['skipped'],
                'empty_rows' => $stats['empty_rows'],
            ],
        );

        return redirect()
            ->route('gestion-humana.ficha-empleados.employees.index')
            ->with('status', $message)
            ->with('import_done', true)
            ->with('import_result', $importResult);
    }

    public function downloadImportReport(Request $request, string $token): StreamedResponse
    {
        abort_unless($this->canManage(), 403);

        return $this->downloadImportFailureReport($request->user(), $token, 'employee_ficha');
    }

    public function create(Request $request): View|RedirectResponse
    {
        abort_unless($this->canManage(), 403);

        // En alta: quien gestiona ficha puede definir los requisitos iniciales.
        $canEditRequiresCourses = true;
        $canEditRequiresAcreditacion = true;
        $canEditRequiresPsicofisicos = true;
        $canViewRequirementFlags = true;

        $fichaEntry = null;
        $profile = new EmployeeFichaProfile([
            'document_type' => 'C',
            'employment_status' => EmployeeFichaProfile::STATUS_ACTIVO,
            'requires_courses' => true,
            'requires_acreditacion' => true,
            'requires_psicofisicos' => true,
        ]);

        $desde = $request->query('desde');

        if ($desde !== null) {
            $fichaEntry = PersonalRequisitionFichaEntry::query()
                ->pending()
                ->with(['requisition.position', 'requisition.city', 'requisition.contractType', 'requisition.client', 'profile'])
                ->find($desde);

            // Evita 404 opaco si el pendiente ya se movió o el id no existe.
            if ($fichaEntry === null) {
                return redirect()
                    ->route('gestion-humana.ficha-empleados.employees.index', ['estado' => 'pendientes'])
                    ->withErrors([
                        'form' => 'El registro pendiente no está disponible (puede haber sido movido a ficha o eliminado). Seleccione otro en el listado.',
                    ]);
            }

            $profile = $this->profilePrefill->buildForEntry($fichaEntry);
        }

        return view('areas.gestion_humana.ficha-empleados.employees.create-ficha', [
            'fichaEntry' => $fichaEntry,
            'profile' => $profile,
            'isRehire' => $fichaEntry?->isRehirePending() ?? false,
            'requisitionReference' => $fichaEntry?->requisition
                ? $this->profilePrefill->requisitionReferenceForEntry($fichaEntry)
                : null,
            'catalogs' => $this->catalogService->optionsForForms(),
            'subTabs' => $this->getFichaEmpleadosSubTabs('empleados'),
            'canEditRequiresCourses' => $canEditRequiresCourses,
            'canEditRequiresAcreditacion' => $canEditRequiresAcreditacion,
            'canEditRequiresPsicofisicos' => $canEditRequiresPsicofisicos,
            'canViewRequirementFlags' => $canViewRequirementFlags,
            'stayInPendientesUntilLetter' => $fichaEntry !== null
                && $this->operationalGate->contractRequiresCompleteFicha(),
        ]);
    }

    public function store(StoreManualEmployeeFichaRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $userId = $request->user()->id;
        $fichaEntryId = $validated['ficha_entry_id'] ?? null;

        try {
            if ($fichaEntryId !== null) {
                $promoteToFicha = $this->operationalGate->shouldPromotePendingOnManage();

                $entry = DB::transaction(function () use ($request, $validated, $userId, $fichaEntryId, $promoteToFicha): PersonalRequisitionFichaEntry {
                    $entry = PersonalRequisitionFichaEntry::query()->pending()->findOrFail($fichaEntryId);

                    $hiredDocument = trim($validated['hired_document']);
                    $firstSurname = trim((string) ($validated['first_surname'] ?? $entry->first_surname));
                    $secondSurname = isset($validated['second_surname']) ? trim((string) $validated['second_surname']) : $entry->second_surname;
                    $firstName = trim((string) ($validated['first_name'] ?? $entry->first_name));
                    $secondName = isset($validated['second_name']) ? trim((string) $validated['second_name']) : $entry->second_name;

                    $nameParts = array_filter([$firstSurname, $secondSurname, $firstName, $secondName], fn ($v) => $v !== null && $v !== '');
                    $computedFullName = $nameParts !== [] ? implode(' ', $nameParts) : trim((string) ($validated['hired_full_name'] ?? $entry->hired_full_name));

                    $entryPayload = [
                        'hired_document' => $hiredDocument,
                        'first_surname' => $firstSurname ?: null,
                        'second_surname' => $secondSurname ?: null,
                        'first_name' => $firstName ?: null,
                        'second_name' => $secondName ?: null,
                        'hired_full_name' => $computedFullName,
                    ];

                    // Con el segundo parámetro activo, el perfil se guarda y el registro
                    // permanece en Pendientes hasta generar la carta de contratación.
                    if ($promoteToFicha) {
                        $entryPayload['moved_to_ficha_at'] = now();
                        $entryPayload['moved_to_ficha_by'] = $userId;
                    }

                    $entry->update($entryPayload);

                    $profile = $entry->profile ?? new EmployeeFichaProfile(['personal_requisition_ficha_entry_id' => $entry->id]);

                    $profileAttributes = $this->mergeProfilePayrollExtra(
                        $profile,
                        collect($validated)
                            ->except(['hired_document', 'hired_full_name', 'ficha_entry_id'])
                            ->merge([
                                'personal_requisition_ficha_entry_id' => $entry->id,
                                'document_number' => $hiredDocument,
                                'full_name' => $computedFullName,
                                'first_surname' => $firstSurname ?: null,
                                'second_surname' => $secondSurname ?: null,
                                'first_name' => $firstName ?: null,
                                'second_name' => $secondName ?: null,
                            ])
                            ->all(),
                    );

                    $profileAttributes = $this->mergeWorkCityFromRequisitionIfMissing($entry, $profileAttributes);
                    $profileAttributes = $this->applyRequirementFlagsForCreate($request, $profileAttributes);

                    $profile->fill($profileAttributes);
                    $profile->employment_status = EmployeeFichaProfile::STATUS_ACTIVO;
                    $profile->termination_date = null;
                    $profile->save();

                    $this->profileCatalogSync->syncAndSave($profile);

                    if ($promoteToFicha) {
                        $this->employmentPeriodService->openOrSyncActivePeriod(
                            $entry,
                            $profile->fresh()->getAttributes(),
                            $userId,
                            $entry->personal_requisition_id,
                        );
                        $this->employmentPeriodService->syncProfileFromActivePeriod($entry, $profile)->save();
                    }

                    return $entry->fresh(['requisition', 'profile']);
                });

                $this->enqueueCursoPendingIfEligible($entry, $userId);

                $isRehire = ($entry->employmentPeriods()->count() ?? 0) > 1
                    || $entry->isRehirePending();

                $metadata = [
                    'hired_document' => $entry->hired_document,
                    'source' => $isRehire ? 'rehire' : 'waiting_list',
                    'promoted_to_ficha' => $promoteToFicha,
                ];

                if ($entry->personal_requisition_id !== null) {
                    $metadata['requisition_id'] = $entry->personal_requisition_id;
                }

                $this->auditLogService->logEvent(
                    eventType: 'ficha_entry',
                    action: $promoteToFicha
                        ? ($isRehire ? 'rehire' : 'promote')
                        : 'update',
                    metadata: $metadata,
                    model: $entry,
                );

                if (! $promoteToFicha) {
                    return redirect()
                        ->route('gestion-humana.ficha-empleados.employees.index', ['estado' => 'pendientes'])
                        ->with('status', 'Ficha guardada. Genere la carta de contratación para pasar a En ficha.');
                }

                return redirect()
                    ->route('gestion-humana.ficha-empleados.employees.index')
                    ->with('status', $isRehire
                        ? 'Reingreso registrado correctamente.'
                        : 'Empleado movido a Ficha empleados correctamente.');
            }

            $entry = DB::transaction(function () use ($request, $validated, $userId): PersonalRequisitionFichaEntry {
                $hiredDocument = trim($validated['hired_document']);
                $firstSurname = trim((string) ($validated['first_surname'] ?? ''));
                $secondSurname = isset($validated['second_surname']) ? trim((string) $validated['second_surname']) : null;
                $firstName = trim((string) ($validated['first_name'] ?? ''));
                $secondName = isset($validated['second_name']) ? trim((string) $validated['second_name']) : null;

                $nameParts = array_filter([$firstSurname, $secondSurname, $firstName, $secondName], fn ($v) => $v !== null && $v !== '');
                $computedFullName = $nameParts !== [] ? implode(' ', $nameParts) : trim((string) ($validated['hired_full_name'] ?? ''));

                $entry = PersonalRequisitionFichaEntry::query()->create([
                    'personal_requisition_id' => null,
                    'hired_document' => $hiredDocument,
                    'first_surname' => $firstSurname ?: null,
                    'second_surname' => $secondSurname ?: null,
                    'first_name' => $firstName ?: null,
                    'second_name' => $secondName ?: null,
                    'hired_full_name' => $computedFullName,
                    'moved_to_ficha_at' => now(),
                    'moved_to_ficha_by' => $userId,
                    'created_by' => $userId,
                ]);

                $profileAttributes = collect($validated)
                    ->except(['hired_document', 'hired_full_name', 'ficha_entry_id'])
                    ->merge([
                        'personal_requisition_ficha_entry_id' => $entry->id,
                        'document_number' => $hiredDocument,
                        'full_name' => $computedFullName,
                        'first_surname' => $firstSurname ?: null,
                        'second_surname' => $secondSurname ?: null,
                        'first_name' => $firstName ?: null,
                        'second_name' => $secondName ?: null,
                        'employment_status' => EmployeeFichaProfile::STATUS_ACTIVO,
                    ])
                    ->all();

                $profileAttributes = $this->applyRequirementFlagsForCreate($request, $profileAttributes);

                $profile = EmployeeFichaProfile::query()->create($profileAttributes);
                $this->profileCatalogSync->syncAndSave($profile);

                $this->employmentPeriodService->openOrSyncActivePeriod(
                    $entry,
                    $profile->fresh()->getAttributes(),
                    $userId,
                    null,
                );
                $this->employmentPeriodService->syncProfileFromActivePeriod($entry, $profile)->save();

                return $entry->fresh(['profile']);
            });

            $this->enqueueCursoPendingIfEligible($entry, $userId);

            $this->auditLogService->logEvent(
                eventType: 'ficha_entry',
                action: 'create',
                metadata: [
                    'hired_document' => $entry->hired_document,
                    'source' => 'manual',
                ],
                model: $entry,
            );

            return redirect()
                ->route('gestion-humana.ficha-empleados.employees.ficha.edit', $entry)
                ->with('status', 'Empleado creado en ficha correctamente.');
        } catch (ValidationException $e) {
            // Regla de negocio (p. ej. «El empleado ya tiene un vinculo laboral activo»):
            // debe mostrarse el motivo real en el formulario, nunca el mensaje genérico.
            throw $e;
        } catch (ModelNotFoundException $e) {
            report($e);

            return back()
                ->withInput()
                ->withErrors([
                    'ficha_entry_id' => 'El registro pendiente ya no está disponible (puede haber sido movido a ficha). Vuelva al listado de pendientes e intente de nuevo.',
                ]);
        } catch (Throwable $e) {
            // Código de incidente para poder cruzar el aviso del usuario con el log
            // sin exponer trazas técnicas a usuarios operativos.
            $incidentCode = 'FICHA-'.now()->format('Ymd-His').'-'.strtoupper(Str::random(4));

            Log::error('Ficha empleados: fallo al guardar empleado en ficha.', [
                'incident_code' => $incidentCode,
                'user_id' => $request->user()?->id,
                'ficha_entry_id' => $fichaEntryId,
                'hired_document' => $validated['hired_document'] ?? null,
                'exception_class' => $e::class,
                'exception_message' => $e->getMessage(),
                'exception' => $e,
            ]);

            $message = 'No se pudo guardar el empleado. Código de incidente: '.$incidentCode
                .'. Contacte a soporte indicando ese código, la cédula del empleado y la hora del intento.';

            if ($request->user()?->can('manage.users')) {
                $message .= ' Detalle técnico: '.$e::class.': '.Str::limit($e->getMessage(), 300);
            }

            return back()
                ->withInput()
                ->withErrors(['form' => $message]);
        }
    }

    public function editFicha(PersonalRequisitionFichaEntry $fichaEntry): View
    {
        $this->authorizeView();

        $canManage = $this->canManage();
        // Decisión de producto: quien edita la ficha administra los tres requisitos
        // (cursos, acreditación y psicofísicos) sin depender de otros módulos.
        $canEditRequiresCourses = $canManage;
        $canEditRequiresAcreditacion = $canManage;
        // 2B: quien edita Ficha puede activar/inactivar «Requiere psicofísicos» sin mt_st_04.edit.
        $canEditRequiresPsicofisicos = $canManage;
        $canViewRequirementFlags = $canManage;
        $fichaEntry->load(['requisition.position', 'requisition.city', 'requisition.client', 'requisition.contractType', 'profile', 'activeEmploymentPeriod']);
        $profile = $fichaEntry->profile ?? $this->profilePrefill->prefillForEntry($fichaEntry);

        if ($canManage) {
            $this->profilePrefill->ensureWorkCityFromRequisition($fichaEntry, $profile);
            $profile->refresh();
            $this->employmentPeriodService->ensureOpenPeriodIfProfileActive(
                $fichaEntry,
                (int) (auth()->id() ?? $fichaEntry->moved_to_ficha_by ?? 1),
            );
        }

        // Desvinculados sin periodo cerrado (import/legado): crear/cerrar periodo para poder generar cartas.
        if ($canManage || $this->canTerminate()) {
            $this->employmentPeriodService->ensureClosedPeriodIfProfileDesvinculado(
                $fichaEntry,
                (int) (auth()->id() ?? $fichaEntry->moved_to_ficha_by ?? 1),
            );
        }

        $activePeriod = $this->employmentPeriodService->activePeriod($fichaEntry);
        $employmentHistory = $this->employmentPeriodService->historyForEntry($fichaEntry);
        $letterPeriod = $this->resolveLetterPeriod($employmentHistory, $profile, $activePeriod);
        $documentNumber = $this->resolveEntryDocumentNumber($fichaEntry, $profile);
        $employeeCursos = $this->employeeCursosForDocumentNumber($documentNumber);
        $employeeAcreditaciones = $this->employeeAcreditacionesForDocumentNumber($documentNumber);
        $employeePsicofisicos = $this->employeePsicofisicosForDocumentNumber($documentNumber);
        $canViewEmployeeLookups = $this->fichaEmpleadosAccess->canView(auth()->user());
        // Icono/modal psicofísicos solo si la ficha exige el requisito (requires_psicofisicos).
        $canViewEmployeePsicofisicos = $canViewEmployeeLookups && (bool) ($profile->requires_psicofisicos ?? false);
        $canGenerateLetters = $this->canGenerateLetters($letterPeriod);
        $canGenerateContratacionLetters = $this->canGenerateContratacionLetters($activePeriod);
        // Icono/modal en desvinculado: manage o terminate (tipos genéricos); desvinculación sigue exigiendo terminate.
        $canShowClosedLetterActions = $letterPeriod !== null
            && $letterPeriod->status === EmployeeFichaEmploymentPeriod::STATUS_CERRADO
            && ($canGenerateLetters || $canManage);

        return view('areas.gestion_humana.ficha-empleados.employees.edit-ficha', [
            'entry' => $fichaEntry,
            'profile' => $profile->fresh() ?? $profile,
            'requisitionReference' => $fichaEntry->requisition
                ? $this->profilePrefill->requisitionReferenceForEntry($fichaEntry)
                : null,
            'activePeriod' => $activePeriod,
            'employmentHistory' => $employmentHistory,
            'letterPeriod' => $letterPeriod,
            'canManage' => $canManage,
            'canGenerateLetters' => $canGenerateLetters,
            'canGenerateContratacionLetters' => $canGenerateContratacionLetters,
            'canShowClosedLetterActions' => $canShowClosedLetterActions,
            'letterGenerateTypes' => $this->letterGenerateTypesBuilder->build(
                $activePeriod,
                $letterPeriod,
                $canGenerateContratacionLetters,
                $canGenerateLetters,
                $canManage,
            ),
            'canTerminate' => $this->canTerminate() && $activePeriod !== null,
            'catalogs' => $this->catalogService->optionsForForms(),
            'subTabs' => $this->getFichaEmpleadosSubTabs('empleados'),
            'employeeCursos' => $employeeCursos,
            'employeeAcreditaciones' => $employeeAcreditaciones,
            'employeePsicofisicos' => $employeePsicofisicos,
            'canViewEmployeeCursos' => $canViewEmployeeLookups,
            'canViewEmployeeAcreditaciones' => $canViewEmployeeLookups,
            'canViewEmployeePsicofisicos' => $canViewEmployeePsicofisicos,
            'canEditRequiresCourses' => $canEditRequiresCourses,
            'canEditRequiresAcreditacion' => $canEditRequiresAcreditacion,
            'canEditRequiresPsicofisicos' => $canEditRequiresPsicofisicos,
            'canViewRequirementFlags' => $canViewRequirementFlags,
        ]);
    }

    public function employeeCursos(PersonalRequisitionFichaEntry $fichaEntry): JsonResponse
    {
        abort_unless($this->fichaEmpleadosAccess->canView(auth()->user()), 403);

        $fichaEntry->loadMissing('profile');
        $documentNumber = $this->resolveEntryDocumentNumber($fichaEntry, $fichaEntry->profile);
        $cursos = $this->employeeCursosForDocumentNumber($documentNumber);

        return response()->json([
            'document_number' => $documentNumber,
            'data' => $cursos->map(fn (EmployeeCurso $curso): array => [
                'id' => $curso->id,
                'tipo_curso' => $curso->cursoTipo?->tipo_curso,
                'fecha_expedicion' => optional($curso->fecha_expedicion)?->format('Y-m-d'),
                'numero_curso' => $curso->numero_curso,
                'vigencia' => $curso->computeVigencia(),
                'estado' => $curso->estado,
                'has_document' => $curso->hasDocument(),
                'document_original_name' => $curso->document_original_name,
                'document_url' => $curso->hasDocument()
                    ? route('gestion-humana.ficha-empleados.employees.cursos.document', [$fichaEntry, $curso])
                    : null,
            ])->values(),
        ]);
    }

    public function downloadEmployeeCursoDocument(
        PersonalRequisitionFichaEntry $fichaEntry,
        EmployeeCurso $employeeCurso,
    ): StreamedResponse|Response {
        abort_unless($this->fichaEmpleadosAccess->canView(auth()->user()), 403);

        $fichaEntry->loadMissing('profile');
        $documentNumber = $this->resolveEntryDocumentNumber($fichaEntry, $fichaEntry->profile);

        abort_unless(
            $documentNumber !== '' && hash_equals($documentNumber, (string) $employeeCurso->document_number),
            404,
        );
        abort_unless($employeeCurso->hasDocument(), 404);

        $disk = Storage::disk($this->cursoDocumentService->disk());
        $path = (string) $employeeCurso->document_path;
        abort_unless($disk->exists($path), 404);

        return $disk->download(
            $path,
            $employeeCurso->document_original_name ?: basename($path),
        );
    }

    public function updateFicha(UpdateEmployeeFichaProfileRequest $request, PersonalRequisitionFichaEntry $fichaEntry): RedirectResponse
    {
        $fichaEntry->load('profile');
        $profile = $fichaEntry->profile ?? $this->profilePrefill->prefillForEntry($fichaEntry);
        $before = $this->profileAuditSnapshot($profile);

        $validated = $request->validated();
        $attributes = $this->mergeProfilePayrollExtra($profile, $validated);
        $attributes['phone_secondary'] = $request->input('phone_secondary');
        $attributes = $this->mergeWorkCityFromRequisitionIfMissing($fichaEntry, $attributes);

        $user = $request->user();
        if ($user !== null && $this->canManage()) {
            // Quien edita la ficha controla los tres requisitos (decisión de producto).
            $attributes['requires_courses'] = $request->boolean('requires_courses');
            $attributes['requires_acreditacion'] = $request->boolean('requires_acreditacion');
            $attributes['requires_psicofisicos'] = $request->boolean('requires_psicofisicos');
        }

        $firstSurname = trim((string) ($attributes['first_surname'] ?? $profile->first_surname));
        $secondSurname = array_key_exists('second_surname', $attributes) ? trim((string) $attributes['second_surname']) : $profile->second_surname;
        $firstName = trim((string) ($attributes['first_name'] ?? $profile->first_name));
        $secondName = array_key_exists('second_name', $attributes) ? trim((string) $attributes['second_name']) : $profile->second_name;

        $nameParts = array_filter([$firstSurname, $secondSurname, $firstName, $secondName], fn ($v) => $v !== null && $v !== '');
        $computedFullName = $nameParts !== [] ? implode(' ', $nameParts) : $profile->full_name;
        $attributes['full_name'] = $computedFullName;

        $fichaEntry->update([
            'first_surname' => $firstSurname ?: null,
            'second_surname' => $secondSurname ?: null,
            'first_name' => $firstName ?: null,
            'second_name' => $secondName ?: null,
            'hired_full_name' => $computedFullName ?: $fichaEntry->hired_full_name,
        ]);

        $profile->fill($attributes);
        $profile->save();

        $this->profileCatalogSync->syncAndSave($profile);

        // 1) Resolver primero el estado final del perfil: la fecha de desvinculación del
        //    formulario manda sobre el estado, antes de tocar el historial de vínculos.
        if (array_key_exists('termination_date', $validated)) {
            $profile->termination_date = $validated['termination_date'];
            $profile->syncEmploymentStatusFromTerminationDate();
            $profile->save();
        }

        $profile->refresh();

        // 2) Vínculo: solo se sincroniza si el perfil quedó vigente. Un desvinculado no
        //    abre periodo nuevo al guardar la ficha (antes creaba un vínculo duplicado
        //    con la misma fecha de ingreso y el cargo actual).
        $activePeriod = $this->employmentPeriodService->syncActivePeriodFromProfileAttributes(
            $fichaEntry,
            $profile->getAttributes(),
            (int) $request->user()->id,
        );

        // 3) El perfil se refresca desde el vínculo SOLO si hay vínculo activo; con el
        //    último cierre, `syncProfileFromActivePeriod` revertía en silencio los cambios
        //    de cargo/salario recién guardados.
        if ($activePeriod !== null && $activePeriod->isActive()) {
            $this->employmentPeriodService->syncProfileFromActivePeriod($fichaEntry, $profile)->save();
        }

        $profile->refresh();

        if ($profile->employment_status === EmployeeFichaProfile::STATUS_ACTIVO) {
            $this->employmentPeriodService->ensureOpenPeriodIfProfileActive(
                $fichaEntry,
                (int) $request->user()->id,
            );
        }

        $after = $this->profileAuditSnapshot($profile);

        if ($before['employment_status'] !== $after['employment_status']) {
            $this->auditLogService->logModelChange(
                eventType: 'ficha_profile',
                action: 'status_change',
                model: $profile,
                before: ['employment_status' => $before['employment_status']],
                after: ['employment_status' => $after['employment_status']],
                metadata: ['document_number' => $profile->document_number],
            );
        } else {
            [$oldValues, $newValues] = $this->diffProfileAuditFields($before, $after);

            if ($oldValues !== []) {
                $this->auditLogService->logModelChange(
                    eventType: 'ficha_profile',
                    action: 'update',
                    model: $profile,
                    before: $oldValues,
                    after: $newValues,
                );
            }
        }

        return redirect()
            ->route('gestion-humana.ficha-empleados.employees.ficha.edit', $fichaEntry)
            ->with('status', 'Ficha de empleado actualizada.');
    }

    /**
     * Consulta previa: devuelve las novedades que se cruzan con el retiro para que el modal
     * avise antes de enviar (la aprobación se exige igual en el POST).
     */
    public function terminateNovedadesCheck(Request $request, PersonalRequisitionFichaEntry $fichaEntry): JsonResponse
    {
        abort_unless($this->canTerminate(), 403);

        $validated = $request->validate([
            'last_work_day' => ['required', 'date'],
            'termination_date' => ['required', 'date'],
        ]);

        $fichaEntry->loadMissing('profile');
        $documentNumber = (string) ($fichaEntry->hired_document ?: $fichaEntry->profile?->document_number);

        $conflicts = $this->novedadesConflictService->findConflicts(
            $documentNumber,
            $validated['last_work_day'],
            $validated['termination_date'],
        );

        return response()->json([
            'has_conflicts' => $conflicts !== [],
            'conflicts' => $conflicts,
        ]);
    }

    public function terminate(TerminateEmployeeFichaRequest $request, PersonalRequisitionFichaEntry $fichaEntry): RedirectResponse
    {
        abort_unless($this->canTerminate(), 403);

        $fichaEntry->load('profile');
        $beforeStatus = $fichaEntry->profile?->employment_status;
        $validated = $request->validated();
        $documentNumber = (string) ($fichaEntry->hired_document ?: $fichaEntry->profile?->document_number);

        // Cruce con novedades MT-GH-04: no bloquea, pero exige aprobación explícita con motivo.
        $novedadesConflicts = $this->novedadesConflictService->assertAcknowledged(
            $documentNumber,
            (string) $validated['last_work_day'],
            (string) $validated['termination_date'],
            $request->boolean('novedades_conflict_ack'),
            (string) ($validated['novedades_conflict_reason'] ?? ''),
        );

        DB::transaction(function () use ($request, $fichaEntry, $validated): void {
            $closedPeriod = $this->employmentPeriodService->closeActivePeriod(
                $fichaEntry,
                $validated,
                (int) $request->user()->id,
            );
            $this->employmentPeriodService->syncProfileAfterTermination($fichaEntry);
            $this->terminationFollowupService->ensureForClosedPeriod(
                $closedPeriod,
                $fichaEntry->fresh(),
                (int) $request->user()->id,
            );
        });

        $fichaEntry->load('profile');

        if ($beforeStatus !== EmployeeFichaProfile::STATUS_DESVINCULADO) {
            $this->auditLogService->logModelChange(
                eventType: 'ficha_profile',
                action: 'status_change',
                model: $fichaEntry->profile,
                before: ['employment_status' => $beforeStatus ?? EmployeeFichaProfile::STATUS_ACTIVO],
                after: ['employment_status' => EmployeeFichaProfile::STATUS_DESVINCULADO],
                metadata: ['document_number' => $fichaEntry->hired_document],
            );
        }

        $this->auditLogService->logEvent(
            eventType: 'employment_period',
            action: 'close',
            metadata: array_merge([
                'document_number' => $fichaEntry->hired_document,
                'termination_cause_code' => $validated['termination_cause_code'],
                'is_rehireable' => (bool) $validated['is_rehireable'],
            ], $novedadesConflicts === []
                ? ['novedades_conflict_approved' => false]
                : $this->novedadesConflictService->approvalAuditMetadata(
                    $novedadesConflicts,
                    (string) $validated['novedades_conflict_reason'],
                )),
            model: $fichaEntry,
        );

        // Traza dedicada: quién aprobó desvincular con novedades vigentes y con qué motivo.
        if ($novedadesConflicts !== []) {
            $this->auditLogService->logEvent(
                eventType: 'termination_novedades',
                action: 'approve',
                reason: (string) $validated['novedades_conflict_reason'],
                metadata: array_merge([
                    'document_number' => $documentNumber,
                    'approved_by_user_id' => (int) $request->user()->id,
                    'approved_by_name' => (string) $request->user()->name,
                ], $this->novedadesConflictService->approvalAuditMetadata(
                    $novedadesConflicts,
                    (string) $validated['novedades_conflict_reason'],
                )),
                model: $fichaEntry,
            );
        }

        return redirect()
            ->route('gestion-humana.ficha-empleados.employees.ficha.edit', $fichaEntry)
            ->with('status', $novedadesConflicts === []
                ? 'Desvinculación registrada correctamente.'
                : 'Desvinculación registrada con aprobación de novedades vigentes.');
    }

    /**
     * @return array<string, string>
     */
    private static function estadoFilterLabels(): array
    {
        return [
            'pendientes' => 'Pendientes',
            'en_ficha' => 'En ficha',
        ];
    }

    private function resolveEstadoFilter(Request $request): string
    {
        $estado = trim($request->string('estado')->toString());

        return array_key_exists($estado, self::estadoFilterLabels()) ? $estado : 'en_ficha';
    }

    /**
     * @return array<string, string>
     */
    private static function employmentStatusFilterLabels(): array
    {
        /** @var array<string, string> $labels */
        $labels = config('employee_ficha.employment_status', []);

        return $labels;
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    private function resolveEmploymentStatusFilter(Request $request, string $estado): array
    {
        if ($estado !== 'en_ficha') {
            return [null, 'none'];
        }

        if (! $request->has('employment_status')) {
            return [EmployeeFichaProfile::STATUS_ACTIVO, 'default_activo'];
        }

        $status = trim($request->string('employment_status')->toString());

        if ($status === '' || $status === 'todos') {
            return [null, 'todos'];
        }

        if (array_key_exists($status, self::employmentStatusFilterLabels())) {
            return [$status, $status];
        }

        return [EmployeeFichaProfile::STATUS_ACTIVO, 'default_activo'];
    }

    /**
     * @return Builder<PersonalRequisitionFichaEntry>
     */
    private function entryListQuery(
        string $q,
        string $estado,
        ?string $employmentStatus = null,
        string $cargo = '',
        string $cliente = '',
        string $ciudad = '',
        ?string $fechaDesde = null,
        ?string $fechaHasta = null,
    ): Builder {
        return PersonalRequisitionFichaEntry::query()
            ->with(['requisition.position', 'requisition.client', 'requisition.city', 'movedBy', 'profile'])
            ->when(
                $estado === 'en_ficha',
                fn (Builder $query) => $query->inFicha(),
                fn (Builder $query) => $query->pending()
            )
            ->when(
                $estado === 'en_ficha' && $employmentStatus !== null,
                fn (Builder $query) => $query->withEmploymentStatus($employmentStatus)
            )
            ->when($q !== '', function (Builder $query) use ($q): void {
                $query->where(function (Builder $inner) use ($q): void {
                    $inner->where('hired_document', 'like', "%{$q}%")
                        ->orWhere('hired_full_name', 'like', "%{$q}%")
                        ->orWhereHas('requisition', fn (Builder $r) => $r->where('code', 'like', "%{$q}%"));
                });
            })
            ->when($cargo !== '', function (Builder $query) use ($cargo): void {
                $query->where(function (Builder $inner) use ($cargo): void {
                    $inner->whereHas('profile', fn (Builder $p) => $p->where('position_name', $cargo))
                        ->orWhereHas('requisition.position', fn (Builder $p) => $p->where('name', $cargo));
                });
            })
            ->when($cliente !== '', function (Builder $query) use ($cliente): void {
                // Misma lógica de visualización: work_center del perfil o cliente de la RQ.
                $query->where(function (Builder $inner) use ($cliente): void {
                    $inner->whereHas('profile', fn (Builder $p) => $p->where('work_center_name', $cliente))
                        ->orWhereHas('requisition.client', fn (Builder $c) => $c->where('name', $cliente));
                });
            })
            ->when($ciudad !== '', function (Builder $query) use ($ciudad): void {
                $query->where(function (Builder $inner) use ($ciudad): void {
                    $inner->whereHas('profile', fn (Builder $p) => $p->where('residence_city_name', $ciudad))
                        ->orWhereHas('requisition.city', fn (Builder $c) => $c->where('name', $ciudad));
                });
            })
            ->when(
                $fechaDesde !== null && $fechaHasta !== null,
                fn (Builder $query) => $query->hireDateBetween($fechaDesde, $fechaHasta)
            );
    }

    /**
     * Opciones de select para filtros de Pendientes (valores presentes en RQ).
     *
     * @return array{cargo: list<array{value: string, label: string}>, cliente: list<array{value: string, label: string}>, ciudad: list<array{value: string, label: string}>}
     */
    private function pendingFilterOptions(): array
    {
        return [
            'cargo' => $this->pendingCatalogOptions('position'),
            'cliente' => $this->pendingCatalogOptions('client'),
            'ciudad' => $this->pendingCatalogOptions('city'),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function pendingCatalogOptions(string $relation): array
    {
        [$catalogTable, $foreignKey] = match ($relation) {
            'position' => ['requisition_positions', 'position_id'],
            'client' => ['requisition_clients', 'client_id'],
            'city' => ['requisition_cities', 'city_id'],
            default => ['', ''],
        };

        if ($catalogTable === '') {
            return [];
        }

        return PersonalRequisitionFichaEntry::query()
            ->pending()
            ->join(
                'personal_requisitions',
                'personal_requisitions.id',
                '=',
                'personal_requisition_ficha_entries.personal_requisition_id',
            )
            ->join(
                $catalogTable,
                $catalogTable.'.id',
                '=',
                'personal_requisitions.'.$foreignKey,
            )
            ->whereNotNull($catalogTable.'.name')
            ->where($catalogTable.'.name', '!=', '')
            ->distinct()
            ->orderBy($catalogTable.'.name')
            ->pluck($catalogTable.'.name')
            ->map(fn ($name): string => trim((string) $name))
            ->filter(fn (string $name): bool => $name !== '')
            ->unique()
            ->values()
            ->map(fn (string $name): array => [
                'value' => $name,
                'label' => $name,
            ])
            ->all();
    }

    private function authorizeView(): void
    {
        abort_unless($this->fichaEmpleadosAccess->canView(auth()->user()), 403);
    }

    /**
     * Encola en «Nuevos sin curso» tras ingreso a ficha (post go-live). Idempotente.
     */
    private function enqueueCursoPendingIfEligible(PersonalRequisitionFichaEntry $entry, int $userId): void
    {
        $profile = $entry->profile;
        $documentNumber = trim((string) ($profile?->document_number ?? $entry->hired_document ?? ''));

        if ($documentNumber === '') {
            return;
        }

        $payload = [
            'document_number' => $documentNumber,
            'full_name' => $profile?->full_name ?? $entry->hired_full_name,
            'employee_ficha_profile_id' => $profile?->id,
            'personal_requisition_ficha_entry_id' => $entry->id,
            'enqueued_by' => $userId,
        ];

        $this->cursoPendingService->enqueueIfEligible($payload);
        $this->acreditacionPendingService->enqueueIfEligible($payload);
    }

    /**
     * Aplica flags de requisitos en alta / Gestionar empleado (create/store).
     * Si el request no trae el campo, no se fuerza (queda default de BD o valor ya presente).
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function applyRequirementFlagsForCreate(Request $request, array $attributes): array
    {
        unset($attributes['requires_courses'], $attributes['requires_acreditacion'], $attributes['requires_psicofisicos']);

        if ($request->exists('requires_courses')) {
            $attributes['requires_courses'] = $request->boolean('requires_courses');
        }

        if ($request->exists('requires_acreditacion')) {
            $attributes['requires_acreditacion'] = $request->boolean('requires_acreditacion');
        }

        if ($request->exists('requires_psicofisicos')) {
            $attributes['requires_psicofisicos'] = $request->boolean('requires_psicofisicos');
        }

        return $attributes;
    }

    private function mergeProfilePayrollExtra(EmployeeFichaProfile $profile, array $attributes): array
    {
        $existing = is_array($profile->payroll_extra) ? $profile->payroll_extra : [];

        if (isset($attributes['payroll_extra']) && is_array($attributes['payroll_extra'])) {
            $attributes['payroll_extra'] = array_merge($existing, $attributes['payroll_extra']);
        } elseif (array_key_exists('birth_date', $attributes)) {
            $attributes['payroll_extra'] = $existing;
        }

        return EmployeeFichaProfile::syncAgeAttributesFromBirthDate($attributes);
    }

    private function canManage(): bool
    {
        return $this->fichaEmpleadosAccess->canManage(auth()->user());
    }

    private function resolveEntryDocumentNumber(
        PersonalRequisitionFichaEntry $fichaEntry,
        ?EmployeeFichaProfile $profile = null,
    ): string {
        $fromProfile = trim((string) ($profile?->document_number ?? ''));
        if ($fromProfile !== '') {
            return $fromProfile;
        }

        return trim((string) ($fichaEntry->hired_document ?? ''));
    }

    /**
     * @return Collection<int, EmployeeCurso>
     */
    private function employeeCursosForDocumentNumber(string $documentNumber): Collection
    {
        if ($documentNumber === '') {
            return collect();
        }

        return EmployeeCurso::query()
            ->with('cursoTipo')
            ->where('document_number', $documentNumber)
            ->orderByDesc('fecha_expedicion')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Acreditaciones del empleado (consulta desde ficha, mismo criterio de cédula que cursos).
     *
     * @return Collection<int, AcreditacionAcreditado>
     */
    private function employeeAcreditacionesForDocumentNumber(string $documentNumber): Collection
    {
        if ($documentNumber === '') {
            return collect();
        }

        return AcreditacionAcreditado::query()
            ->where('document_number', $documentNumber)
            ->orderByDesc('vigencia_acr')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Registros MT-ST-04 del empleado (consulta psicofísicos / psicosensométricos desde ficha).
     *
     * @return Collection<int, MtSt04Registro>
     */
    private function employeePsicofisicosForDocumentNumber(string $documentNumber): Collection
    {
        if ($documentNumber === '') {
            return collect();
        }

        return MtSt04Registro::query()
            ->where('document_number', $documentNumber)
            ->orderByDesc('fecha_examen_1')
            ->orderByDesc('id')
            ->get();
    }

    private function canTerminate(): bool
    {
        return $this->fichaEmpleadosAccess->canTerminate(auth()->user());
    }

    /**
     * @param  Collection<int, EmployeeFichaEmploymentPeriod>  $employmentHistory
     */
    private function resolveLetterPeriod(
        Collection $employmentHistory,
        EmployeeFichaProfile $profile,
        ?EmployeeFichaEmploymentPeriod $activePeriod = null,
    ): ?EmployeeFichaEmploymentPeriod {
        $closedPeriod = $employmentHistory
            ->first(function (EmployeeFichaEmploymentPeriod $period): bool {
                return $period->status === EmployeeFichaEmploymentPeriod::STATUS_CERRADO;
            });

        // Desvinculado, o sin vínculo activo: usar el último período cerrado para cartas.
        if (
            $profile->employment_status === EmployeeFichaProfile::STATUS_DESVINCULADO
            || $activePeriod === null
        ) {
            return $closedPeriod;
        }

        return null;
    }

    private function canGenerateLetters(?EmployeeFichaEmploymentPeriod $letterPeriod): bool
    {
        return $this->canTerminate()
            && $letterPeriod !== null
            && $letterPeriod->status === EmployeeFichaEmploymentPeriod::STATUS_CERRADO;
    }

    private function canGenerateContratacionLetters(?EmployeeFichaEmploymentPeriod $activePeriod): bool
    {
        return $this->canManage()
            && $activePeriod !== null
            && $activePeriod->status === EmployeeFichaEmploymentPeriod::STATUS_ACTIVO;
    }

    private function canExportArchive(): bool
    {
        return $this->archivoAccess->canExportArchiveTemplate(auth()->user());
    }

    /**
     * @return array<string, mixed>
     */
    private function profileAuditSnapshot(EmployeeFichaProfile $profile): array
    {
        return [
            'document_number' => $profile->document_number,
            'employment_status' => $profile->employment_status,
            'hire_date' => $profile->hire_date?->toDateString(),
            'termination_date' => $profile->termination_date?->toDateString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function diffProfileAuditFields(array $before, array $after): array
    {
        $oldValues = [];
        $newValues = [];

        foreach ($before as $field => $beforeValue) {
            if ($field === 'employment_status') {
                continue;
            }

            $afterValue = $after[$field] ?? null;

            if ($beforeValue !== $afterValue) {
                $oldValues[$field] = $beforeValue;
                $newValues[$field] = $afterValue;
            }
        }

        return [$oldValues, $newValues];
    }

    /**
     * Si el formulario no envio ciudad de trabajo, completa desde requisition.city_id.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function mergeWorkCityFromRequisitionIfMissing(
        PersonalRequisitionFichaEntry $entry,
        array $attributes,
    ): array {
        if (filled($attributes['work_city_code'] ?? null) || filled($attributes['work_city_name'] ?? null)) {
            return $attributes;
        }

        $fromRequisition = $this->profilePrefill->workCityAttributesFromEntry($entry);

        if ($fromRequisition['work_city_code'] === null && $fromRequisition['work_city_name'] === null) {
            return $attributes;
        }

        return array_merge($attributes, $fromRequisition);
    }

    /**
     * @return array<string, mixed>
     */
    private function masivosExportAuditMetadata(
        int $rowCount,
        bool $hasDateRange,
        ?string $fechaDesde,
        ?string $fechaHasta,
    ): array {
        $metadata = ['row_count' => $rowCount];

        if ($hasDateRange && $fechaDesde !== null && $fechaHasta !== null) {
            $metadata['date_range'] = [
                'from' => $fechaDesde,
                'to' => $fechaHasta,
            ];
        }

        return $metadata;
    }
}
