@php
    use Carbon\CarbonImmutable;

    $mesNombre = ucfirst(CarbonImmutable::create($lote['anio'], $lote['mes'], 1)->locale('es')->monthName);
    $omitidos = $lote['omitidos'];
@endphp

{{-- Resumen del grupo (KPI) --}}
<div class="nomina-page__kpi-grid nomina-page__block">
    <div class="nomina-page__kpi nomina-page__kpi--primary">
        <span class="nomina-page__kpi-icon">
            <x-lucide-wallet width="18" height="18" aria-hidden="true" />
        </span>
        <div class="nomina-page__kpi-body">
            <p class="nomina-page__kpi-label">Neto del grupo</p>
            <p class="nomina-page__kpi-value">$ {{ number_format($lote['neto_total'], 0, ',', '.') }}</p>
            <span class="nomina-page__kpi-hint">{{ $lote['programacion']->nombre }} · {{ $mesNombre }} {{ $lote['anio'] }} · Q1 + Q2</span>
        </div>
    </div>

    <div class="nomina-page__kpi nomina-page__kpi--info">
        <span class="nomina-page__kpi-icon">
            <x-lucide-users width="18" height="18" aria-hidden="true" />
        </span>
        <div class="nomina-page__kpi-body">
            <p class="nomina-page__kpi-label">Empleados liquidados</p>
            <p class="nomina-page__kpi-value">{{ $lote['calculados'] }}</p>
            <span class="nomina-page__kpi-hint">
                {{ $lote['guardar'] ? 'Resultado guardado en el histórico' : 'Cálculo sin guardar' }}
            </span>
        </div>
    </div>

    <div class="nomina-page__kpi nomina-page__kpi--warning">
        <span class="nomina-page__kpi-icon">
            <x-lucide-badge-dollar-sign width="18" height="18" aria-hidden="true" />
        </span>
        <div class="nomina-page__kpi-body">
            <p class="nomina-page__kpi-label">T-DEV del grupo</p>
            <p class="nomina-page__kpi-value">$ {{ number_format($lote['t_dev_total'], 0, ',', '.') }}</p>
            <span class="nomina-page__kpi-hint">Recargos $ {{ number_format($lote['recargos_total'], 0, ',', '.') }}</span>
        </div>
    </div>

    <div class="nomina-page__kpi nomina-page__kpi--danger">
        <span class="nomina-page__kpi-icon">
            <x-lucide-receipt width="18" height="18" aria-hidden="true" />
        </span>
        <div class="nomina-page__kpi-body">
            <p class="nomina-page__kpi-label">Deducciones / omitidos</p>
            <p class="nomina-page__kpi-value">$ {{ number_format($lote['deducciones_total'], 0, ',', '.') }}</p>
            <span class="nomina-page__kpi-hint">{{ count($omitidos) }} empleado(s) omitido(s)</span>
        </div>
    </div>
</div>

@if ($omitidos !== [])
    <div class="alert alert--warning nomina-page__block nomina-programacion-result__omitidos" role="alert">
        <p class="nomina-programacion-result__omitidos-title">
            <x-lucide-triangle-alert width="16" height="16" aria-hidden="true" />
            Se omitieron {{ count($omitidos) }} empleado(s) de la programación «{{ $lote['programacion']->nombre }}».
        </p>
        <ul>
            @foreach ($omitidos as $omitido)
                <li>
                    <strong>{{ $omitido['empleado']->nombre }}</strong>
                    ({{ $omitido['empleado']->cedula }}): {{ $omitido['motivo'] }}
                </li>
            @endforeach
        </ul>
    </div>
@endif

<div class="panel nomina-page__block">
    <div class="panel__header panel__header--compact nomina-page__panel-header">
        <div>
            <h3 class="panel-title">Detalle por empleado · {{ $lote['programacion']->nombre }}</h3>
            <p class="panel-text">
                {{ $mesNombre }} {{ $lote['anio'] }} · Modo {{ $lote['modo']->label() }} ·
                Q1 + Q2 por empleado
            </p>
        </div>
    </div>

    <div class="panel__body">
        @if ($lote['detalles'] === [])
            <p class="panel-text text-muted">
                Ningún empleado de la programación pudo liquidarse. Revise los motivos listados arriba.
            </p>
        @else
            <div class="nomina-programacion-result">
                @foreach ($lote['detalles'] as $detalle)
                    @php
                        $resultadoEmpleado = $detalle['resultado'];
                    @endphp
                    <details class="nomina-programacion-result__item">
                        <summary class="nomina-programacion-result__summary">
                            <span class="nomina-programacion-result__empleado">
                                <strong>{{ $detalle['empleado']->nombre }}</strong>
                                <span class="nomina-programacion-result__cedula">{{ $detalle['empleado']->cedula }}</span>
                            </span>
                            <span class="nomina-programacion-result__meta">
                                T-DEV $ {{ number_format($resultadoEmpleado->tDevTotal, 0, ',', '.') }}
                            </span>
                            <span class="nomina-programacion-result__neto">
                                Neto $ {{ number_format($resultadoEmpleado->netoTotal, 0, ',', '.') }}
                            </span>
                        </summary>

                        <div class="nomina-programacion-result__body">
                            @include('modules.nomina.calculadora.partials.quincena', ['quincena' => $resultadoEmpleado->primera])
                            @include('modules.nomina.calculadora.partials.quincena', ['quincena' => $resultadoEmpleado->segunda])
                        </div>
                    </details>
                @endforeach
            </div>
        @endif
    </div>
</div>

<div class="panel nomina-page__block">
    <div class="panel__body nomina-page__actions-row">
        <p class="panel-text text-muted nomina-page__hint">
            @if ($lote['guardar'])
                Las liquidaciones del grupo se guardaron en el histórico con la etiqueta «{{ $lote['programacion']->nombre }}».
            @else
                El cálculo no se guardó. Marque «Guardar resultado en el histórico» si desea conservarlo.
            @endif
        </p>
        <a
            href="{{ route('nomina.liquidaciones.index', array_filter(['programacion' => $lote['programacion']->nombre, 'anio' => $lote['anio'], 'mes' => $lote['mes']])) }}"
            class="btn btn--secondary btn--sm"
        >Ver histórico</a>
    </div>
</div>
