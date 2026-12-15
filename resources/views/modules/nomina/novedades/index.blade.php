@php
    use Carbon\CarbonImmutable;

    // Etiqueta legible del periodo filtrado para la barra de herramientas.
    $desdeEtiqueta = CarbonImmutable::parse($filtros['desde'])->locale('es')->isoFormat('D MMM YYYY');
    $hastaEtiqueta = CarbonImmutable::parse($filtros['hasta'])->locale('es')->isoFormat('D MMM YYYY');

    $empleadoFiltrado = $filtros['empleado_id']
        ? ($empleados->firstWhere('id', $filtros['empleado_id'])?->nombre)
        : null;

    $tipoFiltrado = $filtros['tipo_novedad_id']
        ? ($opcionesTipos[(string) $filtros['tipo_novedad_id']] ?? null)
        : null;
@endphp

<x-app-layout>
    {{-- Novedades: listado de solo consulta. La captura vive en Turnos. --}}
    <div class="page-section req-manage-page nomina-page nomina-page--novedades nomina-novedades-page">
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

            {{-- Aviso cuando el usuario no tiene área: el listado llega vacío. --}}
            @if ($sinArea ?? false)
                <div class="alert alert--warning" role="alert">
                    Su usuario no tiene un área asignada. Solo verá novedades cuando un administrador
                    le asigne un área.
                </div>
            @endif

            <div class="panel">
                <div class="panel__header panel__header--compact nomina-page__panel-header">
                    <div>
                        <h3 class="panel-title">Novedades del empleado</h3>
                        <p class="panel-text">
                            Consulta de las novedades registradas por día. Cada novedad conserva las
                            banderas del tipo con las que se creó (auxilio, salario y base de horas), así que
                            editarlas después en el catálogo no altera lo ya registrado.
                        </p>
                    </div>
                    <div class="nomina-page__actions">
                        <a href="{{ route('nomina.turnos.index') }}" class="btn btn--secondary btn--sm">
                            <x-lucide-calendar-days width="15" height="15" aria-hidden="true" />
                            Registrar en Turnos
                        </a>
                        <a href="{{ route('nomina.calculadora.index') }}" class="btn btn--secondary btn--sm">
                            <x-lucide-calculator width="15" height="15" aria-hidden="true" />
                            Calculadora
                        </a>
                    </div>
                </div>

                <div class="panel__body panel__body--compact req-manage-shell">
                    {{-- Filtros del listado: empleado, tipo y rango de fechas. --}}
                    <details class="req-manage-shell__filters req-manage-filters req-manage-filters__panel nomina-page__filters" @if ($hasActiveFilters) open @endif>
                        <summary class="req-manage-filters__panel-toggle">
                            <span>Filtros</span>
                            <span class="req-manage-filters__panel-badge">
                                {{ $desdeEtiqueta }} – {{ $hastaEtiqueta }}
                            </span>
                        </summary>
                        <div class="req-manage-filters__panel-body">
                            <form method="GET" action="{{ route('nomina.novedades.index') }}" class="nomina-page__toolbar">
                                <div class="form-field nomina-page__field nomina-page__field--wide">
                                    <label class="req-manage-filters__label" for="novedad-filtro-empleado">Empleado</label>
                                    <x-searchable-select
                                        id="novedad-filtro-empleado"
                                        name="empleado_id"
                                        :options="$opcionesEmpleados"
                                        :value="$filtros['empleado_id'] ?: ''"
                                        placeholder="Todos"
                                        search-placeholder="Buscar por cédula o nombre…"
                                        :allow-clear="true"
                                        :required="false"
                                    />
                                </div>

                                <div class="form-field nomina-page__field">
                                    <label class="req-manage-filters__label" for="novedad-filtro-tipo">Tipo de novedad</label>
                                    <x-searchable-select
                                        id="novedad-filtro-tipo"
                                        name="tipo_novedad_id"
                                        :options="$opcionesTipos"
                                        :value="$filtros['tipo_novedad_id'] ?: ''"
                                        placeholder="Todos"
                                        search-placeholder="Buscar tipo…"
                                        :allow-clear="true"
                                        :required="false"
                                    />
                                </div>

                                <div class="form-field nomina-page__field--fecha">
                                    <label class="req-manage-filters__label" for="novedad-filtro-desde">Desde</label>
                                    <input
                                        class="form-input"
                                        type="date"
                                        id="novedad-filtro-desde"
                                        name="desde"
                                        value="{{ $filtros['desde'] }}"
                                        max="{{ $filtros['hasta'] }}"
                                    >
                                </div>

                                <div class="form-field nomina-page__field--fecha">
                                    <label class="req-manage-filters__label" for="novedad-filtro-hasta">Hasta</label>
                                    <input
                                        class="form-input"
                                        type="date"
                                        id="novedad-filtro-hasta"
                                        name="hasta"
                                        value="{{ $filtros['hasta'] }}"
                                        min="{{ $filtros['desde'] }}"
                                    >
                                </div>

                                <div class="nomina-page__toolbar-actions">
                                    <button type="submit" class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary" title="Filtrar" aria-label="Filtrar">
                                        <x-lucide-search width="18" height="18" aria-hidden="true" />
                                    </button>
                                    <a href="{{ route('nomina.novedades.index') }}" class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost" title="Limpiar filtros" aria-label="Limpiar filtros">
                                        <x-lucide-x width="18" height="18" aria-hidden="true" />
                                    </a>
                                </div>
                            </form>
                        </div>
                    </details>

                    {{-- Resumen del filtro activo + atajo a la captura. --}}
                    <div class="nomina-page__toolbar-meta">
                        <p class="req-manage-filters__meta nomina-page__resumen">
                            <strong id="nomina-novedades-count">…</strong> novedad(es) entre
                            <strong>{{ $desdeEtiqueta }}</strong> y <strong>{{ $hastaEtiqueta }}</strong>
                            @if ($empleadoFiltrado)
                                · {{ $empleadoFiltrado }}
                            @endif
                            @if ($tipoFiltrado)
                                · {{ $tipoFiltrado }}
                            @endif
                        </p>

                        @if ($puedeEliminar)
                            <p class="nomina-novedades-page__nota">
                                <x-lucide-info width="14" height="14" aria-hidden="true" />
                                Para registrar novedades, abra el día del empleado en Turnos.
                            </p>
                        @endif
                    </div>

                    <div class="data-table-wrap req-manage-shell__table nomina-novedades-page__table-wrap data-table-wrap--booting">
                        @include('partials.data-table-loader')
                        <table
                            id="nomina-novedades-datatable"
                            class="data-table js-nomina-novedades-datatable"
                            data-dt-url="{{ $datatableUrl }}"
                            data-dt-responsive="false"
                            data-dt-compact="true"
                            style="width:100%"
                        >
                            <thead>
                                <tr>
                                    <th>Empleado</th>
                                    <th>Cédula</th>
                                    <th>Fecha</th>
                                    <th>Tipo</th>
                                    <th class="nomina-page__cell-center">Descuenta auxilio</th>
                                    <th class="nomina-page__cell-center">Efectos</th>
                                    <th>Notas</th>
                                    @if ($puedeEliminar)
                                        <th class="nomina-page__cell-center" data-orderable="false">Acciones</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const $table = jQuery('.js-nomina-novedades-datatable');

                if (! $table.length || ! jQuery.fn.DataTable) {
                    return;
                }

                if (jQuery.fn.DataTable.isDataTable($table[0])) {
                    $table.DataTable().destroy();
                }

                // Contador del filtro activo: sale del total filtrado del endpoint.
                const pintarContador = function (json) {
                    const total = Number(json?.recordsFiltered ?? 0);
                    jQuery('#nomina-novedades-count').text(total.toLocaleString('es-CO'));
                };

                const columnas = [
                    { data: 'empleado' },
                    { data: 'cedula' },
                    { data: 'fecha' },
                    { data: 'tipo' },
                    { data: 'descuenta_auxilio', className: 'text-center' },
                    { data: 'efectos', className: 'text-center', orderable: false },
                    { data: 'notas' },
                ];

                // La columna de acciones solo existe para quien puede capturar turnos.
                if ($table.find('thead th').length > columnas.length) {
                    columnas.push({ data: 'acciones', className: 'text-center', orderable: false });
                }

                $table.DataTable({
                    processing: true,
                    serverSide: true,
                    ajax: {
                        url: $table.data('dt-url'),
                        dataSrc: function (json) {
                            pintarContador(json);
                            // La tabla deja de estar en modo carga al primer draw.
                            $table.closest('.data-table-wrap--booting').removeClass('data-table-wrap--booting');

                            return json.data;
                        },
                    },
                    language: {
                        url: 'https://cdn.datatables.net/plug-ins/1.13.7/i18n/es-ES.json',
                        emptyTable: 'No hay novedades registradas para este filtro.',
                    },
                    columns: columnas,
                    dom: '<"req-manage-dt-top"lf><"req-manage-table-scroll"t><"req-manage-dt-bottom"ip>',
                    lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
                    pageLength: 25,
                    responsive: false,
                    order: [[2, 'desc']],
                });
            });
        </script>
    @endpush
</x-app-layout>
