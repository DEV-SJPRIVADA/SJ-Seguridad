{{--
    Tarjeta de quincena de la calculadora.
    El cuerpo (advertencias, devengos, deducciones y detalle por día) vive en
    `quincena-cuerpo` para que el modal del histórico use la misma plantilla.
--}}
@php
    use App\Support\Nomina\QuincenaDetallePresenter;

    /** @var \App\Services\Nomina\Dto\LiquidacionResultado $quincena */
    $detalle = QuincenaDetallePresenter::desdeResultado($quincena);
@endphp

<section class="panel nomina-page__block nomina-quincena">
    <div class="panel__header panel__header--compact nomina-page__panel-header">
        <div class="nomina-quincena__heading">
            <span class="nomina-quincena__badge" aria-hidden="true">Q{{ $detalle['quincena'] }}</span>
            <div>
                <h3 class="panel-title">{{ $detalle['quincena_label'] }} · {{ $detalle['mes_nombre'] }} {{ $detalle['anio'] }}</h3>
                <p class="panel-text">
                    {{ $detalle['empleado']['nombre'] }} · {{ $detalle['empleado']['cedula'] }} ·
                    Modo {{ $detalle['modo_label'] }}
                    @if ($detalle['area_key']) · Área: {{ $detalle['area_key'] }} @endif
                </p>
            </div>
        </div>
        <div class="nomina-quincena__neto">
            <p class="nomina-quincena__neto-label">Neto quincena</p>
            <p class="nomina-quincena__neto-value">$ {{ number_format($detalle['valores']['neto'], 0, ',', '.') }}</p>
        </div>
    </div>

    <div class="panel__body">
        @include('modules.nomina.calculadora.partials.quincena-cuerpo', ['detalle' => $detalle])
    </div>
</section>
