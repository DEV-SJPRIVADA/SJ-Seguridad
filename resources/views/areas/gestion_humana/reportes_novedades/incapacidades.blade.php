<x-app-layout>
    @php
        $hasActiveFilters = \App\Support\ReportesNovedadesPeriodFilter::hasNonDefaultUiFilters($filters)
            || in_array((string) ($filters['extemporanea'] ?? ''), ['0', '1'], true);
    @endphp

    <x-slot name="header">
        @include('areas.gestion_humana.reportes_novedades.partials.subnav', ['subTabs' => $subTabs])
    </x-slot>

    <div
        class="page-section reportes-novedades-page req-manage-page"
        x-data="reportesNovedadesIncapacidades({
            lookupUrl: @js($lookupUrl),
            canEdit: @js($canEdit),
            canReview: @js($canReview),
            storeUrl: @js($storeUrl),
            activeFilterQuery: @js($activeFilterQuery ?? []),
            overlapsUrl: @js($overlapsUrl),
            overlapsSheet: @js($activeSheet),
        })"
        @rn-incapacidad-open-edit.window="openEdit($event.detail)"
        @rn-open-historial.window="openHistorial($event.detail)"
        {{-- Escape con el aviso de cruce abierto: cierra solo el aviso, no el formulario de alta. --}}
        @keydown.escape.window="if (overlapOpen) { $event.stopImmediatePropagation(); cancelOverlapConfirm(); }"
        @rn-incapacidad-open-adjuntos.window="openAdjuntos($event.detail)"
        @close-modal.window="if ($event.detail === 'rn-incapacidad-adjuntos') closePreview()"
        @keydown.escape.window="if (previewOpen) { $event.stopImmediatePropagation(); closePreview(); }"
    >
        <div class="app-container">
            @if (session('status'))
                <div class="alert alert--success">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert--danger">{{ session('error') }}</div>
            @endif

            <div class="panel">
                <div class="panel__body panel__body--compact req-manage-shell">
                    <details class="req-manage-shell__filters req-manage-filters req-manage-filters__panel" @if ($hasActiveFilters) open @endif>
                        <summary class="req-manage-filters__panel-toggle">
                            <span>Filtros</span>
                            @if ($hasActiveFilters)
                                <span class="req-manage-filters__panel-badge">Activos</span>
                            @endif
                        </summary>
                        <div class="req-manage-filters__panel-body">
                            <form method="GET" action="{{ route('gestion-humana.reportes-novedades.incapacidades') }}" class="req-manage-filters">
                                @include('areas.gestion_humana.reportes_novedades.partials.period-filters', [
                                    'filters' => $filters,
                                    'clearUrl' => route('gestion-humana.reportes-novedades.incapacidades'),
                                    'canExport' => $canExport,
                                    'exportUrl' => $exportUrl,
                                    'fechaDesdeLabel' => 'Inicio desde',
                                    'fechaHastaLabel' => 'Inicio hasta',
                                    'showExtemporaneaFilter' => true,
                                ])
                            </form>
                        </div>
                    </details>

                    <div class="cursos-registros-page__table-toolbar">
                        <p class="req-manage-filters__meta">
                            <strong id="rn-incapacidades-count">…</strong>
                            <span>registro(s)</span>
                        </p>
                        <div class="cursos-registros-page__table-actions">
                            <button
                                type="button"
                                class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                title="Historial de la hoja"
                                aria-label="Historial de la hoja"
                                x-on:click.prevent="openHistorial({ url: @js($historialUrl), filterable: true })"
                            >
                                <x-lucide-history width="18" height="18" aria-hidden="true" />
                            </button>
                            @if ($canEdit)
                                <button
                                    type="button"
                                    class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary"
                                    x-on:click.prevent="openCreate()"
                                    title="Nueva incapacidad"
                                    aria-label="Nueva incapacidad"
                                >
                                    <x-lucide-plus width="18" height="18" aria-hidden="true" />
                                </button>
                            @endif
                        </div>
                    </div>

                    <div class="data-table-wrap req-manage-shell__table cursos-registros-page__table-wrap data-table-wrap--booting">
                        @include('partials.data-table-loader')
                        <table
                            id="rn-incapacidades-datatable"
                            class="data-table js-rn-incapacidades-datatable"
                            data-dt-url="{{ $datatableUrl }}"
                            style="width:100%"
                        >
                            <thead>
                                <tr>
                                    <th>Cédula</th>
                                    <th>Nombre</th>
                                    <th>Cargo</th>
                                    <th>Centro de trabajo</th>
                                    <th>Grupo</th>
                                    <th>Tipo</th>
                                    <th>Días</th>
                                    <th>Inicio</th>
                                    <th>Fin</th>
                                    <th>Recepción</th>
                                    <th>Días entrega</th>
                                    <th>Extemporánea</th>
                                    <th>Obs. devolución</th>
                                    <th>Obs. Nómina</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>

            @if ($canEdit)
                <x-modal name="rn-incapacidad-nuevo" maxWidth="3xl" :show="$showCreateModal" focusable>
                    <div class="modal-card ficha-empleados-masivos-modal rn-novedad-modal">
                        <div class="ficha-empleados-masivos-modal__header rn-novedad-modal__header">
                            <div class="ficha-empleados-masivos-modal__heading">
                                <span class="ficha-empleados-masivos-modal__heading-icon rn-novedad-modal__icon" aria-hidden="true">
                                    <x-lucide-heart-pulse width="18" height="18" aria-hidden="true" />
                                </span>
                                <div>
                                    <p class="rn-novedad-modal__eyebrow">Reportes de novedades</p>
                                    <h3 class="ficha-empleados-masivos-modal__title">Nueva incapacidad</h3>
                                    <p class="ficha-empleados-masivos-modal__lead">Busque la cédula para precargar datos de Ficha y complete la incapacidad.</p>
                                </div>
                            </div>
                            <button type="button" class="ficha-empleados-masivos-modal__close" aria-label="Cerrar" x-on:click="$dispatch('close-modal', 'rn-incapacidad-nuevo')">
                                <x-lucide-x width="18" height="18" aria-hidden="true" />
                            </button>
                        </div>

                        @if ($errors->any() && $showCreateModal)
                            <div class="alert alert--danger ficha-empleados-masivos-modal__alert">
                                <ul class="mb-0">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <form method="POST" action="{{ $storeUrl }}" class="cursos-registros-page__form rn-novedad-modal__form" x-on:submit="submitCreate($event)">
                            @csrf
                            @include('areas.gestion_humana.reportes_novedades.partials.list-filter-hidden-fields')
                            {{-- Se envía con "1" solo cuando el usuario aprobó el cruce (lo asigna confirmCreateWithOverlap). --}}
                            <input type="hidden" name="novedad_conflict_ack" value="">
                            <div class="rn-novedad-modal__body">
                                @include('areas.gestion_humana.reportes_novedades.partials.incapacidad-form-fields', [
                                    'prefix' => 'create',
                                    'mode' => 'create',
                                    'tipoOptions' => $tipoOptions,
                                    'cargoOptions' => $cargoOptions,
                                    'workCenterOptions' => $workCenterOptions,
                                    'canEditGh' => true,
                                    'canReviewNomina' => false,
                                    'showNomina' => false,
                                    'alpine' => true,
                                    'values' => [
                                        'document_number' => old('document_number', ''),
                                        'employee_name' => old('employee_name', ''),
                                        'cargo' => old('cargo', ''),
                                        'destino' => old('destino', ''),
                                        'tipo_incapacidad' => old('tipo_incapacidad', ''),
                                        'dias' => old('dias', ''),
                                        'fecha_inicio' => old('fecha_inicio', ''),
                                        'fecha_fin' => old('fecha_fin', ''),
                                        'fecha_recepcion' => old('fecha_recepcion', ''),
                                        'fecha_devolucion' => old('fecha_devolucion', ''),
                                        'observacion_devolucion' => old('observacion_devolucion', ''),
                                        'fecha_registro_control_roll' => old('fecha_registro_control_roll', ''),
                                        'fecha_envio_final' => old('fecha_envio_final', ''),
                                        'novedad_control_roll' => old('novedad_control_roll', ''),
                                        'extemporanea' => old('extemporanea', false),
                                        'observaciones' => old('observaciones', ''),
                                        'observacion_nomina' => '',
                                        'dias_entrega' => '',
                                    ],
                                ])
                            </div>
                            <div class="ficha-empleados-masivos-modal__footer rn-novedad-modal__footer">
                                <button type="button" class="btn btn--ghost" x-on:click="$dispatch('close-modal', 'rn-incapacidad-nuevo')">
                                    <x-lucide-x width="16" height="16" aria-hidden="true" />
                                    Cancelar
                                </button>
                                <button type="submit" class="btn btn--primary">
                                    <x-lucide-save width="16" height="16" aria-hidden="true" />
                                    Guardar
                                </button>
                            </div>
                        </form>
                    </div>
                </x-modal>

                @include('areas.gestion_humana.reportes_novedades.partials.overlap-confirm-modal', [
                    'modalName' => 'rn-incapacidad-cruce',
                    'sheetLabel' => 'Incapacidades',
                ])
            @endif

            <x-modal name="rn-incapacidad-editar" maxWidth="3xl" focusable>
                <div class="modal-card ficha-empleados-masivos-modal">
                    <div class="ficha-empleados-masivos-modal__header">
                        <div class="ficha-empleados-masivos-modal__heading">
                            <span class="ficha-empleados-masivos-modal__heading-icon" aria-hidden="true">
                                <x-lucide-pencil width="18" height="18" aria-hidden="true" />
                            </span>
                            <div>
                                <h3 class="ficha-empleados-masivos-modal__title" x-text="editTitle">Editar incapacidad</h3>
                                <p class="ficha-empleados-masivos-modal__lead">Campos editables según su permiso.</p>
                            </div>
                        </div>
                        <button type="button" class="ficha-empleados-masivos-modal__close" aria-label="Cerrar" x-on:click="$dispatch('close-modal', 'rn-incapacidad-editar')">
                            <x-lucide-x width="18" height="18" aria-hidden="true" />
                        </button>
                    </div>

                    <form
                        method="POST"
                        class="cursos-registros-page__form"
                        :action="editMode === 'gh' ? editUpdateUrl : editReviewUrl"
                        x-show="editMode === 'gh' || editMode === 'review'"
                    >
                        @csrf
                        @method('PATCH')
                        @include('areas.gestion_humana.reportes_novedades.partials.list-filter-hidden-fields')
                        @include('areas.gestion_humana.reportes_novedades.partials.incapacidad-form-fields', [
                            'prefix' => 'edit',
                            'mode' => 'edit',
                            'tipoOptions' => $tipoOptions,
                            'cargoOptions' => $cargoOptions,
                            'workCenterOptions' => $workCenterOptions,
                            'canEditGh' => $canEdit,
                            'canReviewNomina' => $canReview && ! $canEdit,
                            'showNomina' => true,
                            'alpine' => true,
                            'values' => [],
                        ])
                        <div class="ficha-empleados-masivos-modal__footer">
                            <button type="button" class="btn btn--ghost" x-on:click="$dispatch('close-modal', 'rn-incapacidad-editar')">Cancelar</button>
                            <button type="submit" class="btn btn--primary" x-text="editMode === 'gh' ? 'Actualizar' : 'Guardar revisión'">Guardar</button>
                        </div>
                    </form>
                </div>
            </x-modal>

            @include('areas.gestion_humana.reportes_novedades.partials.historial-modal', [
                'sheetLabel' => 'Incapacidades',
            ])

            {{-- Adjuntos de la fila: consulta para quien ve la hoja; alta y borrado solo con Editar. --}}
            <x-modal name="rn-incapacidad-adjuntos" maxWidth="2xl" focusable>
                <div class="modal-card ficha-empleados-masivos-modal rn-novedad-modal rn-adjuntos-modal">
                    <div class="ficha-empleados-masivos-modal__header rn-novedad-modal__header">
                        <div class="ficha-empleados-masivos-modal__heading">
                            <span class="ficha-empleados-masivos-modal__heading-icon rn-novedad-modal__icon" aria-hidden="true">
                                <x-lucide-paperclip width="18" height="18" aria-hidden="true" />
                            </span>
                            <div>
                                <p class="rn-novedad-modal__eyebrow">Incapacidades</p>
                                <h3 class="ficha-empleados-masivos-modal__title">Adjuntos</h3>
                                <p class="ficha-empleados-masivos-modal__lead" x-text="adjuntosLabel">Soportes de la incapacidad.</p>
                            </div>
                        </div>
                        <button type="button" class="ficha-empleados-masivos-modal__close" aria-label="Cerrar" x-on:click="$dispatch('close-modal', 'rn-incapacidad-adjuntos')">
                            <x-lucide-x width="18" height="18" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="rn-adjuntos-modal__body">
                        <p class="rn-adjuntos-modal__status" x-show="adjuntosLoading" x-cloak>Cargando adjuntos…</p>
                        <div class="alert alert--danger" x-show="adjuntosError" x-cloak x-text="adjuntosError"></div>
                        <div class="alert alert--success" x-show="adjuntosMessage && !adjuntosError" x-cloak x-text="adjuntosMessage"></div>

                        <p class="rn-adjuntos-modal__empty" x-show="!adjuntosLoading && adjuntosItems.length === 0" x-cloak>
                            Esta incapacidad no tiene archivos adjuntos.
                        </p>

                        <ul class="rn-adjuntos-modal__list" x-show="adjuntosItems.length > 0" x-cloak>
                            <template x-for="item in adjuntosItems" :key="item.id">
                                <li class="rn-adjuntos-modal__item">
                                    <div class="rn-adjuntos-modal__item-copy">
                                        <a class="rn-adjuntos-modal__name" :href="item.download_url" x-text="item.original_name"></a>
                                        <p class="rn-adjuntos-modal__meta">
                                            <span x-text="item.uploaded_at"></span>
                                            <span aria-hidden="true">·</span>
                                            <span x-text="item.uploaded_by"></span>
                                            <span aria-hidden="true">·</span>
                                            <span x-text="item.size_label"></span>
                                        </p>
                                    </div>
                                    <div class="rn-adjuntos-modal__item-actions">
                                        <button
                                            type="button"
                                            class="cursos-catalogo-page__icon-btn"
                                            title="Vista previa"
                                            aria-label="Vista previa"
                                            x-show="item.preview_url"
                                            x-on:click="openPreview(item)"
                                        >
                                            <x-lucide-eye width="16" height="16" aria-hidden="true" />
                                        </button>
                                        <a class="cursos-catalogo-page__icon-btn" :href="item.download_url" title="Descargar" aria-label="Descargar">
                                            <x-lucide-download width="16" height="16" aria-hidden="true" />
                                        </a>
                                        <button
                                            type="button"
                                            class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--danger"
                                            title="Eliminar adjunto"
                                            aria-label="Eliminar adjunto"
                                            x-show="adjuntosCanEdit && item.delete_url"
                                            x-on:click="deleteAdjunto(item.delete_url)"
                                        >
                                            <x-lucide-trash-2 width="16" height="16" aria-hidden="true" />
                                        </button>
                                    </div>
                                </li>
                            </template>
                        </ul>

                        <form class="rn-adjuntos-modal__upload" x-show="adjuntosCanEdit" x-cloak x-on:submit.prevent="uploadAdjuntos($event)">
                            <label class="rn-adjuntos-modal__upload-label" for="rn-incapacidad-adjuntos-input">Agregar archivos</label>
                            <p class="rn-adjuntos-modal__hint">PDF o JPG. Hasta {{ (int) config('reportes_novedades.incapacidades_adjuntos.max_files_per_upload', 10) }} archivos por envío y {{ (int) config('reportes_novedades.incapacidades_adjuntos.max_kilobytes', 10240) / 1024 }} MB cada uno. Puede agregar más después.</p>
                            <input
                                id="rn-incapacidad-adjuntos-input"
                                class="form-input"
                                type="file"
                                name="attachments[]"
                                accept=".pdf,.jpg,.jpeg,application/pdf,image/jpeg"
                                multiple
                            >
                            <div class="rn-adjuntos-modal__upload-actions">
                                <button type="submit" class="btn btn--primary" :disabled="adjuntosSaving" x-text="adjuntosSaving ? 'Adjuntando…' : 'Adjuntar'">Adjuntar</button>
                            </div>
                        </form>
                    </div>
                </div>
            </x-modal>

            {{-- Vista previa de PDF/JPG encima del modal de adjuntos; Escape cierra solo esta capa. --}}
            <div
                class="rn-adjunto-preview"
                x-show="previewOpen"
                x-cloak
                x-on:click.self="closePreview()"
                role="dialog"
                aria-modal="true"
                :aria-label="previewName ? ('Vista previa: ' + previewName) : 'Vista previa'"
            >
                <div class="rn-adjunto-preview__panel">
                    <div class="rn-adjunto-preview__header">
                        <h3 class="rn-adjunto-preview__title" x-text="previewName">Vista previa</h3>
                        <button
                            type="button"
                            class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                            title="Cerrar vista previa"
                            aria-label="Cerrar vista previa"
                            x-on:click="closePreview()"
                        >
                            <x-lucide-x width="18" height="18" aria-hidden="true" />
                        </button>
                    </div>
                    <div class="rn-adjunto-preview__body">
                        <img
                            class="rn-adjunto-preview__image"
                            x-show="previewIsImage && previewUrl"
                            :src="previewIsImage ? previewUrl : ''"
                            :alt="previewName"
                        >
                        <iframe
                            class="rn-adjunto-preview__frame"
                            x-show="!previewIsImage && previewUrl"
                            :src="!previewIsImage ? previewUrl : ''"
                            :title="previewName"
                        ></iframe>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            function reportesNovedadesIncapacidades(config) {
                const emptyForm = () => ({
                    document_number: '',
                    employee_name: '',
                    cargo: '',
                    destino: '',
                    tipo_incapacidad: '',
                    dias: '',
                    fecha_inicio: '',
                    fecha_fin: '',
                    fecha_recepcion: '',
                    fecha_devolucion: '',
                    observacion_devolucion: '',
                    fecha_registro_control_roll: '',
                    fecha_envio_final: '',
                    novedad_control_roll: '',
                    extemporanea: false,
                    observaciones: '',
                    observacion_nomina: '',
                    dias_entrega: '',
                });

                return {
                    lookupUrl: config.lookupUrl,
                    canEdit: !!config.canEdit,
                    canReview: !!config.canReview,
                    storeUrl: config.storeUrl,
                    overlapsUrl: config.overlapsUrl,
                    overlapsSheet: config.overlapsSheet,
                    activeFilterQuery: config.activeFilterQuery || {},
                    editMode: 'gh',
                    editTitle: 'Editar incapacidad',
                    editUpdateUrl: '',
                    editReviewUrl: '',
                    form: {
                        document_number: @js(old('document_number', '')),
                        employee_name: @js(old('employee_name', '')),
                        cargo: @js(old('cargo', '')),
                        destino: @js(old('destino', '')),
                        tipo_incapacidad: @js(old('tipo_incapacidad', '')),
                        dias: @js(old('dias', '')),
                        fecha_inicio: @js(old('fecha_inicio', '')),
                        fecha_fin: @js(old('fecha_fin', '')),
                        fecha_recepcion: @js(old('fecha_recepcion', '')),
                        fecha_devolucion: @js(old('fecha_devolucion', '')),
                        observacion_devolucion: @js(old('observacion_devolucion', '')),
                        fecha_registro_control_roll: @js(old('fecha_registro_control_roll', '')),
                        fecha_envio_final: @js(old('fecha_envio_final', '')),
                        novedad_control_roll: @js(old('novedad_control_roll', '')),
                        extemporanea: @js((bool) old('extemporanea', false)),
                        observaciones: @js(old('observaciones', '')),
                        observacion_nomina: '',
                        dias_entrega: '',
                    },
                    lookupMessage: '',
                    lookupOk: false,
                    lookupLoading: false,
                    historialLoading: false,
                    historialItems: [],
                    adjuntosLoading: false,
                    adjuntosSaving: false,
                    adjuntosError: '',
                    adjuntosMessage: '',
                    adjuntosItems: [],
                    adjuntosCanEdit: false,
                    adjuntosLabel: '',
                    adjuntosIndexUrl: '',
                    adjuntosStoreUrl: '',
                    previewOpen: false,
                    previewUrl: '',
                    previewName: '',
                    previewIsImage: false,
                    historialFilterable: false,
                    historialBaseUrl: '',
                    calcFechaFin() {
                        const dias = parseInt(this.form.dias, 10);
                        const inicio = (this.form.fecha_inicio || '').trim();
                        if (!inicio || !Number.isFinite(dias) || dias <= 0) {
                            return;
                        }
                        const d = new Date(inicio + 'T00:00:00');
                        if (Number.isNaN(d.getTime())) {
                            return;
                        }
                        d.setDate(d.getDate() + (dias - 1));
                        const y = d.getFullYear();
                        const m = String(d.getMonth() + 1).padStart(2, '0');
                        const day = String(d.getDate()).padStart(2, '0');
                        this.form.fecha_fin = `${y}-${m}-${day}`;
                    },
                    historialFilters: {
                        q: '',
                        action: '',
                        date_from: '',
                        date_to: '',
                    },
                    get historialHasFilters() {
                        const f = this.historialFilters || {};
                        return Boolean((f.q || '').trim() || f.action || f.date_from || f.date_to);
                    },
                    // Estado del aviso de cruce con otras hojas (solo aparece si hay conflicto).
                    overlapOpen: false,
                    overlapChecking: false,
                    overlapAck: false,
                    overlapConflicts: [],
                    pendingCreateForm: null,
                    bypassOverlapCheck: false,

                    /**
                     * Intercepta el alta: consulta si la cédula ya tiene novedades en esas fechas.
                     * Sin cruce envía de inmediato; con cruce abre el aviso y exige confirmación.
                     */
                    async submitCreate(event) {
                        if (this.bypassOverlapCheck) {
                            this.bypassOverlapCheck = false;
                            return;
                        }

                        event.preventDefault();

                        const form = event.target;

                        if (! form.reportValidity() || this.overlapChecking) {
                            return;
                        }

                        // Cada intento nuevo parte sin confirmación previa: la marca solo dura el envío aprobado.
                        this.setOverlapAck(form, false);

                        const data = new FormData(form);
                        const documentNumber = String(data.get('document_number') || '').trim();
                        const fechaInicio = String(data.get('fecha_inicio') || '').trim();

                        // Sin cédula o sin fecha no hay nada que cruzar: la validación nativa ya avisó.
                        if (documentNumber === '' || fechaInicio === '') {
                            return;
                        }

                        this.overlapChecking = true;

                        try {
                            const query = new URLSearchParams({
                                sheet: this.overlapsSheet,
                                document_number: documentNumber,
                                fecha_inicio: fechaInicio,
                                fecha_fin: String(data.get('fecha_fin') || '').trim(),
                            });
                            const res = await fetch(this.overlapsUrl + '?' + query.toString(), {
                                headers: { Accept: 'application/json' },
                            });

                            if (res.ok) {
                                const json = await res.json();
                                if (json.has_conflicts && Array.isArray(json.conflicts) && json.conflicts.length > 0) {
                                    this.pendingCreateForm = form;
                                    this.overlapConflicts = json.conflicts;
                                    this.overlapAck = false;
                                    this.overlapOpen = true;
                                    window.dispatchEvent(new CustomEvent('open-modal', { detail: 'rn-incapacidad-cruce' }));
                                    return;
                                }
                            }
                        } catch (e) {
                            // Si el chequeo falla, el servidor sigue validando al guardar.
                        } finally {
                            this.overlapChecking = false;
                        }

                        this.submitCreateForm(form);
                    },
                    submitCreateForm(form) {
                        this.bypassOverlapCheck = true;
                        form.requestSubmit();
                    },
                    confirmCreateWithOverlap() {
                        if (! this.overlapAck || ! this.pendingCreateForm) {
                            return;
                        }

                        const form = this.pendingCreateForm;
                        this.pendingCreateForm = null;
                        this.overlapOpen = false;
                        // Marca explícita que el servidor exige: se asigna antes de enviar.
                        this.setOverlapAck(form, true);
                        window.dispatchEvent(new CustomEvent('close-modal', { detail: 'rn-incapacidad-cruce' }));
                        this.submitCreateForm(form);
                    },
                    /**
                     * Escribe el valor del campo oculto de confirmación sin depender del ciclo de Alpine.
                     */
                    setOverlapAck(form, acknowledged) {
                        const input = form?.querySelector('input[name="novedad_conflict_ack"]');
                        if (input) {
                            input.value = acknowledged ? '1' : '';
                        }
                    },
                    cancelOverlapConfirm() {
                        this.pendingCreateForm = null;
                        this.overlapOpen = false;
                        this.overlapConflicts = [];
                        this.overlapAck = false;
                        window.dispatchEvent(new CustomEvent('close-modal', { detail: 'rn-incapacidad-cruce' }));
                        // El modal de alta sigue abierto detrás: evita que el body recupere el scroll.
                        this.$nextTick(() => document.body.classList.add('overflow-y-hidden'));
                    },
                    get diasEntregaCalculados() {
                        const inicio = (this.form.fecha_inicio || '').trim();
                        if (! inicio) {
                            return '';
                        }
                        const finRaw = (this.form.fecha_envio_final || '').trim();
                        const fin = finRaw !== ''
                            ? finRaw
                            : new Date().toISOString().slice(0, 10);
                        const start = new Date(inicio + 'T00:00:00');
                        const end = new Date(fin + 'T00:00:00');
                        if (Number.isNaN(start.getTime()) || Number.isNaN(end.getTime())) {
                            return '';
                        }
                        return Math.round((end.getTime() - start.getTime()) / 86400000);
                    },
                    openCreate() {
                        this.form = emptyForm();
                        this.lookupMessage = '';
                        this.lookupOk = false;
                        this.lookupLoading = false;
                        this.pendingCreateForm = null;
                        this.overlapAck = false;
                        this.overlapConflicts = [];
                        window.dispatchEvent(new CustomEvent('open-modal', { detail: 'rn-incapacidad-nuevo' }));
                        this.$nextTick(() => {
                            this.setSearchableValue('create_tipo_incapacidad', '');
                            this.setSearchableValue('create_cargo', '');
                            this.setSearchableValue('create_destino', '');
                            document.getElementById('create_document_number')?.focus();
                        });
                    },
                    openEdit(row) {
                        this.form = {
                            document_number: row.document_number || '',
                            employee_name: row.employee_name || '',
                            cargo: row.cargo || '',
                            destino: row.destino || '',
                            tipo_incapacidad: row.tipo_incapacidad || '',
                            dias: row.dias ?? '',
                            fecha_inicio: row.fecha_inicio || '',
                            fecha_fin: row.fecha_fin || '',
                            fecha_recepcion: row.fecha_recepcion || '',
                            fecha_devolucion: row.fecha_devolucion || '',
                            observacion_devolucion: row.observacion_devolucion || '',
                            fecha_registro_control_roll: row.fecha_registro_control_roll || '',
                            fecha_envio_final: row.fecha_envio_final || '',
                            novedad_control_roll: row.novedad_control_roll || '',
                            extemporanea: !!row.extemporanea,
                            observaciones: row.observaciones || '',
                            observacion_nomina: row.observacion_nomina || '',
                            dias_entrega: row.dias_entrega ?? '',
                        };
                        this.editUpdateUrl = row.update_url || '';
                        this.editReviewUrl = row.review_url || '';
                        if (row.can_edit) {
                            this.editMode = 'gh';
                            this.editTitle = 'Editar incapacidad';
                        } else {
                            this.editMode = 'review';
                            this.editTitle = 'Revisión Nómina';
                        }
                        this.lookupMessage = '';
                        this.lookupOk = false;
                        window.dispatchEvent(new CustomEvent('open-modal', { detail: 'rn-incapacidad-editar' }));
                        this.$nextTick(() => {
                            this.setSearchableValue('edit_tipo_incapacidad', row.tipo_incapacidad || '');
                            this.setSearchableValue('edit_cargo', row.cargo || '');
                            this.setSearchableValue('edit_destino', row.destino || '');
                        });
                    },
                    setSearchableValue(id, value) {
                        const input = document.getElementById(id);
                        if (! input || ! window.Alpine) {
                            return;
                        }
                        const wrap = input.closest('[x-data]');
                        if (! wrap) {
                            return;
                        }
                        const data = window.Alpine.$data(wrap);
                        const normalized = value !== undefined && value !== null ? String(value) : '';

                        // Un valor que no exista en las opciones (p. ej. catálogo editado
                        // después del registro) se agrega para que el label no quede vacío.
                        if (normalized !== '' && Array.isArray(data.options)
                            && ! data.options.some((opt) => String(opt.value) === normalized)) {
                            data.options = [{ value: normalized, label: normalized }, ...data.options];
                        }

                        data.value = normalized;
                    },
                    async lookupCedula() {
                        const cedula = (this.form.document_number || '').trim();
                        if (!cedula || !this.canEdit) {
                            return;
                        }
                        this.lookupLoading = true;
                        this.lookupOk = false;
                        this.lookupMessage = 'Consultando Ficha…';
                        try {
                            const response = await fetch(this.lookupUrl, {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                },
                                body: JSON.stringify({ document_number: cedula }),
                            });
                            const data = await response.json();
                            if (data.found) {
                                this.form.document_number = data.document_number || cedula;
                                this.form.employee_name = data.employee_name || '';
                                this.form.cargo = data.cargo || '';
                                this.form.destino = data.destino || '';
                                // Cargo y centro de trabajo son searchable-select: se sincroniza su estado.
                                this.setSearchableValue('create_cargo', this.form.cargo);
                                this.setSearchableValue('create_destino', this.form.destino);
                                this.lookupOk = true;
                                this.lookupMessage = 'Datos precargados desde Ficha.';
                            } else {
                                this.lookupOk = false;
                                this.lookupMessage = data.message || 'No encontrado en Ficha; complete manualmente.';
                            }
                        } catch (e) {
                            this.lookupOk = false;
                            this.lookupMessage = 'No se pudo consultar Ficha.';
                        } finally {
                            this.lookupLoading = false;
                        }
                    },
                    historialActionKind(item) {
                        const action = String(item?.action || '').toLowerCase();
                        const eventType = String(item?.event_type || '').toLowerCase();
                        if (action === 'create' || eventType.includes('created') || eventType.endsWith('_create')) {
                            return 'create';
                        }
                        if (action === 'review' || eventType.includes('review')) {
                            return 'review';
                        }
                        if (action === 'delete' || eventType.includes('deleted') || eventType.includes('delete')) {
                            return 'delete';
                        }
                        if (action === 'export' || eventType === 'export' || action.includes('excel')) {
                            return 'update';
                        }
                        if (action === 'update' || eventType.includes('updated') || eventType.includes('update')) {
                            return 'update';
                        }
                        return 'update';
                    },

                    historialActionLabel(item) {
                        const kind = this.historialActionKind(item);
                        const labels = {
                            create: 'Alta',
                            update: 'Actualización',
                            review: 'Revisión',
                            delete: 'Eliminación',
                        };
                        if (String(item?.action || '').toLowerCase() === 'export' || String(item?.event_type || '') === 'export') {
                            return 'Exportación';
                        }
                        return labels[kind] || 'Evento';
                    },

                    historialActionClass(item, type = 'badge') {
                        const kind = this.historialActionKind(item);
                        const prefix = type === 'dot' ? 'rn-historial-modal__dot--' : 'rn-historial-modal__badge--';
                        return { [prefix + kind]: true };
                    },

                    historialQueryUrl() {
                        const base = this.historialBaseUrl || '';
                        if (! base) {
                            return '';
                        }
                        const url = new URL(base, window.location.origin);
                        if (this.historialFilterable) {
                            const f = this.historialFilters || {};
                            const q = (f.q || '').trim();
                            if (q) {
                                url.searchParams.set('q', q);
                            } else {
                                url.searchParams.delete('q');
                            }
                            if (f.action) {
                                url.searchParams.set('action', f.action);
                            } else {
                                url.searchParams.delete('action');
                            }
                            if (f.date_from) {
                                url.searchParams.set('date_from', f.date_from);
                            } else {
                                url.searchParams.delete('date_from');
                            }
                            if (f.date_to) {
                                url.searchParams.set('date_to', f.date_to);
                            } else {
                                url.searchParams.delete('date_to');
                            }
                        }
                        return url.pathname + url.search;
                    },
                    async fetchHistorial() {
                        const url = this.historialQueryUrl();
                        if (! url) {
                            return;
                        }
                        this.historialLoading = true;
                        this.historialItems = [];
                        try {
                            const response = await fetch(url, { headers: { 'Accept': 'application/json' } });
                            const data = await response.json();
                            this.historialItems = data.data || [];
                        } catch (e) {
                            this.historialItems = [];
                        } finally {
                            this.historialLoading = false;
                        }
                    },
                    async openHistorial(detail) {
                        const url = detail?.url || '';
                        if (! url) {
                            return;
                        }
                        this.historialFilterable = !!detail?.filterable;
                        this.historialBaseUrl = url;
                        if (this.historialFilterable) {
                            this.historialFilters = {
                                q: '',
                                action: '',
                                date_from: '',
                                date_to: '',
                            };
                        }
                        window.dispatchEvent(new CustomEvent('open-modal', { detail: 'rn-historial' }));
                        await this.fetchHistorial();
                    },
                    applyHistorialFilters() {
                        if (! this.historialFilterable) {
                            return;
                        }
                        this.fetchHistorial();
                    },
                    csrfToken() {
                        return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                    },
                    async fetchAdjuntos() {
                        const url = this.adjuntosIndexUrl || '';
                        if (! url) {
                            return;
                        }
                        this.adjuntosLoading = true;
                        this.adjuntosError = '';
                        try {
                            const response = await fetch(url, { headers: { 'Accept': 'application/json' } });
                            const data = await response.json();
                            if (! response.ok) {
                                this.adjuntosItems = [];
                                this.adjuntosError = data.message || 'No se pudieron cargar los adjuntos.';
                                return;
                            }
                            this.adjuntosItems = data.data || [];
                            this.adjuntosCanEdit = !!data.can_edit;
                        } catch (e) {
                            this.adjuntosItems = [];
                            this.adjuntosError = 'No se pudieron cargar los adjuntos.';
                        } finally {
                            this.adjuntosLoading = false;
                        }
                    },
                    async openAdjuntos(detail) {
                        this.closePreview();
                        this.adjuntosIndexUrl = detail?.url || '';
                        this.adjuntosStoreUrl = detail?.storeUrl || '';
                        this.adjuntosLabel = detail?.label || 'Soportes de la incapacidad.';
                        this.adjuntosError = '';
                        this.adjuntosMessage = '';
                        this.adjuntosItems = [];
                        this.adjuntosCanEdit = !!this.canEdit;
                        window.dispatchEvent(new CustomEvent('open-modal', { detail: 'rn-incapacidad-adjuntos' }));
                        await this.fetchAdjuntos();
                    },
                    openPreview(item) {
                        const url = item?.preview_url || '';
                        if (! url) {
                            return;
                        }
                        this.previewName = item.original_name || 'Adjunto';
                        this.previewIsImage = !!item.is_image;
                        this.previewUrl = url;
                        this.previewOpen = true;
                    },
                    closePreview() {
                        this.previewOpen = false;
                        this.previewUrl = '';
                        this.previewName = '';
                        this.previewIsImage = false;
                    },
                    adjuntosErrorFromResponse(data) {
                        const errors = data?.errors || {};
                        const first = Object.values(errors).flat()[0];
                        return first || data?.message || 'No se pudieron adjuntar los archivos.';
                    },
                    async uploadAdjuntos(event) {
                        const input = event.target.querySelector('input[type="file"]');
                        const files = input?.files;
                        if (! files || files.length === 0) {
                            this.adjuntosError = 'Seleccione al menos un archivo.';
                            this.adjuntosMessage = '';
                            return;
                        }
                        this.adjuntosSaving = true;
                        this.adjuntosError = '';
                        this.adjuntosMessage = '';
                        const body = new FormData();
                        Array.from(files).forEach((file) => body.append('attachments[]', file));
                        try {
                            const response = await fetch(this.adjuntosStoreUrl, {
                                method: 'POST',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': this.csrfToken(),
                                },
                                body,
                            });
                            const data = await response.json().catch(() => ({}));
                            if (! response.ok) {
                                this.adjuntosError = this.adjuntosErrorFromResponse(data);
                                return;
                            }
                            this.adjuntosItems = data.data || [];
                            this.adjuntosCanEdit = !!data.can_edit;
                            this.adjuntosMessage = data.message || 'Archivos adjuntados correctamente.';
                            if (input) {
                                input.value = '';
                            }
                        } catch (e) {
                            this.adjuntosError = 'No se pudieron adjuntar los archivos.';
                        } finally {
                            this.adjuntosSaving = false;
                        }
                    },
                    async deleteAdjunto(url) {
                        if (! url || ! window.confirm('¿Eliminar este adjunto?')) {
                            return;
                        }
                        this.adjuntosSaving = true;
                        this.adjuntosError = '';
                        this.adjuntosMessage = '';
                        try {
                            const response = await fetch(url, {
                                method: 'DELETE',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': this.csrfToken(),
                                },
                            });
                            const data = await response.json().catch(() => ({}));
                            if (! response.ok) {
                                this.adjuntosError = data.message || 'No se pudo eliminar el adjunto.';
                                return;
                            }
                            this.adjuntosItems = data.data || [];
                            this.adjuntosMessage = data.message || 'Adjunto eliminado.';
                            this.closePreview();
                        } catch (e) {
                            this.adjuntosError = 'No se pudo eliminar el adjunto.';
                        } finally {
                            this.adjuntosSaving = false;
                        }
                    },
                    clearHistorialFilters() {
                        this.historialFilters = {
                            q: '',
                            action: '',
                            date_from: '',
                            date_to: '',
                        };
                        this.fetchHistorial();
                    },
                };
            }

            document.addEventListener('DOMContentLoaded', function () {
                const $ = window.jQuery;
                if (! $ || ! $.fn.DataTable) {
                    return;
                }

                const $table = $('.js-rn-incapacidades-datatable');
                if (! $table.length) {
                    return;
                }

                const api = $table.DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: { url: $table.data('dt-url') },
                    language: {
                        url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json',
                        emptyTable: 'No hay registros para este filtro.',
                    },
                    dom: '<"req-manage-dt-top"lf><"req-manage-table-scroll"t><"req-manage-dt-bottom"ip>',
                    lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
                    pageLength: 25,
                    responsive: false,
                    order: [[7, 'desc']],
                    columnDefs: [
                        { targets: [10], orderable: false, searchable: false },
                        { targets: [14], orderable: false, searchable: false },
                    ],
                });

                api.on('xhr.dt', function (_event, _settings, json) {
                    $table.closest('.data-table-wrap').removeClass('data-table-wrap--booting');
                    const el = document.getElementById('rn-incapacidades-count');
                    if (el && json && typeof json.recordsFiltered !== 'undefined') {
                        el.textContent = json.recordsFiltered;
                    }
                });

                $table.on('click', '.js-rn-incapacidad-edit', function () {
                    try {
                        const row = JSON.parse(this.getAttribute('data-row-edit') || '{}');
                        window.dispatchEvent(new CustomEvent('rn-incapacidad-open-edit', { detail: row }));
                    } catch (e) {}
                });

                $table.on('click', '.js-rn-incapacidad-adjuntos', function () {
                    window.dispatchEvent(new CustomEvent('rn-incapacidad-open-adjuntos', {
                        detail: {
                            url: this.getAttribute('data-adjuntos-url') || '',
                            storeUrl: this.getAttribute('data-adjuntos-store-url') || '',
                            label: this.getAttribute('data-adjuntos-label') || '',
                        },
                    }));
                });

                $table.on('click', '.js-rn-historial', function () {
                    const url = this.getAttribute('data-historial-url') || '';
                    window.dispatchEvent(new CustomEvent('rn-open-historial', { detail: { url } }));
                });
            });
        </script>
    @endpush
</x-app-layout>
