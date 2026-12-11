<x-app-layout>
    @php
        $hasActiveFilters = \App\Support\ReportesNovedadesPeriodFilter::hasNonDefaultUiFilters($filters);
    @endphp

    <x-slot name="header">
        @include('areas.gestion_humana.reportes_novedades.partials.subnav', ['subTabs' => $subTabs])
    </x-slot>

    <div
        class="page-section reportes-novedades-page req-manage-page"
        x-data="reportesNovedadesPermisos({
            lookupUrl: @js($lookupUrl),
            canEdit: @js($canEdit),
            canReview: @js($canReview),
            storeUrl: @js($storeUrl),
            activeFilterQuery: @js($activeFilterQuery ?? []),
            overlapsUrl: @js($overlapsUrl),
            overlapsSheet: @js($activeSheet),
        })"
        @rn-permiso-open-edit.window="openEdit($event.detail)"
        @rn-open-historial.window="openHistorial($event.detail)"
        {{-- Escape con el aviso de cruce abierto: cierra solo el aviso, no el formulario de alta. --}}
        @keydown.escape.window="if (overlapOpen) { $event.stopImmediatePropagation(); cancelOverlapConfirm(); }"
    >
        <div class="app-container">
            @php
                // Con resultado de carga masiva el mensaje se muestra dentro del modal de resumen.
                $hasImportFlash = session()->has('import_done') || session()->has('import_result');
            @endphp

            @if (session('status') && ! $hasImportFlash)
                <div class="alert alert--success">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert--danger">{{ session('error') }}</div>
            @endif

            {{-- Resumen de la carga masiva: agregados, duplicados omitidos y reporte Excel --}}
            <x-import-result-modal
                download-route="gestion-humana.reportes-novedades.permisos.import-report"
            />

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
                            <form method="GET" action="{{ route('gestion-humana.reportes-novedades.permisos') }}" class="req-manage-filters">
                                @include('areas.gestion_humana.reportes_novedades.partials.period-filters', [
                                    'filters' => $filters,
                                    'clearUrl' => route('gestion-humana.reportes-novedades.permisos'),
                                    'canExport' => $canExport,
                                    'exportUrl' => $exportUrl,
                                    'fechaDesdeLabel' => 'Inicio desde',
                                    'fechaHastaLabel' => 'Fin hasta',
                                ])
                            </form>
                        </div>
                    </details>

                    <div class="alert alert--danger" x-cloak x-show="marcaGhError" x-text="marcaGhError"></div>

                    <div class="cursos-registros-page__table-toolbar">
                        <p class="req-manage-filters__meta">
                            <strong id="rn-permisos-count">…</strong>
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
                                {{-- Carga masiva desde Excel (solo alta, no actualiza existentes). --}}
                                <button
                                    type="button"
                                    class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                    x-on:click.prevent="$dispatch('open-modal', 'rn-permisos-import')"
                                    title="Carga masiva (Excel)"
                                    aria-label="Carga masiva (Excel)"
                                >
                                    <x-lucide-upload width="18" height="18" aria-hidden="true" />
                                </button>
                                <button
                                    type="button"
                                    class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary"
                                    x-on:click.prevent="openCreate()"
                                    title="Nuevo permiso"
                                    aria-label="Nuevo permiso"
                                >
                                    <x-lucide-plus width="18" height="18" aria-hidden="true" />
                                </button>
                            @endif
                        </div>
                    </div>

                    <div class="data-table-wrap req-manage-shell__table cursos-registros-page__table-wrap data-table-wrap--booting">
                        @include('partials.data-table-loader')
                        <table
                            id="rn-permisos-datatable"
                            class="data-table js-rn-permisos-datatable"
                            data-dt-url="{{ $datatableUrl }}"
                            style="width:100%"
                        >
                            <thead>
                                <tr>
                                    <th>Cédula</th>
                                    <th>Nombre</th>
                                    <th>Tipo</th>
                                    <th>Cargo</th>
                                    <th>Novedad</th>
                                    <th>Días</th>
                                    <th>Inicio</th>
                                    <th>Fin</th>
                                    <th>Marca GH</th>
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
                <x-modal name="rn-permiso-nuevo" maxWidth="3xl" :show="$showCreateModal" focusable>
                    <div class="modal-card ficha-empleados-masivos-modal rn-novedad-modal">
                        <div class="ficha-empleados-masivos-modal__header rn-novedad-modal__header">
                            <div class="ficha-empleados-masivos-modal__heading">
                                <span class="ficha-empleados-masivos-modal__heading-icon rn-novedad-modal__icon" aria-hidden="true">
                                    <x-lucide-clipboard-pen width="18" height="18" aria-hidden="true" />
                                </span>
                                <div>
                                    <p class="rn-novedad-modal__eyebrow">Reportes de novedades</p>
                                    <h3 class="ficha-empleados-masivos-modal__title">Nuevo permiso</h3>
                                    <p class="ficha-empleados-masivos-modal__lead">Busque la cédula para precargar datos de Ficha y complete la novedad.</p>
                                </div>
                            </div>
                            <button type="button" class="ficha-empleados-masivos-modal__close" aria-label="Cerrar" x-on:click="$dispatch('close-modal', 'rn-permiso-nuevo')">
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
                                @include('areas.gestion_humana.reportes_novedades.partials.permiso-form-fields', [
                                    'prefix' => 'create',
                                    'mode' => 'create',
                                    'novedadOptions' => $novedadOptions,
                                    'canEditGh' => true,
                                    'canReviewNomina' => false,
                                    'showNomina' => false,
                                    'alpine' => true,
                                    'values' => [
                                        'document_number' => old('document_number', ''),
                                        'employee_name' => old('employee_name', ''),
                                        'tipo' => old('tipo', ''),
                                        'cargo' => old('cargo', ''),
                                        'novedad' => old('novedad', ''),
                                        'dias_novedad' => old('dias_novedad', ''),
                                        'fecha_inicio' => old('fecha_inicio', ''),
                                        'fecha_fin' => old('fecha_fin', ''),
                                        'marca_gh' => old('marca_gh', false),
                                        'observacion_nomina' => '',
                                    ],
                                ])
                            </div>
                            <div class="ficha-empleados-masivos-modal__footer rn-novedad-modal__footer">
                                <button type="button" class="btn btn--ghost" x-on:click="$dispatch('close-modal', 'rn-permiso-nuevo')">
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
                    'modalName' => 'rn-permiso-cruce',
                    'sheetLabel' => 'Permisos',
                ])
            @endif

            <x-modal name="rn-permiso-editar" maxWidth="3xl" focusable>
                <div class="modal-card ficha-empleados-masivos-modal">
                    <div class="ficha-empleados-masivos-modal__header">
                        <div class="ficha-empleados-masivos-modal__heading">
                            <span class="ficha-empleados-masivos-modal__heading-icon" aria-hidden="true">
                                <x-lucide-pencil width="18" height="18" aria-hidden="true" />
                            </span>
                            <div>
                                <h3 class="ficha-empleados-masivos-modal__title" x-text="editTitle">Editar vacación</h3>
                                <p class="ficha-empleados-masivos-modal__lead">Campos editables según su permiso.</p>
                            </div>
                        </div>
                        <button type="button" class="ficha-empleados-masivos-modal__close" aria-label="Cerrar" x-on:click="$dispatch('close-modal', 'rn-permiso-editar')">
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
                        @include('areas.gestion_humana.reportes_novedades.partials.permiso-form-fields', [
                            'prefix' => 'edit',
                            'mode' => 'edit',
                            'novedadOptions' => $novedadOptions,
                            'canEditGh' => $canEdit,
                            'canReviewNomina' => $canReview && ! $canEdit,
                            'showNomina' => true,
                            'alpine' => true,
                            'values' => [],
                        ])
                        <div class="ficha-empleados-masivos-modal__footer">
                            <button type="button" class="btn btn--ghost" x-on:click="$dispatch('close-modal', 'rn-permiso-editar')">Cancelar</button>
                            <button type="submit" class="btn btn--primary" x-text="editMode === 'gh' ? 'Actualizar' : 'Guardar revisión'">Guardar</button>
                        </div>
                    </form>
                </div>
            </x-modal>

            @if ($canEdit)
                {{-- Carga masiva: subida del Excel y confirmación de cruces en el mismo modal. --}}
                @include('areas.gestion_humana.reportes_novedades.partials.permisos-import-modal', [
                    'importTemplateUrl' => $importTemplateUrl,
                    'importUrl' => $importUrl,
                    'importConfirmUrl' => $importConfirmUrl,
                    'importMaxRows' => $importMaxRows,
                    'importColumns' => $importColumns,
                    'show' => $showImportModal,
                ])
            @endif

            @include('areas.gestion_humana.reportes_novedades.partials.historial-modal', [
                'sheetLabel' => 'Permisos',
            ])
        </div>
    </div>

    @push('scripts')
        <script>
            function reportesNovedadesPermisos(config) {
                const emptyForm = () => ({
                    document_number: '',
                    employee_name: '',
                    tipo: '',
                    cargo: '',
                    novedad: '',
                    dias_novedad: '',
                    fecha_inicio: '',
                    fecha_fin: '',
                    marca_gh: false,
                    observacion_nomina: '',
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
                    editTitle: 'Editar permiso',
                    editUpdateUrl: '',
                    editReviewUrl: '',
                    form: {
                        document_number: @js(old('document_number', '')),
                        employee_name: @js(old('employee_name', '')),
                        tipo: @js(old('tipo', '')),
                        cargo: @js(old('cargo', '')),
                        novedad: @js(old('novedad', '')),
                        dias_novedad: @js(old('dias_novedad', '')),
                        fecha_inicio: @js(old('fecha_inicio', '')),
                        fecha_fin: @js(old('fecha_fin', '')),
                        marca_gh: @js((bool) old('marca_gh', false)),
                        observacion_nomina: '',
                    },
                    lookupMessage: '',
                    lookupOk: false,
                    lookupLoading: false,
                    marcaGhError: '',
                    historialLoading: false,
                    historialItems: [],
                    historialFilterable: false,
                    historialBaseUrl: '',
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
                                    window.dispatchEvent(new CustomEvent('open-modal', { detail: 'rn-permiso-cruce' }));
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
                        window.dispatchEvent(new CustomEvent('close-modal', { detail: 'rn-permiso-cruce' }));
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
                        window.dispatchEvent(new CustomEvent('close-modal', { detail: 'rn-permiso-cruce' }));
                        // El modal de alta sigue abierto detrás: evita que el body recupere el scroll.
                        this.$nextTick(() => document.body.classList.add('overflow-y-hidden'));
                    },
                    openCreate() {
                        this.form = emptyForm();
                        this.lookupMessage = '';
                        this.lookupOk = false;
                        this.lookupLoading = false;
                        this.pendingCreateForm = null;
                        this.overlapAck = false;
                        this.overlapConflicts = [];
                        window.dispatchEvent(new CustomEvent('open-modal', { detail: 'rn-permiso-nuevo' }));
                        this.$nextTick(() => {
                            this.setSearchableValue('create_novedad', '');
                            document.getElementById('create_document_number')?.focus();
                        });
                    },
                    openEdit(row) {
                        this.form = {
                            document_number: row.document_number || '',
                            employee_name: row.employee_name || '',
                            tipo: row.tipo || '',
                            cargo: row.cargo || '',
                            novedad: row.novedad || '',
                            dias_novedad: row.dias_novedad ?? '',
                            fecha_inicio: row.fecha_inicio || '',
                            fecha_fin: row.fecha_fin || '',
                            marca_gh: !!row.marca_gh,
                            observacion_nomina: row.observacion_nomina || '',
                        };
                        this.editUpdateUrl = row.update_url || '';
                        this.editReviewUrl = row.review_url || '';
                        if (row.can_edit) {
                            this.editMode = 'gh';
                            this.editTitle = 'Editar permiso';
                        } else {
                            this.editMode = 'review';
                            this.editTitle = 'Revisión Nómina';
                        }
                        this.lookupMessage = '';
                        this.lookupOk = false;
                        window.dispatchEvent(new CustomEvent('open-modal', { detail: 'rn-permiso-editar' }));
                        this.$nextTick(() => {
                            this.setSearchableValue('edit_novedad', row.novedad || '');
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
                        window.Alpine.$data(wrap).value = value !== undefined && value !== null ? String(value) : '';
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
                                this.form.tipo = data.tipo || '';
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
                    async toggleMarcaGh(input) {
                        if (! this.canEdit || ! input) {
                            return;
                        }

                        const url = input.getAttribute('data-url') || '';
                        if (! url) {
                            return;
                        }

                        const desired = !! input.checked;
                        input.disabled = true;
                        this.marcaGhError = '';

                        try {
                            const response = await fetch(url, {
                                method: 'PATCH',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                                    'X-Requested-With': 'XMLHttpRequest',
                                },
                                credentials: 'same-origin',
                                body: JSON.stringify({ marca_gh: desired }),
                            });

                            if (! response.ok) {
                                const data = await response.json().catch(() => ({}));
                                throw new Error(data.message || 'No se pudo actualizar Marca GH.');
                            }

                            const data = await response.json().catch(() => ({}));
                            input.checked = typeof data.marca_gh === 'boolean' ? data.marca_gh : desired;
                        } catch (e) {
                            input.checked = ! desired;
                            this.marcaGhError = e.message || 'No se pudo actualizar Marca GH.';
                        } finally {
                            input.disabled = false;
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

                const $table = $('.js-rn-permisos-datatable');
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
                    order: [[6, 'desc']],
                    columnDefs: [
                        { targets: [8], orderable: false, className: 'rn-permisos-table__check-td' },
                        { targets: [10], orderable: false, searchable: false },
                    ],
                });

                api.on('xhr.dt', function (_event, _settings, json) {
                    $table.closest('.data-table-wrap').removeClass('data-table-wrap--booting');
                    const el = document.getElementById('rn-permisos-count');
                    if (el && json && typeof json.recordsFiltered !== 'undefined') {
                        el.textContent = json.recordsFiltered;
                    }
                });

                $table.on('change', '.js-rn-permiso-marca-gh', function () {
                    const root = document.querySelector('.reportes-novedades-page');
                    const data = root && window.Alpine ? window.Alpine.$data(root) : null;
                    if (! data || ! data.canEdit) {
                        return;
                    }
                    data.toggleMarcaGh(this);
                });

                $table.on('click', '.js-rn-permiso-edit', function () {
                    try {
                        const row = JSON.parse(this.getAttribute('data-row-edit') || '{}');
                        window.dispatchEvent(new CustomEvent('rn-permiso-open-edit', { detail: row }));
                    } catch (e) {}
                });

                $table.on('click', '.js-rn-historial', function () {
                    const url = this.getAttribute('data-historial-url') || '';
                    window.dispatchEvent(new CustomEvent('rn-open-historial', { detail: { url } }));
                });

                // Carga masiva: habilita el envío solo con archivo elegido y muestra el bloqueo de pantalla.
                const importForm = document.querySelector('[data-rn-import-form]');
                if (importForm) {
                    const fileInput = importForm.querySelector('[data-rn-import-file]');
                    const fileName = importForm.querySelector('[data-rn-import-name]');
                    const submitBtn = importForm.querySelector('[data-rn-import-submit]');
                    const loading = document.querySelector('[data-rn-import-loading]');

                    const syncSubmit = () => {
                        const hasFile = !!(fileInput?.files && fileInput.files.length > 0);
                        if (submitBtn) {
                            submitBtn.disabled = ! hasFile;
                        }
                    };

                    fileInput?.addEventListener('change', () => {
                        if (fileName) {
                            fileName.textContent = fileInput.files?.[0]?.name || 'Sin archivo seleccionado';
                        }
                        syncSubmit();
                    });

                    importForm.addEventListener('submit', () => {
                        if (loading) {
                            loading.hidden = false;
                            loading.setAttribute('aria-busy', 'true');
                        }
                        if (submitBtn) {
                            submitBtn.disabled = true;
                        }
                    });
                }

                // Confirmación de cruces: la casilla habilita el envío del lote en caché.
                const confirmForm = document.querySelector('[data-rn-import-confirm-form]');
                if (confirmForm) {
                    const ack = confirmForm.querySelector('[data-rn-import-ack]');
                    const confirmBtn = confirmForm.querySelector('[data-rn-import-confirm-submit]');
                    const loading = document.querySelector('[data-rn-import-loading]');

                    const syncConfirm = () => {
                        if (confirmBtn) {
                            confirmBtn.disabled = ! (ack && ack.checked);
                        }
                    };

                    ack?.addEventListener('change', syncConfirm);
                    syncConfirm();

                    confirmForm.addEventListener('submit', () => {
                        if (loading) {
                            loading.hidden = false;
                            loading.setAttribute('aria-busy', 'true');
                        }
                        if (confirmBtn) {
                            confirmBtn.disabled = true;
                        }
                    });
                }
            });
        </script>
    @endpush
</x-app-layout>
