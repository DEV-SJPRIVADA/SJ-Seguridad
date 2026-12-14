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

            {{-- Aviso cuando el usuario no tiene área: no hay empleados que listar. --}}
            @if ($sinArea ?? false)
                <div class="alert alert--warning" role="alert">
                    Su usuario no tiene un área asignada. Solo verá novedades cuando un administrador
                    le asigne un área.
                </div>
            @endif

            <div class="panel">
                <div class="panel__header panel__header--compact">
                    <div>
                        <h3 class="panel-title">Novedades del empleado</h3>
                        <p class="panel-text">
                            Cada novedad se expande a una fila por día. El tipo define su efecto: puede
                            descontar auxilio de transporte, días de salario base y la base de horas del
                            día. Las banderas se copian al registrar la novedad, así que editarlas después
                            en el tipo no altera lo ya registrado.
                        </p>
                    </div>
                    <a href="{{ route('nomina.calculadora.index', ['empleado_id' => $empleadoId, 'anio' => $anio, 'mes' => $mes]) }}" class="btn btn--secondary btn--sm">Ir a la calculadora</a>
                </div>

                <div class="panel__body">
                    <form method="GET" action="{{ route('nomina.novedades.index') }}" class="grid grid-cols-1 gap-3 md:grid-cols-12">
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
                                    <th>Tipo</th>
                                    <th>Descuenta auxilio</th>
                                    <th>Efectos</th>
                                    <th>Notas</th>
                                    @if ($puedeEditar)<th>Acciones</th>@endif
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($novedades as $novedad)
                                    <tr>
                                        <td>{{ $novedad->fecha->toDateString() }}</td>
                                        <td>{{ $novedad->tipoNovedad?->nombre }}</td>
                                        <td>{{ $novedad->descuenta_auxilio ? 'Sí' : 'No' }}</td>
                                        {{-- Banderas de impacto copiadas del tipo al registrar la novedad. --}}
                                        <td>
                                            @if ($novedad->afecta_salario)
                                                <span class="inline-block rounded bg-slate-100 px-2 py-1 text-xs">Salario</span>
                                            @endif
                                            @if ($novedad->afecta_base_horas)
                                                <span class="inline-block rounded bg-slate-100 px-2 py-1 text-xs">Base de horas</span>
                                            @endif
                                            @if (! $novedad->afecta_salario && ! $novedad->afecta_base_horas)
                                                —
                                            @endif
                                        </td>
                                        <td>{{ $novedad->notas ?: '—' }}</td>
                                        @if ($puedeEditar)
                                            <td>
                                                <form method="POST" action="{{ route('nomina.novedades.destroy', $novedad) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn--danger btn--sm">Eliminar</button>
                                                </form>
                                            </td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $puedeEditar ? 6 : 5 }}" class="text-muted">No hay novedades registradas para el periodo.</td>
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
                        <h3 class="panel-title">Registrar novedad por rango de días</h3>
                    </div>
                    <div class="panel__body">
                        <form method="POST" action="{{ route('nomina.novedades.store') }}" class="grid grid-cols-1 gap-3 md:grid-cols-12">
                            @csrf
                            <input type="hidden" name="empleado_id" value="{{ $empleadoId }}">

                            <div class="form-field md:col-span-3">
                                <label class="form-label" for="tipo_novedad_id">Tipo</label>
                                <select class="form-input" id="tipo_novedad_id" name="tipo_novedad_id" required>
                                    @foreach ($tiposNovedad as $tipo)
                                        <option value="{{ $tipo->id }}" @selected((int) old('tipo_novedad_id') === $tipo->id)>
                                            {{ $tipo->nombre }}{{ $tipo->descuenta_auxilio ? ' (descuenta auxilio)' : '' }}{{ $tipo->afecta_salario ? ' (afecta salario)' : '' }}{{ $tipo->afecta_base_horas ? ' (afecta base de horas)' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="form-field md:col-span-2">
                                <label class="form-label" for="fecha_desde">Desde</label>
                                <input class="form-input" type="date" id="fecha_desde" name="fecha_desde" value="{{ old('fecha_desde', now()->toDateString()) }}" required>
                            </div>
                            <div class="form-field md:col-span-2">
                                <label class="form-label" for="fecha_hasta">Hasta</label>
                                <input class="form-input" type="date" id="fecha_hasta" name="fecha_hasta" value="{{ old('fecha_hasta', now()->toDateString()) }}" required>
                            </div>
                            <div class="form-field md:col-span-3">
                                <label class="form-label" for="notas">Notas</label>
                                <input class="form-input" id="notas" name="notas" value="{{ old('notas') }}" maxlength="255">
                            </div>
                            <div class="md:col-span-2 flex items-end">
                                <button type="submit" class="btn btn--primary w-full" @disabled($empleadoId === 0)>Registrar</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
