@php
    $actual = $parametros->first();
    $valor = fn (string $campo, $default = 0) => old($campo, $actual?->{$campo} ?? $default);
@endphp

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
                        <h3 class="panel-title">Parámetros de nómina</h3>
                        <p class="panel-text">
                            Los cambios de ley se registran como una nueva vigencia. No se edita el pasado:
                            cada día del periodo usa la fila vigente en su fecha.
                        </p>
                    </div>
                    <a href="{{ route('nomina.calculadora.index') }}" class="btn btn--secondary btn--sm">Ir a la calculadora</a>
                </div>

                <div class="panel__body">
                    <div class="data-table-wrap">
                        <table class="supply-table">
                            <thead>
                                <tr>
                                    <th>Vigente desde</th>
                                    <th>Vigente hasta</th>
                                    <th class="text-right">SMMLV</th>
                                    <th class="text-right">Auxilio</th>
                                    <th class="text-right">Divisor horas</th>
                                    <th class="text-right">Días base</th>
                                    <th>Notas</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($parametros as $parametro)
                                    <tr>
                                        <td>{{ $parametro->vigente_desde->format('Y-m-d') }}</td>
                                        <td>{{ $parametro->vigente_hasta?->format('Y-m-d') ?? 'Vigente' }}</td>
                                        <td class="text-right">$ {{ number_format($parametro->smmlv, 0, ',', '.') }}</td>
                                        <td class="text-right">$ {{ number_format($parametro->auxilio_transporte, 0, ',', '.') }}</td>
                                        <td class="text-right">{{ $parametro->divisor_horas }}</td>
                                        <td class="text-right">{{ $parametro->dias_base_quincena }}</td>
                                        <td>{{ $parametro->notas ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            @if ($puedeEditar)
                <div class="panel mt-4">
                    <div class="panel__header panel__header--compact">
                        <h3 class="panel-title">Nueva vigencia de parámetros</h3>
                    </div>
                    <div class="panel__body">
                        <form method="POST" action="{{ route('nomina.parametros.store') }}" class="grid grid-cols-1 gap-3 md:grid-cols-12">
                            @csrf

                            <div class="form-field md:col-span-3">
                                <label class="form-label" for="vigente_desde">Vigente desde</label>
                                <input class="form-input" type="date" id="vigente_desde" name="vigente_desde" value="{{ old('vigente_desde', now()->toDateString()) }}" required>
                            </div>
                            <div class="form-field md:col-span-3">
                                <label class="form-label" for="vigente_hasta">Vigente hasta (opcional)</label>
                                <input class="form-input" type="date" id="vigente_hasta" name="vigente_hasta" value="{{ old('vigente_hasta') }}">
                            </div>
                            <div class="form-field md:col-span-3">
                                <label class="form-label" for="smmlv">SMMLV</label>
                                <input class="form-input" type="number" min="0" step="1" id="smmlv" name="smmlv" value="{{ $valor('smmlv', 1750905) }}" required>
                            </div>
                            <div class="form-field md:col-span-3">
                                <label class="form-label" for="auxilio_transporte">Auxilio de transporte</label>
                                <input class="form-input" type="number" min="0" step="1" id="auxilio_transporte" name="auxilio_transporte" value="{{ $valor('auxilio_transporte', 249095) }}" required>
                            </div>

                            @php
                                $camposHoras = [
                                    'dias_base_quincena' => 'Días base quincena',
                                    'horas_base_semana_1' => 'Horas base semana 1',
                                    'horas_base_semana_2' => 'Horas base semana 2',
                                    'horas_base_semana_3' => 'Horas base semana 3',
                                    'horas_base_semana_4' => 'Horas base semana 4',
                                    'horas_base_dia_suelto' => 'Horas base día suelto',
                                    'divisor_horas' => 'Divisor horas',
                                    'divisor_dias' => 'Divisor días',
                                    'nocturno_inicio' => 'Inicio nocturno (hora)',
                                    'nocturno_fin' => 'Fin nocturno (hora)',
                                ];
                            @endphp

                            @foreach ($camposHoras as $campo => $etiqueta)
                                <div class="form-field md:col-span-3">
                                    <label class="form-label" for="{{ $campo }}">{{ $etiqueta }}</label>
                                    <input class="form-input" type="number" min="0" step="1" id="{{ $campo }}" name="{{ $campo }}" value="{{ $valor($campo, $campo === 'dias_base_quincena' ? 15 : 0) }}" required>
                                </div>
                            @endforeach

                            @php
                                $porcentajes = [
                                    'pct_rn' => 'RN %',
                                    'pct_rfd' => 'RFD %',
                                    'pct_rfn' => 'RFN %',
                                    'pct_hed' => 'HED %',
                                    'pct_hen' => 'HEN %',
                                    'pct_hefd' => 'HEFD %',
                                    'pct_hefn' => 'HEFN %',
                                    'pct_salud' => 'Salud %',
                                    'pct_pension' => 'Pensión %',
                                    'ibc_piso_smmlv' => 'IBC piso (SMMLV)',
                                    'ibc_tope_smmlv' => 'IBC tope (SMMLV)',
                                ];
                            @endphp

                            @foreach ($porcentajes as $campo => $etiqueta)
                                <div class="form-field md:col-span-2">
                                    <label class="form-label" for="{{ $campo }}">{{ $etiqueta }}</label>
                                    <input class="form-input" type="number" min="0" step="0.01" id="{{ $campo }}" name="{{ $campo }}" value="{{ $valor($campo, 0) }}" required>
                                </div>
                            @endforeach

                            <div class="form-field md:col-span-4 flex items-end">
                                <label class="flex items-center gap-2 text-sm">
                                    <input type="checkbox" name="tvf_constitutivo_salario" value="1" @checked($valor('tvf_constitutivo_salario', true))>
                                    TVF constituye salario (entra al IBC)
                                </label>
                            </div>

                            <div class="form-field md:col-span-8">
                                <label class="form-label" for="notas">Notas</label>
                                <input class="form-input" id="notas" name="notas" value="{{ old('notas') }}" maxlength="2000">
                            </div>

                            <div class="md:col-span-12 flex justify-end">
                                <button type="submit" class="btn btn--primary">Registrar vigencia</button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="panel mt-4">
                    <div class="panel__header panel__header--compact">
                        <h3 class="panel-title">Festivos</h3>
                    </div>
                    <div class="panel__body">
                        <form method="POST" action="{{ route('nomina.parametros.festivos.store') }}" class="grid grid-cols-1 gap-3 md:grid-cols-12">
                            @csrf
                            <div class="form-field md:col-span-3">
                                <label class="form-label" for="festivo_fecha">Fecha</label>
                                <input class="form-input" type="date" id="festivo_fecha" name="fecha" value="{{ old('fecha') }}" required>
                            </div>
                            <div class="form-field md:col-span-6">
                                <label class="form-label" for="festivo_nombre">Nombre</label>
                                <input class="form-input" id="festivo_nombre" name="nombre" value="{{ old('nombre') }}" maxlength="120" required>
                            </div>
                            <div class="md:col-span-3 flex items-end">
                                <button type="submit" class="btn btn--secondary w-full">Agregar festivo</button>
                            </div>
                        </form>

                        <div class="data-table-wrap mt-4">
                            <table class="supply-table">
                                <thead>
                                    <tr>
                                        <th>Fecha</th>
                                        <th>Nombre</th>
                                        <th>Generado</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($festivos as $festivo)
                                        <tr>
                                            <td>{{ $festivo->fecha->format('Y-m-d') }}</td>
                                            <td>{{ $festivo->nombre }}</td>
                                            <td>{{ $festivo->es_generado ? 'Sí' : 'No' }}</td>
                                            <td>
                                                <form method="POST" action="{{ route('nomina.parametros.festivos.destroy', $festivo) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn--danger btn--sm">Eliminar</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif

            <div class="panel mt-4">
                <div class="panel__header panel__header--compact">
                    <h3 class="panel-title">Tipos de novedad</h3>
                </div>
                <div class="panel__body">
                    <div class="data-table-wrap">
                        <table class="supply-table">
                            <thead>
                                <tr>
                                    <th>Código</th>
                                    <th>Nombre</th>
                                    <th>Descuenta auxilio</th>
                                    <th>Activo</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($tiposNovedad as $tipo)
                                    <tr>
                                        <td>{{ $tipo->codigo }}</td>
                                        <td>{{ $tipo->nombre }}</td>
                                        <td>{{ $tipo->descuenta_auxilio ? 'Sí' : 'No' }}</td>
                                        <td>{{ $tipo->activo ? 'Sí' : 'No' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
