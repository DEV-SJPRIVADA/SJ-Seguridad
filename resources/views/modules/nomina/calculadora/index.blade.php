@php
    use App\Enums\Nomina\CategoriaHora;
    use Carbon\CarbonImmutable;

    $opcionesEmpleados = $empleados
        ->mapWithKeys(fn ($empleado) => [(string) $empleado->id => $empleado->cedula.' · '.$empleado->nombre])
        ->all();

    $opcionesMeses = collect(range(1, 12))
        ->mapWithKeys(fn (int $numero) => [
            (string) $numero => ucfirst(CarbonImmutable::create(2026, $numero, 1)->locale('es')->monthName),
        ])
        ->all();

    $opcionesAreas = ['' => 'Sin área'] + $areas;

    $opcionesTiposLiquidacion = [
        'empleado' => 'Un empleado',
        'programacion' => 'Programación completa',
    ];

    $entradaTipo = $entrada['tipo_liquidacion'] ?? 'empleado';
@endphp

<x-app-layout>
    <div class="page-section req-manage-page nomina-page nomina-page--calculadora">
        <div class="app-container">
            @if (session('success'))
                <div class="alert alert--success" role="alert">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div class="alert alert--danger nomina-page__alert" role="alert">
                    <p class="nomina-page__alert-title">
                        <x-lucide-triangle-alert width="16" height="16" aria-hidden="true" />
                        Revise los datos del formulario:
                    </p>
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            {{-- Aviso cuando el usuario no tiene área: no hay empleados que liquidar. --}}
            @if ($sinArea ?? false)
                <div class="alert alert--warning" role="alert">
                    Su usuario no tiene un área asignada. Solo verá empleados y programaciones cuando
                    un administrador le asigne un área.
                </div>
            @endif

            <div class="panel">
                <div class="panel__header panel__header--compact nomina-page__panel-header">
                    <div>
                        <h3 class="panel-title">Calculadora de nómina</h3>
                        <p class="panel-text">
                            Valida costos de nómina por quincena con turnos, novedades, festivos y TVF.
                            El resultado se calcula con precisión decimal y se puede guardar como histórico.
                        </p>
                    </div>
                    <div class="nomina-page__actions">
                        <a href="{{ route('nomina.turnos.index', array_filter(['empleado_id' => $entrada['empleado_id'], 'anio' => $entrada['anio'], 'mes' => $entrada['mes']])) }}" class="btn btn--secondary btn--sm">Turnos</a>
                        {{-- El listado de novedades filtra por rango: se envía el mes de la calculadora. --}}
                        <a href="{{ route('nomina.novedades.index', array_filter([
                            'empleado_id' => $entrada['empleado_id'],
                            'desde' => $entrada['anio'] && $entrada['mes']
                                ? \Carbon\CarbonImmutable::create((int) $entrada['anio'], (int) $entrada['mes'], 1)->toDateString()
                                : null,
                            'hasta' => $entrada['anio'] && $entrada['mes']
                                ? \Carbon\CarbonImmutable::create((int) $entrada['anio'], (int) $entrada['mes'], 1)->endOfMonth()->toDateString()
                                : null,
                        ])) }}" class="btn btn--secondary btn--sm">Novedades</a>
                        <a href="{{ route('nomina.liquidaciones.index') }}" class="btn btn--secondary btn--sm">Histórico</a>
                    </div>
                </div>

                <div class="panel__body">
                    <form
                        method="POST"
                        action="{{ route('nomina.calculadora.calcular') }}"
                        class="nomina-page__form"
                        x-data="{
                            tipo: '{{ $entradaTipo }}',
                            periodos: @js($periodosProgramaciones),
                            anio: '{{ $entrada['anio'] }}',
                            mes: '{{ $entrada['mes'] }}',
                            /** Cambia el modo de liquidación; lo emite el selector por evento. */
                            cambiarTipo(valor) {
                                if (valor === 'empleado' || valor === 'programacion') {
                                    this.tipo = valor;
                                }
                            },
                            /** Al elegir una programación se ajusta el periodo a su mes. */
                            alElegirProgramacion(valor) {
                                const periodo = this.periodos[String(valor ?? '')];
                                if (! periodo) { return; }
                                this.anio = String(periodo.anio);
                                this.mes = String(periodo.mes);
                                const anioInput = document.getElementById('anio');
                                if (anioInput) { anioInput.value = this.anio; }
                                const mesInput = document.getElementById('mes');
                                const mesComponente = mesInput ? window.Alpine?.$data(mesInput) : null;
                                if (mesComponente && typeof mesComponente.value !== 'undefined') {
                                    mesComponente.value = this.mes;
                                }
                            },
                        }"
                        x-on:nomina-tipo.window="cambiarTipo($event.detail?.valor)"
                        x-on:nomina-programacion.window="alElegirProgramacion($event.detail?.valor)"
                    >
                        @csrf

                        {{-- Dos tarjetas lado a lado: datos del empleado/periodo a la izquierda
                             y validación con conceptos adicionales a la derecha. --}}
                        <div class="nomina-page__form-layout">
                            <section class="nomina-page__form-section">
                                <h4 class="nomina-page__form-section-title">
                                    <x-lucide-users width="15" height="15" aria-hidden="true" />
                                    Empleado y periodo
                                </h4>
                                <div class="nomina-page__grid">
                                    <div class="form-field nomina-page__col-5">
                                        <label class="form-label" for="tipo_liquidacion">Liquidar</label>
                                        <x-searchable-select
                                            id="tipo_liquidacion"
                                            name="tipo_liquidacion"
                                            :options="$opcionesTiposLiquidacion"
                                            :value="$entradaTipo"
                                            :allow-clear="false"
                                            :required="true"
                                            x-on:change="$dispatch('nomina-tipo', { valor: $event.detail?.value ?? $event.target?.value ?? '' })"
                                        />
                                    </div>

                                    <div class="form-field nomina-page__col-7" x-show="tipo === 'empleado'" x-cloak>
                                        <label class="form-label" for="empleado_id">Empleado</label>
                                        <x-searchable-select
                                            id="empleado_id"
                                            name="empleado_id"
                                            :options="$opcionesEmpleados"
                                            :value="$entrada['empleado_id']"
                                            placeholder="Seleccionar empleado…"
                                            search-placeholder="Buscar por cédula o nombre…"
                                            :allow-clear="false"
                                            :required="false"
                                        />
                                        @error('empleado_id')
                                            <p class="nomina-page__field-error">{{ $message }}</p>
                                        @enderror
                                    </div>

                                    <div class="form-field nomina-page__col-7" x-show="tipo === 'programacion'" x-cloak>
                                        <label class="form-label" for="programacion_id">Programación</label>
                                        <x-searchable-select
                                            id="programacion_id"
                                            name="programacion_id"
                                            :options="$programaciones"
                                            :value="$entrada['programacion_id'] ?? ''"
                                            placeholder="Seleccionar programación…"
                                            search-placeholder="Buscar por mes o nombre…"
                                            :allow-clear="false"
                                            :required="false"
                                            x-on:change="$dispatch('nomina-programacion', { valor: $event.detail?.value ?? $event.target?.value ?? '' })"
                                        />
                                        @error('programacion_id')
                                            <p class="nomina-page__field-error">{{ $message }}</p>
                                        @enderror
                                        @if ($programaciones === [])
                                            <p class="nomina-page__field-hint">
                                                No hay programaciones guardadas. Créelas en
                                                <a href="{{ route('nomina.turnos.index') }}">Turnos</a> con el botón «Nueva programación».
                                            </p>
                                        @endif
                                    </div>

                                    <div class="form-field nomina-page__col-4">
                                        <label class="form-label" for="anio">Año</label>
                                        <input class="form-input" type="number" id="anio" name="anio" min="2020" max="2100" value="{{ old('anio', $entrada['anio']) }}" required>
                                    </div>

                                    <div class="form-field nomina-page__col-4">
                                        <label class="form-label" for="mes">Mes</label>
                                        <x-searchable-select
                                            id="mes"
                                            name="mes"
                                            :options="$opcionesMeses"
                                            :value="$entrada['mes']"
                                            :allow-clear="false"
                                            :required="true"
                                        />
                                    </div>

                                    <div class="form-field nomina-page__col-4">
                                        <label class="form-label" for="modo">Modo de cálculo</label>
                                        <x-searchable-select
                                            id="modo"
                                            name="modo"
                                            :options="$modoOptions"
                                            :value="$entrada['modo']"
                                            :allow-clear="false"
                                            :required="true"
                                        />
                                    </div>
                                </div>

                                <p class="nomina-page__form-actions-hint nomina-page__form-section-note" x-show="tipo === 'programacion'" x-cloak>
                                    Se liquidan todos los empleados activos de la programación del mes.
                                    Quienes no tengan salario vigente o parámetros se omiten y se listan aparte.
                                </p>
                            </section>

                            {{-- Tarjeta lateral: validación del área, TVF por quincena y guardado. --}}
                            <section class="nomina-page__form-section nomina-page__form-section--side">
                                <h4 class="nomina-page__form-section-title">
                                    <x-lucide-wallet width="15" height="15" aria-hidden="true" />
                                    Validación y conceptos adicionales
                                </h4>
                                <div class="nomina-page__grid">
                                    <div class="form-field nomina-page__col-12">
                                        <label class="form-label" for="area_key">Área que valida</label>
                                        <x-searchable-select
                                            id="area_key"
                                            name="area_key"
                                            :options="$opcionesAreas"
                                            :value="$entrada['area_key'] ?? ''"
                                            placeholder="Sin área"
                                            search-placeholder="Buscar área…"
                                            :allow-clear="false"
                                            :required="false"
                                        />
                                    </div>

                                    <div class="form-field nomina-page__col-6">
                                        <label class="form-label" for="tvf_primera">TVF quincena 1</label>
                                        <input class="form-input" type="number" min="0" step="1" id="tvf_primera" name="tvf_primera" value="{{ old('tvf_primera', $entrada['tvf_primera']) }}">
                                    </div>

                                    <div class="form-field nomina-page__col-6">
                                        <label class="form-label" for="tvf_segunda">TVF quincena 2</label>
                                        <input class="form-input" type="number" min="0" step="1" id="tvf_segunda" name="tvf_segunda" value="{{ old('tvf_segunda', $entrada['tvf_segunda']) }}">
                                    </div>

                                    {{-- El check cierra la tarjeta lateral; el histórico se guarda al calcular. --}}
                                    <div class="form-field nomina-page__col-12">
                                        <label class="nomina-page__check">
                                            <input type="checkbox" name="guardar" value="1" @checked(old('guardar', $entrada['guardar']))>
                                            Guardar resultado en el histórico
                                        </label>
                                    </div>
                                </div>
                            </section>
                        </div>

                        <div class="nomina-page__form-actions">
                            <p class="nomina-page__form-actions-hint">
                                @if ($puedeValidar)
                                    El cálculo usa los parámetros vigentes de cada día del periodo.
                                @else
                                    Su usuario puede consultar el módulo pero no calcular nómina.
                                @endif
                            </p>
                            <div class="nomina-page__actions">
                                {{-- Exporta el cálculo del formulario sin guardarlo en el histórico. --}}
                                @if ($puedeExportar)
                                    <a
                                        href="{{ route('nomina.calculadora.exportar') }}"
                                        class="btn btn--secondary js-nomina-calculo-export"
                                        data-export-base="{{ route('nomina.calculadora.exportar', absolute: false) }}"
                                        title="Exportar el cálculo a Excel"
                                    >
                                        <x-selfhst-microsoft-excel-2013 width="16" height="16" aria-hidden="true" />
                                        Exportar a Excel
                                    </a>
                                @endif
                                <button type="submit" class="btn btn--primary" @disabled(! $puedeValidar)>
                                    <x-lucide-calculator width="16" height="16" aria-hidden="true" />
                                    Calcular quincenas
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            @if ($resultado)
                @php
                    $quincenas = [$resultado->primera, $resultado->segunda];
                    $mesResultado = ucfirst(CarbonImmutable::create($resultado->anio, $resultado->mes, 1)->locale('es')->monthName);
                @endphp

                <div class="nomina-page__kpi-grid nomina-page__block">
                    <div class="nomina-page__kpi nomina-page__kpi--primary">
                        <span class="nomina-page__kpi-icon">
                            <x-lucide-wallet width="18" height="18" aria-hidden="true" />
                        </span>
                        <div class="nomina-page__kpi-body">
                            <p class="nomina-page__kpi-label">Neto del mes</p>
                            <p class="nomina-page__kpi-value">$ {{ number_format($resultado->netoTotal, 0, ',', '.') }}</p>
                            <span class="nomina-page__kpi-hint">{{ $mesResultado }} {{ $resultado->anio }} · Q1 + Q2</span>
                        </div>
                    </div>

                    <div class="nomina-page__kpi nomina-page__kpi--info">
                        <span class="nomina-page__kpi-icon">
                            <x-lucide-badge-dollar-sign width="18" height="18" aria-hidden="true" />
                        </span>
                        <div class="nomina-page__kpi-body">
                            <p class="nomina-page__kpi-label">T-DEV</p>
                            <p class="nomina-page__kpi-value">$ {{ number_format($resultado->tDevTotal, 0, ',', '.') }}</p>
                            <span class="nomina-page__kpi-hint">Total devengado del mes</span>
                        </div>
                    </div>

                    <div class="nomina-page__kpi nomina-page__kpi--warning">
                        <span class="nomina-page__kpi-icon">
                            <x-lucide-coins width="18" height="18" aria-hidden="true" />
                        </span>
                        <div class="nomina-page__kpi-body">
                            <p class="nomina-page__kpi-label">Recargos + extras</p>
                            <p class="nomina-page__kpi-value">$ {{ number_format($resultado->recargosExtrasTotal, 0, ',', '.') }}</p>
                            <span class="nomina-page__kpi-hint">Recargos nocturnos, festivos y horas extras</span>
                        </div>
                    </div>

                    <div class="nomina-page__kpi nomina-page__kpi--danger">
                        <span class="nomina-page__kpi-icon">
                            <x-lucide-receipt width="18" height="18" aria-hidden="true" />
                        </span>
                        <div class="nomina-page__kpi-body">
                            <p class="nomina-page__kpi-label">Deducciones</p>
                            <p class="nomina-page__kpi-value">$ {{ number_format($resultado->deduccionesTotal, 0, ',', '.') }}</p>
                            <span class="nomina-page__kpi-hint">Salud, pensión y deducciones fijas</span>
                        </div>
                    </div>
                </div>

                @foreach ($quincenas as $quincena)
                    @include('modules.nomina.calculadora.partials.quincena', ['quincena' => $quincena])
                @endforeach

                <div class="panel nomina-page__block">
                    <div class="panel__body nomina-page__actions-row">
                        <p class="panel-text text-muted nomina-page__hint">
                            Las validaciones guardadas se consultan y exportan desde el histórico.
                        </p>
                        <a href="{{ route('nomina.liquidaciones.index', array_filter(['empleado_id' => $resultado->empleado->id ?? null])) }}" class="btn btn--secondary btn--sm">Ver histórico</a>
                    </div>
                </div>
            @elseif ($lote)
                @include('modules.nomina.calculadora.partials.programacion', ['lote' => $lote])
            @else
                <div class="nomina-page__empty nomina-page__block">
                    <span class="nomina-page__empty-icon">
                        <x-lucide-calculator width="20" height="20" aria-hidden="true" />
                    </span>
                    <p class="nomina-page__empty-title">Sin cálculo para mostrar</p>
                    <p class="nomina-page__empty-text">
                        Seleccione empleado, periodo y modo de cálculo para obtener el resumen de las dos quincenas.
                    </p>
                </div>
            @endif
        </div>
    </div>

    @if ($puedeExportar)
        @push('scripts')
            <script>
                document.addEventListener('DOMContentLoaded', function () {
                    const boton = document.querySelector('.js-nomina-calculo-export');

                    if (! boton) {
                        return;
                    }

                    // Arma la URL de export con el estado actual del formulario: los
                    // buscadores guardan su valor en un input oculto, así que FormData
                    // ya entrega el valor real de cada control.
                    boton.addEventListener('click', function (event) {
                        const formulario = boton.closest('form');

                        if (! formulario) {
                            return;
                        }

                        event.preventDefault();

                        const datos = new FormData(formulario);
                        const parametros = new URLSearchParams();
                        const tipo = String(datos.get('tipo_liquidacion') || 'empleado');

                        ['tipo_liquidacion', 'anio', 'mes', 'modo'].forEach(function (clave) {
                            const valor = datos.get(clave);

                            if (valor !== null && String(valor) !== '') {
                                parametros.set(clave, String(valor));
                            }
                        });

                        // Solo se envía el identificador del modo elegido: el otro
                        // conserva lo último seleccionado y no aplica al cálculo.
                        const claveModo = tipo === 'programacion' ? 'programacion_id' : 'empleado_id';
                        const valorModo = datos.get(claveModo);

                        if (valorModo !== null && String(valorModo) !== '') {
                            parametros.set(claveModo, String(valorModo));
                        }

                        const base = boton.getAttribute('data-export-base') || boton.getAttribute('href');
                        window.location.href = base + '?' + parametros.toString();
                    });
                });
            </script>
        @endpush
    @endif
</x-app-layout>
