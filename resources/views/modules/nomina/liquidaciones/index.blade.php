<x-app-layout>
    <div class="page-section req-manage-page">
        <div class="app-container">
            @if (session('success'))
                <div class="alert alert--success bottom-spaced" role="status">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div class="alert alert--danger bottom-spaced" role="alert">
                    @foreach ($errors->all() as $error)
                        <p class="matrices-alert-line">{{ $error }}</p>
                    @endforeach
                </div>
            @endif

            <div class="panel">
                <div class="panel__header panel__header--compact">
                    <div>
                        <h3 class="panel-title">Histórico de liquidaciones</h3>
                        <p class="panel-text">
                            Validaciones de nómina guardadas por quincena. Cada registro conserva el detalle
                            por día y los segmentos que explican el cálculo.
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('nomina.calculadora.index') }}" class="btn btn--secondary btn--sm">Calculadora</a>
                        @if ($puedeExportar)
                            <x-export-excel
                                :route="route('nomina.liquidaciones.export', array_filter($filtros))"
                                label="Excel"
                                class="btn btn--secondary btn--sm"
                            />
                        @endif
                    </div>
                </div>

                <div class="panel__body">
                    <form method="GET" action="{{ route('nomina.liquidaciones.index') }}" class="grid grid-cols-1 gap-3 md:grid-cols-12">
                        <div class="form-field md:col-span-5">
                            <label class="form-label" for="filtro_empleado">Empleado</label>
                            <select class="form-input" id="filtro_empleado" name="empleado_id">
                                <option value="">Todos</option>
                                @foreach ($empleados as $empleado)
                                    <option value="{{ $empleado->id }}" @selected((int) $filtros['empleado_id'] === $empleado->id)>
                                        {{ $empleado->cedula }} · {{ $empleado->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-field md:col-span-2">
                            <label class="form-label" for="filtro_anio">Año</label>
                            <input class="form-input" type="number" id="filtro_anio" name="anio" value="{{ $filtros['anio'] ?: '' }}" min="2020" max="2100">
                        </div>
                        <div class="form-field md:col-span-2">
                            <label class="form-label" for="filtro_mes">Mes</label>
                            <select class="form-input" id="filtro_mes" name="mes">
                                <option value="">Todos</option>
                                @foreach (range(1, 12) as $numeroMes)
                                    <option value="{{ $numeroMes }}" @selected((int) $filtros['mes'] === $numeroMes)>{{ $numeroMes }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-field md:col-span-3 flex items-end gap-2">
                            <button type="submit" class="btn btn--primary btn--sm">Filtrar</button>
                            <a href="{{ route('nomina.liquidaciones.index') }}" class="btn btn--secondary btn--sm">Limpiar</a>
                        </div>
                    </form>

                    <div class="data-table-wrap mt-4">
                        <table class="supply-table js-nomina-liquidaciones" style="width:100%" data-dt-url="{{ route('nomina.liquidaciones.datatable', array_filter($filtros)) }}">
                            <thead>
                                <tr>
                                    <th>Empleado</th>
                                    <th>Cédula</th>
                                    <th>Periodo</th>
                                    <th>Quincena</th>
                                    <th>Modo</th>
                                    <th>Área</th>
                                    <th class="text-right">T-DEV</th>
                                    <th class="text-right">Neto</th>
                                    <th>Calculado</th>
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
                        { data: 'quincena' },
                        { data: 'modo' },
                        { data: 'area' },
                        { data: 't_dev', className: 'text-right', render: jQuery.fn.dataTable.render.number('.', ',', 0, '$ ') },
                        { data: 'neto', className: 'text-right', render: jQuery.fn.dataTable.render.number('.', ',', 0, '$ ') },
                        { data: 'calculado' },
                    ],
                    dom: '<"req-manage-dt-top"lf><"req-manage-table-scroll"t><"req-manage-dt-bottom"ip>',
                    lengthMenu: [[10, 25, 50, 100], [10, 25, 50, 100]],
                    pageLength: 10,
                    responsive: false,
                    order: [[8, 'desc']],
                });
            });
        </script>
    @endpush
</x-app-layout>
