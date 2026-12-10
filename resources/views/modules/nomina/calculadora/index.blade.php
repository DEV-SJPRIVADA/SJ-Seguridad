@php
    use App\Enums\Nomina\CategoriaHora;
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
                        <h3 class="panel-title">Calculadora de nómina</h3>
                        <p class="panel-text">
                            Valida costos de nómina por quincena con turnos, novedades, festivos y TVF.
                            El resultado se calcula con precisión decimal y se puede guardar como histórico.
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <a href="{{ route('nomina.turnos.index', ['empleado_id' => $entrada['empleado_id'], 'anio' => $entrada['anio'], 'mes' => $entrada['mes']]) }}" class="btn btn--secondary btn--sm">Turnos</a>
                        <a href="{{ route('nomina.novedades.index', ['empleado_id' => $entrada['empleado_id'], 'anio' => $entrada['anio'], 'mes' => $entrada['mes']]) }}" class="btn btn--secondary btn--sm">Novedades</a>
                        <a href="{{ route('nomina.liquidaciones.index') }}" class="btn btn--secondary btn--sm">Histórico</a>
                    </div>
                </div>

                <div class="panel__body">
                    <form method="POST" action="{{ route('nomina.calculadora.calcular') }}" class="grid grid-cols-1 gap-4 md:grid-cols-12">
                        @csrf

                        <div class="form-field md:col-span-4">
                            <label class="form-label" for="empleado_id">Empleado</label>
                            <select class="form-input" id="empleado_id" name="empleado_id" required>
                                @foreach ($empleados as $empleado)
                                    <option value="{{ $empleado->id }}" @selected((int) old('empleado_id', $entrada['empleado_id']) === $empleado->id)>
                                        {{ $empleado->cedula }} · {{ $empleado->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-field md:col-span-2">
                            <label class="form-label" for="anio">Año</label>
                            <input class="form-input" type="number" id="anio" name="anio" min="2020" max="2100" value="{{ old('anio', $entrada['anio']) }}" required>
                        </div>

                        <div class="form-field md:col-span-2">
                            <label class="form-label" for="mes">Mes</label>
                            <select class="form-input" id="mes" name="mes" required>
                                @foreach (range(1, 12) as $mes)
                                    <option value="{{ $mes }}" @selected((int) old('mes', $entrada['mes']) === $mes)>
                                        {{ \Carbon\CarbonImmutable::create(2026, $mes, 1)->locale('es')->monthName }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-field md:col-span-4">
                            <label class="form-label" for="modo">Modo de cálculo</label>
                            <select class="form-input" id="modo" name="modo" required>
                                @foreach ($modoOptions as $value => $label)
                                    <option value="{{ $value }}" @selected(old('modo', $entrada['modo']) === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-field md:col-span-4">
                            <label class="form-label" for="area_key">Área que valida</label>
                            <select class="form-input" id="area_key" name="area_key">
                                <option value="">Sin área</option>
                                @foreach ($areas as $key => $label)
                                    <option value="{{ $key }}" @selected(old('area_key', $entrada['area_key']) === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="form-field md:col-span-2">
                            <label class="form-label" for="tvf_primera">TVF quincena 1</label>
                            <input class="form-input" type="number" min="0" step="1" id="tvf_primera" name="tvf_primera" value="{{ old('tvf_primera', $entrada['tvf_primera']) }}">
                        </div>

                        <div class="form-field md:col-span-2">
                            <label class="form-label" for="tvf_segunda">TVF quincena 2</label>
                            <input class="form-input" type="number" min="0" step="1" id="tvf_segunda" name="tvf_segunda" value="{{ old('tvf_segunda', $entrada['tvf_segunda']) }}">
                        </div>

                        <div class="form-field md:col-span-4 flex items-end">
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" name="guardar" value="1" @checked(old('guardar', $entrada['guardar']))>
                                Guardar resultado en el histórico
                            </label>
                        </div>

                        <div class="md:col-span-12 flex justify-end">
                            <button type="submit" class="btn btn--primary" @disabled(! $puedeValidar)>
                                Calcular quincenas
                            </button>
                        </div>
                    </form>

                    @unless ($puedeValidar)
                        <p class="panel-text text-muted mt-3">Su usuario puede consultar el módulo pero no calcular nómina.</p>
                    @endunless
                </div>
            </div>

            @if ($resultado)
                @php
                    $quincenas = [$resultado->primera, $resultado->segunda];
                @endphp

                <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-3">
                    <div class="panel">
                        <div class="panel__body">
                            <p class="panel-text text-muted">Neto del mes</p>
                            <p class="text-2xl font-semibold">$ {{ number_format($resultado->netoTotal, 0, ',', '.') }}</p>
                        </div>
                    </div>
                    <div class="panel">
                        <div class="panel__body">
                            <p class="panel-text text-muted">Recargos + extras</p>
                            <p class="text-2xl font-semibold">$ {{ number_format($resultado->recargosExtrasTotal, 0, ',', '.') }}</p>
                        </div>
                    </div>
                    <div class="panel">
                        <div class="panel__body">
                            <p class="panel-text text-muted">Deducciones (salud, pensión y fijas)</p>
                            <p class="text-2xl font-semibold">$ {{ number_format($resultado->deduccionesTotal, 0, ',', '.') }}</p>
                        </div>
                    </div>
                </div>

                @foreach ($quincenas as $quincena)
                    @include('modules.nomina.calculadora.partials.quincena', ['quincena' => $quincena])
                @endforeach
            @endif

            <div class="panel mt-4">
                <div class="panel__body flex flex-wrap items-center justify-between gap-2">
                    <p class="panel-text text-muted mb-0">
                        Las validaciones guardadas se consultan y exportan desde el histórico.
                    </p>
                    <a href="{{ route('nomina.liquidaciones.index') }}" class="btn btn--secondary btn--sm">Ver histórico</a>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
