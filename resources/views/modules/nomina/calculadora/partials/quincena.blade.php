@php
    use Carbon\CarbonImmutable;

    $valores = $quincena->valores;
    $dias = collect($quincena->dias)->map(fn ($dia) => $dia->toArray($quincena->modo));
    $modo = $quincena->modo;
    $mesNombre = ucfirst(CarbonImmutable::create($quincena->anio, $quincena->mes, 1)->locale('es')->monthName);
    $sumatoria = $quincena->sumatoria->toArray();
@endphp

<section class="panel nomina-page__block nomina-quincena">
    <div class="panel__header panel__header--compact nomina-page__panel-header">
        <div class="nomina-quincena__heading">
            <span class="nomina-quincena__badge" aria-hidden="true">Q{{ $quincena->quincena->value }}</span>
            <div>
                <h3 class="panel-title">{{ $quincena->quincena->label() }} · {{ $mesNombre }} {{ $quincena->anio }}</h3>
                <p class="panel-text">
                    {{ $quincena->empleado->nombre }} · {{ $quincena->empleado->cedula }} ·
                    Modo {{ $modo->label() }}
                    @if ($quincena->areaKey) · Área: {{ $quincena->areaKey }} @endif
                </p>
            </div>
        </div>
        <div class="nomina-quincena__neto">
            <p class="nomina-quincena__neto-label">Neto quincena</p>
            <p class="nomina-quincena__neto-value">$ {{ number_format($valores->neto, 0, ',', '.') }}</p>
        </div>
    </div>

    <div class="panel__body">
        @if ($quincena->advertencias !== [])
            <div class="alert alert--warning nomina-quincena__warning" role="alert">
                <p class="nomina-quincena__warning-title">
                    <x-lucide-triangle-alert width="16" height="16" aria-hidden="true" />
                    Advertencias del cálculo
                </p>
                <ul>
                    @foreach ($quincena->advertencias as $advertencia)
                        <li>{{ $advertencia }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="nomina-quincena__grupos">
            <section class="nomina-quincena__grupo">
                <h4 class="nomina-quincena__grupo-title">Devengos</h4>
                <dl class="nomina-quincena__stats">
                    <div class="nomina-quincena__stat">
                        <dt>Salario quincena</dt>
                        <dd>$ {{ number_format($valores->salarioQuincena, 0, ',', '.') }}</dd>
                    </div>
                    <div class="nomina-quincena__stat">
                        <dt>Valor hora</dt>
                        <dd>$ {{ number_format((float) $valores->valorHora, 2, ',', '.') }}</dd>
                    </div>
                    <div class="nomina-quincena__stat">
                        <dt>Recargos</dt>
                        <dd>$ {{ number_format($valores->totalRecargos, 0, ',', '.') }}</dd>
                    </div>
                    <div class="nomina-quincena__stat">
                        <dt>Horas extras</dt>
                        <dd>$ {{ number_format($valores->totalExtras, 0, ',', '.') }}</dd>
                    </div>
                    <div class="nomina-quincena__stat">
                        <dt>Auxilio transporte</dt>
                        <dd>$ {{ number_format($valores->auxilio, 0, ',', '.') }}</dd>
                    </div>
                    <div class="nomina-quincena__stat">
                        <dt>TVF</dt>
                        <dd>$ {{ number_format($valores->tvf, 0, ',', '.') }}</dd>
                    </div>
                    <div class="nomina-quincena__stat nomina-quincena__stat--highlight">
                        <dt>T-DEV</dt>
                        <dd>$ {{ number_format($valores->tDev, 0, ',', '.') }}</dd>
                    </div>
                </dl>
            </section>

            <section class="nomina-quincena__grupo">
                <h4 class="nomina-quincena__grupo-title">Deducciones y bases</h4>
                <dl class="nomina-quincena__stats">
                    <div class="nomina-quincena__stat">
                        <dt>IBC</dt>
                        <dd>$ {{ number_format($valores->ibc, 0, ',', '.') }}</dd>
                    </div>
                    <div class="nomina-quincena__stat">
                        <dt>Salud + pensión</dt>
                        <dd>$ {{ number_format($valores->salud + $valores->pension, 0, ',', '.') }}</dd>
                    </div>
                    <div class="nomina-quincena__stat">
                        <dt>Otras deducciones</dt>
                        <dd>$ {{ number_format($valores->otrasDeducciones, 0, ',', '.') }}</dd>
                    </div>
                    <div class="nomina-quincena__stat">
                        <dt>Días de novedad</dt>
                        <dd>{{ $valores->diasNovedad }}</dd>
                    </div>
                    {{-- Días que además redujeron el salario base de la quincena. --}}
                    @if ($valores->diasNovedadSalario > 0)
                        <div class="nomina-quincena__stat">
                            <dt>Días sin salario</dt>
                            <dd>{{ $valores->diasNovedadSalario }}</dd>
                        </div>
                    @endif
                    <div class="nomina-quincena__stat">
                        <dt>Horas trabajadas</dt>
                        <dd>{{ $sumatoria['horas_total'] }} h</dd>
                    </div>
                </dl>
            </section>
        </div>

        <details class="nomina-page__details">
            <summary>
                <x-lucide-table-2 width="15" height="15" aria-hidden="true" />
                Ver detalle por día
                <span class="nomina-page__details-meta">
                    {{ $dias->count() }} día(s) · {{ $sumatoria['horas_total'] }} h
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
                            @foreach ($dias as $dia)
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
                                    <td class="nomina-page__cell-right">{{ $dia['categorias']['rn']['horas'] }}</td>
                                    <td class="nomina-page__cell-right">{{ $dia['categorias']['rfd']['horas'] }}</td>
                                    <td class="nomina-page__cell-right">{{ $dia['categorias']['rfn']['horas'] }}</td>
                                    <td class="nomina-page__cell-right">{{ $dia['categorias']['hed']['horas'] }}</td>
                                    <td class="nomina-page__cell-right">{{ $dia['categorias']['hen']['horas'] }}</td>
                                    <td class="nomina-page__cell-right">{{ $dia['categorias']['hefd']['horas'] }}</td>
                                    <td class="nomina-page__cell-right">{{ $dia['categorias']['hefn']['horas'] }}</td>
                                    <td class="nomina-page__cell-right nomina-page__strong">{{ $dia['horas_trabajadas'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </details>
    </div>
</section>
