<x-app-layout>
    <div class="page-section req-manage-page">
        <div class="app-container">
            @if (session('success'))
                <div class="alert alert--success" role="alert">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div class="alert alert--danger" role="alert">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="panel">
                <div class="panel__header panel__header--compact">
                    <div>
                        <h3 class="panel-title">Turnos del empleado</h3>
                        <p class="panel-text">
                            Registre uno o dos turnos por día. Si la salida es menor o igual a la entrada,
                            el turno termina al día siguiente. Los turnos se validan contra solapes.
                        </p>
                    </div>
                    <a href="{{ route('nomina.calculadora.index', ['empleado_id' => $empleadoId, 'anio' => $anio, 'mes' => $mes]) }}" class="btn btn--secondary btn--sm">Ir a la calculadora</a>
                </div>

                <div class="panel__body">
                    <form method="GET" action="{{ route('nomina.turnos.index') }}" class="grid grid-cols-1 gap-3 md:grid-cols-12">
                        <div class="form-field md:col-span-6">
                            <label class="form-label" for="filtro_empleado">Empleado</label>
                            <select class="form-input" id="filtro_empleado" name="empleado_id">
                                @foreach ($empleados as $empleado)
                                    <option value="{{ $empleado->id }}" @selected($empleadoId === $empleado->id)>{{ $empleado->cedula }} · {{ $empleado->nombre }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-field md:col-span-2">
                            <label class="form-label" for="filtro_anio">Año</label>
                            <input class="form-input" type="number" id="filtro_anio" name="anio" value="{{ $anio }}" min="2020" max="2100">
                        </div>
                        <div class="form-field md:col-span-2">
                            <label class="form-label" for="filtro_mes">Mes</label>
                            <select class="form-input" id="filtro_mes" name="mes">
                                @php $mesSeleccionado = $mes; @endphp
                                @foreach (range(1, 12) as $numeroMes)
                                    <option value="{{ $numeroMes }}" @selected($numeroMes === (int) $mesSeleccionado)>{{ $numeroMes }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-field md:col-span-2 flex items-end">
                            <button type="submit" class="btn btn--secondary w-full">Filtrar</button>
                        </div>
                    </form>

                    <div class="data-table-wrap mt-4">
                        <table class="supply-table">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Turnos</th>
                                    <th>Notas</th>
                                    @if ($puedeEditar)<th>Acciones</th>@endif
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($turnos as $fecha => $lista)
                                    <tr>
                                        <td>{{ $fecha }}</td>
                                        <td>
                                            @foreach ($lista as $turno)
                                                <span class="inline-block rounded bg-slate-100 px-2 py-1 text-xs">
                                                    {{ substr((string) $turno->entrada, 0, 5) }}–{{ substr((string) $turno->salida, 0, 5) }}
                                                </span>
                                            @endforeach
                                        </td>
                                        <td>{{ $lista->first()?->notas ?: '—' }}</td>
                                        @if ($puedeEditar)
                                            <td class="flex flex-wrap gap-2">
                                                @foreach ($lista as $turno)
                                                    <form method="POST" action="{{ route('nomina.turnos.destroy', $turno) }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn--danger btn--sm">Eliminar {{ $turno->orden }}</button>
                                                    </form>
                                                @endforeach
                                            </td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $puedeEditar ? 4 : 3 }}" class="text-muted">No hay turnos registrados para el periodo.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            @if ($puedeEditar)
                <div class="panel mt-4">
                    <div class="panel__header panel__header--compact">
                        <h3 class="panel-title">Registrar turnos de un día</h3>
                    </div>
                    <div class="panel__body">
                        <p class="panel-text text-muted">
                            Si el día ya tiene turnos, se reemplazan por los que registre aquí.
                        </p>
                        <form method="POST" action="{{ route('nomina.turnos.store') }}" class="grid grid-cols-1 gap-3 md:grid-cols-12">
                            @csrf
                            <input type="hidden" name="empleado_id" value="{{ $empleadoId }}">

                            <div class="form-field md:col-span-2">
                                <label class="form-label" for="fecha">Fecha</label>
                                <input class="form-input" type="date" id="fecha" name="fecha" value="{{ old('fecha', now()->toDateString()) }}" required>
                            </div>
                            <div class="form-field md:col-span-2">
                                <label class="form-label" for="entrada1">Entrada 1</label>
                                <input class="form-input" type="time" id="entrada1" name="entrada1" value="{{ old('entrada1', '06:00') }}" required>
                            </div>
                            <div class="form-field md:col-span-2">
                                <label class="form-label" for="salida1">Salida 1</label>
                                <input class="form-input" type="time" id="salida1" name="salida1" value="{{ old('salida1', '14:00') }}" required>
                            </div>
                            <div class="form-field md:col-span-2">
                                <label class="form-label" for="entrada2">Entrada 2 (opcional)</label>
                                <input class="form-input" type="time" id="entrada2" name="entrada2" value="{{ old('entrada2') }}">
                            </div>
                            <div class="form-field md:col-span-2">
                                <label class="form-label" for="salida2">Salida 2 (opcional)</label>
                                <input class="form-input" type="time" id="salida2" name="salida2" value="{{ old('salida2') }}">
                            </div>
                            <div class="form-field md:col-span-2">
                                <label class="form-label" for="notas">Notas</label>
                                <input class="form-input" id="notas" name="notas" value="{{ old('notas') }}" maxlength="255">
                            </div>
                            <div class="md:col-span-12 flex justify-end">
                                <button type="submit" class="btn btn--primary" @disabled($empleadoId === 0)>Guardar turnos</button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="panel mt-4">
                    <div class="panel__header panel__header--compact">
                        <div>
                            <h3 class="panel-title">Importar turnos desde Excel o CSV</h3>
                            <p class="panel-text">
                                Columnas: FECHA, CEDULA, ENTRADA1, SALIDA1 y opcionalmente ENTRADA2 y SALIDA2.
                                Cada fila reemplaza los turnos de ese día para el empleado indicado.
                            </p>
                        </div>
                        <a href="{{ route('nomina.turnos.plantilla') }}" class="btn btn--secondary btn--sm">Descargar plantilla</a>
                    </div>
                    <div class="panel__body">
                        <form method="POST" action="{{ route('nomina.turnos.importar') }}" enctype="multipart/form-data" class="grid grid-cols-1 gap-3 md:grid-cols-12">
                            @csrf
                            <input type="hidden" name="empleado_id" value="{{ $empleadoId }}">
                            <input type="hidden" name="anio" value="{{ $anio }}">
                            <input type="hidden" name="mes" value="{{ $mes }}">

                            <div class="form-field md:col-span-9">
                                <label class="form-label" for="archivo_turnos">Archivo (.xlsx, .xls o .csv)</label>
                                <input class="form-input" type="file" id="archivo_turnos" name="archivo" accept=".xlsx,.xls,.csv" required>
                            </div>
                            <div class="md:col-span-3 flex items-end">
                                <button type="submit" class="btn btn--primary w-full">Importar turnos</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif

            <x-import-result-modal name="turnos-import-result" />
        </div>
    </div>
</x-app-layout>
