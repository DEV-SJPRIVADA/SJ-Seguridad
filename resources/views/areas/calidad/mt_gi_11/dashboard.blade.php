{{--
    Dashboard MT-GI-11 (Calidad): tablero de estandarización documental.

    Shell clonado del dashboard de Gestión Humana: filtros compactos, KPIs
    enlazados al listado y paneles de ApexCharts. Los filtros se aplican por
    AJAX (endpoint metrics), sin recargar la página.

    Las métricas respetan el mismo alcance del listado (propias o todas).
--}}
<x-app-layout>
    <x-slot name="header">
        @include('areas.calidad.mt_gi_11.partials.subnav', ['subTabs' => $subTabs])
    </x-slot>

    <div
        class="page-section mt-gi-11-page mt-gi-11-dashboard-page cursos-dashboard-page gh-area-dashboard-page"
        x-data="mtGi11DashboardPage(@js([
            'metricsUrl' => $metricsUrl,
            'initial' => [
                'metrics' => $metrics,
                'kpiLinks' => $kpiLinks,
            ],
            'filters' => $filters,
        ]))"
        x-init="init()"
    >
        <div class="app-container section-stack">
            {{-- Filtros: mismas dimensiones que el listado; cada cambio repinta el tablero. --}}
            <div class="panel cursos-dashboard-page__filters-panel">
                <div class="panel__body panel__body--compact">
                    <div class="cursos-dashboard-page__filters">
                        <div class="form-field">
                            <label class="form-label" for="dash_fecha_desde">Fecha solicitud desde</label>
                            <input
                                id="dash_fecha_desde"
                                name="fecha_desde"
                                type="date"
                                class="form-input"
                                value="{{ $filters['fecha_desde'] }}"
                                x-model="filters.fecha_desde"
                                x-on:change="scheduleRefresh()"
                            >
                        </div>
                        <div class="form-field">
                            <label class="form-label" for="dash_fecha_hasta">Fecha solicitud hasta</label>
                            <input
                                id="dash_fecha_hasta"
                                name="fecha_hasta"
                                type="date"
                                class="form-input"
                                value="{{ $filters['fecha_hasta'] }}"
                                x-model="filters.fecha_hasta"
                                x-on:change="scheduleRefresh()"
                            >
                        </div>
                        <div class="form-field">
                            <label class="form-label" for="dash_proceso_id">Proceso</label>
                            <x-searchable-select
                                id="dash_proceso_id"
                                name="proceso_id"
                                :options="$options['procesos']"
                                :value="$filters['proceso_id']"
                                placeholder="Todos"
                                search-placeholder="Buscar proceso…"
                                :allow-clear="true"
                                x-on:change="onSelectChange('proceso_id', $event)"
                            />
                        </div>
                        <div class="form-field">
                            <label class="form-label" for="dash_tipo_documento_id">Tipo de documento</label>
                            <x-searchable-select
                                id="dash_tipo_documento_id"
                                name="tipo_documento_id"
                                :options="$options['tipos_documento']"
                                :value="$filters['tipo_documento_id']"
                                placeholder="Todos"
                                search-placeholder="Buscar tipo…"
                                :allow-clear="true"
                                x-on:change="onSelectChange('tipo_documento_id', $event)"
                            />
                        </div>
                        <div class="form-field">
                            <label class="form-label" for="dash_estado_id">Estado</label>
                            <x-searchable-select
                                id="dash_estado_id"
                                name="estado_id"
                                :options="$options['estados']"
                                :value="$filters['estado_id']"
                                placeholder="Todos"
                                :allow-clear="true"
                                x-on:change="onSelectChange('estado_id', $event)"
                            />
                        </div>
                        <div class="form-field cursos-dashboard-page__filter-actions">
                            <button
                                type="button"
                                class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                title="Limpiar filtros"
                                aria-label="Limpiar filtros"
                                x-on:click="clearFilters()"
                            >
                                <x-lucide-x width="18" height="18" aria-hidden="true" />
                            </button>
                            <span class="panel-text" x-show="loading" x-cloak>Actualizando…</span>
                            <span class="panel-text formacion-dashboard-page__error" x-show="!loading && error" x-text="error" x-cloak></span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- KPIs: totales y avance del proceso + un card por estado (enlazan al listado filtrado).
                 Se pintan con Alpine para que el refresco AJAX actualice cifras y enlaces. --}}
            <div class="cursos-dashboard-page__kpi-grid gh-area-dashboard-page__kpi-grid mt-gi-11-dashboard-page__kpi-grid">
                <a :href="kpiLinks.total" class="card cursos-dashboard-page__kpi mt-gi-11-dashboard-page__kpi--total" title="Ver todas las solicitudes en la matriz">
                    <p class="cursos-dashboard-page__kpi-label">Total solicitudes</p>
                    <p class="cursos-dashboard-page__kpi-value" x-text="kpis.total"></p>
                    <p class="formacion-dashboard-page__kpi-hint">Ver listado</p>
                </a>

                <div class="card cursos-dashboard-page__kpi mt-gi-11-dashboard-page__kpi--avance" title="Porcentaje de solicitudes en estado GESTIONADO">
                    <p class="cursos-dashboard-page__kpi-label">% Gestionado</p>
                    <p class="cursos-dashboard-page__kpi-value" x-text="pctGestionado"></p>
                    <p class="formacion-dashboard-page__kpi-hint">Avance del proceso</p>
                </div>

                <div class="card cursos-dashboard-page__kpi mt-gi-11-dashboard-page__kpi--dias" title="Promedio de días entre la solicitud y la estandarización">
                    <p class="cursos-dashboard-page__kpi-label">Días promedio</p>
                    <p class="cursos-dashboard-page__kpi-value" x-text="promedioDias"></p>
                    <p class="formacion-dashboard-page__kpi-hint">Solicitud → estandarización</p>
                </div>

                <template x-for="estado in estados" :key="estado.id">
                    <a
                        :href="kpiLinks.estados?.[estado.id] || kpiLinks.total"
                        class="card cursos-dashboard-page__kpi"
                        :style="`border-left-color:${estado.hex};`"
                        :title="`Ver solicitudes en estado ${estado.label}`"
                    >
                        <p class="cursos-dashboard-page__kpi-label" x-text="estado.label"></p>
                        <p class="cursos-dashboard-page__kpi-value" x-text="estado.total"></p>
                        <p class="formacion-dashboard-page__kpi-hint">Ver listado</p>
                    </a>
                </template>
            </div>

            <div class="gh-area-dashboard-page__charts">
                {{-- Fila 1: tendencia mensual + distribución por estado y por tipo de solicitud. --}}
                <div class="gh-area-dashboard-page__charts-row gh-area-dashboard-page__charts-row--top">
                    <div class="panel">
                        <div class="panel__header">
                            <h3 class="panel-title">Evolución mensual de solicitudes</h3>
                        </div>
                        <div class="panel__body">
                            <div id="mt-gi-11-chart-evolucion" class="cursos-dashboard-page__chart"></div>
                        </div>
                    </div>
                    <div class="panel">
                        <div class="panel__header">
                            <h3 class="panel-title">Distribución por estado</h3>
                        </div>
                        <div class="panel__body">
                            <div id="mt-gi-11-chart-estado" class="cursos-dashboard-page__chart"></div>
                        </div>
                    </div>
                    <div class="panel">
                        <div class="panel__header">
                            <h3 class="panel-title">Solicitudes por tipo de solicitud</h3>
                        </div>
                        <div class="panel__body">
                            <div id="mt-gi-11-chart-tipo-solicitud" class="cursos-dashboard-page__chart"></div>
                        </div>
                    </div>
                </div>

                {{-- Fila 2: cruces por proceso, tipo de documento y cargo responsable
                     (barras horizontales: los nombres de catálogo son largos). --}}
                <div class="gh-area-dashboard-page__charts-row gh-area-dashboard-page__charts-row--top">
                    <div class="panel">
                        <div class="panel__header">
                            <h3 class="panel-title">Solicitudes por proceso</h3>
                        </div>
                        <div class="panel__body">
                            <div id="mt-gi-11-chart-proceso" class="cursos-dashboard-page__chart mt-gi-11-dashboard-page__chart--rows"></div>
                        </div>
                    </div>
                    <div class="panel">
                        <div class="panel__header">
                            <h3 class="panel-title">Solicitudes por tipo de documento</h3>
                        </div>
                        <div class="panel__body">
                            <div id="mt-gi-11-chart-tipo-documento" class="cursos-dashboard-page__chart mt-gi-11-dashboard-page__chart--rows"></div>
                        </div>
                    </div>
                    <div class="panel">
                        <div class="panel__header">
                            <h3 class="panel-title">Solicitudes por cargo responsable</h3>
                        </div>
                        <div class="panel__body">
                            <div id="mt-gi-11-chart-cargo" class="cursos-dashboard-page__chart mt-gi-11-dashboard-page__chart--rows"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @vite(['resources/js/mt-gi-11-dashboard-charts.js'])

    @push('scripts')
        <script>
            /**
             * Estado del dashboard: filtros, KPIs y enlaces del listado.
             * Los gráficos los pinta `mt-gi-11-dashboard-charts.js` (Vite async).
             */
            function mtGi11DashboardPage(config) {
                const emptyKpis = {
                    total: 0,
                    gestionado: 0,
                    pct_gestionado: 0,
                    promedio_dias: null,
                };

                return {
                    metricsUrl: config.metricsUrl,
                    filters: {
                        fecha_desde: String(config.filters?.fecha_desde ?? ''),
                        fecha_hasta: String(config.filters?.fecha_hasta ?? ''),
                        proceso_id: String(config.filters?.proceso_id ?? ''),
                        tipo_documento_id: String(config.filters?.tipo_documento_id ?? ''),
                        estado_id: String(config.filters?.estado_id ?? ''),
                    },
                    kpis: { ...emptyKpis, ...(config.initial?.metrics?.kpis || {}) },
                    estados: config.initial?.metrics?.estados || [],
                    kpiLinks: config.initial?.kpiLinks || {},
                    charts: config.initial?.metrics || {},
                    loading: false,
                    error: '',
                    refreshTimer: null,
                    chartsReadyTimer: null,

                    // % gestionado con coma decimal (es-CO) y guion cuando no hay datos.
                    get pctGestionado() {
                        const value = Number(this.kpis?.pct_gestionado ?? 0);

                        return `${value.toLocaleString('es-CO', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
                    },

                    get promedioDias() {
                        const value = this.kpis?.promedio_dias;

                        return value === null || value === undefined ? '—' : String(value);
                    },

                    init() {
                        // Apex llega con el chunk de Vite: se espera antes del primer paint.
                        this.waitForChartsReady(() => this.paintCharts());
                    },

                    waitForChartsReady(onReady) {
                        const run = () => {
                            if (typeof window.renderMtGi11DashboardCharts !== 'function') {
                                return false;
                            }
                            onReady();
                            return true;
                        };

                        if (run()) {
                            return;
                        }

                        const onReadyEvent = () => run();
                        window.addEventListener('mt-gi-11-dashboard-charts-ready', onReadyEvent, { once: true });
                        window.addEventListener('load', onReadyEvent, { once: true });

                        let attempts = 0;
                        clearInterval(this.chartsReadyTimer);
                        this.chartsReadyTimer = setInterval(() => {
                            attempts += 1;
                            if (run() || attempts > 60) {
                                clearInterval(this.chartsReadyTimer);
                                this.chartsReadyTimer = null;
                            }
                        }, 50);
                    },

                    paintCharts() {
                        this.$nextTick(() => {
                            if (typeof window.renderMtGi11DashboardCharts === 'function') {
                                window.renderMtGi11DashboardCharts(this.charts);
                            }
                        });
                    },

                    onSelectChange(key, event) {
                        let value = event?.detail?.value;
                        if (value === undefined || value === null) {
                            value = event?.target?.value ?? '';
                        }
                        this.filters[key] = value === null || value === undefined ? '' : String(value);
                        this.scheduleRefresh();
                    },

                    clearFilters() {
                        this.filters = {
                            fecha_desde: '',
                            fecha_hasta: '',
                            proceso_id: '',
                            tipo_documento_id: '',
                            estado_id: '',
                        };
                        ['dash_proceso_id', 'dash_tipo_documento_id', 'dash_estado_id'].forEach((id) => this.setSelectValue(id, ''));
                        document.getElementById('dash_fecha_desde').value = '';
                        document.getElementById('dash_fecha_hasta').value = '';
                        this.scheduleRefresh();
                    },

                    // Los selects searchable guardan el valor en un input oculto + estado Alpine.
                    searchableSelectData(inputId) {
                        const hidden = document.getElementById(inputId);
                        const wrap = hidden?.closest('.searchable-select-wrap');
                        if (!wrap || !window.Alpine || typeof window.Alpine.$data !== 'function') {
                            return null;
                        }

                        return window.Alpine.$data(wrap);
                    },

                    setSelectValue(inputId, value) {
                        const data = this.searchableSelectData(inputId);
                        if (data) {
                            data.value = value === null || value === undefined ? '' : String(value);
                            data.syncLabel?.();
                        }
                        const hidden = document.getElementById(inputId);
                        if (hidden) {
                            hidden.value = value === null || value === undefined ? '' : String(value);
                        }
                    },

                    scheduleRefresh() {
                        clearTimeout(this.refreshTimer);
                        this.refreshTimer = setTimeout(() => this.refresh(), 300);
                    },

                    async refresh() {
                        this.loading = true;
                        this.error = '';

                        try {
                            const params = new URLSearchParams();
                            Object.entries(this.filters).forEach(([key, value]) => {
                                if (value !== null && value !== undefined && String(value) !== '') {
                                    params.set(key, String(value));
                                }
                            });

                            const res = await fetch(`${this.metricsUrl}?${params.toString()}`, {
                                headers: { Accept: 'application/json' },
                                credentials: 'same-origin',
                            });
                            if (!res.ok) {
                                throw new Error('No se pudieron actualizar los indicadores.');
                            }

                            const payload = await res.json();
                            this.kpis = { ...emptyKpis, ...(payload.metrics?.kpis || {}) };
                            this.estados = payload.metrics?.estados || [];
                            this.kpiLinks = payload.kpiLinks || this.kpiLinks;
                            this.charts = payload.metrics || {};
                            this.paintCharts();
                        } catch (e) {
                            this.error = e?.message || 'Error al actualizar.';
                        } finally {
                            this.loading = false;
                        }
                    },
                };
            }
        </script>
    @endpush
</x-app-layout>
