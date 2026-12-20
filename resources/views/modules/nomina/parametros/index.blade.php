@php
    $actual = $parametros->first();
    // Si el error viene del modal de edición, el formulario de alta no debe heredar esos valores.
    $editandoConError = old('formulario') === 'editar';
    $valor = fn (string $campo, $default = 0) => $editandoConError
        ? ($actual?->{$campo} ?? $default)
        : old($campo, $actual?->{$campo} ?? $default);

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

    // Copia de las vigencias para el modal de edición (una sola instancia Alpine).
    $parametrosEdicion = $parametros->map(fn ($parametro) => [
        'id' => $parametro->id,
        'vigente_desde' => $parametro->vigente_desde?->toDateString(),
        'vigente_hasta' => $parametro->vigente_hasta?->toDateString() ?? '',
        'smmlv' => (int) $parametro->smmlv,
        'auxilio_transporte' => (int) $parametro->auxilio_transporte,
        'dias_base_quincena' => (int) $parametro->dias_base_quincena,
        'horas_base_semana_1' => (int) $parametro->horas_base_semana_1,
        'horas_base_semana_2' => (int) $parametro->horas_base_semana_2,
        'horas_base_semana_3' => (int) $parametro->horas_base_semana_3,
        'horas_base_semana_4' => (int) $parametro->horas_base_semana_4,
        'horas_base_dia_suelto' => (int) $parametro->horas_base_dia_suelto,
        'divisor_horas' => (int) $parametro->divisor_horas,
        'divisor_dias' => (int) $parametro->divisor_dias,
        'nocturno_inicio' => (int) $parametro->nocturno_inicio,
        'nocturno_fin' => (int) $parametro->nocturno_fin,
        'pct_rn' => (string) $parametro->pct_rn,
        'pct_rfd' => (string) $parametro->pct_rfd,
        'pct_rfn' => (string) $parametro->pct_rfn,
        'pct_hed' => (string) $parametro->pct_hed,
        'pct_hen' => (string) $parametro->pct_hen,
        'pct_hefd' => (string) $parametro->pct_hefd,
        'pct_hefn' => (string) $parametro->pct_hefn,
        'pct_salud' => (string) $parametro->pct_salud,
        'pct_pension' => (string) $parametro->pct_pension,
        'ibc_piso_smmlv' => (string) $parametro->ibc_piso_smmlv,
        'ibc_tope_smmlv' => (string) $parametro->ibc_tope_smmlv,
        'tvf_constitutivo_salario' => (bool) $parametro->tvf_constitutivo_salario,
        'notas' => (string) ($parametro->notas ?? ''),
    ])->values()->all();
@endphp

<x-app-layout>
    <div
        class="page-section req-manage-page nomina-page nomina-page--parametros"
        x-data="nominaParametros(@js([
            'parametros' => $parametrosEdicion,
            'urlBase' => route('nomina.parametros.index'),
            'edicion' => $edicion,
        ]))"
    >
        <div class="app-container">
            @if (session('success'))
                <div class="alert alert--success" role="alert">{{ session('success') }}</div>
            @endif

            @if ($errors->any())
                <div class="alert alert--danger" role="alert">
                    <ul>
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div class="panel">
                <div class="panel__header panel__header--compact nomina-page__panel-header">
                    <div>
                        <h3 class="panel-title">Parámetros de nómina</h3>
                        <p class="panel-text">
                            Cada día del periodo usa la fila vigente en su fecha. Registre una nueva vigencia
                            cuando cambie la ley; si una fila se digitó mal, edítela o elimínela desde la tabla.
                        </p>
                    </div>
                    <div class="nomina-page__actions">
                        <a href="{{ route('nomina.calculadora.index') }}" class="btn btn--secondary btn--sm">Ir a la calculadora</a>
                    </div>
                </div>

                <div class="panel__body">
                    <nav class="nomina-page__tabs" aria-label="Secciones de parámetros">
                        <button type="button" class="module-tab" x-bind:class="{ 'module-tab--active': tab === 'vigencias' }" x-on:click="tab = 'vigencias'">
                            Vigencias
                            <span class="module-tab__count">{{ $parametros->count() }}</span>
                        </button>
                        <button type="button" class="module-tab" x-bind:class="{ 'module-tab--active': tab === 'festivos' }" x-on:click="tab = 'festivos'">
                            Festivos
                            <span class="module-tab__count">{{ $festivos->count() }}</span>
                        </button>
                        <button type="button" class="module-tab" x-bind:class="{ 'module-tab--active': tab === 'tipos' }" x-on:click="tab = 'tipos'">
                            Tipos de novedad
                            <span class="module-tab__count">{{ $tiposNovedad->count() }}</span>
                        </button>
                    </nav>
                </div>
            </div>

            {{-- ============ Vigencias ============ --}}
            <div x-show="tab === 'vigencias'" x-cloak>
                @if ($actual)
                    <div class="nomina-page__kpi-grid nomina-page__block">
                        <div class="nomina-page__kpi nomina-page__kpi--primary">
                            <span class="nomina-page__kpi-icon">
                                <x-lucide-banknote width="18" height="18" aria-hidden="true" />
                            </span>
                            <div class="nomina-page__kpi-body">
                                <p class="nomina-page__kpi-label">Vigencia actual</p>
                                <p class="nomina-page__kpi-value">$ {{ number_format($actual->smmlv, 0, ',', '.') }}</p>
                                <span class="nomina-page__kpi-hint">SMMLV desde <x-date-table :value="$actual->vigente_desde" /></span>
                            </div>
                        </div>
                        <div class="nomina-page__kpi nomina-page__kpi--info">
                            <span class="nomina-page__kpi-icon">
                                <x-lucide-coins width="18" height="18" aria-hidden="true" />
                            </span>
                            <div class="nomina-page__kpi-body">
                                <p class="nomina-page__kpi-label">Auxilio de transporte</p>
                                <p class="nomina-page__kpi-value">$ {{ number_format($actual->auxilio_transporte, 0, ',', '.') }}</p>
                                <span class="nomina-page__kpi-hint">Valor mensual vigente</span>
                            </div>
                        </div>
                        <div class="nomina-page__kpi nomina-page__kpi--warning">
                            <span class="nomina-page__kpi-icon">
                                <x-lucide-clock width="18" height="18" aria-hidden="true" />
                            </span>
                            <div class="nomina-page__kpi-body">
                                <p class="nomina-page__kpi-label">Jornada base</p>
                                <p class="nomina-page__kpi-value">{{ $actual->dias_base_quincena }} días</p>
                                <span class="nomina-page__kpi-hint">Divisor horas {{ $actual->divisor_horas }} · divisor días {{ $actual->divisor_dias }}</span>
                            </div>
                        </div>
                        <div class="nomina-page__kpi nomina-page__kpi--success">
                            <span class="nomina-page__kpi-icon">
                                <x-lucide-percent width="18" height="18" aria-hidden="true" />
                            </span>
                            <div class="nomina-page__kpi-body">
                                <p class="nomina-page__kpi-label">Seguridad social</p>
                                <p class="nomina-page__kpi-value">{{ rtrim(rtrim(number_format((float) $actual->pct_salud, 2, ',', ''), '0'), ',') }}% · {{ rtrim(rtrim(number_format((float) $actual->pct_pension, 2, ',', ''), '0'), ',') }}%</p>
                                <span class="nomina-page__kpi-hint">Salud y pensión del trabajador</span>
                            </div>
                        </div>
                    </div>
                @endif

                <div class="panel nomina-page__block">
                    <div class="panel__header panel__header--compact">
                        <div>
                            <h3 class="panel-title">Vigencias registradas</h3>
                            <p class="panel-text">Histórico de parámetros por fecha de vigencia.</p>
                        </div>
                    </div>
                    <div class="panel__body">
                        @if ($parametros->isEmpty())
                            <div class="nomina-page__empty">
                                <span class="nomina-page__empty-icon">
                                    <x-lucide-sliders-horizontal width="20" height="20" aria-hidden="true" />
                                </span>
                                <p class="nomina-page__empty-title">Sin vigencias registradas</p>
                                <p class="nomina-page__empty-text">Registre la primera vigencia de parámetros para calcular nómina.</p>
                            </div>
                        @else
                            <div class="data-table-wrap">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Vigente desde</th>
                                            <th>Vigente hasta</th>
                                            <th class="nomina-page__cell-right">SMMLV</th>
                                            <th class="nomina-page__cell-right">Auxilio</th>
                                            <th class="nomina-page__cell-right">Divisor horas</th>
                                            <th class="nomina-page__cell-right">Días base</th>
                                            <th class="nomina-page__cell-center">Estado</th>
                                            <th>Notas</th>
                                            @if ($puedeEditar)<th class="nomina-page__cell-center">Acciones</th>@endif
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($parametros as $parametro)
                                            <tr>
                                                <td class="nomina-page__nowrap"><x-date-table :value="$parametro->vigente_desde" /></td>
                                                <td class="nomina-page__nowrap">
                                                    @if ($parametro->vigente_hasta)
                                                        <x-date-table :value="$parametro->vigente_hasta" />
                                                    @else
                                                        <span class="text-muted">—</span>
                                                    @endif
                                                </td>
                                                <td class="nomina-page__cell-right"><span class="nomina-page__money">$ {{ number_format($parametro->smmlv, 0, ',', '.') }}</span></td>
                                                <td class="nomina-page__cell-right"><span class="nomina-page__money">$ {{ number_format($parametro->auxilio_transporte, 0, ',', '.') }}</span></td>
                                                <td class="nomina-page__cell-right">{{ $parametro->divisor_horas }}</td>
                                                <td class="nomina-page__cell-right">{{ $parametro->dias_base_quincena }}</td>
                                                <td class="nomina-page__cell-center">
                                                    @if ($parametro->vigente_hasta === null)
                                                        <span class="nomina-page__badge nomina-page__badge--active">Vigente</span>
                                                    @else
                                                        <span class="nomina-page__badge nomina-page__badge--inactive">Histórica</span>
                                                    @endif
                                                </td>
                                                <td>{{ $parametro->notas ?: '—' }}</td>
                                                @if ($puedeEditar)
                                                    {{-- Editar abre el modal compartido; eliminar usa el confirm corporativo. --}}
                                                    <td class="nomina-page__cell-center">
                                                        <div class="nomina-page__row-actions">
                                                            <button
                                                                type="button"
                                                                class="cursos-catalogo-page__icon-btn"
                                                                title="Editar vigencia"
                                                                aria-label="Editar vigencia"
                                                                x-on:click="abrirEdicion({{ $parametro->id }})"
                                                            >
                                                                <x-lucide-pencil width="16" height="16" aria-hidden="true" />
                                                            </button>
                                                            <form
                                                                method="POST"
                                                                action="{{ route('nomina.parametros.destroy', $parametro) }}"
                                                                class="nomina-page__inline-form js-confirm-delete"
                                                                data-confirm-title="Eliminar vigencia"
                                                                data-confirm-message="Se eliminará la vigencia desde {{ $parametro->vigente_desde?->format('d/m/Y') }}. Las liquidaciones ya guardadas conservan sus parámetros. Esta acción no se puede deshacer."
                                                            >
                                                                @csrf
                                                                @method('DELETE')
                                                                <button type="submit" class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--danger" title="Eliminar vigencia" aria-label="Eliminar vigencia">
                                                                    <x-lucide-trash-2 width="16" height="16" aria-hidden="true" />
                                                                </button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                @endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>

                @if ($puedeEditar)
                    <div class="panel nomina-page__block">
                        <div class="panel__header panel__header--compact">
                            <div>
                                <h3 class="panel-title">Nueva vigencia de parámetros</h3>
                                <p class="panel-text">
                                    Al registrar una fecha posterior, la vigencia abierta anterior se cierra el día anterior.
                                </p>
                            </div>
                        </div>
                        <div class="panel__body">
                            <form method="POST" action="{{ route('nomina.parametros.store') }}" class="nomina-page__form">
                                @csrf

                                <section class="nomina-page__form-section">
                                    <h4 class="nomina-page__form-section-title">
                                        <x-lucide-calendar-days width="15" height="15" aria-hidden="true" />
                                        Vigencia y bases salariales
                                    </h4>
                                    <div class="nomina-page__grid">
                                        <div class="form-field nomina-page__col-3">
                                            <label class="form-label" for="vigente_desde">Vigente desde</label>
                                            <input class="form-input" type="date" id="vigente_desde" name="vigente_desde" value="{{ old('vigente_desde', now()->toDateString()) }}" required>
                                        </div>
                                        <div class="form-field nomina-page__col-3">
                                            <label class="form-label" for="vigente_hasta">Vigente hasta (opcional)</label>
                                            <input class="form-input" type="date" id="vigente_hasta" name="vigente_hasta" value="{{ old('vigente_hasta') }}">
                                        </div>
                                        <div class="form-field nomina-page__col-3">
                                            <label class="form-label" for="smmlv">SMMLV</label>
                                            <input class="form-input" type="number" min="0" step="1" id="smmlv" name="smmlv" value="{{ $valor('smmlv', 1750905) }}" required>
                                        </div>
                                        <div class="form-field nomina-page__col-3">
                                            <label class="form-label" for="auxilio_transporte">Auxilio de transporte</label>
                                            <input class="form-input" type="number" min="0" step="1" id="auxilio_transporte" name="auxilio_transporte" value="{{ $valor('auxilio_transporte', 249095) }}" required>
                                        </div>
                                    </div>
                                </section>

                                <section class="nomina-page__form-section">
                                    <h4 class="nomina-page__form-section-title">
                                        <x-lucide-clock width="15" height="15" aria-hidden="true" />
                                        Jornada y horas base
                                    </h4>
                                    <div class="nomina-page__grid">
                                        @foreach ($camposHoras as $campo => $etiqueta)
                                            <div class="form-field nomina-page__col-3">
                                                <label class="form-label" for="{{ $campo }}">{{ $etiqueta }}</label>
                                                <input class="form-input" type="number" min="0" step="1" id="{{ $campo }}" name="{{ $campo }}" value="{{ $valor($campo, $campo === 'dias_base_quincena' ? 15 : 0) }}" required>
                                            </div>
                                        @endforeach
                                    </div>
                                </section>

                                <section class="nomina-page__form-section">
                                    <h4 class="nomina-page__form-section-title">
                                        <x-lucide-percent width="15" height="15" aria-hidden="true" />
                                        Recargos, seguridad social e IBC
                                    </h4>
                                    <div class="nomina-page__grid">
                                        @foreach ($porcentajes as $campo => $etiqueta)
                                            <div class="form-field nomina-page__col-3">
                                                <label class="form-label" for="{{ $campo }}">{{ $etiqueta }}</label>
                                                <input class="form-input" type="number" min="0" step="0.01" id="{{ $campo }}" name="{{ $campo }}" value="{{ $valor($campo, 0) }}" required>
                                            </div>
                                        @endforeach
                                    </div>
                                </section>

                                <section class="nomina-page__form-section">
                                    <h4 class="nomina-page__form-section-title">
                                        <x-lucide-list-checks width="15" height="15" aria-hidden="true" />
                                        Notas y TVF
                                    </h4>
                                    <div class="nomina-page__grid">
                                        <div class="form-field nomina-page__col-4 nomina-page__field--end">
                                            <label class="nomina-page__check">
                                                <input type="checkbox" name="tvf_constitutivo_salario" value="1" @checked($valor('tvf_constitutivo_salario', true))>
                                                TVF constituye salario
                                            </label>
                                        </div>
                                        <div class="form-field nomina-page__col-8">
                                            <label class="form-label" for="notas">Notas</label>
                                            <input class="form-input" id="notas" name="notas" value="{{ old('notas') }}" maxlength="2000">
                                        </div>
                                    </div>
                                    <p class="nomina-page__form-section-text">
                                        TVF constitutivo suma al devengado y no entra al IBC.
                                    </p>
                                </section>

                                <div class="nomina-page__form-actions">
                                    <p class="nomina-page__form-actions-hint">La nueva fila queda como vigencia del periodo seleccionado.</p>
                                    <button type="submit" class="btn btn--primary">
                                        <x-lucide-save width="16" height="16" aria-hidden="true" />
                                        Registrar vigencia
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>
                @endif

                {{-- Modal compartido: edita la vigencia elegida en la tabla. --}}
                @if ($puedeEditar)
                    <x-modal name="nomina-parametro-editar" maxWidth="4xl" focusable>
                        <div class="modal-card ficha-empleados-masivos-modal nomina-turno-modal">
                            <div class="ficha-empleados-masivos-modal__header nomina-turno-modal__header">
                                <div class="ficha-empleados-masivos-modal__heading">
                                    <span class="ficha-empleados-masivos-modal__heading-icon nomina-turno-modal__icon" aria-hidden="true">
                                        <x-lucide-pencil width="18" height="18" aria-hidden="true" />
                                    </span>
                                    <div>
                                        <p class="nomina-turno-modal__eyebrow">Parámetros de nómina</p>
                                        <h3 class="ficha-empleados-masivos-modal__title">Editar vigencia</h3>
                                        <p class="ficha-empleados-masivos-modal__lead">
                                            Las liquidaciones ya guardadas conservan los parámetros con los que se calcularon.
                                        </p>
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    class="ficha-empleados-masivos-modal__close"
                                    aria-label="Cerrar"
                                    x-on:click="cerrarEdicion()"
                                >
                                    <x-lucide-x width="18" height="18" aria-hidden="true" />
                                </button>
                            </div>

                            <form method="POST" x-bind:action="accionFormulario" class="nomina-turno-modal__form">
                                @csrf
                                @method('PUT')
                                {{-- Marca el origen del formulario: la vista reabre el modal si la validación falla. --}}
                                <input type="hidden" name="formulario" value="editar">
                                <input type="hidden" name="parametro_id" x-bind:value="editando ? editando.id : ''">

                                <div class="nomina-turno-modal__body">
                                    <fieldset class="nomina-turno-modal__fieldset">
                                        <legend class="nomina-turno-modal__legend">Vigencia y bases salariales</legend>
                                        <div class="nomina-page__grid">
                                            <div class="form-field nomina-page__col-3">
                                                <label class="form-label" for="editar_vigente_desde">Vigente desde</label>
                                                <input class="form-input" type="date" id="editar_vigente_desde" name="vigente_desde" x-model="form.vigente_desde" required>
                                            </div>
                                            <div class="form-field nomina-page__col-3">
                                                <label class="form-label" for="editar_vigente_hasta">Vigente hasta (opcional)</label>
                                                <input class="form-input" type="date" id="editar_vigente_hasta" name="vigente_hasta" x-model="form.vigente_hasta">
                                            </div>
                                            <div class="form-field nomina-page__col-3">
                                                <label class="form-label" for="editar_smmlv">SMMLV</label>
                                                <input class="form-input" type="number" min="0" step="1" id="editar_smmlv" name="smmlv" x-model="form.smmlv" required>
                                            </div>
                                            <div class="form-field nomina-page__col-3">
                                                <label class="form-label" for="editar_auxilio_transporte">Auxilio de transporte</label>
                                                <input class="form-input" type="number" min="0" step="1" id="editar_auxilio_transporte" name="auxilio_transporte" x-model="form.auxilio_transporte" required>
                                            </div>
                                        </div>
                                    </fieldset>

                                    <fieldset class="nomina-turno-modal__fieldset">
                                        <legend class="nomina-turno-modal__legend">Jornada y horas base</legend>
                                        <div class="nomina-page__grid">
                                            @foreach ($camposHoras as $campo => $etiqueta)
                                                <div class="form-field nomina-page__col-3">
                                                    <label class="form-label" for="editar_{{ $campo }}">{{ $etiqueta }}</label>
                                                    <input class="form-input" type="number" min="0" step="1" id="editar_{{ $campo }}" name="{{ $campo }}" x-model="form.{{ $campo }}" required>
                                                </div>
                                            @endforeach
                                        </div>
                                    </fieldset>

                                    <fieldset class="nomina-turno-modal__fieldset">
                                        <legend class="nomina-turno-modal__legend">Recargos, seguridad social e IBC</legend>
                                        <div class="nomina-page__grid">
                                            @foreach ($porcentajes as $campo => $etiqueta)
                                                <div class="form-field nomina-page__col-3">
                                                    <label class="form-label" for="editar_{{ $campo }}">{{ $etiqueta }}</label>
                                                    <input class="form-input" type="number" min="0" step="0.01" id="editar_{{ $campo }}" name="{{ $campo }}" x-model="form.{{ $campo }}" required>
                                                </div>
                                            @endforeach
                                        </div>
                                    </fieldset>

                                    <fieldset class="nomina-turno-modal__fieldset">
                                        <legend class="nomina-turno-modal__legend">Notas y TVF</legend>
                                        <div class="nomina-page__grid">
                                            <div class="form-field nomina-page__col-4 nomina-page__field--end">
                                                <label class="nomina-page__check">
                                                    <input type="checkbox" name="tvf_constitutivo_salario" value="1" x-model="form.tvf_constitutivo_salario">
                                                    TVF constituye salario
                                                </label>
                                            </div>
                                            <div class="form-field nomina-page__col-8">
                                                <label class="form-label" for="editar_notas">Notas</label>
                                                <input class="form-input" id="editar_notas" name="notas" maxlength="2000" x-model="form.notas">
                                            </div>
                                        </div>
                                    </fieldset>
                                </div>

                                <div class="ficha-empleados-masivos-modal__footer nomina-turno-modal__footer">
                                    <button type="button" class="btn btn--secondary btn--sm" x-on:click="cerrarEdicion()">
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
            </div>

            {{-- ============ Festivos ============ --}}
            <div x-show="tab === 'festivos'" x-cloak>
                @if ($puedeEditar)
                    <div class="panel nomina-page__block">
                        <div class="panel__header panel__header--compact">
                            <div>
                                <h3 class="panel-title">Agregar festivo</h3>
                                <p class="panel-text">Los festivos se usan para clasificar recargos y horas de los turnos del mes.</p>
                            </div>
                        </div>
                        <div class="panel__body">
                            <form method="POST" action="{{ route('nomina.parametros.festivos.store') }}">
                                @csrf
                                <div class="nomina-page__toolbar">
                                    <div class="form-field nomina-page__field--mid">
                                        <label class="req-manage-filters__label" for="festivo_fecha">Fecha</label>
                                        <input class="form-input" type="date" id="festivo_fecha" name="fecha" value="{{ old('fecha') }}" required>
                                    </div>
                                    <div class="form-field nomina-page__field--wide">
                                        <label class="req-manage-filters__label" for="festivo_nombre">Nombre</label>
                                        <input class="form-input" id="festivo_nombre" name="nombre" value="{{ old('nombre') }}" maxlength="120" required>
                                    </div>
                                    <div class="nomina-page__toolbar-actions">
                                        <button type="submit" class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary" title="Agregar festivo" aria-label="Agregar festivo">
                                            <x-lucide-plus width="18" height="18" aria-hidden="true" />
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                @endif

                <div class="panel nomina-page__block">
                    <div class="panel__header panel__header--compact nomina-page__panel-header">
                        <div>
                            <h3 class="panel-title">Festivos</h3>
                            <p class="panel-text">
                                {{ $festivos->count() }} festivo(s) registrado(s). Los generados corresponden al calendario base.
                            </p>
                        </div>
                    </div>
                    <div class="panel__body">
                        @if ($festivos->isEmpty())
                            <div class="nomina-page__empty">
                                <span class="nomina-page__empty-icon">
                                    <x-lucide-calendar-days width="20" height="20" aria-hidden="true" />
                                </span>
                                <p class="nomina-page__empty-title">Sin festivos registrados</p>
                                <p class="nomina-page__empty-text">Agregue los festivos del periodo para clasificar los turnos.</p>
                            </div>
                        @else
                            <div class="data-table-wrap">
                                <table class="data-table">
                                    <thead>
                                        <tr>
                                            <th>Fecha</th>
                                            <th>Nombre</th>
                                            <th class="nomina-page__cell-center">Origen</th>
                                            @if ($puedeEditar)<th class="nomina-page__cell-center">Acciones</th>@endif
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($festivos as $festivo)
                                            <tr>
                                                <td class="nomina-page__nowrap"><x-date-table :value="$festivo->fecha" /></td>
                                                <td>{{ $festivo->nombre }}</td>
                                                <td class="nomina-page__cell-center">
                                                    <span class="nomina-page__badge {{ $festivo->es_generado ? 'nomina-page__badge--info' : 'nomina-page__badge--active' }}">
                                                        {{ $festivo->es_generado ? 'Generado' : 'Manual' }}
                                                    </span>
                                                </td>
                                                @if ($puedeEditar)
                                                    <td class="nomina-page__cell-center">
                                                        <form method="POST" action="{{ route('nomina.parametros.festivos.destroy', $festivo) }}" class="nomina-page__inline-form">
                                                            @csrf
                                                            @method('DELETE')
                                                            <button type="submit" class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--danger" title="Eliminar festivo" aria-label="Eliminar festivo">
                                                                <x-lucide-trash-2 width="16" height="16" aria-hidden="true" />
                                                            </button>
                                                        </form>
                                                    </td>
                                                @endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- ============ Tipos de novedad ============ --}}
            <div x-show="tab === 'tipos'" x-cloak>
                <div class="panel nomina-page__block">
                    <div class="panel__header panel__header--compact">
                        <div>
                            <h3 class="panel-title">Tipos de novedad</h3>
                            <p class="panel-text">
                                Las banderas definen el efecto del tipo en la liquidación. Los cambios solo
                                aplican a novedades nuevas: las ya registradas conservan las banderas del
                                momento en que se crearon.
                            </p>
                        </div>
                    </div>
                    <div class="panel__body">
                        @if ($puedeEditar)
                            <section class="nomina-page__form-section">
                                <h4 class="nomina-page__form-section-title">
                                    <x-lucide-plus width="15" height="15" aria-hidden="true" />
                                    Agregar tipo de novedad
                                </h4>
                                <form method="POST" action="{{ route('nomina.parametros.tipos.store') }}" class="nomina-page__grid nomina-page__block--sm">
                                    @csrf

                                    <div class="form-field nomina-page__col-2">
                                        <label class="form-label" for="tipo_codigo">Código</label>
                                        <input class="form-input" id="tipo_codigo" name="codigo" value="{{ old('codigo') }}" maxlength="40" placeholder="EJEMPLO" required>
                                    </div>
                                    <div class="form-field nomina-page__col-3">
                                        <label class="form-label" for="tipo_nombre">Nombre</label>
                                        <input class="form-input" id="tipo_nombre" name="nombre" value="{{ old('nombre') }}" maxlength="120" required>
                                    </div>
                                    <div class="form-field nomina-page__col-1">
                                        <label class="form-label" for="tipo_orden">Orden</label>
                                        <input class="form-input" type="number" id="tipo_orden" name="orden" value="{{ old('orden', 0) }}" min="0" max="9999">
                                    </div>
                                    <div class="form-field nomina-page__col-4 nomina-page__field--end">
                                        <div class="nomina-page__check-group">
                                            <label class="nomina-page__check">
                                                <input type="checkbox" name="descuenta_auxilio" value="1" @checked(old('descuenta_auxilio'))>
                                                Descuenta auxilio
                                            </label>
                                            <label class="nomina-page__check">
                                                <input type="checkbox" name="afecta_salario" value="1" @checked(old('afecta_salario'))>
                                                Afecta salario
                                            </label>
                                            <label class="nomina-page__check">
                                                <input type="checkbox" name="afecta_base_horas" value="1" @checked(old('afecta_base_horas'))>
                                                Afecta base de horas
                                            </label>
                                            <label class="nomina-page__check">
                                                <input type="checkbox" name="activo" value="1" @checked(old('activo', true))>
                                                Activo
                                            </label>
                                        </div>
                                    </div>
                                    <div class="nomina-page__col-2 nomina-page__row-end">
                                        <button type="submit" class="btn btn--primary btn--sm">
                                            <x-lucide-plus width="16" height="16" aria-hidden="true" />
                                            Agregar tipo
                                        </button>
                                    </div>
                                </form>
                            </section>
                        @endif

                        <div class="data-table-wrap nomina-page__block">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Código</th>
                                        <th>Nombre</th>
                                        <th class="nomina-page__cell-center">Descuenta auxilio</th>
                                        <th class="nomina-page__cell-center">Afecta salario</th>
                                        <th class="nomina-page__cell-center">Afecta base de horas</th>
                                        <th class="nomina-page__cell-center">Activo</th>
                                        <th class="nomina-page__cell-center">Orden</th>
                                        @if ($puedeEditar)<th class="nomina-page__cell-center">Acciones</th>@endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($tiposNovedad as $tipo)
                                        @php $formTipo = 'tipo-novedad-'.$tipo->id; @endphp
                                        <tr>
                                            @if ($puedeEditar)
                                                <td>
                                                    <input class="form-input nomina-page__table-input" form="{{ $formTipo }}" name="codigo" value="{{ $tipo->codigo }}" maxlength="40" aria-label="Código" required>
                                                </td>
                                                <td>
                                                    <input class="form-input nomina-page__table-input" form="{{ $formTipo }}" name="nombre" value="{{ $tipo->nombre }}" maxlength="120" aria-label="Nombre" required>
                                                </td>
                                                <td class="nomina-page__cell-center">
                                                    <input type="checkbox" form="{{ $formTipo }}" name="descuenta_auxilio" value="1" aria-label="Descuenta auxilio" @checked($tipo->descuenta_auxilio)>
                                                </td>
                                                <td class="nomina-page__cell-center">
                                                    <input type="checkbox" form="{{ $formTipo }}" name="afecta_salario" value="1" aria-label="Afecta salario" @checked($tipo->afecta_salario)>
                                                </td>
                                                <td class="nomina-page__cell-center">
                                                    <input type="checkbox" form="{{ $formTipo }}" name="afecta_base_horas" value="1" aria-label="Afecta base de horas" @checked($tipo->afecta_base_horas)>
                                                </td>
                                                <td class="nomina-page__cell-center">
                                                    <input type="checkbox" form="{{ $formTipo }}" name="activo" value="1" aria-label="Activo" @checked($tipo->activo)>
                                                </td>
                                                <td class="nomina-page__cell-center">
                                                    <input class="form-input nomina-page__table-input nomina-page__table-input--short" form="{{ $formTipo }}" type="number" name="orden" value="{{ $tipo->orden }}" min="0" max="9999" aria-label="Orden">
                                                </td>
                                                <td class="nomina-page__cell-center">
                                                    <button type="submit" form="{{ $formTipo }}" class="cursos-catalogo-page__icon-btn" title="Guardar cambios" aria-label="Guardar cambios">
                                                        <x-lucide-save width="16" height="16" aria-hidden="true" />
                                                    </button>
                                                </td>
                                            @else
                                                <td class="nomina-page__strong">{{ $tipo->codigo }}</td>
                                                <td>{{ $tipo->nombre }}</td>
                                                <td class="nomina-page__cell-center">{{ $tipo->descuenta_auxilio ? 'Sí' : 'No' }}</td>
                                                <td class="nomina-page__cell-center">{{ $tipo->afecta_salario ? 'Sí' : 'No' }}</td>
                                                <td class="nomina-page__cell-center">{{ $tipo->afecta_base_horas ? 'Sí' : 'No' }}</td>
                                                <td class="nomina-page__cell-center">
                                                    <span class="nomina-page__badge {{ $tipo->activo ? 'nomina-page__badge--active' : 'nomina-page__badge--inactive' }}">
                                                        {{ $tipo->activo ? 'Sí' : 'No' }}
                                                    </span>
                                                </td>
                                                <td class="nomina-page__cell-center">{{ $tipo->orden }}</td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        {{-- Formularios de edición por tipo: la tabla solo referencia su id con el atributo form. --}}
                        @if ($puedeEditar)
                            @foreach ($tiposNovedad as $tipo)
                                <form id="tipo-novedad-{{ $tipo->id }}" method="POST" action="{{ route('nomina.parametros.tipos.update', $tipo) }}">
                                    @csrf
                                    @method('PUT')
                                </form>
                            @endforeach
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
