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
                        <h3 class="panel-title">Empleados de nómina</h3>
                        <p class="panel-text">
                            Cédula, nombre y salario vigente. El vínculo con la ficha es opcional;
                            este catálogo permite probar y validar sin depender de Gestión Humana.
                        </p>
                    </div>
                    <a href="{{ route('nomina.calculadora.index') }}" class="btn btn--secondary btn--sm">Ir a la calculadora</a>
                </div>

                <div class="panel__body">
                    @if ($empleados->isEmpty())
                        <p class="panel-text text-muted">No hay empleados registrados en el módulo.</p>
                    @else
                        <div class="data-table-wrap">
                            <table class="supply-table">
                                <thead>
                                    <tr>
                                        <th>Cédula</th>
                                        <th>Nombre</th>
                                        <th class="text-right">Salario vigente</th>
                                        <th class="text-right">Deducción fija quincena</th>
                                        <th>Vigencia desde</th>
                                        <th>Estado</th>
                                        @if ($puedeEditar)<th>Acciones</th>@endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($empleados as $empleado)
                                        @php $salario = $empleado->salarios->first(); @endphp
                                        <tr>
                                            <td>{{ $empleado->cedula }}</td>
                                            <td>{{ $empleado->nombre }}</td>
                                            <td class="text-right">$ {{ number_format((int) ($salario?->salario ?? 0), 0, ',', '.') }}</td>
                                            <td class="text-right">$ {{ number_format((int) ($salario?->deducciones_fijas_quincena ?? 0), 0, ',', '.') }}</td>
                                            <td>{{ $salario?->vigente_desde?->format('Y-m-d') ?? '—' }}</td>
                                            <td>{{ $empleado->activo ? 'Activo' : 'Inactivo' }}</td>
                                            @if ($puedeEditar)
                                                <td>
                                                    <form method="POST" action="{{ route('nomina.empleados.toggle', $empleado) }}">
                                                        @csrf
                                                        <button type="submit" class="btn btn--secondary btn--sm">
                                                            {{ $empleado->activo ? 'Inactivar' : 'Activar' }}
                                                        </button>
                                                    </form>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            @if ($puedeEditar)
                <div class="panel mt-4">
                    <div class="panel__header panel__header--compact">
                        <h3 class="panel-title">Registrar empleado</h3>
                    </div>
                    <div class="panel__body">
                        <form method="POST" action="{{ route('nomina.empleados.store') }}" class="grid grid-cols-1 gap-4 md:grid-cols-12">
                            @csrf

                            <div class="form-field md:col-span-3">
                                <label class="form-label" for="cedula">Cédula</label>
                                <input class="form-input" id="cedula" name="cedula" value="{{ old('cedula') }}" maxlength="30" required>
                            </div>

                            <div class="form-field md:col-span-5">
                                <label class="form-label" for="nombre">Nombre completo</label>
                                <input class="form-input" id="nombre" name="nombre" value="{{ old('nombre') }}" maxlength="160" required>
                            </div>

                            <div class="form-field md:col-span-2">
                                <label class="form-label" for="salario">Salario mensual</label>
                                <input class="form-input" type="number" min="0" step="1" id="salario" name="salario" value="{{ old('salario', 1750905) }}" required>
                            </div>

                            <div class="form-field md:col-span-2">
                                <label class="form-label" for="deducciones_fijas_quincena">Deducción fija quincena</label>
                                <input class="form-input" type="number" min="0" step="1" id="deducciones_fijas_quincena" name="deducciones_fijas_quincena" value="{{ old('deducciones_fijas_quincena', 0) }}">
                            </div>

                            <div class="form-field md:col-span-3">
                                <label class="form-label" for="vigente_desde">Vigente desde</label>
                                <input class="form-input" type="date" id="vigente_desde" name="vigente_desde" value="{{ old('vigente_desde', now()->toDateString()) }}" required>
                            </div>

                            <div class="form-field md:col-span-9">
                                <label class="form-label" for="notas">Notas</label>
                                <input class="form-input" id="notas" name="notas" value="{{ old('notas') }}" maxlength="2000">
                            </div>

                            <div class="md:col-span-12 flex justify-end">
                                <button type="submit" class="btn btn--primary">Registrar empleado</button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </div>
</x-app-layout>
