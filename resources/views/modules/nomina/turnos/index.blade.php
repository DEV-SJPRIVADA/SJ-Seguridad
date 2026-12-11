@php
    use Carbon\CarbonImmutable;

    $meses = collect(range(1, 12))->mapWithKeys(fn (int $numero): array => [
        $numero => ucfirst(CarbonImmutable::create(2026, $numero, 1)->locale('es')->monthName),
    ]);

    $totalDias = count($dias);
@endphp

<x-app-layout>
    {{-- Programación mensual de turnos: grilla completa del mes, un renglón por empleado. --}}
    <div
        class="page-section req-manage-page nomina-turnos-page"
        x-data="nominaTurnosGrid(@js($payload))"
        x-bind:class="{ 'nomina-turnos-page--borrado': modoBorrado }"
    >
        <div class="app-container">            @if (session('success'))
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
                        <h3 class="panel-title">Programación de turnos</h3>
                        <p class="panel-text">
                            Vista completa del mes por empleado. Haga doble clic en un día para registrar,
                            ajustar o vaciar sus turnos. Las horas se suman por fila. Use el botón de
                            papelera para eliminar los turnos de varios días de una vez.
                        </p>
                    </div>
                    <a
                        href="{{ route('nomina.calculadora.index', ['anio' => $anio, 'mes' => $mes]) }}"
                        class="btn btn--secondary btn--sm"
                    >
                        Ir a la calculadora
                    </a>
                </div>

                <div class="panel__body panel__body--compact req-manage-shell">
                    {{-- Filtros del periodo y acciones de la grilla --}}
                    <details class="req-manage-filters req-manage-filters__panel nomina-turnos-page__filters" @if ($errors->any()) open @endif>
                        <summary class="req-manage-filters__panel-toggle">
                            <span>Periodo</span>
                            <span class="req-manage-filters__panel-badge">{{ $mesNombre }} {{ $anio }}</span>
                        </summary>
                        <div class="req-manage-filters__panel-body">
                            <form method="GET" action="{{ route('nomina.turnos.index') }}" class="nomina-turnos-page__toolbar">
                                <div class="form-field nomina-turnos-page__field">
                                    <label class="req-manage-filters__label" for="turnos-mes">Mes</label>
                                    <x-searchable-select
                                        id="turnos-mes"
                                        name="mes"
                                        :options="$meses->all()"
                                        :value="$mes"
                                        placeholder="Mes"
                                        :allow-clear="false"
                                        :required="false"
                                    />
                                </div>

                                <div class="form-field nomina-turnos-page__field nomina-turnos-page__field--anio">
                                    <label class="req-manage-filters__label" for="turnos-anio">Año</label>
                                    <input
                                        class="form-input"
                                        type="number"
                                        id="turnos-anio"
                                        name="anio"
                                        value="{{ $anio }}"
                                        min="2020"
                                        max="2100"
                                    >
                                </div>

                                <div class="nomina-turnos-page__filters-actions">
                                    <button
                                        type="submit"
                                        class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary"
                                        title="Aplicar periodo"
                                        aria-label="Aplicar periodo"
                                    >
                                        <x-lucide-search width="18" height="18" aria-hidden="true" />
                                    </button>
                                    <a
                                        href="{{ route('nomina.turnos.index') }}"
                                        class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                        title="Volver al mes actual"
                                        aria-label="Volver al mes actual"
                                    >
                                        <x-lucide-x width="18" height="18" aria-hidden="true" />
                                    </a>
                                    @if ($puedeEditar)
                                        <a
                                            href="{{ route('nomina.turnos.plantilla') }}"
                                            class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                            title="Descargar plantilla de turnos"
                                            aria-label="Descargar plantilla de turnos"
                                        >
                                            <x-lucide-download width="18" height="18" aria-hidden="true" />
                                        </a>
                                    @endif
                                </div>
                            </form>
                        </div>
                    </details>

                    {{-- Resumen del mes + botón para incorporar empleados a la programación --}}
                    <div class="nomina-turnos-page__toolbar-meta">
                        <p class="req-manage-filters__meta nomina-turnos-page__resumen">
                            <strong>{{ number_format($resumen['empleados']) }}</strong> empleado(s) ·
                            <strong>{{ number_format($resumen['programados']) }}</strong> con programación ·
                            <strong>{{ $resumen['horas'] }}</strong> h en el mes
                        </p>

                        <div class="cursos-registros-page__table-actions">
                            @if ($puedeEditar)
                                <form
                                    method="POST"
                                    action="{{ route('nomina.turnos.importar') }}"
                                    enctype="multipart/form-data"
                                    class="nomina-turnos-page__import"
                                >
                                    @csrf
                                    <input type="hidden" name="anio" value="{{ $anio }}">
                                    <input type="hidden" name="mes" value="{{ $mes }}">
                                    <input
                                        type="file"
                                        name="archivo"
                                        id="turnos-import-file"
                                        class="nomina-turnos-page__file"
                                        accept=".xlsx,.xls,.csv"
                                        required
                                        x-on:change="$el.form.submit()"
                                    >
                                    <label
                                        for="turnos-import-file"
                                        class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                        title="Importar turnos (.xlsx, .xls, .csv)"
                                    >
                                        <x-lucide-upload width="18" height="18" aria-hidden="true" />
                                    </label>
                                </form>
                            @endif

                            {{-- Programar empleados: agrega al mes personas que ya existen en el catálogo. --}}
                            @if ($puedeProgramar)
                                <button
                                    type="button"
                                    class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary"
                                    title="Programar empleados"
                                    aria-label="Programar empleados"
                                    x-on:click="abrirProgramar()"
                                >
                                    <x-lucide-user-plus width="18" height="18" aria-hidden="true" />
                                </button>
                            @endif

                            {{-- Modo eliminación: selecciona días completos y borra sus turnos. --}}
                            @if ($puedeEditar)
                                <button
                                    type="button"
                                    class="req-manage-filters__icon-btn"
                                    x-bind:class="modoBorrado ? 'req-manage-filters__icon-btn--danger' : 'req-manage-filters__icon-btn--ghost'"
                                    x-bind:aria-pressed="modoBorrado ? 'true' : 'false'"
                                    title="Eliminar turnos"
                                    aria-label="Eliminar turnos"
                                    x-on:click="alternarBorrado()"
                                >
                                    <x-lucide-trash-2 width="18" height="18" aria-hidden="true" />
                                </button>
                            @endif
                        </div>
                    </div>

                    {{-- Barra del modo eliminación: selección de días y envío único. --}}
                    @if ($puedeEditar)
                        <div class="nomina-turnos-page__borrado-bar" x-show="modoBorrado" x-cloak>
                            <p class="nomina-turnos-page__borrado-texto">
                                <strong>Modo eliminación.</strong>
                                Haga clic en los días que desea borrar: se eliminan todos los turnos del
                                empleado en esa fecha.
                            </p>
                            <div class="nomina-turnos-page__borrado-acciones">
                                <span class="nomina-turnos-page__borrado-contador">
                                    <strong x-text="seleccionDias.length"></strong> día(s) seleccionado(s)
                                </span>
                                <button type="button" class="btn btn--secondary btn--sm" x-on:click="marcarTodoElMes()">
                                    Seleccionar todo el mes
                                </button>
                                <button
                                    type="button"
                                    class="btn btn--secondary btn--sm"
                                    x-bind:disabled="seleccionDias.length === 0"
                                    x-on:click="limpiarDias()"
                                >
                                    Limpiar selección
                                </button>
                                <button
                                    type="button"
                                    class="btn btn--danger btn--sm"
                                    x-bind:disabled="seleccionDias.length === 0"
                                    x-on:click="confirmarBorrado()"
                                >
                                    Borrar seleccionados (<span x-text="seleccionDias.length"></span>)
                                </button>
                            </div>

                            {{-- El modal corporativo intercepta el submit de este formulario. --}}
                            <form
                                method="POST"
                                action="{{ route('nomina.turnos.eliminar') }}"
                                x-ref="formBorrado"
                                class="js-confirm-delete nomina-turnos-page__borrado-form"
                                data-confirm-title="Eliminar turnos seleccionados"
                                x-bind:data-confirm-message="mensajeBorrado"
                            >
                                @csrf
                                <input type="hidden" name="anio" value="{{ $anio }}">
                                <input type="hidden" name="mes" value="{{ $mes }}">
                                <template x-for="clave in seleccionDias" :key="clave">
                                    <input type="hidden" name="dias[]" :value="clave">
                                </template>
                            </form>
                        </div>
                    @endif

                    {{-- Grilla del mes: cédula/nombre fijos a la izquierda, días con scroll horizontal --}}
                    <div class="nomina-turnos-page__grid-wrap">
                        <table class="nomina-turnos-page__grid">
                            <thead>
                                <tr>
                                    <th class="nomina-turnos-page__col-id">Cédula · Nombre</th>
                                    @foreach ($dias as $dia)
                                        <th
                                            class="nomina-turnos-page__col-dia
                                                {{ $dia['domingo'] ? 'nomina-turnos-page__col-dia--domingo' : '' }}
                                                {{ $dia['festivo'] ? 'nomina-turnos-page__col-dia--festivo' : '' }}
                                                {{ $dia['domingo'] && ! $loop->last ? 'nomina-turnos-page__col-dia--semana' : '' }}"
                                            @if ($dia['festivo']) title="{{ $dia['festivo'] }}" @endif
                                        >
                                            <span class="nomina-turnos-page__dia-numero">{{ $dia['numero'] }}</span>
                                            <span class="nomina-turnos-page__dia-abrev">{{ $dia['abrev'] }}</span>
                                        </th>
                                    @endforeach
                                    <th class="nomina-turnos-page__col-horas">HRS</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($filas as $fila)
                                    <tr>
                                        <th scope="row" class="nomina-turnos-page__col-id">
                                            <div class="nomina-turnos-page__empleado">
                                                <div class="nomina-turnos-page__empleado-datos">
                                                    <p class="nomina-turnos-page__nombre" title="{{ $fila['nombre'] }}">{{ $fila['nombre'] }}</p>
                                                    <p class="nomina-turnos-page__cargo">{{ $fila['cargo'] !== '' ? $fila['cargo'] : 'Sin cargo registrado' }}</p>
                                                    <p class="nomina-turnos-page__meta">
                                                        @if ($fila['telefono'] !== '')
                                                            <span class="nomina-turnos-page__telefono">
                                                                <x-lucide-phone width="12" height="12" aria-hidden="true" />
                                                                {{ $fila['telefono'] }}
                                                            </span>
                                                        @endif
                                                        <span class="nomina-turnos-page__cedula">{{ $fila['cedula'] }}</span>
                                                    </p>
                                                </div>

                                                {{-- Quitar a la persona de la programación de este mes (sus turnos se conservan). --}}
                                                @if ($puedeProgramar)
                                                    <form
                                                        method="POST"
                                                        action="{{ route('nomina.turnos.quitar', $fila['id']) }}"
                                                        class="nomina-turnos-page__quitar js-confirm-delete"
                                                        data-confirm-title="Quitar de la programación"
                                                        data-confirm-message="Se quitará a {{ $fila['nombre'] }} de la programación de {{ $mesNombre }} {{ $anio }}. Sus turnos guardados se conservan."
                                                    >
                                                        @csrf
                                                        <input type="hidden" name="anio" value="{{ $anio }}">
                                                        <input type="hidden" name="mes" value="{{ $mes }}">
                                                        <button
                                                            type="submit"
                                                            class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--danger"
                                                            title="Quitar de la programación"
                                                            aria-label="Quitar a {{ $fila['nombre'] }} de la programación"
                                                        >
                                                            <x-lucide-user-minus width="16" height="16" aria-hidden="true" />
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        </th>

                                        @foreach ($dias as $dia)
                                            @php
                                                $chips = $fila['celdas'][$dia['fecha']] ?? [];
                                            @endphp
                                            <td
                                                class="nomina-turnos-page__celda
                                                    {{ $dia['domingo'] ? 'nomina-turnos-page__celda--domingo' : '' }}
                                                    {{ $dia['festivo'] ? 'nomina-turnos-page__celda--festivo' : '' }}
                                                    {{ $chips !== [] ? 'nomina-turnos-page__celda--con-turno' : '' }}
                                                    {{ $dia['domingo'] && ! $loop->last ? 'nomina-turnos-page__celda--semana' : '' }}"
                                                data-fecha="{{ $dia['fecha'] }}"
                                                data-empleado="{{ $fila['id'] }}"
                                                @if ($puedeEditar)
                                                    role="button"
                                                    tabindex="0"
                                                    x-bind:class="{ 'nomina-turnos-page__celda--seleccionada': estaSeleccionado({{ $fila['id'] }}, '{{ $dia['fecha'] }}') }"
                                                    x-bind:title="modoBorrado
                                                        ? (tieneTurnosDia({{ $fila['id'] }}, '{{ $dia['fecha'] }}') ? 'Clic para seleccionar el día completo' : 'Sin turnos para eliminar')
                                                        : 'Doble clic para programar el {{ $dia['numero'] }} {{ $dia['abrev'] }}'"
                                                    x-on:click="modoBorrado && alternarDia({{ $fila['id'] }}, '{{ $dia['fecha'] }}')"
                                                    x-on:dblclick="modoBorrado || cargarDia({{ $fila['id'] }}, '{{ $dia['fecha'] }}')"
                                                    x-on:keydown.enter.prevent="modoBorrado ? alternarDia({{ $fila['id'] }}, '{{ $dia['fecha'] }}') : cargarDia({{ $fila['id'] }}, '{{ $dia['fecha'] }}')"
                                                @endif
                                            >
                                                @foreach ($chips as $chip)
                                                    <span
                                                        class="nomina-turnos-page__turno {{ $chip['noche'] ? 'nomina-turnos-page__turno--noche' : '' }}"
                                                        title="{{ $chip['entrada'] }}–{{ $chip['salida'] }} · {{ $chip['horas'] }}{{ $chip['notas'] !== '' ? ' · '.$chip['notas'] : '' }}"
                                                    >
                                                        <span class="nomina-turnos-page__turno-horas">
                                                            {{ $chip['corta_entrada'] }}–{{ $chip['corta_salida'] }}
                                                        </span>
                                                    </span>
                                                @endforeach
                                            </td>
                                        @endforeach

                                        <td class="nomina-turnos-page__col-horas" title="{{ $fila['horas_titulo'] }}">
                                            <span class="nomina-turnos-page__total">{{ $fila['horas'] }}</span>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ 2 + $totalDias }}" class="nomina-turnos-page__empty">
                                            Todavía no hay empleados programados en {{ $mesNombre }} {{ $anio }}.
                                            @if ($puedeProgramar)
                                                Use el botón «Programar empleados» para agregar personas del catálogo.
                                            @endif
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th scope="row" class="nomina-turnos-page__col-id">Total del mes</th>
                                    <td colspan="{{ $totalDias }}" class="nomina-turnos-page__pie">
                                        Doble clic sobre un día para registrar sus turnos.
                                    </td>
                                    <td class="nomina-turnos-page__col-horas">
                                        <span class="nomina-turnos-page__total nomina-turnos-page__total--mes">{{ $resumen['horas'] }}</span>
                                    </td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        {{-- Modal: turnos de un día concreto del empleado --}}
        <x-modal name="nomina-turno-dia" maxWidth="3xl" focusable>
            <div class="modal-card ficha-empleados-masivos-modal nomina-turno-modal">
                <div class="ficha-empleados-masivos-modal__header nomina-turno-modal__header">
                    <div class="ficha-empleados-masivos-modal__heading">
                        <span class="ficha-empleados-masivos-modal__heading-icon nomina-turno-modal__icon" aria-hidden="true">
                            <x-lucide-calendar-clock width="18" height="18" aria-hidden="true" />
                        </span>
                        <div>
                            <p class="nomina-turno-modal__eyebrow">Programación de turnos</p>
                            <h3 class="ficha-empleados-masivos-modal__title" x-text="tituloDia">Día</h3>
                            <p class="ficha-empleados-masivos-modal__lead">
                                <span x-text="empleadoActual ? empleadoActual.cedula + ' · ' + empleadoActual.nombre : ''"></span>
                                <span x-show="diaFestivo" x-cloak x-text="' · ' + diaFestivo"></span>
                            </p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="ficha-empleados-masivos-modal__close"
                        aria-label="Cerrar"
                        x-on:click="cerrar()"
                    >
                        <x-lucide-x width="18" height="18" aria-hidden="true" />
                    </button>
                </div>

                <form method="POST" action="{{ route('nomina.turnos.store') }}" class="nomina-turno-modal__form" x-on:submit="enviar()">
                    @csrf
                    <input type="hidden" name="empleado_id" :value="form.empleadoId">
                    <input type="hidden" name="fecha" :value="form.fecha">

                    <div class="nomina-turno-modal__body">
                        <div class="alert alert--warning nomina-turno-modal__aviso" x-show="diaFestivo" x-cloak>
                            Este día es festivo: los recargos se calculan con la regla de festivo.
                        </div>

                        {{-- Atajos de jornadas frecuentes (siempre en hora militar 24 h). --}}
                        <div class="nomina-turno-modal__shortcuts" role="group" aria-label="Jornadas frecuentes">
                            <span class="nomina-turno-modal__shortcuts-label">Jornadas frecuentes</span>
                            <template x-for="atajo in atajos" :key="atajo.label">
                                <button
                                    type="button"
                                    class="nomina-turno-modal__chip"
                                    x-text="atajo.label"
                                    x-on:click="aplicarAtajo(atajo)"
                                ></button>
                            </template>
                        </div>

                        <fieldset class="nomina-turno-modal__fieldset">
                            <legend class="nomina-turno-modal__legend">Primer turno</legend>
                            <div class="nomina-turno-modal__row">
                                {{-- Entrada: hora y minuto en selectores, nunca texto libre. --}}
                                <div class="form-field nomina-turno-modal__campo-hora">
                                    <span class="form-label" id="turno_entrada1_label">Entrada</span>
                                    <div class="nomina-turno-modal__hora-par" role="group" aria-labelledby="turno_entrada1_label">
                                        <x-searchable-select
                                            id="turno_entrada1_h"
                                            name="entrada1_h"
                                            :options="$horasOpciones"
                                            :value="'06'"
                                            placeholder="HH"
                                            search-placeholder="Hora"
                                            :allow-clear="false"
                                            :required="false"
                                            x-on:change="setParte('e1h', $event)"
                                        />
                                        <span class="nomina-turno-modal__sep" aria-hidden="true">:</span>
                                        <x-searchable-select
                                            id="turno_entrada1_m"
                                            name="entrada1_m"
                                            :options="$minutosOpciones"
                                            :value="'00'"
                                            placeholder="MM"
                                            search-placeholder="Minuto"
                                            :allow-clear="false"
                                            :required="false"
                                            x-on:change="setParte('e1m', $event)"
                                        />
                                    </div>
                                    <input type="hidden" name="entrada1" :value="horaEntrada1">
                                </div>

                                {{-- Salida del primer turno. --}}
                                <div class="form-field nomina-turno-modal__campo-hora">
                                    <span class="form-label" id="turno_salida1_label">Salida</span>
                                    <div class="nomina-turno-modal__hora-par" role="group" aria-labelledby="turno_salida1_label">
                                        <x-searchable-select
                                            id="turno_salida1_h"
                                            name="salida1_h"
                                            :options="$horasOpciones"
                                            :value="'14'"
                                            placeholder="HH"
                                            search-placeholder="Hora"
                                            :allow-clear="false"
                                            :required="false"
                                            x-on:change="setParte('s1h', $event)"
                                        />
                                        <span class="nomina-turno-modal__sep" aria-hidden="true">:</span>
                                        <x-searchable-select
                                            id="turno_salida1_m"
                                            name="salida1_m"
                                            :options="$minutosOpciones"
                                            :value="'00'"
                                            placeholder="MM"
                                            search-placeholder="Minuto"
                                            :allow-clear="false"
                                            :required="false"
                                            x-on:change="setParte('s1m', $event)"
                                        />
                                    </div>
                                    <input type="hidden" name="salida1" :value="horaSalida1">
                                </div>

                                <p class="nomina-turno-modal__duracion">
                                    <x-lucide-clock width="14" height="14" aria-hidden="true" />
                                    <span x-text="duracionDia"></span>
                                </p>
                            </div>
                        </fieldset>

                        <fieldset class="nomina-turno-modal__fieldset">
                            <legend class="nomina-turno-modal__legend">Segundo turno (opcional)</legend>
                            <div class="nomina-turno-modal__row">
                                {{-- Entrada del segundo turno: ambos selectores vacíos = sin turno partido. --}}
                                <div class="form-field nomina-turno-modal__campo-hora">
                                    <span class="form-label" id="turno_entrada2_label">Entrada</span>
                                    <div class="nomina-turno-modal__hora-par" role="group" aria-labelledby="turno_entrada2_label">
                                        <x-searchable-select
                                            id="turno_entrada2_h"
                                            name="entrada2_h"
                                            :options="$horasOpciones"
                                            :value="''"
                                            placeholder="HH"
                                            search-placeholder="Hora"
                                            :allow-clear="true"
                                            :required="false"
                                            x-on:change="setParte('e2h', $event)"
                                        />
                                        <span class="nomina-turno-modal__sep" aria-hidden="true">:</span>
                                        <x-searchable-select
                                            id="turno_entrada2_m"
                                            name="entrada2_m"
                                            :options="$minutosOpciones"
                                            :value="'00'"
                                            placeholder="MM"
                                            search-placeholder="Minuto"
                                            :allow-clear="false"
                                            :required="false"
                                            x-on:change="setParte('e2m', $event)"
                                        />
                                    </div>
                                    <input type="hidden" name="entrada2" :value="horaEntrada2">
                                </div>

                                {{-- Salida del segundo turno. --}}
                                <div class="form-field nomina-turno-modal__campo-hora">
                                    <span class="form-label" id="turno_salida2_label">Salida</span>
                                    <div class="nomina-turno-modal__hora-par" role="group" aria-labelledby="turno_salida2_label">
                                        <x-searchable-select
                                            id="turno_salida2_h"
                                            name="salida2_h"
                                            :options="$horasOpciones"
                                            :value="''"
                                            placeholder="HH"
                                            search-placeholder="Hora"
                                            :allow-clear="true"
                                            :required="false"
                                            x-on:change="setParte('s2h', $event)"
                                        />
                                        <span class="nomina-turno-modal__sep" aria-hidden="true">:</span>
                                        <x-searchable-select
                                            id="turno_salida2_m"
                                            name="salida2_m"
                                            :options="$minutosOpciones"
                                            :value="'00'"
                                            placeholder="MM"
                                            search-placeholder="Minuto"
                                            :allow-clear="false"
                                            :required="false"
                                            x-on:change="setParte('s2m', $event)"
                                        />
                                    </div>
                                    <input type="hidden" name="salida2" :value="horaSalida2">
                                </div>

                                <p class="nomina-turno-modal__duracion">
                                    <button
                                        type="button"
                                        class="nomina-turno-modal__limpiar"
                                        x-show="horaEntrada2 !== '' || horaSalida2 !== ''"
                                        x-cloak
                                        x-on:click="quitarSegundoTurno()"
                                    >
                                        Quitar turno
                                    </button>
                                </p>
                            </div>
                        </fieldset>

                        <div class="form-field">
                            <label class="form-label" for="turno_notas">Notas del día</label>
                            <input class="form-input" id="turno_notas" name="notas" maxlength="255" x-model="form.notas">
                        </div>

                        <p class="nomina-turno-modal__hint">
                            Horas en formato militar de 24 horas: elija la <strong>hora</strong> y los
                            <strong>minutos</strong> en cada selector (por ejemplo 06:00 o 18:30). Si la salida es
                            menor o igual a la entrada, el turno termina al día siguiente. Los turnos del día se
                            reemplazan por los que registre aquí.
                        </p>
                    </div>

                    <div class="ficha-empleados-masivos-modal__footer nomina-turno-modal__footer">
                        <button
                            type="submit"
                            form="nomina-turno-vaciar"
                            class="btn btn--danger btn--sm"
                            x-show="diaTieneTurnos"
                            x-cloak
                        >
                            Vaciar día
                        </button>
                        <button type="button" class="btn btn--secondary btn--sm" x-on:click="cerrar()">Cancelar</button>
                        <button type="submit" class="btn btn--primary btn--sm" x-bind:disabled="! puedeGuardar">
                            Guardar turnos
                        </button>
                    </div>
                </form>

                {{-- Formulario aparte: vaciar la programación del día abierto --}}
                <form
                    method="POST"
                    action="{{ route('nomina.turnos.dia.vaciar') }}"
                    id="nomina-turno-vaciar"
                    class="nomina-turno-modal__vaciar"
                >
                    @csrf
                    <input type="hidden" name="empleado_id" :value="form.empleadoId">
                    <input type="hidden" name="fecha" :value="form.fecha">
                </form>
            </div>
        </x-modal>

        {{-- Modal: programar empleados existentes en el mes --}}
        @if ($puedeProgramar)
            <x-modal name="nomina-turno-empleado" maxWidth="lg" focusable>
                <div class="modal-card ficha-empleados-masivos-modal nomina-turno-modal">
                    <div class="ficha-empleados-masivos-modal__header nomina-turno-modal__header">
                        <div class="ficha-empleados-masivos-modal__heading">
                            <span class="ficha-empleados-masivos-modal__heading-icon nomina-turno-modal__icon" aria-hidden="true">
                                <x-lucide-user-plus width="18" height="18" aria-hidden="true" />
                            </span>
                            <div>
                                <p class="nomina-turno-modal__eyebrow">Programación de turnos</p>
                                <h3 class="ficha-empleados-masivos-modal__title">Programar empleados</h3>
                                <p class="ficha-empleados-masivos-modal__lead">
                                    Seleccione personas que ya están en el catálogo de nómina para
                                    programarlas en {{ $mesNombre }} {{ $anio }}.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="ficha-empleados-masivos-modal__close"
                            aria-label="Cerrar"
                            x-on:click="$dispatch('close-modal', 'nomina-turno-empleado')"
                        >
                            <x-lucide-x width="18" height="18" aria-hidden="true" />
                        </button>
                    </div>

                    <form method="POST" action="{{ route('nomina.turnos.programar') }}" class="nomina-turno-modal__form">
                        @csrf
                        <input type="hidden" name="anio" value="{{ $anio }}">
                        <input type="hidden" name="mes" value="{{ $mes }}">
                        <template x-for="id in seleccionados" :key="id">
                            <input type="hidden" name="empleado_ids[]" :value="id">
                        </template>

                        <div class="nomina-turno-modal__body">
                            @if ($disponibles === [])
                                <p class="nomina-turno-modal__hint">
                                    Todos los empleados activos del catálogo ya están programados en este mes.
                                    Puede registrar personas nuevas en la pestaña Empleados.
                                </p>
                            @else
                                {{-- Búsqueda local por cédula o nombre dentro del catálogo disponible. --}}
                                <div class="nomina-turno-modal__buscador">
                                    <x-lucide-search width="16" height="16" aria-hidden="true" />
                                    <input
                                        type="search"
                                        class="form-input"
                                        placeholder="Buscar por cédula o nombre"
                                        autocomplete="off"
                                        x-model="filtroProgramar"
                                    >
                                </div>

                                <div class="nomina-turno-modal__seleccion-tools">
                                    <span class="nomina-turno-modal__seleccion-meta">
                                        <strong x-text="seleccionados.length"></strong> seleccionado(s)
                                    </span>
                                    <button type="button" class="nomina-turno-modal__limpiar" x-on:click="marcarTodos()">
                                        Marcar todos
                                    </button>
                                    <button type="button" class="nomina-turno-modal__limpiar" x-on:click="limpiarSeleccion()">
                                        Limpiar
                                    </button>
                                </div>

                                <ul class="nomina-turno-modal__lista" role="listbox" aria-multiselectable="true">
                                    <template x-for="empleado in disponiblesFiltrados" :key="empleado.id">
                                        <li>
                                            <label class="nomina-turno-modal__opcion">
                                                <input
                                                    type="checkbox"
                                                    :value="empleado.id"
                                                    :checked="seleccionados.includes(empleado.id)"
                                                    x-on:change="toggleSeleccion(empleado.id)"
                                                >
                                                <span class="nomina-turno-modal__opcion-texto">
                                                    <span class="nomina-turno-modal__opcion-nombre" x-text="empleado.nombre"></span>
                                                    <span class="nomina-turno-modal__opcion-cedula" x-text="empleado.cedula"></span>
                                                </span>
                                            </label>
                                        </li>
                                    </template>
                                </ul>

                                <p class="nomina-turno-modal__hint" x-show="disponiblesFiltrados.length === 0" x-cloak>
                                    Ningún empleado coincide con la búsqueda.
                                </p>
                            @endif
                        </div>

                        <div class="ficha-empleados-masivos-modal__footer nomina-turno-modal__footer">
                            <button
                                type="button"
                                class="btn btn--secondary btn--sm"
                                x-on:click="$dispatch('close-modal', 'nomina-turno-empleado')"
                            >
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                class="btn btn--primary btn--sm"
                                x-bind:disabled="seleccionados.length === 0"
                            >
                                Agregar a la programación
                            </button>
                        </div>
                    </form>
                </div>
            </x-modal>
        @endif

        <x-import-result-modal name="turnos-import-result" />
    </div>
</x-app-layout>
