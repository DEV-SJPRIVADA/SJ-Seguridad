{{--
    Cuerpo del detalle de una quincena.
    Lo comparten la calculadora (resultado en vivo) y el modal del histórico
    (detalle guardado). Recibe el array normalizado por QuincenaDetallePresenter.
--}}
@php
    /** @var array<string, mixed> $detalle */
    $valores = $detalle['valores'];
    $dias = $detalle['dias'];
    $sumatoria = $detalle['sumatoria'];
@endphp

@if ($detalle['advertencias'] !== [])
    <div class="alert alert--warning nomina-quincena__warning" role="alert">
        <p class="nomina-quincena__warning-title">
            <x-lucide-triangle-alert width="16" height="16" aria-hidden="true" />
            Advertencias del cálculo
        </p>
        <ul>
            @foreach ($detalle['advertencias'] as $advertencia)
                <li>{{ $advertencia }}</li>
            @endforeach
        </ul>
    </div>
@endif

{{-- Devengos y deducciones del periodo --}}
<div class="nomina-quincena__grupos">
    <section class="nomina-quincena__grupo">
        <h4 class="nomina-quincena__grupo-title">Devengos</h4>
        <dl class="nomina-quincena__stats">
            <div class="nomina-quincena__stat">
                <dt>Salario quincena</dt>
                <dd>$ {{ number_format($valores['salario_quincena'], 0, ',', '.') }}</dd>
            </div>
            <div class="nomina-quincena__stat">
                <dt>Valor hora</dt>
                <dd>$ {{ number_format((float) $valores['valor_hora'], 2, ',', '.') }}</dd>
            </div>
            <div class="nomina-quincena__stat">
                <dt>Recargos</dt>
                <dd>$ {{ number_format($valores['total_recargos'], 0, ',', '.') }}</dd>
            </div>
            <div class="nomina-quincena__stat">
                <dt>Horas extras</dt>
                <dd>$ {{ number_format($valores['total_extras'], 0, ',', '.') }}</dd>
            </div>
            <div class="nomina-quincena__stat">
                <dt>Auxilio transporte</dt>
                <dd>$ {{ number_format($valores['auxilio'], 0, ',', '.') }}</dd>
            </div>
            <div class="nomina-quincena__stat">
                <dt>TVF</dt>
                <dd>$ {{ number_format($valores['tvf'], 0, ',', '.') }}</dd>
            </div>
            <div class="nomina-quincena__stat nomina-quincena__stat--highlight">
                <dt>T-DEV</dt>
                <dd>$ {{ number_format($valores['t_dev'], 0, ',', '.') }}</dd>
            </div>
        </dl>
    </section>

    <section class="nomina-quincena__grupo">
        <h4 class="nomina-quincena__grupo-title">Deducciones y bases</h4>
        <dl class="nomina-quincena__stats">
            <div class="nomina-quincena__stat">
                <dt>IBC</dt>
                <dd>$ {{ number_format($valores['ibc'], 0, ',', '.') }}</dd>
            </div>
            <div class="nomina-quincena__stat">
                <dt>Salud + pensión</dt>
                <dd>$ {{ number_format($valores['salud'] + $valores['pension'], 0, ',', '.') }}</dd>
            </div>
            <div class="nomina-quincena__stat">
                <dt>Otras deducciones</dt>
                <dd>$ {{ number_format($valores['otras_deducciones'], 0, ',', '.') }}</dd>
            </div>
            <div class="nomina-quincena__stat">
                <dt>Días de novedad</dt>
                <dd>{{ $valores['dias_novedad'] }}</dd>
            </div>
            {{-- Días que además redujeron el salario base de la quincena. --}}
            @if ($valores['dias_novedad_salario'] > 0)
                <div class="nomina-quincena__stat">
                    <dt>Días sin salario</dt>
                    <dd>{{ $valores['dias_novedad_salario'] }}</dd>
                </div>
            @endif
            <div class="nomina-quincena__stat">
                <dt>Horas trabajadas</dt>
                <dd>{{ $sumatoria['horas_total'] }} h</dd>
            </div>
        </dl>
    </section>
</div>

{{-- Detalle por día: horas por categoría y marcas de festivo/descanso. --}}
<details class="nomina-page__details">
    <summary>
        <x-lucide-table-2 width="15" height="15" aria-hidden="true" />
        Ver detalle por día
        <span class="nomina-page__details-meta">
            {{ count($dias) }} día(s) · {{ $sumatoria['horas_total'] }} h
        </span>
    </summary>

    <div class="nomina-page__details-body">
        <div class="data-table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Turnos</th>
                        <th>Novedades</th>
                        <th class="nomina-page__cell-right">Básica</th>
                        <th class="nomina-page__cell-right">RN</th>
                        <th class="nomina-page__cell-right">RFD</th>
                        <th class="nomina-page__cell-right">RFN</th>
                        <th class="nomina-page__cell-right">HED</th>
                        <th class="nomina-page__cell-right">HEN</th>
                        <th class="nomina-page__cell-right">HEFD</th>
                        <th class="nomina-page__cell-right">HEFN</th>
                        <th class="nomina-page__cell-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($dias as $dia)
                        <tr>
                            <td>
                                <span class="nomina-page__nowrap">
                                    <x-date-table :value="$dia['fecha']" />
                                </span>
                                @if ($dia['es_festivo'])
                                    <span class="nomina-page__badge nomina-page__badge--warning nomina-page__ml">Festivo</span>
                                @endif
                                @if ($dia['es_descanso'])
                                    <span class="nomina-page__badge nomina-page__badge--inactive nomina-page__ml">Descanso</span>
                                @endif
                            </td>
                            <td>{{ implode(', ', $dia['turnos']) ?: '—' }}</td>
                            <td>{{ implode(', ', $dia['novedades']) ?: '—' }}</td>
                            <td class="nomina-page__cell-right">{{ $dia['horas_basicas'] }}</td>
                            <td class="nomina-page__cell-right">{{ $dia['categorias']['rn'] }}</td>
                            <td class="nomina-page__cell-right">{{ $dia['categorias']['rfd'] }}</td>
                            <td class="nomina-page__cell-right">{{ $dia['categorias']['rfn'] }}</td>
                            <td class="nomina-page__cell-right">{{ $dia['categorias']['hed'] }}</td>
                            <td class="nomina-page__cell-right">{{ $dia['categorias']['hen'] }}</td>
                            <td class="nomina-page__cell-right">{{ $dia['categorias']['hefd'] }}</td>
                            <td class="nomina-page__cell-right">{{ $dia['categorias']['hefn'] }}</td>
                            <td class="nomina-page__cell-right nomina-page__strong">{{ $dia['horas_trabajadas'] }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="12" class="text-muted">Sin días liquidados en esta quincena.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</details>
