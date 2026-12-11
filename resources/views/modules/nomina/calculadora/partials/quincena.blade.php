@php
    $valores = $quincena->valores;
    $dias = collect($quincena->dias)->map(fn ($dia) => $dia->toArray($quincena->modo));
    $modo = $quincena->modo;
@endphp

<div class="panel mt-4">
    <div class="panel__header panel__header--compact">
        <div>
            <h3 class="panel-title">{{ $quincena->quincena->label() }} · {{ $quincena->anio }}-{{ str_pad((string) $quincena->mes, 2, '0', STR_PAD_LEFT) }}</h3>
            <p class="panel-text">
                {{ $quincena->empleado->nombre }} · {{ $quincena->empleado->cedula }} ·
                Modo {{ $modo->label() }}
                @if ($quincena->areaKey) · Área: {{ $quincena->areaKey }} @endif
            </p>
        </div>
        <div class="text-right">
            <p class="panel-text text-muted">Neto quincena</p>
            <p class="text-xl font-semibold">$ {{ number_format($valores->neto, 0, ',', '.') }}</p>
        </div>
    </div>

    <div class="panel__body">
        @if ($quincena->advertencias !== [])
            <div class="alert alert--warning" role="alert">
                <ul class="mb-0">
                    @foreach ($quincena->advertencias as $advertencia)
                        <li>{{ $advertencia }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <div class="rounded-lg border border-slate-200 p-3">
                <p class="text-xs text-muted">Salario quincena</p>
                <p class="font-semibold">$ {{ number_format($valores->salarioQuincena, 0, ',', '.') }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 p-3">
                <p class="text-xs text-muted">Valor hora</p>
                <p class="font-semibold">$ {{ number_format((float) $valores->valorHora, 2, ',', '.') }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 p-3">
                <p class="text-xs text-muted">Recargos</p>
                <p class="font-semibold">$ {{ number_format($valores->totalRecargos, 0, ',', '.') }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 p-3">
                <p class="text-xs text-muted">Horas extras</p>
                <p class="font-semibold">$ {{ number_format($valores->totalExtras, 0, ',', '.') }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 p-3">
                <p class="text-xs text-muted">Auxilio transporte</p>
                <p class="font-semibold">$ {{ number_format($valores->auxilio, 0, ',', '.') }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 p-3">
                <p class="text-xs text-muted">TVF</p>
                <p class="font-semibold">$ {{ number_format($valores->tvf, 0, ',', '.') }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 p-3">
                <p class="text-xs text-muted">IBC</p>
                <p class="font-semibold">$ {{ number_format($valores->ibc, 0, ',', '.') }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 p-3">
                <p class="text-xs text-muted">Salud + pensión</p>
                <p class="font-semibold">$ {{ number_format($valores->salud + $valores->pension, 0, ',', '.') }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 p-3">
                <p class="text-xs text-muted">Otras deducciones</p>
                <p class="font-semibold">$ {{ number_format($valores->otrasDeducciones, 0, ',', '.') }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 p-3">
                <p class="text-xs text-muted">T-DEV</p>
                <p class="font-semibold">$ {{ number_format($valores->tDev, 0, ',', '.') }}</p>
            </div>
            <div class="rounded-lg border border-slate-200 p-3">
                <p class="text-xs text-muted">Días de novedad</p>
                <p class="font-semibold">{{ $valores->diasNovedad }}</p>
            </div>
            {{-- Días que además redujeron el salario base de la quincena. --}}
            @if ($valores->diasNovedadSalario > 0)
                <div class="rounded-lg border border-slate-200 p-3">
                    <p class="text-xs text-muted">Días sin salario</p>
                    <p class="font-semibold">{{ $valores->diasNovedadSalario }}</p>
                </div>
            @endif
            <div class="rounded-lg border border-slate-200 p-3">
                <p class="text-xs text-muted">Horas trabajadas</p>
                <p class="font-semibold">{{ $quincena->sumatoria->toArray()['horas_total'] }} h</p>
            </div>
        </div>

        <details class="mt-4">
            <summary class="cursor-pointer font-semibold">Ver detalle por día ({{ $dias->count() }} días)</summary>

            <div class="data-table-wrap mt-3">
                <table class="supply-table">
                    <thead>
                        <tr>
                            <th>Fecha</th>
                            <th>Turnos</th>
                            <th>Novedades</th>
                            <th class="text-right">Básica</th>
                            <th class="text-right">RN</th>
                            <th class="text-right">RFD</th>
                            <th class="text-right">RFN</th>
                            <th class="text-right">HED</th>
                            <th class="text-right">HEN</th>
                            <th class="text-right">HEFD</th>
                            <th class="text-right">HEFN</th>
                            <th class="text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($dias as $dia)
                            <tr>
                                <td>
                                    {{ $dia['fecha'] }}
                                    @if ($dia['es_festivo'])<span class="text-xs text-muted"> · festivo</span>@endif
                                    @if ($dia['es_descanso'])<span class="text-xs text-muted"> · descanso</span>@endif
                                </td>
                                <td>{{ implode(', ', $dia['turnos']) ?: '—' }}</td>
                                <td>{{ implode(', ', $dia['novedades']) ?: '—' }}</td>
                                <td class="text-right">{{ $dia['horas_basicas'] }}</td>
                                <td class="text-right">{{ $dia['categorias']['rn']['horas'] }}</td>
                                <td class="text-right">{{ $dia['categorias']['rfd']['horas'] }}</td>
                                <td class="text-right">{{ $dia['categorias']['rfn']['horas'] }}</td>
                                <td class="text-right">{{ $dia['categorias']['hed']['horas'] }}</td>
                                <td class="text-right">{{ $dia['categorias']['hen']['horas'] }}</td>
                                <td class="text-right">{{ $dia['categorias']['hefd']['horas'] }}</td>
                                <td class="text-right">{{ $dia['categorias']['hefn']['horas'] }}</td>
                                <td class="text-right font-semibold">{{ $dia['horas_trabajadas'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    </div>
</div>
