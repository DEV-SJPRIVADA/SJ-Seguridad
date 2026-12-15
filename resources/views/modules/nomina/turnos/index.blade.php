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
        x-on:mousemove="moverRaton($event)"
        x-on:mouseup.window="finArrastre()"
        x-on:mouseleave.window="finArrastre()"
        x-on:touchmove="moverToque($event)"
        x-on:touchend.window="finArrastre()"
        x-on:touchcancel.window="finArrastre()"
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

            {{-- Aviso cuando el usuario no tiene área: la grilla llega vacía. --}}
            @if ($sinArea ?? false)
                <div class="alert alert--warning" role="alert">
                    Su usuario no tiene un área asignada. Solo verá turnos cuando un administrador
                    le asigne un área.
                </div>
            @endif

            <div class="panel">
                <div class="panel__header panel__header--compact">
                    <div>
                        <h3 class="panel-title">Programación de turnos</h3>
                        <p class="panel-text">
                            Vista completa del mes por empleado. Haga doble clic en un día para registrar
                            sus turnos y, si aplica, la novedad de ese día. Las horas se suman por fila y las
                            novedades aparecen como chip en la celda. Use el botón de papelera para eliminar
                            los turnos de varios días de una vez.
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

                                <div class="form-field nomina-turnos-page__field nomina-turnos-page__field--programacion">
                                    <label class="req-manage-filters__label" for="turnos-programacion">Programación</label>
                                    <x-searchable-select
                                        id="turnos-programacion"
                                        name="programacion_id"
                                        :options="$programacionesOpciones"
                                        :value="$programacionId ?: ''"
                                        placeholder="Todas las programaciones"
                                        search-placeholder="Buscar programación…"
                                        :allow-clear="false"
                                        :required="false"
                                        x-on:change="$el.closest('form').requestSubmit()"
                                    />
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

                    {{-- Resumen del mes + programación activa + acciones de la grilla --}}
                    <div class="nomina-turnos-page__toolbar-meta">
                        <p class="req-manage-filters__meta nomina-turnos-page__resumen">
                            <strong>{{ number_format($resumen['empleados']) }}</strong> empleado(s) ·
                            <strong>{{ number_format($resumen['programados']) }}</strong> con programación ·
                            <strong>{{ $resumen['horas'] }}</strong> h en el mes
                            @if (($resumen['novedades'] ?? 0) > 0)
                                · <strong>{{ number_format($resumen['novedades']) }}</strong> novedad(es)
                            @endif
                            @if ($programacionActiva)
                                · Programación <strong>{{ $programacionActiva->nombre }}</strong>
                            @else
                                · Todas las programaciones
                            @endif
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
                                    <input type="hidden" name="programacion_id" value="{{ $programacionId ?: '' }}">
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

                            {{-- Programaciones con nombre: crear, renombrar y eliminar. --}}
                            @if ($puedeProgramar)
                                <button
                                    type="button"
                                    class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                    title="Nueva programación"
                                    aria-label="Nueva programación"
                                    x-on:click="$dispatch('open-modal', 'nomina-programacion-crear')"
                                >
                                    <x-lucide-list-checks width="18" height="18" aria-hidden="true" />
                                </button>

                                @if ($programacionActiva)
                                    <button
                                        type="button"
                                        class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                        title="Renombrar programación"
                                        aria-label="Renombrar programación"
                                        x-on:click="$dispatch('open-modal', 'nomina-programacion-editar')"
                                    >
                                        <x-lucide-pencil width="18" height="18" aria-hidden="true" />
                                    </button>

                                    <form
                                        method="POST"
                                        action="{{ route('nomina.programaciones.destroy', $programacionActiva) }}"
                                        class="nomina-turnos-page__import js-confirm-delete"
                                        data-confirm-title="Eliminar programación"
                                        data-confirm-message="Se eliminará la programación «{{ $programacionActiva->nombre }}» junto con los turnos de sus {{ (int) $programacionActiva->empleados_count }} empleado(s) en {{ $mesNombre }} {{ $anio }}. Esta acción no se puede deshacer."
                                    >
                                        @csrf
                                        @method('DELETE')
                                        <button
                                            type="submit"
                                            class="req-manage-filters__icon-btn req-manage-filters__icon-btn--danger"
                                            title="Eliminar programación"
                                            aria-label="Eliminar la programación {{ $programacionActiva->nombre }}"
                                        >
                                            <x-lucide-trash-2 width="18" height="18" aria-hidden="true" />
                                        </button>
                                    </form>
                                @endif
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

                            {{-- Registrar novedad por rango de días (captura desde Turnos). --}}
                            @if ($puedeEditar)
                                <button
                                    type="button"
                                    class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                    title="Registrar novedad por rango"
                                    aria-label="Registrar novedad por rango"
                                    x-on:click="abrirNovedadRango()"
                                >
                                    <x-lucide-calendar-plus width="18" height="18" aria-hidden="true" />
                                </button>
                            @endif

                            {{-- Series reutilizables: administrar ciclos y aplicarlos desde un día. --}}
                            @if ($puedeGestionarSeries || $puedeAplicarSeries)
                                <button
                                    type="button"
                                    class="req-manage-filters__icon-btn"
                                    x-bind:class="serieActiva ? 'req-manage-filters__icon-btn--primary' : 'req-manage-filters__icon-btn--ghost'"
                                    x-bind:aria-pressed="serieActiva ? 'true' : 'false'"
                                    title="Series de turnos"
                                    aria-label="Series de turnos"
                                    x-on:click="abrirModalSeries()"
                                >
                                    <x-lucide-layers width="18" height="18" aria-hidden="true" />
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
                                Haga clic o mantenga presionado y arrastre sobre los días que desea
                                borrar: se eliminan todos los turnos del empleado en esas fechas.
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

                    {{-- Barra del modo serie: el clic en un día abre el alcance mes/año. --}}
                    @if ($puedeAplicarSeries)
                        <div class="nomina-turnos-page__serie-bar" x-show="serieActiva" x-cloak>
                            <p class="nomina-turnos-page__serie-texto">
                                <strong>Serie «<span x-text="serieActiva?.nombre"></span>».</strong>
                                Haga clic en el día del empleado desde el que desea repetir el ciclo.
                                El ciclo reemplaza los turnos del rango seleccionado.
                            </p>
                            <div class="nomina-turnos-page__serie-acciones">
                                <button type="button" class="btn btn--secondary btn--sm" x-on:click="abrirModalSeries()">
                                    Cambiar serie
                                </button>
                                <button type="button" class="btn btn--secondary btn--sm" x-on:click="cancelarSerie()">
                                    Salir del modo serie
                                </button>
                            </div>
                        </div>
                    @endif

                    {{-- Grilla del mes: cédula/nombre fijos a la izquierda, días con scroll horizontal --}}
                    <div class="nomina-turnos-page__grid-wrap" x-ref="gridWrap">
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
                                                        <input type="hidden" name="programacion_id" value="{{ $programacionId ?: '' }}">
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
                                                // Novedades del día: chip propio junto a los turnos.
                                                $novedadesDia = $fila['novedades'][$dia['fecha']] ?? [];
                                            @endphp
                                            <td
                                                class="nomina-turnos-page__celda
                                                    {{ $dia['domingo'] ? 'nomina-turnos-page__celda--domingo' : '' }}
                                                    {{ $dia['festivo'] ? 'nomina-turnos-page__celda--festivo' : '' }}
                                                    {{ $chips !== [] ? 'nomina-turnos-page__celda--con-turno' : '' }}
                                                    {{ $novedadesDia !== [] && $chips === [] ? 'nomina-turnos-page__celda--con-novedad' : '' }}
                                                    {{ $dia['domingo'] && ! $loop->last ? 'nomina-turnos-page__celda--semana' : '' }}"
                                                data-fecha="{{ $dia['fecha'] }}"
                                                data-empleado="{{ $fila['id'] }}"
                                                @if ($puedeEditar)
                                                    role="button"
                                                    tabindex="0"
                                                    x-bind:class="{
                                                        'nomina-turnos-page__celda--seleccionada': estaSeleccionado({{ $fila['id'] }}, '{{ $dia['fecha'] }}'),
                                                        'nomina-turnos-page__celda--serie': serieActiva && !modoBorrado
                                                    }"
                                                    x-bind:title="serieActiva && !modoBorrado
                                                        ? 'Aplicar la serie desde el {{ $dia['numero'] }} {{ $dia['abrev'] }}'
                                                        : (modoBorrado
                                                            ? (tieneTurnosDia({{ $fila['id'] }}, '{{ $dia['fecha'] }}') ? 'Clic o arrastre para seleccionar el día completo' : 'Sin turnos para eliminar')
                                                            : 'Doble clic para programar turnos o novedad del {{ $dia['numero'] }} {{ $dia['abrev'] }}')"
                                                    x-on:click="serieActiva && !modoBorrado ? abrirAplicarSerie({{ $fila['id'] }}, '{{ $dia['fecha'] }}') : null"
                                                    x-on:mousedown="iniciarArrastre({{ $fila['id'] }}, '{{ $dia['fecha'] }}', $event)"
                                                    x-on:touchstart="iniciarToque({{ $fila['id'] }}, '{{ $dia['fecha'] }}', $event)"
                                                    x-on:dblclick="!modoBorrado && !serieActiva ? cargarDia({{ $fila['id'] }}, '{{ $dia['fecha'] }}') : null"
                                                    x-on:keydown.enter.prevent="serieActiva && !modoBorrado
                                                        ? abrirAplicarSerie({{ $fila['id'] }}, '{{ $dia['fecha'] }}')
                                                        : (modoBorrado ? alternarDia({{ $fila['id'] }}, '{{ $dia['fecha'] }}') : cargarDia({{ $fila['id'] }}, '{{ $dia['fecha'] }}'))"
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

                                                {{-- Novedad del día: el tooltip trae el nombre completo del tipo. --}}
                                                @foreach ($novedadesDia as $novedadDia)
                                                    <span
                                                        class="nomina-turnos-page__novedad"
                                                        title="Novedad: {{ $novedadDia['tipo'] }}"
                                                    >
                                                        {{ $novedadDia['codigo'] !== '' ? $novedadDia['codigo'] : $novedadDia['tipo'] }}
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
                    <input type="hidden" name="programacion_id" value="{{ $programacionId ?: '' }}">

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

                        {{-- Novedad del día: captura dentro del mismo modal. Los campos y el botón
                             se asocian por atributo `form` al formulario externo, para no anidar forms. --}}
                        @if ($puedeEditar)
                            <fieldset class="nomina-turno-modal__fieldset nomina-turno-modal__novedad">
                                <legend class="nomina-turno-modal__legend">Novedad del día</legend>

                                @if ($tiposNovedad->isEmpty())
                                    <p class="nomina-turno-modal__hint">
                                        No hay tipos de novedad activos. Adminístrelos en
                                        <strong>Parámetros → Tipos de novedad</strong>.
                                    </p>
                                @else
                                    <div class="nomina-turno-modal__novedad-campos">
                                        <div class="form-field">
                                            <label class="form-label" for="turno_novedad_tipo">Tipo</label>
                                            <x-searchable-select
                                                id="turno_novedad_tipo"
                                                name="tipo_novedad_id"
                                                form="nomina-turno-novedad"
                                                :options="$tiposNovedad
                                                    ->mapWithKeys(fn ($tipo) => [(string) $tipo->id => $tipo->nombre])
                                                    ->all()"
                                                :value="''"
                                                placeholder="Sin novedad"
                                                search-placeholder="Buscar tipo…"
                                                :allow-clear="true"
                                                :required="false"
                                                x-on:change="setTipoNovedad($event)"
                                            />
                                        </div>

                                        <div class="form-field">
                                            <label class="form-label" for="turno_novedad_hasta">Hasta</label>
                                            <input
                                                class="form-input"
                                                type="date"
                                                id="turno_novedad_hasta"
                                                name="fecha_hasta"
                                                form="nomina-turno-novedad"
                                                x-model="form.novedadHasta"
                                                x-bind:min="form.fecha"
                                            >
                                        </div>

                                        <div class="form-field">
                                            <label class="form-label" for="turno_novedad_notas">Notas</label>
                                            <input
                                                class="form-input"
                                                type="text"
                                                id="turno_novedad_notas"
                                                name="notas"
                                                form="nomina-turno-novedad"
                                                maxlength="255"
                                                autocomplete="off"
                                                x-model="form.novedadNotas"
                                            >
                                        </div>

                                        <button
                                            type="submit"
                                            form="nomina-turno-novedad"
                                            class="btn btn--secondary btn--sm nomina-turno-modal__novedad-btn"
                                            x-bind:disabled="! puedeRegistrarNovedad"
                                        >
                                            <x-lucide-calendar-plus width="15" height="15" aria-hidden="true" />
                                            Registrar novedad
                                        </button>
                                    </div>

                                    <p class="nomina-turno-modal__hint">
                                        Se registra desde el día abierto hasta la fecha «Hasta» (un día como mínimo).
                                        Registrar la misma novedad dos veces actualiza sus notas.
                                    </p>

                                    {{-- Novedades ya registradas en el día abierto. --}}
                                    <ul class="nomina-turno-modal__novedad-lista" x-show="novedadesDia.length > 0" x-cloak>
                                        <template x-for="novedad in novedadesDia" :key="novedad.id">
                                            <li class="nomina-turno-modal__novedad-item">
                                                <span class="nomina-turno-modal__novedad-nombre" x-text="novedad.tipo"></span>
                                                <span class="nomina-turno-modal__novedad-meta" x-text="novedad.notas || 'Sin notas'"></span>
                                                <button
                                                    type="submit"
                                                    class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--danger"
                                                    title="Eliminar novedad"
                                                    aria-label="Eliminar novedad"
                                                    x-bind:form="'nomina-novedad-eliminar-' + novedad.id"
                                                >
                                                    <x-lucide-trash-2 width="16" height="16" aria-hidden="true" />
                                                </button>
                                            </li>
                                        </template>
                                    </ul>

                                    <p class="nomina-turno-modal__hint" x-show="novedadesDia.length === 0" x-cloak>
                                        Este día no tiene novedades registradas.
                                    </p>
                                @endif
                            </fieldset>
                        @endif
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

                @if ($puedeEditar)
                    {{-- Formulario aparte: registrar la novedad del día (campos asociados por `form`). --}}
                    <form
                        method="POST"
                        action="{{ route('nomina.novedades.store') }}"
                        id="nomina-turno-novedad"
                        class="nomina-turno-modal__vaciar"
                    >
                        @csrf
                        <input type="hidden" name="empleado_id" :value="form.empleadoId">
                        <input type="hidden" name="fecha_desde" :value="form.fecha">
                    </form>

                    {{-- Un formulario de eliminación por novedad listada en el día (sin anidar forms). --}}
                    <template x-for="novedad in novedadesDia" :key="'eliminar-' + novedad.id">
                        <form
                            method="POST"
                            :id="'nomina-novedad-eliminar-' + novedad.id"
                            :action="urlEliminarNovedad(novedad.id)"
                            class="nomina-turno-modal__vaciar js-confirm-delete"
                            data-confirm-title="Eliminar novedad"
                            :data-confirm-message="'¿Eliminar la novedad «' + novedad.tipo + '»? Esta acción no se puede deshacer.'"
                        >
                            @csrf
                            @method('DELETE')
                        </form>
                    </template>
                @endif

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

        {{-- Modal: registrar una novedad por rango de días desde Turnos --}}
        @if ($puedeEditar)
            <x-modal name="nomina-novedad-rango" maxWidth="lg" focusable>
                <div class="modal-card ficha-empleados-masivos-modal nomina-turno-modal nomina-novedad-rango">
                    <div class="ficha-empleados-masivos-modal__header nomina-turno-modal__header">
                        <div class="ficha-empleados-masivos-modal__heading">
                            <span class="ficha-empleados-masivos-modal__heading-icon nomina-turno-modal__icon" aria-hidden="true">
                                <x-lucide-calendar-plus width="18" height="18" aria-hidden="true" />
                            </span>
                            <div>
                                <p class="nomina-turno-modal__eyebrow">Novedades</p>
                                <h3 class="ficha-empleados-masivos-modal__title">Registrar novedad por rango</h3>
                                <p class="ficha-empleados-masivos-modal__lead">
                                    La novedad se expande a una fila por día entre las fechas elegidas.
                                    Elija el rango dentro de {{ $mesNombre }} {{ $anio }} o en meses posteriores.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="ficha-empleados-masivos-modal__close"
                            aria-label="Cerrar"
                            x-on:click="cerrarNovedadRango()"
                        >
                            <x-lucide-x width="18" height="18" aria-hidden="true" />
                        </button>
                    </div>

                    <form method="POST" action="{{ route('nomina.novedades.store') }}" class="nomina-turno-modal__form">
                        @csrf

                        <div class="nomina-turno-modal__body">
                            @if ($tiposNovedad->isEmpty())
                                <p class="nomina-turno-modal__hint">
                                    No hay tipos de novedad activos. Adminístrelos en
                                    <strong>Parámetros → Tipos de novedad</strong>.
                                </p>
                            @else
                                <div class="form-field">
                                    <label class="form-label" for="novedad_rango_empleado">Empleado</label>
                                    <x-searchable-select
                                        id="novedad_rango_empleado"
                                        name="empleado_id"
                                        :options="$empleadosNovedad
                                            ->mapWithKeys(fn ($empleado) => [(string) $empleado->id => $empleado->cedula.' · '.$empleado->nombre])
                                            ->all()"
                                        :value="''"
                                        placeholder="Seleccione el empleado"
                                        search-placeholder="Buscar por cédula o nombre…"
                                        :allow-clear="false"
                                        :required="true"
                                        x-on:change="setEmpleadoNovedadRango($event)"
                                    />
                                </div>

                                <div class="form-field">
                                    <label class="form-label" for="novedad_rango_tipo">Tipo de novedad</label>
                                    <x-searchable-select
                                        id="novedad_rango_tipo"
                                        name="tipo_novedad_id"
                                        :options="$tiposNovedad
                                            ->mapWithKeys(fn ($tipo) => [(string) $tipo->id => $tipo->nombre])
                                            ->all()"
                                        :value="''"
                                        placeholder="Seleccione el tipo"
                                        search-placeholder="Buscar tipo…"
                                        :allow-clear="false"
                                        :required="true"
                                        x-on:change="setTipoNovedadRango($event)"
                                    />
                                </div>

                                <div class="nomina-novedad-rango__fechas">
                                    <div class="form-field">
                                        <label class="form-label" for="novedad_rango_desde">Desde</label>
                                        <input
                                            class="form-input"
                                            type="date"
                                            id="novedad_rango_desde"
                                            name="fecha_desde"
                                            x-model="novedadRango.desde"
                                            x-on:change="normalizarRangoNovedad()"
                                            required
                                        >
                                    </div>
                                    <div class="form-field">
                                        <label class="form-label" for="novedad_rango_hasta">Hasta</label>
                                        <input
                                            class="form-input"
                                            type="date"
                                            id="novedad_rango_hasta"
                                            name="fecha_hasta"
                                            x-model="novedadRango.hasta"
                                            x-on:change="normalizarRangoNovedad()"
                                            required
                                        >
                                    </div>
                                </div>

                                <div class="form-field">
                                    <label class="form-label" for="novedad_rango_notas">Notas (opcional)</label>
                                    <input
                                        class="form-input"
                                        type="text"
                                        id="novedad_rango_notas"
                                        name="notas"
                                        maxlength="255"
                                        autocomplete="off"
                                        x-model="novedadRango.notas"
                                    >
                                </div>

                                <p class="nomina-novedad-rango__resumen">
                                    <x-lucide-info width="14" height="14" aria-hidden="true" />
                                    <span x-text="novedadRangoDias"></span> día(s) para
                                    <strong x-text="novedadRangoEmpleadoNombre || 'el empleado seleccionado'"></strong>.
                                    Registrar el mismo tipo en una fecha ya marcada actualiza sus notas.
                                </p>
                            @endif
                        </div>

                        <div class="ficha-empleados-masivos-modal__footer nomina-turno-modal__footer">
                            <button type="button" class="btn btn--secondary btn--sm" x-on:click="cerrarNovedadRango()">
                                Cancelar
                            </button>
                            <button
                                type="submit"
                                class="btn btn--primary btn--sm"
                                x-bind:disabled="{{ $tiposNovedad->isEmpty() ? 'true' : '! novedadRangoPuedeGuardar' }}"
                            >
                                Registrar novedad
                            </button>
                        </div>
                    </form>
                </div>
            </x-modal>
        @endif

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
                        <input type="hidden" name="programacion_id" value="{{ $programacionId ?: '' }}">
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
                                                    :checked="seleccionados.includes(String(empleado.id))"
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

        {{-- Modal: crear una programación con nombre para el periodo visible. --}}
        @if ($puedeProgramar)
            <x-modal name="nomina-programacion-crear" maxWidth="lg" focusable>
                <div class="modal-card ficha-empleados-masivos-modal nomina-turno-modal">
                    <div class="ficha-empleados-masivos-modal__header nomina-turno-modal__header">
                        <div class="ficha-empleados-masivos-modal__heading">
                            <span class="ficha-empleados-masivos-modal__heading-icon nomina-turno-modal__icon" aria-hidden="true">
                                <x-lucide-list-checks width="18" height="18" aria-hidden="true" />
                            </span>
                            <div>
                                <p class="nomina-turno-modal__eyebrow">Programación de turnos</p>
                                <h3 class="ficha-empleados-masivos-modal__title">Nueva programación</h3>
                                <p class="ficha-empleados-masivos-modal__lead">
                                    Agrupe empleados de {{ $mesNombre }} {{ $anio }} bajo un nombre
                                    para filtrar la grilla y liquidarlos en bloque desde la calculadora.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="ficha-empleados-masivos-modal__close"
                            aria-label="Cerrar"
                            x-on:click="$dispatch('close-modal', 'nomina-programacion-crear')"
                        >
                            <x-lucide-x width="18" height="18" aria-hidden="true" />
                        </button>
                    </div>

                    <form method="POST" action="{{ route('nomina.programaciones.store') }}" class="nomina-turno-modal__form">
                        @csrf
                        <input type="hidden" name="formulario" value="crear">
                        <input type="hidden" name="anio" value="{{ $anio }}">
                        <input type="hidden" name="mes" value="{{ $mes }}">

                        <div class="nomina-turno-modal__body">
                            <div class="nomina-turnos-page__programacion-campos">
                                <div class="form-field">
                                    <label class="form-label" for="programacion_nombre">Nombre</label>
                                    <input
                                        class="form-input"
                                        id="programacion_nombre"
                                        name="nombre"
                                        maxlength="80"
                                        autocomplete="off"
                                        placeholder="Ej.: GRUPO NORTE"
                                        value="{{ old('formulario') === 'crear' ? old('nombre') : '' }}"
                                        required
                                    >
                                </div>
                                <div class="form-field">
                                    <label class="form-label" for="programacion_notas">Notas (opcional)</label>
                                    <input
                                        class="form-input"
                                        id="programacion_notas"
                                        name="notas"
                                        maxlength="255"
                                        autocomplete="off"
                                        placeholder="Descripción breve de la programación"
                                        value="{{ old('formulario') === 'crear' ? old('notas') : '' }}"
                                    >
                                </div>
                            </div>
                            <p class="nomina-turno-modal__hint">
                                El nombre se guarda en mayúsculas y no puede repetirse en el mismo mes.
                                Después podrá agregar empleados con «Programar empleados».
                            </p>
                        </div>

                        <div class="ficha-empleados-masivos-modal__footer nomina-turno-modal__footer">
                            <button
                                type="button"
                                class="btn btn--secondary btn--sm"
                                x-on:click="$dispatch('close-modal', 'nomina-programacion-crear')"
                            >
                                Cancelar
                            </button>
                            <button type="submit" class="btn btn--primary btn--sm">
                                Crear programación
                            </button>
                        </div>
                    </form>
                </div>
            </x-modal>
        @endif

        {{-- Modal: renombrar o cambiar notas de la programación activa. --}}
        @if ($puedeProgramar && $programacionActiva)
            <x-modal name="nomina-programacion-editar" maxWidth="lg" focusable>
                <div class="modal-card ficha-empleados-masivos-modal nomina-turno-modal">
                    <div class="ficha-empleados-masivos-modal__header nomina-turno-modal__header">
                        <div class="ficha-empleados-masivos-modal__heading">
                            <span class="ficha-empleados-masivos-modal__heading-icon nomina-turno-modal__icon" aria-hidden="true">
                                <x-lucide-pencil width="18" height="18" aria-hidden="true" />
                            </span>
                            <div>
                                <p class="nomina-turno-modal__eyebrow">Programación de turnos</p>
                                <h3 class="ficha-empleados-masivos-modal__title">Editar programación</h3>
                                <p class="ficha-empleados-masivos-modal__lead">
                                    {{ $mesNombre }} {{ $anio }} ·
                                    {{ (int) $programacionActiva->empleados_count }} empleado(s)
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="ficha-empleados-masivos-modal__close"
                            aria-label="Cerrar"
                            x-on:click="$dispatch('close-modal', 'nomina-programacion-editar')"
                        >
                            <x-lucide-x width="18" height="18" aria-hidden="true" />
                        </button>
                    </div>

                    <form method="POST" action="{{ route('nomina.programaciones.update', $programacionActiva) }}" class="nomina-turno-modal__form">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="formulario" value="editar">
                        <input type="hidden" name="anio" value="{{ $anio }}">
                        <input type="hidden" name="mes" value="{{ $mes }}">

                        <div class="nomina-turno-modal__body">
                            <div class="nomina-turnos-page__programacion-campos">
                                <div class="form-field">
                                    <label class="form-label" for="programacion_editar_nombre">Nombre</label>
                                    <input
                                        class="form-input"
                                        id="programacion_editar_nombre"
                                        name="nombre"
                                        maxlength="80"
                                        autocomplete="off"
                                        value="{{ old('formulario') === 'editar' ? old('nombre') : $programacionActiva->nombre }}"
                                        required
                                    >
                                </div>
                                <div class="form-field">
                                    <label class="form-label" for="programacion_editar_notas">Notas (opcional)</label>
                                    <input
                                        class="form-input"
                                        id="programacion_editar_notas"
                                        name="notas"
                                        maxlength="255"
                                        autocomplete="off"
                                        value="{{ old('formulario') === 'editar' ? old('notas') : $programacionActiva->notas }}"
                                    >
                                </div>
                            </div>
                            <p class="nomina-turno-modal__hint">
                                Las liquidaciones ya guardadas conservan el nombre anterior de la programación.
                            </p>
                        </div>

                        <div class="ficha-empleados-masivos-modal__footer nomina-turno-modal__footer">
                            <button
                                type="button"
                                class="btn btn--secondary btn--sm"
                                x-on:click="$dispatch('close-modal', 'nomina-programacion-editar')"
                            >
                                Cancelar
                            </button>
                            <button type="submit" class="btn btn--primary btn--sm">
                                Guardar cambios
                            </button>
                        </div>
                    </form>
                </div>
            </x-modal>
        @endif

        {{-- Modal: administrar series de turnos y seleccionar una para aplicar. --}}
        @if ($puedeGestionarSeries || $puedeAplicarSeries)
            <x-modal name="nomina-series" maxWidth="4xl" focusable>
                <div class="modal-card ficha-empleados-masivos-modal nomina-turno-modal nomina-series-modal">
                    <div class="ficha-empleados-masivos-modal__header nomina-turno-modal__header">
                        <div class="ficha-empleados-masivos-modal__heading">
                            <span class="ficha-empleados-masivos-modal__heading-icon nomina-turno-modal__icon" aria-hidden="true">
                                <x-lucide-layers width="18" height="18" aria-hidden="true" />
                            </span>
                            <div>
                                <p class="nomina-turno-modal__eyebrow">Programación de turnos</p>
                                <h3 class="ficha-empleados-masivos-modal__title">
                                    <span x-show="vistaSeries === 'lista'">Series de turnos</span>
                                    <span x-show="vistaSeries === 'editor'" x-cloak x-text="serieEditandoId ? 'Editar serie' : 'Nueva serie'">Nueva serie</span>
                                </h3>
                                <p class="ficha-empleados-masivos-modal__lead">
                                    Un ciclo con nombre que se repite desde el día elegido hasta fin de mes o de año.
                                    Cada día del ciclo puede tener hasta dos turnos o ser de descanso.
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="ficha-empleados-masivos-modal__close"
                            aria-label="Cerrar"
                            x-on:click="cerrarModalSeries()"
                        >
                            <x-lucide-x width="18" height="18" aria-hidden="true" />
                        </button>
                    </div>

                    {{-- Vista lista: buscar, seleccionar, editar y eliminar. --}}
                    <div class="nomina-turno-modal__body nomina-series-modal__body" x-show="vistaSeries === 'lista'">
                        <div class="alert alert--danger" role="alert" x-show="errorSerie !== ''" x-cloak x-text="errorSerie"></div>
                        <div class="alert alert--success" role="status" x-show="avisoSerie !== ''" x-cloak x-text="avisoSerie"></div>

                        <div class="nomina-series-modal__toolbar">
                            <div class="nomina-turno-modal__buscador nomina-series-modal__buscador">
                                <x-lucide-search width="16" height="16" aria-hidden="true" />
                                <input
                                    type="search"
                                    class="form-input"
                                    placeholder="Buscar serie por nombre o descripción"
                                    autocomplete="off"
                                    x-model="filtroSeries"
                                >
                            </div>
                            @if ($puedeGestionarSeries)
                                <button type="button" class="btn btn--primary btn--sm" x-on:click="nuevaSerie()">
                                    Nueva serie
                                </button>
                            @endif
                        </div>

                        @if ($series === [])
                            <p class="nomina-turno-modal__hint">
                                Todavía no hay series configuradas.
                                @if ($puedeGestionarSeries)
                                    Cree una con «Nueva serie» para reutilizar el mismo ciclo de turnos.
                                @endif
                            </p>
                        @endif

                        <ul class="nomina-series-modal__lista" x-show="series.length > 0">
                            <template x-for="serie in seriesFiltradas" :key="serie.id">
                                <li class="nomina-series-modal__item">
                                    <div class="nomina-series-modal__item-info">
                                        <p class="nomina-series-modal__item-nombre" x-text="serie.nombre"></p>
                                        <p class="nomina-series-modal__item-desc" x-show="serie.descripcion" x-text="serie.descripcion"></p>
                                        <p class="nomina-series-modal__item-meta" x-text="resumenSerie(serie)"></p>
                                        <p class="nomina-series-modal__item-ciclo" x-text="resumenCicloSerie(serie)"></p>
                                    </div>

                                    <div class="nomina-series-modal__item-acciones">
                                        @if ($puedeAplicarSeries)
                                            <button
                                                type="button"
                                                class="btn btn--primary btn--sm"
                                                x-on:click="seleccionarSerie(serie)"
                                                title="Usar esta serie en la grilla"
                                            >
                                                Usar
                                            </button>
                                        @endif

                                        @if ($puedeGestionarSeries)
                                            <button
                                                type="button"
                                                class="cursos-catalogo-page__icon-btn"
                                                title="Editar serie"
                                                aria-label="Editar serie"
                                                x-on:click="editarSerie(serie)"
                                            >
                                                <x-lucide-pencil width="16" height="16" aria-hidden="true" />
                                            </button>
                                            <button
                                                type="button"
                                                class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--danger"
                                                title="Eliminar serie"
                                                aria-label="Eliminar serie"
                                                x-on:click="eliminarSerie(serie)"
                                            >
                                                <x-lucide-trash-2 width="16" height="16" aria-hidden="true" />
                                            </button>
                                        @endif
                                    </div>

                                    {{-- Confirmación en línea: eliminar no borra turnos ya aplicados. --}}
                                    <div class="nomina-series-modal__borrado" x-show="eliminandoSerieId === serie.id" x-cloak>
                                        <p>¿Eliminar la serie «<span x-text="serie.nombre"></span>»? Los turnos ya aplicados se conservan.</p>
                                        <div>
                                            <button type="button" class="btn btn--secondary btn--sm" x-on:click="cancelarEliminarSerie()">
                                                Cancelar
                                            </button>
                                            <button type="button" class="btn btn--danger btn--sm" x-on:click="confirmarEliminarSerie(serie)">
                                                Eliminar
                                            </button>
                                        </div>
                                    </div>
                                </li>
                            </template>
                        </ul>

                        <p class="nomina-turno-modal__hint" x-show="series.length > 0 && seriesFiltradas.length === 0" x-cloak>
                            Ninguna serie coincide con la búsqueda.
                        </p>
                    </div>

                    {{-- Vista editor: nombre, descripción y días del ciclo. --}}
                    <div class="nomina-turno-modal__body nomina-series-modal__body" x-show="vistaSeries === 'editor'" x-cloak>
                        <div class="alert alert--danger" role="alert" x-show="errorSerie !== ''" x-cloak x-text="errorSerie"></div>

                        <div class="nomina-series-modal__campos">
                            <div class="form-field">
                                <label class="form-label" for="serie_nombre">Nombre de la serie</label>
                                <input
                                    class="form-input"
                                    id="serie_nombre"
                                    maxlength="80"
                                    autocomplete="off"
                                    placeholder="Ej.: 4x4 rotativo"
                                    x-model="editorSerie.nombre"
                                >
                            </div>
                            <div class="form-field">
                                <label class="form-label" for="serie_descripcion">Descripción (opcional)</label>
                                <input
                                    class="form-input"
                                    id="serie_descripcion"
                                    maxlength="255"
                                    autocomplete="off"
                                    placeholder="Notas para identificar la serie"
                                    x-model="editorSerie.descripcion"
                                >
                            </div>
                        </div>

                        <div class="nomina-series-modal__dias-cabecera">
                            <div>
                                <p class="nomina-series-modal__dias-titulo">Días del ciclo</p>
                                <p class="nomina-series-modal__dias-ayuda">
                                    El ciclo se repite en orden desde el día 1. Arrastre el orden con las flechas.
                                </p>
                            </div>
                            <button
                                type="button"
                                class="btn btn--secondary btn--sm"
                                x-bind:disabled="editorSerie.dias.length >= 60 || diaSerieAbierto"
                                x-on:click="agregarDiaSerie()"
                            >
                                Agregar día
                            </button>
                        </div>

                        <ul class="nomina-series-modal__dias" x-show="editorSerie.dias.length > 0">
                            <template x-for="(dia, indice) in editorSerie.dias" :key="indice">
                                <li class="nomina-series-modal__dia">
                                    <span class="nomina-series-modal__dia-orden" x-text="indice + 1"></span>
                                    <div class="nomina-series-modal__dia-info">
                                        <p class="nomina-series-modal__dia-turno" x-text="resumenDiaSerie(dia)"></p>
                                        <p class="nomina-series-modal__dia-meta">
                                            <span x-text="dia.descanso ? 'Día de descanso' : (duracionDiaSerie(dia) || 'Sin duración')"></span>
                                            <span x-show="dia.notas" x-cloak x-text="' · ' + dia.notas"></span>
                                        </p>
                                    </div>
                                    <div class="nomina-series-modal__dia-acciones">
                                        <button
                                            type="button"
                                            class="cursos-catalogo-page__icon-btn"
                                            title="Subir día"
                                            aria-label="Subir día"
                                            x-bind:disabled="indice === 0"
                                            x-on:click="subirDiaSerie(indice)"
                                        >
                                            <x-lucide-arrow-up width="15" height="15" aria-hidden="true" />
                                        </button>
                                        <button
                                            type="button"
                                            class="cursos-catalogo-page__icon-btn"
                                            title="Bajar día"
                                            aria-label="Bajar día"
                                            x-bind:disabled="indice === editorSerie.dias.length - 1"
                                            x-on:click="bajarDiaSerie(indice)"
                                        >
                                            <x-lucide-arrow-down width="15" height="15" aria-hidden="true" />
                                        </button>
                                        <button
                                            type="button"
                                            class="cursos-catalogo-page__icon-btn"
                                            title="Editar día"
                                            aria-label="Editar día"
                                            x-on:click="editarDiaSerie(indice)"
                                        >
                                            <x-lucide-pencil width="15" height="15" aria-hidden="true" />
                                        </button>
                                        <button
                                            type="button"
                                            class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--danger"
                                            title="Quitar día"
                                            aria-label="Quitar día"
                                            x-on:click="quitarDiaSerie(indice)"
                                        >
                                            <x-lucide-trash-2 width="15" height="15" aria-hidden="true" />
                                        </button>
                                    </div>
                                </li>
                            </template>
                        </ul>

                        <p class="nomina-turno-modal__hint" x-show="editorSerie.dias.length === 0">
                            Agregue al menos un día con turnos para guardar la serie.
                        </p>

                        {{-- Editor del día: se reutiliza para agregar y para editar. --}}
                        <div class="nomina-series-modal__editor-dia" x-show="diaSerieAbierto" x-cloak>
                            <p class="nomina-series-modal__editor-titulo">
                                <span x-text="diaSerieIndice === null ? 'Nuevo día del ciclo' : 'Día ' + (diaSerieIndice + 1) + ' del ciclo'"></span>
                            </p>

                            <label class="nomina-series-modal__descanso">
                                <input type="checkbox" x-model="diaSerie.descanso">
                                <span>Día de descanso (sin turnos)</span>
                            </label>

                            <div class="nomina-series-modal__turnos" x-show="!diaSerie.descanso">
                                <fieldset class="nomina-series-modal__turno">
                                    <legend>Primer turno</legend>
                                    <div class="nomina-series-modal__horas">
                                        <div class="nomina-turno-modal__campo-hora">
                                            <span class="form-label">Entrada</span>
                                            <div class="nomina-turno-modal__hora-par">
                                                <x-searchable-select
                                                    id="serie_dia_entrada1_h"
                                                    name="serie_entrada1_h"
                                                    :options="$horasOpciones"
                                                    :value="'06'"
                                                    placeholder="HH"
                                                    search-placeholder="Hora"
                                                    :allow-clear="false"
                                                    :required="false"
                                                    x-on:change="setParteSerie('e1h', $event)"
                                                />
                                                <span class="nomina-turno-modal__sep" aria-hidden="true">:</span>
                                                <x-searchable-select
                                                    id="serie_dia_entrada1_m"
                                                    name="serie_entrada1_m"
                                                    :options="$minutosOpciones"
                                                    :value="'00'"
                                                    placeholder="MM"
                                                    search-placeholder="Minuto"
                                                    :allow-clear="false"
                                                    :required="false"
                                                    x-on:change="setParteSerie('e1m', $event)"
                                                />
                                            </div>
                                        </div>
                                        <div class="nomina-turno-modal__campo-hora">
                                            <span class="form-label">Salida</span>
                                            <div class="nomina-turno-modal__hora-par">
                                                <x-searchable-select
                                                    id="serie_dia_salida1_h"
                                                    name="serie_salida1_h"
                                                    :options="$horasOpciones"
                                                    :value="'14'"
                                                    placeholder="HH"
                                                    search-placeholder="Hora"
                                                    :allow-clear="false"
                                                    :required="false"
                                                    x-on:change="setParteSerie('s1h', $event)"
                                                />
                                                <span class="nomina-turno-modal__sep" aria-hidden="true">:</span>
                                                <x-searchable-select
                                                    id="serie_dia_salida1_m"
                                                    name="serie_salida1_m"
                                                    :options="$minutosOpciones"
                                                    :value="'00'"
                                                    placeholder="MM"
                                                    search-placeholder="Minuto"
                                                    :allow-clear="false"
                                                    :required="false"
                                                    x-on:change="setParteSerie('s1m', $event)"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </fieldset>

                                <fieldset class="nomina-series-modal__turno">
                                    <legend>Segundo turno (opcional)</legend>
                                    <div class="nomina-series-modal__horas">
                                        <div class="nomina-turno-modal__campo-hora">
                                            <span class="form-label">Entrada</span>
                                            <div class="nomina-turno-modal__hora-par">
                                                <x-searchable-select
                                                    id="serie_dia_entrada2_h"
                                                    name="serie_entrada2_h"
                                                    :options="$horasOpciones"
                                                    :value="''"
                                                    placeholder="HH"
                                                    search-placeholder="Hora"
                                                    :allow-clear="true"
                                                    :required="false"
                                                    x-on:change="setParteSerie('e2h', $event)"
                                                />
                                                <span class="nomina-turno-modal__sep" aria-hidden="true">:</span>
                                                <x-searchable-select
                                                    id="serie_dia_entrada2_m"
                                                    name="serie_entrada2_m"
                                                    :options="$minutosOpciones"
                                                    :value="'00'"
                                                    placeholder="MM"
                                                    search-placeholder="Minuto"
                                                    :allow-clear="false"
                                                    :required="false"
                                                    x-on:change="setParteSerie('e2m', $event)"
                                                />
                                            </div>
                                        </div>
                                        <div class="nomina-turno-modal__campo-hora">
                                            <span class="form-label">Salida</span>
                                            <div class="nomina-turno-modal__hora-par">
                                                <x-searchable-select
                                                    id="serie_dia_salida2_h"
                                                    name="serie_salida2_h"
                                                    :options="$horasOpciones"
                                                    :value="''"
                                                    placeholder="HH"
                                                    search-placeholder="Hora"
                                                    :allow-clear="true"
                                                    :required="false"
                                                    x-on:change="setParteSerie('s2h', $event)"
                                                />
                                                <span class="nomina-turno-modal__sep" aria-hidden="true">:</span>
                                                <x-searchable-select
                                                    id="serie_dia_salida2_m"
                                                    name="serie_salida2_m"
                                                    :options="$minutosOpciones"
                                                    :value="'00'"
                                                    placeholder="MM"
                                                    search-placeholder="Minuto"
                                                    :allow-clear="false"
                                                    :required="false"
                                                    x-on:change="setParteSerie('s2m', $event)"
                                                />
                                            </div>
                                        </div>
                                    </div>
                                </fieldset>
                            </div>

                            <div class="form-field nomina-series-modal__notas">
                                <label class="form-label" for="serie_dia_notas">Notas del día (opcional)</label>
                                <input class="form-input" id="serie_dia_notas" maxlength="255" x-model="diaSerie.notas" x-bind:disabled="diaSerie.descanso">
                            </div>

                            <div class="nomina-series-modal__editor-acciones">
                                <button type="button" class="btn btn--secondary btn--sm" x-on:click="cancelarDiaSerie()">
                                    Cancelar
                                </button>
                                <button
                                    type="button"
                                    class="btn btn--primary btn--sm"
                                    x-bind:disabled="! diaSeriePuedeGuardar"
                                    x-on:click="guardarDiaSerie()"
                                >
                                    Guardar día
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="ficha-empleados-masivos-modal__footer nomina-turno-modal__footer">
                        <template x-if="vistaSeries === 'lista'">
                            <button type="button" class="btn btn--secondary btn--sm" x-on:click="cerrarModalSeries()">
                                Cerrar
                            </button>
                        </template>
                        <template x-if="vistaSeries === 'editor'">
                            <div class="nomina-series-modal__footer-acciones">
                                <button type="button" class="btn btn--secondary btn--sm" x-on:click="volverAListaSeries()">
                                    Volver a la lista
                                </button>
                                @if ($puedeGestionarSeries)
                                    <button
                                        type="button"
                                        class="btn btn--primary btn--sm"
                                        x-bind:disabled="! editorSeriePuedeGuardar"
                                        x-on:click="guardarSerie()"
                                    >
                                        <span x-show="! guardandoSerie">Guardar serie</span>
                                        <span x-show="guardandoSerie" x-cloak>Guardando…</span>
                                    </button>
                                @endif
                            </div>
                        </template>
                    </div>
                </div>
            </x-modal>
        @endif

        {{-- Modal: elegir alcance, revisar resumen y confirmar la aplicación. --}}
        @if ($puedeAplicarSeries)
            <x-modal name="nomina-serie-aplicar" maxWidth="lg" focusable>
                <div class="modal-card ficha-empleados-masivos-modal nomina-turno-modal nomina-serie-aplicar-modal">
                    <div class="ficha-empleados-masivos-modal__header nomina-turno-modal__header">
                        <div class="ficha-empleados-masivos-modal__heading">
                            <span class="ficha-empleados-masivos-modal__heading-icon nomina-turno-modal__icon" aria-hidden="true">
                                <x-lucide-calendar-range width="18" height="18" aria-hidden="true" />
                            </span>
                            <div>
                                <p class="nomina-turno-modal__eyebrow">Serie de turnos</p>
                                <h3 class="ficha-empleados-masivos-modal__title" x-text="serieActiva ? serieActiva.nombre : 'Aplicar serie'"></h3>
                                <p class="ficha-empleados-masivos-modal__lead">
                                    <span x-text="aplicacionSerie.empleadoNombre"></span>
                                    <span x-text="' · desde el ' + formatearFecha(aplicacionSerie.fecha)"></span>
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            class="ficha-empleados-masivos-modal__close"
                            aria-label="Cerrar"
                            x-on:click="cerrarAplicarSerie()"
                        >
                            <x-lucide-x width="18" height="18" aria-hidden="true" />
                        </button>
                    </div>

                    <div class="nomina-turno-modal__body">
                        {{-- Paso 1: alcance de la repetición. --}}
                        <div x-show="pasoAplicacionSerie === 'alcance'">
                            <p class="nomina-serie-aplicar-modal__texto">
                                El ciclo de la serie se repetirá en todos los días calendario, incluidos
                                domingos y festivos, desde el día elegido. Los turnos que ya existan en el
                                rango se reemplazan; un día de descanso de la serie deja ese día sin turnos.
                            </p>

                            <div class="nomina-serie-aplicar-modal__alcances">
                                <button
                                    type="button"
                                    class="nomina-serie-aplicar-modal__alcance"
                                    x-bind:disabled="cargandoPreviewSerie"
                                    x-on:click="elegirAlcanceSerie('mes')"
                                >
                                    <x-lucide-calendar-days width="18" height="18" aria-hidden="true" />
                                    <span class="nomina-serie-aplicar-modal__alcance-titulo">Hasta fin de mes</span>
                                    <span class="nomina-serie-aplicar-modal__alcance-texto">
                                        Repite el ciclo hasta el último día de {{ $mesNombre }} {{ $anio }}.
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    class="nomina-serie-aplicar-modal__alcance"
                                    x-bind:disabled="cargandoPreviewSerie"
                                    x-on:click="elegirAlcanceSerie('anio')"
                                >
                                    <x-lucide-calendar-range width="18" height="18" aria-hidden="true" />
                                    <span class="nomina-serie-aplicar-modal__alcance-titulo">Hasta fin de año</span>
                                    <span class="nomina-serie-aplicar-modal__alcance-texto">
                                        Repite el ciclo hasta el 31 de diciembre de {{ $anio }} y programa al
                                        empleado en cada mes alcanzado.
                                    </span>
                                </button>
                            </div>

                            <p class="nomina-serie-aplicar-modal__cargando" x-show="cargandoPreviewSerie" x-cloak>
                                Calculando el resumen…
                            </p>
                        </div>

                        {{-- Paso 2: resumen y confirmación. --}}
                        <div x-show="pasoAplicacionSerie === 'resumen'" x-cloak>
                            <template x-if="previewSerie">
                                <div class="nomina-serie-aplicar-modal__resumen">
                                    <p class="nomina-serie-aplicar-modal__rango" x-text="aplicacionSerieRango"></p>

                                    <dl class="nomina-serie-aplicar-modal__datos">
                                        <div>
                                            <dt>Días del rango</dt>
                                            <dd x-text="formatearNumero(previewSerie.dias_totales)"></dd>
                                        </div>
                                        <div>
                                            <dt>Días con turnos</dt>
                                            <dd x-text="formatearNumero(previewSerie.dias_con_turnos)"></dd>
                                        </div>
                                        <div>
                                            <dt>Días de descanso</dt>
                                            <dd x-text="formatearNumero(previewSerie.dias_descanso)"></dd>
                                        </div>
                                        <div>
                                            <dt>Turnos a registrar</dt>
                                            <dd x-text="formatearNumero(previewSerie.turnos)"></dd>
                                        </div>
                                        <div>
                                            <dt>Meses de programación</dt>
                                            <dd x-text="formatearNumero(previewSerie.meses.length)"></dd>
                                        </div>
                                        <div>
                                            <dt>Meses por agregar</dt>
                                            <dd x-text="formatearNumero(previewSerie.meses_faltantes.length)"></dd>
                                        </div>
                                    </dl>

                                    <div class="alert alert--warning" x-show="previewSerie.dias_existentes > 0" x-cloak>
                                        Se reemplazarán los turnos existentes de
                                        <strong x-text="formatearNumero(previewSerie.dias_existentes)"></strong> día(s)
                                        (<span x-text="formatearNumero(previewSerie.turnos_existentes)"></span> turno(s)).
                                        Esta acción no se puede deshacer.
                                    </div>
                                    <div class="alert alert--info" x-show="previewSerie.dias_existentes === 0" x-cloak>
                                        No hay turnos existentes en el rango: se crearán desde cero.
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="alert alert--danger" role="alert" x-show="errorAplicacionSerie !== ''" x-cloak x-text="errorAplicacionSerie"></div>
                    </div>

                    <div class="ficha-empleados-masivos-modal__footer nomina-turno-modal__footer">
                        <template x-if="pasoAplicacionSerie === 'alcance'">
                            <button type="button" class="btn btn--secondary btn--sm" x-on:click="cerrarAplicarSerie()">
                                Cancelar
                            </button>
                        </template>
                        <template x-if="pasoAplicacionSerie === 'resumen'">
                            <div class="nomina-serie-aplicar-modal__footer-acciones">
                                <button type="button" class="btn btn--secondary btn--sm" x-on:click="volverAlcanceSerie()">
                                    Volver
                                </button>
                                <button
                                    type="button"
                                    class="btn btn--primary btn--sm"
                                    x-bind:disabled="aplicandoSerie"
                                    x-on:click="confirmarAplicarSerie()"
                                >
                                    <span x-show="! aplicandoSerie">Confirmar y aplicar</span>
                                    <span x-show="aplicandoSerie" x-cloak>Aplicando…</span>
                                </button>
                            </div>
                        </template>
                    </div>

                    {{-- Envío nativo: el servidor redirige a la grilla con el resultado. --}}
                    <form method="POST" x-bind:action="urlAplicarSerie" x-ref="formAplicarSerie" class="nomina-serie-aplicar-modal__form">
                        @csrf
                        <input type="hidden" name="empleado_id" :value="aplicacionSerie.empleadoId">
                        <input type="hidden" name="fecha" :value="aplicacionSerie.fecha">
                        <input type="hidden" name="alcance" :value="aplicacionSerie.alcance">
                        <input type="hidden" name="programacion_id" value="{{ $programacionId ?: '' }}">
                    </form>
                </div>
            </x-modal>
        @endif

        <x-import-result-modal name="turnos-import-result" />
    </div>
</x-app-layout>
