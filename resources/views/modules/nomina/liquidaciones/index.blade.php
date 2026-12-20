@php
    use Carbon\CarbonImmutable;

    $opcionesEmpleados = $empleados
        ->mapWithKeys(fn ($empleado) => [(string) $empleado->id => $empleado->cedula.' · '.$empleado->nombre])
        ->all();

    $opcionesMeses = collect(range(1, 12))
        ->mapWithKeys(fn (int $numero) => [
            (string) $numero => ucfirst(CarbonImmutable::create(2026, $numero, 1)->locale('es')->monthName),
        ])
        ->all();

    $hasActiveFilters = $filtros['empleado_id'] || $filtros['anio'] || $filtros['mes'] || ($filtros['programacion'] ?? '') !== '';
    $filtrosActivos = array_filter($filtros);

    $opcionesProgramaciones = ['' => 'Todas'] + collect($programaciones)
        ->mapWithKeys(fn (string $nombre): array => [$nombre => $nombre])
        ->all();

    $resumenPeriodo = collect([
        $filtros['empleado_id'] ? ($empleados->firstWhere('id', $filtros['empleado_id'])?->nombre) : null,
        $filtros['anio'] ?: null,
        $filtros['mes'] ? ucfirst(CarbonImmutable::create(2026, $filtros['mes'], 1)->locale('es')->monthName) : null,
        ($filtros['programacion'] ?? '') !== '' ? 'Programación '.$filtros['programacion'] : null,
    ])->filter()->implode(' · ');
@endphp

<x-app-layout>
    <div class="page-section req-manage-page nomina-page nomina-page--liquidaciones">
        <div class="app-container">
            @if (session('success'))
                <div class="alert alert--success" role="status">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div class="alert alert--danger" role="alert">
                    @foreach ($errors->all() as $error)
                        <p class="nomina-page__alert-line">{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            {{-- Aviso cuando el usuario no tiene área: el histórico llega vacío. --}}
            @if ($sinArea ?? false)
                <div class="alert alert--warning" role="alert">
                    Su usuario no tiene un área asignada. Solo verá liquidaciones cuando un
                    administrador le asigne un área.
                </div>
            @endif

            <div class="panel">
                <div class="panel__header panel__header--compact nomina-page__panel-header">
                    <div>
                        <h3 class="panel-title">Histórico de liquidaciones</h3>
                        <p class="panel-text">
                            Validaciones de nómina guardadas por quincena. Cada registro conserva el detalle
                            por día y los segmentos que explican el cálculo.
                        </p>
                    </div>
                    <div class="nomina-page__actions">
                        <a href="{{ route('nomina.calculadora.index') }}" class="btn btn--secondary btn--sm">
                            <x-lucide-calculator width="15" height="15" aria-hidden="true" />
                            Calculadora
                        </a>
                    </div>
                </div>

                <div class="panel__body panel__body--compact req-manage-shell">
                    <details class="req-manage-shell__filters req-manage-filters req-manage-filters__panel nomina-page__filters" @if ($hasActiveFilters) open @endif>
                        <summary class="req-manage-filters__panel-toggle">
                            <span>Filtros</span>
                            <span class="req-manage-filters__panel-badge">
                                {{ $hasActiveFilters ? 'Filtro activo' : 'Sin filtros' }}
                            </span>
                        </summary>
                        <div class="req-manage-filters__panel-body">
                            <form method="GET" action="{{ route('nomina.liquidaciones.index') }}" class="nomina-page__toolbar">
                                <div class="form-field nomina-page__field nomina-page__field--wide">
                                    <label class="req-manage-filters__label" for="filtro_empleado">Empleado</label>
                                    <x-searchable-select
                                        id="filtro_empleado"
                                        name="empleado_id"
                                        :options="$opcionesEmpleados"
                                        :value="$filtros['empleado_id'] ?: ''"
                                        placeholder="Todos"
                                        search-placeholder="Buscar por cédula o nombre…"
                                        :allow-clear="true"
                                        :required="false"
                                    />
                                </div>

                                <div class="form-field nomina-page__field--anio">
                                    <label class="req-manage-filters__label" for="filtro_anio">Año</label>
                                    <input class="form-input" type="number" id="filtro_anio" name="anio" value="{{ $filtros['anio'] ?: '' }}" min="2020" max="2100" placeholder="Todos">
                                </div>

                                <div class="form-field nomina-page__field nomina-page__field--mid">
                                    <label class="req-manage-filters__label" for="filtro_mes">Mes</label>
                                    <x-searchable-select
                                        id="filtro_mes"
                                        name="mes"
                                        :options="$opcionesMeses"
                                        :value="$filtros['mes'] ?: ''"
                                        placeholder="Todos"
                                        search-placeholder="Buscar mes…"
                                        :allow-clear="true"
                                        :required="false"
                                    />
                                </div>

                                <div class="form-field nomina-page__field--wide">
                                    <label class="req-manage-filters__label" for="filtro_programacion">Programación</label>
                                    <x-searchable-select
                                        id="filtro_programacion"
                                        name="programacion"
                                        :options="$opcionesProgramaciones"
                                        :value="$filtros['programacion'] ?? ''"
                                        placeholder="Todas"
                                        search-placeholder="Buscar programación…"
                                        :allow-clear="true"
                                        :required="false"
                                    />
                                </div>

                                <div class="nomina-page__toolbar-actions">
                                    <button type="submit" class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary" title="Filtrar" aria-label="Filtrar">
                                        <x-lucide-search width="18" height="18" aria-hidden="true" />
                                    </button>
                                    <a href="{{ route('nomina.liquidaciones.index') }}" class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost" title="Limpiar filtros" aria-label="Limpiar filtros">
                                        <x-lucide-x width="18" height="18" aria-hidden="true" />
                                    </a>
                                </div>
                            </form>
                        </div>
                    </details>

                    <div class="nomina-page__toolbar-meta">
                        <p class="req-manage-filters__meta nomina-page__resumen">
                            @if ($hasActiveFilters)
                                Mostrando <strong>{{ $resumenPeriodo }}</strong>
                            @else
                                <strong>{{ $empleados->count() }}</strong> empleado(s) disponibles · histórico completo
                            @endif
                        </p>

                        <div class="nomina-page__actions">
                            <a href="{{ route('nomina.calculadora.index') }}" class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost" title="Nueva validación en la calculadora" aria-label="Nueva validación en la calculadora">
                                <x-lucide-calculator width="18" height="18" aria-hidden="true" />
                            </a>
                            @if ($puedeExportar)
                                <x-export-excel
                                    :route="route('nomina.liquidaciones.export', $filtrosActivos)"
                                    label="Excel"
                                    class="btn btn--secondary btn--sm"
                                />
                            @endif
                        </div>
                    </div>

                    <div class="data-table-wrap req-manage-shell__table">
                        <table
                            class="data-table js-nomina-liquidaciones"
                            data-dt-url="{{ route('nomina.liquidaciones.datatable', $filtrosActivos) }}"
                            data-dt-responsive="false"
                        >
                            <thead>
                                <tr>
                                    <th>Empleado</th>
                                    <th>Cédula</th>
                                    <th>Periodo</th>
                                    <th>Quincena</th>
                                    <th>Modo</th>
                                    <th>Área</th>
                                    <th>Programación</th>
                                    <th class="nomina-page__cell-right">T-DEV</th>
                                    <th class="nomina-page__cell-right">Neto</th>
                                    <th>Calculado</th>
                                    {{-- La columna siempre existe: el detalle lo ve nomina.view;
                                         el botón de eliminar depende de nomina.calcular. --}}
                                    <th class="nomina-page__cell-center" data-orderable="false">Acciones</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal de detalle de una quincena guardada del histórico. --}}
    @include('modules.nomina.liquidaciones.partials.detalle-modal')

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const $table = jQuery('.js-nomina-liquidaciones');

                if (! $table.length || ! jQuery.fn.DataTable) {
                    return;
                }

                if (jQuery.fn.DataTable.isDataTable($table[0])) {
                    $table.DataTable().destroy();
                }

                $table.DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: {
                        url: $table.data('dt-url'),
                    },
                    language: {
                        url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json',
                        emptyTable: 'No hay liquidaciones guardadas para este filtro.',
                    },
                    columns: [
                        { data: 'empleado' },
                        { data: 'cedula' },
                        { data: 'periodo' },
                        { data: 'quincena', className: 'text-center' },
                        { data: 'modo' },
                        { data: 'area' },
                        { data: 'programacion' },
                        { data: 't_dev', className: 'text-right', render: jQuery.fn.dataTable.render.number('.', ',', 0, '$ ') },
                        { data: 'neto', className: 'text-right', render: jQuery.fn.dataTable.render.number('.', ',', 0, '$ ') },
                        { data: 'calculado' },
                        { data: 'acciones', className: 'text-center', orderable: false, searchable: false },
                    ],
                    dom: '<"req-manage-dt-top"lf><"req-manage-table-scroll"t><"req-manage-dt-bottom"ip>',
                    lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
                    pageLength: 10,
                    responsive: false,
                    order: [[9, 'desc']],
                });

                // El detalle se abre en un modal: el HTML de la fila lo inyecta
                // DataTables, así que el clic se atiende por delegación.
                $table.on('click', '.js-nomina-liquidacion-detalle', function () {
                    const url = this.getAttribute('data-detalle-url') || '';

                    if (url === '') {
                        return;
                    }

                    window.dispatchEvent(new CustomEvent('nomina-liquidacion-open', { detail: { url } }));
                });
            });
        </script>
    @endpush
</x-app-layout>
