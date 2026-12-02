<x-app-layout>
    @php
        $showNuevoModal = $canEdit && $errors->any() && ! $errors->has('import_file');
        $showMasivosModal = $errors->has('import_file');
        $hasActiveFilters = ($filters['document_number'] ?? '') !== ''
            || ($filters['full_name'] ?? '') !== ''
            || ($filters['cargo'] ?? '') !== ''
            || ($filters['curso_tipo_id'] ?? '') !== ''
            || ($filters['vigencia'] ?? '') !== ''
            || (($filters['estado'] ?? 'todos') !== '' && ($filters['estado'] ?? 'todos') !== 'todos')
            || (bool) ($filters['solo_actualizar'] ?? false)
            || (bool) ($filters['sin_documento'] ?? false)
            || (($filters['fecha_desde'] ?? '') !== '')
            || (($filters['fecha_hasta'] ?? '') !== '')
            || (($filters['en_perfil'] ?? '') !== '')
            || (is_array($filters['document_numbers'] ?? null) && ($filters['document_numbers'] ?? []) !== []);
        $enPerfilFilter = (string) ($filters['en_perfil'] ?? '');
        $soloActualizarFilter = (bool) ($filters['solo_actualizar'] ?? false);
        $sinDocumentoFilter = (bool) ($filters['sin_documento'] ?? false);
        // Default del listado: activos en Ficha (no cuenta como “filtro extra” del panel).
        $soloActivosFichaFilter = (bool) ($filters['solo_activos_ficha'] ?? true);
    @endphp

    <x-slot name="header">
        @include('areas.gestion_humana.cursos.partials.subnav', ['subTabs' => $subTabs])
    </x-slot>

    <div
        class="page-section cursos-registros-page req-manage-page"
        x-data="cursosRegistros({
            lookupUrl: @js($lookupUrl),
            canEdit: @js($canEdit),
            bulkMarkSolicitadoUrl: @js($bulkMarkSolicitadoUrl ?? null),
            bulkSelectableUrl: @js($bulkSelectableUrl ?? null),
            activeFilterQuery: @js($activeFilterQuery ?? []),
            colaMode: @js($colaMode ?? false),
        })"
        @open-cursos-nuevo-from-pending.window="openCreateFromPending($event.detail)"
        @cursos-open-edit.window="openEdit($event.detail)"
    >
        <div class="app-container">
            @php
                $hasImportFlash = session()->has('import_done')
                    || session()->has('import_result')
                    || session()->has('import_failures')
                    || session()->has('import_report_token');
            @endphp

            @if (session('status') && ! $hasImportFlash)
                <div class="alert alert--success cursos-registros-page__alert">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert--danger cursos-registros-page__alert">{{ session('error') }}</div>
            @endif

            <x-import-result-modal download-route="gestion-humana.cursos.registros.import-report" />

            <div class="panel cursos-registros-panel">
                <div class="panel__body panel__body--compact req-manage-shell">
                    @unless ($colaMode ?? false)
                    <details class="req-manage-shell__filters req-manage-filters req-manage-filters__panel" @if ($hasActiveFilters) open @endif>
                        <summary class="req-manage-filters__panel-toggle">
                            <span>Filtros</span>
                            @if ($hasActiveFilters)
                                <span class="req-manage-filters__panel-badge">Activos</span>
                            @endif
                        </summary>
                        <div class="req-manage-filters__panel-body">
                        <form method="GET" action="{{ route('gestion-humana.cursos.registros') }}" class="req-manage-filters">
                            <div class="cursos-registros-page__filters">
                                <div class="form-field">
                                    <label class="form-label" for="filter_document_number">Cédula</label>
                                    <input id="filter_document_number" name="document_number" type="text" class="form-input" value="{{ $filters['document_number'] }}">
                                </div>
                                <div class="form-field">
                                    <label class="form-label" for="filter_full_name">Nombre</label>
                                    <input id="filter_full_name" name="full_name" type="text" class="form-input" value="{{ $filters['full_name'] }}">
                                </div>
                                {{-- Cargo en vivo desde la ficha del empleado (misma cédula del curso) --}}
                                <div class="form-field">
                                    <label class="form-label" for="filter_cargo">Cargo</label>
                                    <x-searchable-select
                                        id="filter_cargo"
                                        name="cargo"
                                        :options="$filterCargoOptions"
                                        :value="$filters['cargo']"
                                        placeholder="Todos"
                                        search-placeholder="Buscar cargo…"
                                        :allow-clear="true"
                                    />
                                </div>
                                <div class="form-field">
                                    <label class="form-label" for="filter_curso_tipo_id">Tipo curso</label>
                                    <x-searchable-select
                                        id="filter_curso_tipo_id"
                                        name="curso_tipo_id"
                                        :options="$filterTipoOptions"
                                        :value="$filters['curso_tipo_id']"
                                        placeholder="Todos"
                                        :allow-clear="true"
                                    />
                                </div>
                                <div class="form-field">
                                    <label class="form-label" for="filter_vigencia">Vigencia</label>
                                    <x-searchable-select
                                        id="filter_vigencia"
                                        name="vigencia"
                                        :options="$filterVigenciaOptions"
                                        :value="$filters['vigencia']"
                                        placeholder="Todas"
                                        :allow-clear="true"
                                    />
                                </div>
                                <div class="form-field">
                                    <label class="form-label" for="filter_estado">Estado</label>
                                    <x-searchable-select
                                        id="filter_estado"
                                        name="estado"
                                        :options="$filterEstadoOptions"
                                        :value="$filters['estado']"
                                        placeholder="Todos"
                                        :allow-clear="false"
                                    />
                                </div>
                                <input type="hidden" name="en_perfil" id="filter_en_perfil" value="{{ $enPerfilFilter }}">
                                <input type="hidden" name="solo_actualizar" id="filter_solo_actualizar" value="{{ $soloActualizarFilter ? '1' : '' }}">
                                <input type="hidden" name="sin_documento" id="filter_sin_documento" value="{{ $sinDocumentoFilter ? '1' : '' }}">
                                <input type="hidden" name="solo_activos_ficha" id="filter_solo_activos_ficha" value="{{ $soloActivosFichaFilter ? '1' : '0' }}">
                                {{-- Fechas heredadas del dashboard (KPI); se conservan al refiltrar --}}
                                <input type="hidden" name="fecha_desde" id="filter_fecha_desde" value="{{ $filters['fecha_desde'] ?? '' }}">
                                <input type="hidden" name="fecha_hasta" id="filter_fecha_hasta" value="{{ $filters['fecha_hasta'] ?? '' }}">
                                <div class="form-field cursos-registros-page__filter-actions">
                                    <button type="submit" class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary" title="Filtrar" aria-label="Filtrar">
                                        <x-lucide-search width="18" height="18" aria-hidden="true" />
                                    </button>
                                    <x-multi-cedula-filter
                                        id="cursos-registros"
                                        name="document_numbers"
                                        :value="$filters['document_numbers'] ?? []"
                                    />
                                    <a href="{{ route('gestion-humana.cursos.registros') }}" class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost" title="Limpiar filtros" aria-label="Limpiar filtros">
                                        <x-lucide-x width="18" height="18" aria-hidden="true" />
                                    </a>
                                    <a
                                        href="{{ $exportUrl }}"
                                        class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                        title="Exportar a Excel (respeta filtros)"
                                        aria-label="Exportar a Excel"
                                    >
                                        <x-selfhst-microsoft-excel-2013 width="18" height="18" aria-hidden="true" />
                                    </a>
                                    <button
                                        type="button"
                                        class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                        title="Plantilla masivos — importar"
                                        aria-label="Plantilla masivos — importar"
                                        x-on:click.prevent="$dispatch('open-modal', 'cursos-masivos')"
                                    >
                                        <x-lucide-upload width="18" height="18" aria-hidden="true" />
                                    </button>
                                </div>
                            </div>

                            {{-- Chips: En perfil + Solo ACTUALIZAR (mismo estilo module-tab) --}}
                            <div class="cursos-registros-page__chip-filters">
                                <div class="cursos-registros-page__status-chips" role="group" aria-label="Filtro en perfil">
                                    <button
                                        type="button"
                                        class="module-tab {{ $enPerfilFilter === '' ? 'module-tab--active' : '' }}"
                                        x-on:click="setChipFilter('en_perfil', '')"
                                    >Todos</button>
                                    <button
                                        type="button"
                                        class="module-tab {{ in_array($enPerfilFilter, ['1', 'si', 'sí'], true) ? 'module-tab--active' : '' }}"
                                        x-on:click="setChipFilter('en_perfil', '1')"
                                    >En perfil</button>
                                    <button
                                        type="button"
                                        class="module-tab {{ in_array($enPerfilFilter, ['0', 'no'], true) ? 'module-tab--active' : '' }}"
                                        x-on:click="setChipFilter('en_perfil', '0')"
                                    >Sin perfil</button>
                                </div>
                                <div class="cursos-registros-page__status-chips" role="group" aria-label="Filtros rápidos de listado">
                                    <button
                                        type="button"
                                        class="module-tab {{ $soloActualizarFilter ? 'module-tab--active' : '' }}"
                                        x-on:click="toggleBooleanChip('filter_solo_actualizar')"
                                    >Solo ACTUALIZAR</button>
                                    <button
                                        type="button"
                                        class="module-tab {{ $sinDocumentoFilter ? 'module-tab--active' : '' }}"
                                        x-on:click="toggleBooleanChip('filter_sin_documento')"
                                    >Sin documento</button>
                                    <button
                                        type="button"
                                        class="module-tab {{ $soloActivosFichaFilter ? 'module-tab--active' : '' }}"
                                        x-on:click="toggleBooleanChip('filter_solo_activos_ficha')"
                                    >Solo activos Ficha</button>
                                </div>
                            </div>
                        </form>
                        </div>
                    </details>
                    @endunless

                    <div class="cursos-registros-page__table-toolbar">
                            @if ($colaMode ?? false)
                                <p class="req-manage-filters__meta cursos-registros-page__cola-meta">
                                    <strong>{{ $pendingRows->count() }}</strong>
                                    <span>nuevo(s) sin curso</span>
                                    <a
                                        href="{{ $colaExitUrl }}"
                                        class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                        title="Volver a registros"
                                        aria-label="Volver a registros"
                                    >
                                        <x-lucide-arrow-left width="18" height="18" aria-hidden="true" />
                                    </a>
                                </p>
                            @else
                                <p class="req-manage-filters__meta">
                                    <strong id="cursos-registros-count">…</strong>
                                    <span id="cursos-registros-count-label">registro(s)</span>
                                </p>
                            @endif

                            @if ($canEdit)
                                <div class="cursos-registros-page__table-actions">
                                    <a
                                        href="{{ ($colaMode ?? false) ? $colaExitUrl : $colaQueueUrl }}"
                                        class="ficha-empleados-filters__pending-link cursos-registros-page__nuevos-link {{ ($colaMode ?? false) ? 'is-active' : '' }}"
                                        title="Nuevos sin curso"
                                        aria-label="Nuevos sin curso: {{ number_format($pendingCount ?? 0) }}"
                                    >
                                        <x-ri-pass-pending-fill width="24" height="24" aria-hidden="true" />
                                        <span class="ficha-empleados-filters__pending-count">{{ number_format($pendingCount ?? 0) }}</span>
                                    </a>

                                    @unless ($colaMode ?? false)
                                        <button
                                            type="button"
                                            class="btn btn--primary btn--sm"
                                            x-show="selectedCount > 0"
                                            x-cloak
                                            x-on:click="openBulkConfirm()"
                                        >
                                            Marcar SOLICITADO
                                            (<span x-text="selectedCount"></span>)
                                        </button>
                                        <button
                                            type="button"
                                            class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary"
                                            title="Nuevo registro"
                                            aria-label="Nuevo registro"
                                            x-on:click.prevent="openCreateBlank()"
                                        >
                                            <x-lucide-plus width="18" height="18" aria-hidden="true" />
                                        </button>
                                    @endunless
                                </div>
                            @endif
                        </div>

                    @if ($colaMode ?? false)
                        @include('areas.gestion_humana.cursos.partials.nuevos-sin-curso-table', [
                            'pendingRows' => $pendingRows,
                        ])
                    @else
                    <div class="data-table-wrap req-manage-shell__table cursos-registros-page__table-wrap data-table-wrap--booting">
                        @include('partials.data-table-loader')
                        <table
                            id="cursos-registros-datatable"
                            class="data-table js-cursos-registros-datatable"
                            data-dt-url="{{ $datatableUrl }}"
                            data-dt-responsive="false"
                            data-dt-compact="true"
                            data-dt-body-scroll="true"
                            data-dt-can-edit="{{ $canEdit ? '1' : '0' }}"
                            style="width:100%"
                        >
                            <thead>
                                <tr>
                                    @if ($canEdit)
                                        <th class="cursos-registros-page__select-col" data-orderable="false">
                                            <label class="cursos-registros-page__select-label" title="Seleccionar todos los elegibles del filtro actual">
                                                <input
                                                    type="checkbox"
                                                    class="cursos-registros-page__select-checkbox"
                                                    x-bind:checked="allEligibleSelected"
                                                    x-bind:disabled="bulkSelectableRows.length === 0 || bulkSelectableLoading"
                                                    x-on:change="toggleSelectAll($event.target.checked)"
                                                    aria-label="Seleccionar todos"
                                                >
                                            </label>
                                        </th>
                                    @endif
                                    <th>CÉDULA</th>
                                    <th>NOMBRE COMPLETO</th>
                                    <th>CARGO</th>
                                    <th>TIPO CURSO</th>
                                    <th>ESCUELA</th>
                                    <th>CÓDIGO</th>
                                    <th>NIT</th>
                                    <th>FECHA EXPEDICIÓN</th>
                                    <th>No.CURSO</th>
                                    <th>VIGENCIA</th>
                                    <th>ESTADO</th>
                                    <th>OBSERVACIONES</th>
                                    <th>EN PERFIL</th>
                                    <th>DOCUMENTO</th>
                                    @if ($canEdit)
                                        <th>Acciones</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                    @endif
                </div>
            </div>

            @include('areas.gestion_humana.cursos.partials.masivos-modal', [
                'filters' => $filters,
                'canEdit' => $canEdit,
                'exportUrl' => $exportUrl,
                'importTemplateUrl' => $importTemplateUrl,
                'importUrl' => $importUrl,
                'show' => $showMasivosModal,
            ])

            @if ($canEdit)
                @include('areas.gestion_humana.cursos.partials.nuevo-modal', [
                    'tipoOptions' => $tipoOptions,
                    'escuelaOptions' => $escuelaOptions,
                    'estadoOptions' => $estadoOptions,
                    'lookupUrl' => $lookupUrl,
                    'show' => $showNuevoModal,
                ])

                @include('areas.gestion_humana.cursos.partials.editar-modal', [
                    'tipoOptions' => $tipoOptions,
                    'escuelaOptions' => $escuelaOptions,
                    'estadoOptions' => $estadoOptions,
                ])

                <div
                    class="cursos-registros-page__modal"
                    x-show="omitOpen"
                    x-cloak
                    @keydown.escape.window="closeOmit()"
                >
                    <div class="cursos-registros-page__modal-backdrop" @click="closeOmit()"></div>
                    <div
                        class="cursos-registros-page__modal-panel panel cursos-registros-page__omit-modal"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="cursos-omit-title"
                    >
                        <div class="panel__header panel-heading-row">
                            <h3 id="cursos-omit-title" class="panel-title">No aplica / omitir</h3>
                            <button type="button" class="btn btn--ghost btn--sm" @click="closeOmit()">Cerrar</button>
                        </div>
                        <div class="panel__body">
                            <p class="panel-text">
                                Se omitirá a
                                <strong x-text="omitForm.full_name || omitForm.document_number"></strong>
                                (cédula <span x-text="omitForm.document_number"></span>) de la cola «Nuevos sin curso».
                                Esta acción no se puede deshacer en V1.
                            </p>
                            <form
                                method="POST"
                                :action="omitForm.omit_url"
                                class="cursos-registros-page__form"
                                x-on:submit="submittingOmit = true"
                            >
                                @csrf
                                <div class="form-field">
                                    <label class="form-label" for="omit_reason">Motivo (opcional)</label>
                                    <textarea
                                        id="omit_reason"
                                        name="omit_reason"
                                        class="form-input"
                                        rows="3"
                                        maxlength="1000"
                                        x-model="omitForm.omit_reason"
                                        placeholder="Ej. No requiere curso por rol"
                                    ></textarea>
                                </div>
                                <div class="cursos-registros-page__form-actions">
                                    <button type="button" class="btn btn--secondary" @click="closeOmit()" :disabled="submittingOmit">
                                        Cancelar
                                    </button>
                                    <button type="submit" class="btn btn--primary" :disabled="submittingOmit">
                                        <span x-show="! submittingOmit">Confirmar omitir</span>
                                        <span x-show="submittingOmit" x-cloak>Omitiendo…</span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <div
                    class="cursos-registros-page__modal"
                    x-show="bulkConfirmOpen"
                    x-cloak
                    @keydown.escape.window="closeBulkConfirm()"
                >
                    <div class="cursos-registros-page__modal-backdrop" @click="closeBulkConfirm()"></div>
                    <div
                        class="cursos-registros-page__modal-panel panel cursos-registros-page__bulk-modal"
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="cursos-bulk-solicitado-title"
                    >
                        <div class="panel__header panel-heading-row">
                            <h3 id="cursos-bulk-solicitado-title" class="panel-title">Confirmar marcado a SOLICITADO</h3>
                            <button type="button" class="btn btn--ghost btn--sm" @click="closeBulkConfirm()">Cerrar</button>
                        </div>
                        <div class="panel__body">
                            <div class="alert alert--danger cursos-registros-page__bulk-warning">
                                Esta acción <strong>no se puede revertir</strong> desde el marcado masivo.
                                El estado quedará en <strong>SOLICITADO</strong> y el proceso diario de sincronización lo conservará.
                                Solo podrá cambiarlo editando cada registro de forma individual.
                            </div>

                            <p class="panel-text cursos-registros-page__bulk-summary">
                                Se actualizarán <strong x-text="selectedCount"></strong> registro(s):
                            </p>

                            <div class="cursos-registros-page__bulk-list-wrap">
                                <table class="data-table cursos-registros-page__bulk-list">
                                    <thead>
                                        <tr>
                                            <th>Cédula</th>
                                            <th>Nombre</th>
                                            <th>Tipo</th>
                                            <th>No.CURSO</th>
                                            <th>Vigencia</th>
                                            <th>Estado actual</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template x-for="row in selectedRows" :key="row.id">
                                            <tr>
                                                <td x-text="row.document_number"></td>
                                                <td x-text="row.full_name"></td>
                                                <td x-text="row.tipo_curso"></td>
                                                <td x-text="row.numero_curso"></td>
                                                <td x-text="row.vigencia"></td>
                                                <td x-text="row.estado"></td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                            </div>

                            <form
                                method="POST"
                                :action="bulkMarkSolicitadoUrl"
                                class="cursos-registros-page__bulk-form"
                                x-on:submit="submittingBulk = true"
                            >
                                @csrf
                                <template x-for="id in selectedIds" :key="'bulk-id-' + id">
                                    <input type="hidden" name="ids[]" :value="id">
                                </template>
                                <template x-for="(value, key) in activeFilterQuery" :key="'filter-' + key">
                                    <input type="hidden" :name="key" :value="value">
                                </template>

                                <label class="cursos-registros-page__bulk-confirm-label">
                                    <input type="checkbox" name="confirmed" value="1" x-model="bulkConfirmAccepted">
                                    Confirmo que revisé el listado y estoy seguro de ejecutar el cambio a SOLICITADO.
                                </label>

                                <div class="cursos-registros-page__form-actions">
                                    <button type="button" class="btn btn--secondary" @click="closeBulkConfirm()" :disabled="submittingBulk">
                                        Cancelar
                                    </button>
                                    <button
                                        type="submit"
                                        class="btn btn--primary"
                                        :disabled="! bulkConfirmAccepted || selectedCount < 1 || submittingBulk"
                                    >
                                        <span x-show="! submittingBulk">Ejecutar cambio</span>
                                        <span x-show="submittingBulk" x-cloak>Ejecutando…</span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>

    @push('scripts')
        <script>
            function cursosRegistros(config) {
                return {
                    lookupUrl: config.lookupUrl,
                    canEdit: config.canEdit,
                    bulkMarkSolicitadoUrl: config.bulkMarkSolicitadoUrl || '',
                    bulkSelectableUrl: config.bulkSelectableUrl || '',
                    activeFilterQuery: config.activeFilterQuery || {},
                    bulkSelectableRows: [],
                    bulkSelectableLoading: false,
                    colaMode: !! config.colaMode,
                    selectedMap: {},
                    bulkConfirmOpen: false,
                    bulkConfirmAccepted: false,
                    submittingBulk: false,
                    omitOpen: false,
                    submittingOmit: false,
                    omitForm: {
                        id: null,
                        document_number: '',
                        full_name: '',
                        omit_url: '',
                        omit_reason: '',
                    },
                    editOpen: false,
                    editIdentityLocked: false,
                    editForm: {
                        id: null,
                        document_number: '',
                        full_name: '',
                        curso_tipo_id: '',
                        curso_escuela_id: '',
                        fecha_expedicion: '',
                        numero_curso: '',
                        estado: 'ACTUALIZADO',
                        observaciones: '',
                        update_url: '',
                    },
                    init() {
                        if (this.canEdit && this.bulkSelectableUrl && ! this.colaMode) {
                            this.loadBulkSelectable();
                        }
                    },
                    setChipFilter(name, value) {
                        const input = document.getElementById(
                            name === 'en_perfil' ? 'filter_en_perfil' : `filter_${name}`,
                        );
                        if (input) {
                            input.value = value == null ? '' : String(value);
                        }
                        const form = document.querySelector('.cursos-registros-page form.req-manage-filters');
                        if (form) {
                            form.requestSubmit();
                        }
                    },
                    toggleBooleanChip(inputId) {
                        const input = document.getElementById(inputId);
                        if (! input) {
                            return;
                        }
                        // solo_activos_ficha usa 0/1 (default on); el resto usa vacío/1.
                        if (inputId === 'filter_solo_activos_ficha') {
                            input.value = input.value === '1' ? '0' : '1';
                        } else {
                            input.value = input.value === '1' ? '' : '1';
                        }
                        const form = document.querySelector('.cursos-registros-page form.req-manage-filters');
                        if (form) {
                            form.requestSubmit();
                        }
                    },
                    async loadBulkSelectable() {
                        this.bulkSelectableLoading = true;
                        try {
                            const res = await fetch(this.bulkSelectableUrl, {
                                headers: { 'Accept': 'application/json' },
                            });
                            if (! res.ok) {
                                return;
                            }
                            const payload = await res.json();
                            this.bulkSelectableRows = Array.isArray(payload.data) ? payload.data : [];
                        } catch (e) {
                            this.bulkSelectableRows = [];
                        } finally {
                            this.bulkSelectableLoading = false;
                        }
                    },
                    get selectedIds() {
                        return Object.keys(this.selectedMap)
                            .filter((id) => this.selectedMap[id])
                            .map((id) => Number(id));
                    },
                    get selectedCount() {
                        return this.selectedIds.length;
                    },
                    get selectedRows() {
                        const selected = new Set(this.selectedIds);
                        return this.bulkSelectableRows.filter((row) => selected.has(Number(row.id)));
                    },
                    get allEligibleSelected() {
                        if (this.bulkSelectableRows.length === 0) {
                            return false;
                        }
                        return this.bulkSelectableRows.every((row) => this.selectedMap[row.id]);
                    },
                    isSelected(id) {
                        return !! this.selectedMap[id];
                    },
                    toggleRow(id, checked, rowMeta) {
                        this.selectedMap = {
                            ...this.selectedMap,
                            [id]: !! checked,
                        };

                        if (checked && rowMeta && ! this.bulkSelectableRows.some((row) => Number(row.id) === Number(id))) {
                            this.bulkSelectableRows = [...this.bulkSelectableRows, rowMeta];
                        }
                    },
                    toggleSelectAll(checked) {
                        const next = {};
                        if (checked) {
                            this.bulkSelectableRows.forEach((row) => {
                                next[row.id] = true;
                            });
                        }
                        this.selectedMap = next;
                        this.syncPageCheckboxes();
                    },
                    syncPageCheckboxes() {
                        document.querySelectorAll('.js-curso-row-select').forEach((input) => {
                            const id = Number(input.value);
                            input.checked = !! this.selectedMap[id];
                        });
                    },
                    openBulkConfirm() {
                        if (this.selectedCount < 1) {
                            return;
                        }
                        this.bulkConfirmAccepted = false;
                        this.submittingBulk = false;
                        this.bulkConfirmOpen = true;
                        this.editOpen = false;
                        this.omitOpen = false;
                    },
                    closeBulkConfirm() {
                        if (this.submittingBulk) {
                            return;
                        }
                        this.bulkConfirmOpen = false;
                        this.bulkConfirmAccepted = false;
                    },
                    openOmit(row) {
                        this.omitForm = {
                            id: row.id,
                            document_number: row.document_number || '',
                            full_name: row.full_name || '',
                            omit_url: row.omit_url || '',
                            omit_reason: '',
                        };
                        this.submittingOmit = false;
                        this.omitOpen = true;
                        this.editOpen = false;
                        this.bulkConfirmOpen = false;
                    },
                    closeOmit() {
                        if (this.submittingOmit) {
                            return;
                        }
                        this.omitOpen = false;
                    },
                    syncEditSelect(selector, value) {
                        this.$nextTick(() => {
                            const wrap = document.querySelector(selector);
                            if (! wrap || ! window.Alpine || typeof window.Alpine.$data !== 'function') {
                                return;
                            }
                            try {
                                const data = window.Alpine.$data(wrap);
                                if (data && 'value' in data) {
                                    data.value = String(value || '');
                                }
                            } catch (e) {}
                        });
                    },
                    syncEditSelects() {
                        this.syncEditSelect('.js-edit-curso-tipo-select', this.editForm.curso_tipo_id);
                        this.syncEditSelect('.js-edit-curso-escuela-select', this.editForm.curso_escuela_id);
                        this.syncEditSelect('.js-edit-estado-select', this.editForm.estado);
                    },
                    closeEdit() {
                        this.editOpen = false;
                    },
                    unlockEditIdentity() {
                        this.editIdentityLocked = false;
                        this.editForm.document_number = '';
                        this.editForm.full_name = '';
                    },
                    openCreateBlank() {
                        window.dispatchEvent(new CustomEvent('cursos-nuevo-reset'));
                        this.$dispatch('open-modal', 'cursos-nuevo');
                    },
                    openCreateFromPending(row) {
                        window.dispatchEvent(new CustomEvent('cursos-nuevo-prefill', {
                            detail: {
                                document_number: row.document_number || '',
                                full_name: row.full_name || '',
                            },
                        }));
                        this.$dispatch('open-modal', 'cursos-nuevo');
                    },
                    openEdit(row) {
                        this.editForm = {
                            id: row.id || null,
                            document_number: row.document_number || '',
                            full_name: row.full_name || '',
                            curso_tipo_id: row.curso_tipo_id || '',
                            curso_escuela_id: row.curso_escuela_id || '',
                            fecha_expedicion: row.fecha_expedicion || '',
                            numero_curso: row.numero_curso || '',
                            estado: row.estado || 'ACTUALIZADO',
                            observaciones: row.observaciones || '',
                            update_url: row.update_url || '',
                        };
                        this.editIdentityLocked = Boolean(this.editForm.document_number);
                        this.editOpen = true;
                        this.bulkConfirmOpen = false;
                        this.omitOpen = false;
                        this.syncEditSelects();
                        if (this.editForm.document_number) {
                            this.lookupName(this.editForm.document_number, 'edit');
                        }
                    },
                    async lookupName(cedula, target) {
                        const value = String(cedula || '').trim();
                        if (!value || !this.canEdit) {
                            return;
                        }

                        try {
                            const res = await fetch(this.lookupUrl + '?cedula=' + encodeURIComponent(value), {
                                headers: { 'Accept': 'application/json' },
                            });
                            if (!res.ok) {
                                return;
                            }
                            const data = await res.json();
                            if (!data.found || !data.full_name) {
                                return;
                            }
                            if (target === 'edit') {
                                this.editForm.document_number = data.document_number || value;
                                this.editForm.full_name = data.full_name;
                                this.editIdentityLocked = true;
                            }
                        } catch (e) {
                            // ignore lookup errors
                        }
                    },
                };
            }

            document.addEventListener('DOMContentLoaded', () => {
                const form = document.querySelector('[data-cursos-import-form]');
                if (form) {
                    const fileInput = form.querySelector('[data-cursos-import-file]');
                    const fileName = form.querySelector('[data-cursos-import-name]');
                    const submitBtn = form.querySelector('[data-cursos-import-submit]');
                    const loading = document.querySelector('[data-cursos-import-loading]');

                    fileInput?.addEventListener('change', () => {
                        const name = fileInput.files?.[0]?.name || 'Sin archivo seleccionado';
                        if (fileName) {
                            fileName.textContent = name;
                        }
                        if (submitBtn) {
                            submitBtn.disabled = !fileInput.files?.length;
                        }
                    });

                    form.addEventListener('submit', () => {
                        if (loading) {
                            loading.hidden = false;
                        }
                        if (submitBtn) {
                            submitBtn.disabled = true;
                            submitBtn.innerHTML = '<span class="ficha-empleados-masivos-modal__btn-spinner" aria-hidden="true"></span> Importando…';
                        }
                    });
                }

                const $table = window.jQuery ? window.jQuery('#cursos-registros-datatable') : null;
                if (! $table || ! $table.length || typeof window.jQuery.fn.DataTable === 'undefined') {
                    return;
                }

                function revealCursosTableWrap() {
                    $table.closest('.data-table-wrap').removeClass('data-table-wrap--booting');
                }

                function updateCursosEntriesMeta(recordsFiltered) {
                    const countEl = document.getElementById('cursos-registros-count');
                    const labelEl = document.getElementById('cursos-registros-count-label');
                    if (! countEl || ! labelEl) {
                        return;
                    }
                    const count = Number(recordsFiltered) || 0;
                    countEl.textContent = count.toLocaleString('es-CO');
                    labelEl.textContent = count === 1 ? 'registro' : 'registros';
                }

                function getAlpineRoot() {
                    const root = document.querySelector('.cursos-registros-page');
                    if (! root || ! window.Alpine) {
                        return null;
                    }
                    return window.Alpine.$data(root);
                }

                function bindRowInteractions() {
                    const alpine = getAlpineRoot();

                    $table.find('.js-curso-row-select').each(function () {
                        const id = Number(this.value);
                        if (alpine) {
                            this.checked = !! alpine.isSelected(id);
                        }
                    });

                    $table.find('[data-curso-upload]').each(function () {
                        const uploadForm = this;
                        const input = uploadForm.querySelector('input[type="file"]');
                        const nameEl = uploadForm.querySelector('[data-curso-upload-name]');
                        if (! input || ! nameEl) {
                            return;
                        }
                        input.addEventListener('change', () => {
                            nameEl.textContent = input.files?.[0]?.name || 'Sin archivo';
                        });
                    });
                }

                if (window.jQuery.fn.DataTable.isDataTable($table[0])) {
                    $table.DataTable().destroy();
                }

                $table.closest('.req-manage-shell__table, .data-table-wrap').addClass('data-table-wrap--dt-compact');

                const canEdit = $table.data('dt-can-edit') === 1 || $table.data('dt-can-edit') === '1';
                // Columnas: [select?] cédula, nombre, cargo, tipo, escuela, código, nit, fecha, no.curso, vigencia, estado, obs, en perfil, doc, [acciones?]
                const columnDefs = [
                    { targets: canEdit ? [0, 14, 15] : [13], orderable: false, searchable: false },
                    { targets: canEdit ? [10, 13] : [9, 12], orderable: false },
                ];

                const api = $table.DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: {
                        url: $table.data('dt-url'),
                    },
                    language: {
                        url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json',
                        emptyTable: 'No hay registros para este filtro.',
                    },
                    dom: '<"req-manage-dt-top"lf><"req-manage-table-scroll"t><"req-manage-dt-bottom"ip>',
                    lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
                    pageLength: 10,
                    responsive: false,
                    order: [[canEdit ? 8 : 7, 'desc']],
                    columnDefs: columnDefs,
                });

                api.on('xhr.dt', function (_event, _settings, json) {
                    revealCursosTableWrap();
                    if (json && typeof json.recordsFiltered !== 'undefined') {
                        updateCursosEntriesMeta(json.recordsFiltered);
                    }
                });

                api.on('draw.dt', function () {
                    bindRowInteractions();
                });

                $table.on('change', '.js-curso-row-select', function () {
                    const alpine = getAlpineRoot();
                    if (! alpine) {
                        return;
                    }
                    let rowMeta = null;
                    try {
                        rowMeta = JSON.parse(this.getAttribute('data-curso-row') || 'null');
                    } catch (e) {
                        rowMeta = null;
                    }
                    alpine.toggleRow(Number(this.value), this.checked, rowMeta);
                });

                $table.on('click', '.js-curso-edit', function () {
                    try {
                        const row = JSON.parse(this.getAttribute('data-curso-edit') || '{}');
                        window.dispatchEvent(new CustomEvent('cursos-open-edit', { detail: row }));
                    } catch (e) {
                        // ignore malformed payload
                    }
                });

                (function setupCursosTableScroll() {
                    const $shell = $table.closest('.req-manage-shell');
                    const $wrapper = $table.closest('.dataTables_wrapper');
                    const $scroll = $wrapper.find('.req-manage-table-scroll').first();
                    const $bottom = $wrapper.find('.req-manage-dt-bottom').first();

                    if (! $scroll.length) {
                        return;
                    }

                    const updateScrollArea = function () {
                        const bottomHeight = $bottom.outerHeight(true) || 0;
                        const rect = $scroll[0].getBoundingClientRect();
                        const maxHeight = window.innerHeight - rect.top - bottomHeight - 16;
                        $scroll.css('max-height', Math.max(220, maxHeight) + 'px');
                    };

                    const debounce = function (fn, wait) {
                        let timer = null;
                        return function () {
                            if (timer) {
                                clearTimeout(timer);
                            }
                            timer = setTimeout(fn, wait);
                        };
                    };

                    updateScrollArea();
                    setTimeout(updateScrollArea, 200);
                    api.on('draw.dt-table-scroll', updateScrollArea);
                    window.jQuery(window).on('resize orientationchange', debounce(updateScrollArea, 100));

                    const $filtersPanel = $shell.find('.req-manage-shell__filters').first();
                    if ($filtersPanel.length && typeof ResizeObserver !== 'undefined') {
                        new ResizeObserver(debounce(updateScrollArea, 50)).observe($filtersPanel[0]);
                    }
                })();
            });
        </script>
    @endpush
</x-app-layout>
