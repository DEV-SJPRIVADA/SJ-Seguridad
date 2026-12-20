@php
    $totalEmpleados = $empleados->count();
    $totalActivos = $empleados->where('activo', true)->count();
    $totalInactivos = $totalEmpleados - $totalActivos;
    $salarioPromedio = $totalEmpleados > 0
        ? (int) round($empleados->avg(fn ($empleado) => (int) ($empleado->salarios->first()?->salario ?? 0)) ?? 0)
        : 0;
    // El panel de registro arranca abierto sin empleados o si falló el alta
    // (no cuando el error viene de la edición, que reabre su propio modal).
    $panelNuevoAbierto = $empleados->isEmpty()
        || ($errors->any() && ! old('empleado_edit_id'));
@endphp

<x-app-layout>
    <div class="page-section req-manage-page nomina-page nomina-page--empleados">
        <div class="app-container">
            @if (session('success'))
                <div class="alert alert--success" role="alert">{{ session('success') }}</div>
            @endif

            {{-- Rechazo de negocio: por ejemplo, eliminar un empleado con histórico. --}}
            @if (session('error'))
                <div class="alert alert--danger" role="alert">{{ session('error') }}</div>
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

            {{-- Aviso cuando el usuario no tiene área: el catálogo llega vacío. --}}
            @if ($sinArea ?? false)
                <div class="alert alert--warning" role="alert">
                    Su usuario no tiene un área asignada. Solo verá los empleados de nómina cuando un
                    administrador le asigne un área.
                </div>
            @endif

            <div class="panel">
                <div class="panel__header panel__header--compact nomina-page__panel-header">
                    <div>
                        <h3 class="panel-title">Empleados de nómina</h3>
                        <p class="panel-text">
                            Cédula, nombre y salario vigente. El vínculo con la ficha es opcional;
                            este catálogo permite probar y validar sin depender de Gestión Humana.
                        </p>
                    </div>
                    <div class="nomina-page__actions">
                        <a href="{{ route('nomina.calculadora.index') }}" class="btn btn--secondary btn--sm">Ir a la calculadora</a>
                    </div>
                </div>

                <div class="panel__body">
                    <div class="nomina-page__toolbar-meta">
                        <p class="nomina-page__resumen">
                            <strong data-empleados-visibles>{{ $totalEmpleados }}</strong> empleado(s) visibles ·
                            <strong>{{ $totalActivos }}</strong> activo(s) ·
                            <strong>{{ $totalInactivos }}</strong> inactivo(s)
                        </p>

                        @if ($puedeEditar)
                            <div class="nomina-page__actions">
                                <button
                                    type="button"
                                    class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary"
                                    title="Registrar empleado"
                                    aria-label="Registrar empleado"
                                    aria-expanded="{{ $panelNuevoAbierto ? 'true' : 'false' }}"
                                    data-nuevo-empleado-toggle
                                >
                                    <x-lucide-user-plus width="18" height="18" aria-hidden="true" />
                                </button>
                            </div>
                        @endif
                    </div>

                    @if ($empleados->isEmpty())
                        <div class="nomina-page__empty">
                            <span class="nomina-page__empty-icon">
                                <x-lucide-users width="20" height="20" aria-hidden="true" />
                            </span>
                            <p class="nomina-page__empty-title">Todavía no hay empleados en el módulo</p>
                            <p class="nomina-page__empty-text">
                                Registre el primer empleado para programar turnos y calcular quincenas.
                            </p>
                        </div>
                    @else
                        <details class="req-manage-filters req-manage-filters__panel nomina-page__filters" open>
                            <summary class="req-manage-filters__panel-toggle">
                                <span>Filtros</span>
                                <span class="req-manage-filters__panel-badge">Cédula · nombre · estado</span>
                            </summary>
                            <div class="req-manage-filters__panel-body">
                                <div class="nomina-page__toolbar">
                                    <div class="form-field nomina-page__field nomina-page__field--wide">
                                        <label class="req-manage-filters__label" for="nomina-empleados-buscar">Buscar</label>
                                        <input
                                            class="form-input"
                                            type="search"
                                            id="nomina-empleados-buscar"
                                            placeholder="Cédula o nombre…"
                                            autocomplete="off"
                                        >
                                    </div>

                                    <div class="form-field nomina-page__field--tabs">
                                        <span class="req-manage-filters__label">Estado</span>
                                        <div class="nomina-page__tabs" role="group" aria-label="Filtrar por estado">
                                            <button type="button" class="module-tab module-tab--active" data-empleados-estado="todos" aria-pressed="true">
                                                Todos <span class="module-tab__count">{{ $totalEmpleados }}</span>
                                            </button>
                                            <button type="button" class="module-tab" data-empleados-estado="activo" aria-pressed="false">
                                                Activos <span class="module-tab__count">{{ $totalActivos }}</span>
                                            </button>
                                            <button type="button" class="module-tab" data-empleados-estado="inactivo" aria-pressed="false">
                                                Inactivos <span class="module-tab__count">{{ $totalInactivos }}</span>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="nomina-page__toolbar-actions">
                                        <button type="button" class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost" title="Limpiar filtros" aria-label="Limpiar filtros" data-empleados-limpiar>
                                            <x-lucide-x width="18" height="18" aria-hidden="true" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </details>

                        <div class="data-table-wrap">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Cédula</th>
                                        <th>Nombre</th>
                                        {{-- La columna de área solo aporta cuando el admin ve varias. --}}
                                        @if (! empty($areas))<th>Área</th>@endif
                                        <th class="nomina-page__cell-right">Salario vigente</th>
                                        <th class="nomina-page__cell-right">Deducción fija quincena</th>
                                        <th>Vigencia desde</th>
                                        <th class="nomina-page__cell-center">Estado</th>
                                        @if ($puedeEditar)<th class="nomina-page__cell-center">Acciones</th>@endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($empleados as $empleado)
                                        @php $salario = $empleado->salarios->first(); @endphp
                                        <tr
                                            data-empleado-row
                                            data-activo="{{ $empleado->activo ? 'activo' : 'inactivo' }}"
                                            data-busqueda="{{ $empleado->cedula }} {{ $empleado->nombre }} {{ $empleado->area_key }}"
                                        >
                                            <td class="nomina-page__nowrap nomina-page__strong">{{ $empleado->cedula }}</td>
                                            <td>{{ $empleado->nombre }}</td>
                                            @if (! empty($areas))
                                                <td>{{ $empleado->area_key ? (config('access.areas.'.$empleado->area_key) ?? $empleado->area_key) : '—' }}</td>
                                            @endif
                                            <td class="nomina-page__cell-right">
                                                <span class="nomina-page__money">$ {{ number_format((int) ($salario?->salario ?? 0), 0, ',', '.') }}</span>
                                            </td>
                                            <td class="nomina-page__cell-right">
                                                <span class="nomina-page__money">$ {{ number_format((int) ($salario?->deducciones_fijas_quincena ?? 0), 0, ',', '.') }}</span>
                                            </td>
                                            <td class="nomina-page__nowrap">
                                                @if ($salario?->vigente_desde)
                                                    <x-date-table :value="$salario->vigente_desde" />
                                                @else
                                                    —
                                                @endif
                                            </td>
                                            <td class="nomina-page__cell-center">
                                                <span class="nomina-page__badge {{ $empleado->activo ? 'nomina-page__badge--active' : 'nomina-page__badge--inactive' }}">
                                                    {{ $empleado->activo ? 'Activo' : 'Inactivo' }}
                                                </span>
                                            </td>
                                            @if ($puedeEditar)
                                                <td class="nomina-page__cell-center">
                                                    <div class="nomina-page__row-actions">
                                                        {{-- Editar: abre el modal con los datos de la fila. --}}
                                                        <button
                                                            type="button"
                                                            class="cursos-catalogo-page__icon-btn js-nomina-empleado-editar"
                                                            title="Editar empleado"
                                                            aria-label="Editar empleado"
                                                            data-empleado-id="{{ $empleado->id }}"
                                                            data-empleado-cedula="{{ $empleado->cedula }}"
                                                            data-empleado-nombre="{{ $empleado->nombre }}"
                                                            data-empleado-area="{{ $empleado->area_key }}"
                                                            data-empleado-notas="{{ $empleado->notas }}"
                                                            data-empleado-salario="{{ (int) ($salario?->salario ?? 0) }}"
                                                            data-empleado-deducciones="{{ (int) ($salario?->deducciones_fijas_quincena ?? 0) }}"
                                                            data-empleado-vigente="{{ $salario?->vigente_desde?->toDateString() }}"
                                                            data-empleado-update-url="{{ route('nomina.empleados.update', $empleado, absolute: false) }}"
                                                        >
                                                            <x-lucide-pencil width="16" height="16" aria-hidden="true" />
                                                        </button>

                                                        <form method="POST" action="{{ route('nomina.empleados.toggle', $empleado) }}" class="nomina-page__inline-form">
                                                            @csrf
                                                            <button
                                                                type="submit"
                                                                class="cursos-catalogo-page__icon-btn {{ $empleado->activo ? 'cursos-catalogo-page__icon-btn--danger' : 'cursos-catalogo-page__icon-btn--success' }}"
                                                                title="{{ $empleado->activo ? 'Inactivar empleado' : 'Activar empleado' }}"
                                                                aria-label="{{ $empleado->activo ? 'Inactivar empleado' : 'Activar empleado' }}"
                                                            >
                                                                @if ($empleado->activo)
                                                                    <x-lucide-user-x width="16" height="16" aria-hidden="true" />
                                                                @else
                                                                    <x-lucide-user-check width="16" height="16" aria-hidden="true" />
                                                                @endif
                                                            </button>
                                                        </form>

                                                        {{-- Eliminar: solo sin histórico; con liquidaciones el servidor lo rechaza. --}}
                                                        @if ((int) $empleado->liquidaciones_count === 0)
                                                            <form
                                                                method="POST"
                                                                action="{{ route('nomina.empleados.destroy', $empleado) }}"
                                                                class="nomina-page__inline-form js-confirm-delete"
                                                                data-confirm-title="Eliminar empleado"
                                                                data-confirm-message="Se eliminarán el empleado {{ $empleado->nombre }}, sus turnos, novedades, TVF y vigencias de salario. Esta acción no se puede deshacer."
                                                            >
                                                                @csrf
                                                                @method('DELETE')
                                                                <button
                                                                    type="submit"
                                                                    class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--danger"
                                                                    title="Eliminar empleado"
                                                                    aria-label="Eliminar empleado"
                                                                >
                                                                    <x-lucide-trash-2 width="16" height="16" aria-hidden="true" />
                                                                </button>
                                                            </form>
                                                        @else
                                                            <button
                                                                type="button"
                                                                class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--disabled"
                                                                title="No se puede eliminar: tiene liquidaciones en el histórico. Inactívelo en su lugar."
                                                                aria-label="No se puede eliminar: tiene liquidaciones en el histórico. Inactívelo en su lugar."
                                                                disabled
                                                            >
                                                                <x-lucide-trash-2 width="16" height="16" aria-hidden="true" />
                                                            </button>
                                                        @endif
                                                    </div>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        <div class="nomina-page__empty nomina-page__block--sm" data-empleados-vacio-filtro hidden>
                            <span class="nomina-page__empty-icon">
                                <x-lucide-search width="20" height="20" aria-hidden="true" />
                            </span>
                            <p class="nomina-page__empty-title">Sin coincidencias</p>
                            <p class="nomina-page__empty-text">Ajuste la búsqueda o el estado seleccionado.</p>
                        </div>
                    @endif
                </div>
            </div>

            @if ($puedeEditar)
                <div class="panel nomina-page__block" data-panel-nuevo @if (! $panelNuevoAbierto) hidden @endif>
                    <div class="panel__header panel__header--compact nomina-page__panel-header">
                        <div>
                            <h3 class="panel-title">Registrar empleado</h3>
                            <p class="panel-text">
                                La cédula y el nombre se guardan en mayúsculas. El salario aplica desde la
                                fecha de vigencia indicada.
                            </p>
                        </div>
                        <button
                            type="button"
                            class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                            title="Cerrar formulario"
                            aria-label="Cerrar formulario"
                            data-nuevo-empleado-cerrar
                        >
                            <x-lucide-x width="18" height="18" aria-hidden="true" />
                        </button>
                    </div>
                    <div class="panel__body">
                        <form method="POST" action="{{ route('nomina.empleados.store') }}" class="nomina-page__form">
                            @csrf

                            <section class="nomina-page__form-section">
                                <h4 class="nomina-page__form-section-title">
                                    <x-lucide-user width="15" height="15" aria-hidden="true" />
                                    Identificación
                                </h4>
                                <div class="nomina-page__grid">
                                    <div class="form-field nomina-page__col-3">
                                        <label class="form-label" for="cedula">Cédula</label>
                                        <input class="form-input" id="cedula" name="cedula" value="{{ old('cedula') }}" maxlength="30" required>
                                    </div>

                                    <div class="form-field nomina-page__col-5">
                                        <label class="form-label" for="nombre">Nombre completo</label>
                                        <input class="form-input" id="nombre" name="nombre" value="{{ old('nombre') }}" maxlength="160" required>
                                    </div>

                                    {{-- El área solo la define un administrador; el resto hereda la suya. --}}
                                    @if (! empty($areas))
                                        <div class="form-field nomina-page__col-4">
                                            <label class="form-label" for="area_key">Área</label>
                                            <x-searchable-select
                                                id="area_key"
                                                name="area_key"
                                                :options="['' => 'Sin área (solo administradores)'] + $areas"
                                                :value="old('area_key', '')"
                                                placeholder="Sin área"
                                                search-placeholder="Buscar área…"
                                                :allow-clear="false"
                                            />
                                        </div>
                                    @endif

                                    <div class="form-field nomina-page__col-4">
                                        <label class="form-label" for="notas">Notas</label>
                                        <input class="form-input" id="notas" name="notas" value="{{ old('notas') }}" maxlength="2000">
                                    </div>
                                </div>
                            </section>

                            <section class="nomina-page__form-section">
                                <h4 class="nomina-page__form-section-title">
                                    <x-lucide-banknote width="15" height="15" aria-hidden="true" />
                                    Salario y vigencia
                                </h4>
                                <div class="nomina-page__grid">
                                    <div class="form-field nomina-page__col-3">
                                        <label class="form-label" for="salario">Salario mensual</label>
                                        {{-- Se muestra con separador de miles; el valor numérico viaja en el oculto. --}}
                                        <input
                                            class="form-input"
                                            type="text"
                                            inputmode="numeric"
                                            autocomplete="off"
                                            id="salario"
                                            data-money-display
                                            value="{{ number_format((int) old('salario', 1750905), 0, ',', '.') }}"
                                            required
                                        >
                                        <input type="hidden" name="salario" id="salario_valor" value="{{ old('salario', 1750905) }}">
                                    </div>

                                    <div class="form-field nomina-page__col-3">
                                        <label class="form-label" for="deducciones_fijas_quincena">Deducción fija quincena</label>
                                        <input class="form-input" type="number" min="0" step="1" id="deducciones_fijas_quincena" name="deducciones_fijas_quincena" value="{{ old('deducciones_fijas_quincena', 0) }}">
                                    </div>

                                    <div class="form-field nomina-page__col-3">
                                        <label class="form-label" for="vigente_desde">Vigente desde</label>
                                        <input class="form-input" type="date" id="vigente_desde" name="vigente_desde" value="{{ old('vigente_desde', now()->toDateString()) }}" required>
                                    </div>
                                </div>
                            </section>

                            <div class="nomina-page__form-actions">
                                <p class="nomina-page__form-actions-hint">
                                    El empleado queda activo al registrarse y se puede inactivar desde el listado.
                                </p>
                                <button type="submit" class="btn btn--primary">
                                    <x-lucide-save width="16" height="16" aria-hidden="true" />
                                    Registrar empleado
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Modal: editar empleado (datos, notas, área y salario con vigencia). --}}
    @if ($puedeEditar)
        <x-modal name="nomina-empleado-editar" maxWidth="lg" focusable>
            <div class="modal-card ficha-empleados-masivos-modal nomina-turno-modal">
                <div class="ficha-empleados-masivos-modal__header nomina-turno-modal__header">
                    <div class="ficha-empleados-masivos-modal__heading">
                        <span class="ficha-empleados-masivos-modal__heading-icon nomina-turno-modal__icon" aria-hidden="true">
                            <x-lucide-pencil width="18" height="18" aria-hidden="true" />
                        </span>
                        <div>
                            <p class="nomina-turno-modal__eyebrow">Catálogo de nómina</p>
                            <h3 class="ficha-empleados-masivos-modal__title">Editar empleado</h3>
                            <p class="ficha-empleados-masivos-modal__lead" data-empleado-editar-cedula>—</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        class="ficha-empleados-masivos-modal__close"
                        aria-label="Cerrar"
                        data-empleado-editar-cerrar
                    >
                        <x-lucide-x width="18" height="18" aria-hidden="true" />
                    </button>
                </div>

                <form method="POST" action="" class="nomina-turno-modal__form" data-empleado-editar-form data-old-id="{{ old('empleado_edit_id') }}">
                    @csrf
                    @method('PUT')
                    {{-- Conserva el empleado editado si la validación devuelve errores. --}}
                    <input type="hidden" name="empleado_edit_id" value="{{ old('empleado_edit_id') }}">

                    <div class="nomina-turno-modal__body">
                        <div class="nomina-page__grid">
                            <div class="form-field nomina-page__col-12">
                                <label class="form-label" for="empleado_editar_nombre">Nombre completo</label>
                                <input
                                    class="form-input"
                                    id="empleado_editar_nombre"
                                    name="nombre"
                                    maxlength="160"
                                    autocomplete="off"
                                    value="{{ old('nombre') }}"
                                    required
                                >
                            </div>

                            {{-- El área solo la puede mover un administrador. --}}
                            @if (! empty($areas))
                                <div class="form-field nomina-page__col-12">
                                    <label class="form-label" for="empleado_editar_area">Área</label>
                                    <x-searchable-select
                                        id="empleado_editar_area"
                                        name="area_key"
                                        :options="['' => 'Sin área (solo administradores)'] + $areas"
                                        :value="old('area_key', '')"
                                        placeholder="Sin área"
                                        search-placeholder="Buscar área…"
                                        :allow-clear="false"
                                    />
                                </div>
                            @endif

                            <div class="form-field nomina-page__col-12">
                                <label class="form-label" for="empleado_editar_notas">Notas</label>
                                <input
                                    class="form-input"
                                    id="empleado_editar_notas"
                                    name="notas"
                                    maxlength="2000"
                                    autocomplete="off"
                                    value="{{ old('notas') }}"
                                >
                            </div>

                            <div class="form-field nomina-page__col-4">
                                <label class="form-label" for="empleado_editar_salario">Salario mensual</label>
                                {{-- Se muestra con separador de miles; el valor numérico viaja en el oculto. --}}
                                <input
                                    class="form-input"
                                    type="text"
                                    inputmode="numeric"
                                    autocomplete="off"
                                    id="empleado_editar_salario"
                                    data-money-display
                                    value="{{ old('salario') !== null ? number_format((int) old('salario'), 0, ',', '.') : '' }}"
                                    required
                                >
                                <input type="hidden" name="salario" id="empleado_editar_salario_valor" value="{{ old('salario') }}">
                            </div>

                            <div class="form-field nomina-page__col-4">
                                <label class="form-label" for="empleado_editar_deducciones">Deducción fija quincena</label>
                                <input class="form-input" type="number" min="0" step="1" id="empleado_editar_deducciones" name="deducciones_fijas_quincena" value="{{ old('deducciones_fijas_quincena') }}">
                            </div>

                            <div class="form-field nomina-page__col-4">
                                <label class="form-label" for="empleado_editar_vigente">Vigente desde</label>
                                <input class="form-input" type="date" id="empleado_editar_vigente" name="vigente_desde" value="{{ old('vigente_desde') }}" required>
                            </div>
                        </div>

                        <p class="nomina-turno-modal__hint">
                            Si el salario o la deducción cambian con una fecha posterior a la vigencia
                            actual, el tramo anterior se cierra y queda en el historial de salarios.
                            La cédula no se modifica.
                        </p>
                    </div>

                    <div class="ficha-empleados-masivos-modal__footer nomina-turno-modal__footer">
                        <button type="button" class="btn btn--secondary btn--sm" data-empleado-editar-cerrar>
                            Cancelar
                        </button>
                        <button type="submit" class="btn btn--primary btn--sm">
                            <x-lucide-save width="16" height="16" aria-hidden="true" />
                            Guardar cambios
                        </button>
                    </div>
                </form>
            </div>
        </x-modal>
    @endif

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const page = document.querySelector('.nomina-page--empleados');

                if (! page) {
                    return;
                }

                // Filtro local del catálogo: texto libre + estado, sin recargar la página.
                const input = page.querySelector('#nomina-empleados-buscar');
                const chips = Array.from(page.querySelectorAll('[data-empleados-estado]'));
                const rows = Array.from(page.querySelectorAll('[data-empleado-row]'));
                const contador = page.querySelector('[data-empleados-visibles]');
                const vacio = page.querySelector('[data-empleados-vacio-filtro]');
                const limpiar = page.querySelector('[data-empleados-limpiar]');
                let estado = 'todos';

                const normaliza = (valor) => String(valor ?? '')
                    .toLowerCase()
                    .normalize('NFD')
                    .replace(/[\u0300-\u036f]/g, '');

                const aplicar = () => {
                    const texto = normaliza(input ? input.value : '');
                    let visibles = 0;

                    rows.forEach((row) => {
                        const coincideTexto = texto === '' || normaliza(row.dataset.busqueda).includes(texto);
                        const coincideEstado = estado === 'todos' || row.dataset.activo === estado;
                        const mostrar = coincideTexto && coincideEstado;

                        row.hidden = ! mostrar;

                        if (mostrar) {
                            visibles += 1;
                        }
                    });

                    if (contador) {
                        contador.textContent = String(visibles);
                    }

                    if (vacio) {
                        vacio.hidden = visibles > 0;
                    }
                };

                const activarChip = (chip) => {
                    estado = chip.dataset.empleadosEstado || 'todos';

                    chips.forEach((item) => {
                        const activo = item === chip;
                        item.classList.toggle('module-tab--active', activo);
                        item.setAttribute('aria-pressed', activo ? 'true' : 'false');
                    });

                    aplicar();
                };

                input?.addEventListener('input', aplicar);
                chips.forEach((chip) => chip.addEventListener('click', () => activarChip(chip)));

                limpiar?.addEventListener('click', () => {
                    if (input) {
                        input.value = '';
                    }

                    const todos = chips.find((chip) => chip.dataset.empleadosEstado === 'todos');
                    activarChip(todos || chips[0]);
                });

                // Panel de registro: alterna visibilidad sin recargar.
                const panelNuevo = page.querySelector('[data-panel-nuevo]');
                const abrirNuevo = page.querySelector('[data-nuevo-empleado-toggle]');
                const cerrarNuevo = page.querySelector('[data-nuevo-empleado-cerrar]');

                const alternarNuevo = (visible) => {
                    if (! panelNuevo) {
                        return;
                    }

                    panelNuevo.hidden = ! visible;
                    abrirNuevo?.setAttribute('aria-expanded', visible ? 'true' : 'false');

                    if (visible) {
                        panelNuevo.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                };

                abrirNuevo?.addEventListener('click', () => alternarNuevo(panelNuevo ? panelNuevo.hidden : true));
                cerrarNuevo?.addEventListener('click', () => alternarNuevo(false));

                // Modal de edición: precarga los datos de la fila y ajusta la acción del form.
                // Se busca desde `document` porque el modal se renderiza fuera del
                // contenedor `.nomina-page--empleados` (hermano del page-section).
                const formEditar = document.querySelector('[data-empleado-editar-form]');
                const cedulaEditar = document.querySelector('[data-empleado-editar-cedula]');
                const campoNombre = document.querySelector('#empleado_editar_nombre');
                const campoNotas = document.querySelector('#empleado_editar_notas');
                const campoSalario = document.querySelector('#empleado_editar_salario');
                const campoSalarioValor = document.querySelector('#empleado_editar_salario_valor');
                const campoDeducciones = document.querySelector('#empleado_editar_deducciones');
                const campoVigente = document.querySelector('#empleado_editar_vigente');
                const campoArea = document.querySelector('#empleado_editar_area');
                const areaWrap = campoArea ? campoArea.closest('.searchable-select-wrap') : null;

                const cerrarEditar = () => window.dispatchEvent(new CustomEvent('close-modal', { detail: 'nomina-empleado-editar' }));

                // Fecha local de hoy en formato Y-m-d (evita el desfase de toISOString en UTC).
                const hoyLocal = () => {
                    const ahora = new Date();
                    const mes = String(ahora.getMonth() + 1).padStart(2, '0');
                    const dia = String(ahora.getDate()).padStart(2, '0');

                    return `${ahora.getFullYear()}-${mes}-${dia}`;
                };

                // Campo de moneda: el visible lleva separador de miles y el oculto
                // guarda solo dígitos, que es lo que valida el servidor. Sirve para
                // el alta y para el modal de edición (todo input con data-money-display).
                const soloDigitos = (texto) => String(texto ?? '').replace(/\D+/g, '');
                const formatearMoneda = (digitos) => digitos === '' ? '' : Number(digitos).toLocaleString('es-CO');

                const ocultoDe = (visible) => document.getElementById(`${visible.id}_valor`);

                const sincronizarMoneda = (visible) => {
                    const oculto = ocultoDe(visible);

                    if (! oculto) {
                        return;
                    }

                    const digitos = soloDigitos(visible.value);
                    oculto.value = digitos;

                    // Se reescribe el visible solo si difiere, para no mover el cursor al digitar.
                    const formateado = formatearMoneda(digitos);

                    if (visible.value !== formateado) {
                        visible.value = formateado;
                    }
                };

                const fijarMoneda = (visible, valor) => {
                    const oculto = ocultoDe(visible);

                    if (! oculto) {
                        return;
                    }

                    const digitos = soloDigitos(valor);
                    oculto.value = digitos;
                    visible.value = formatearMoneda(digitos);
                };

                document.querySelectorAll('[data-money-display]').forEach((visible) => {
                    visible.addEventListener('input', () => sincronizarMoneda(visible));
                    // Normaliza una última vez al enviar (por si pegaron texto con letras).
                    visible.form?.addEventListener('submit', () => sincronizarMoneda(visible));
                    // El valor inicial puede venir ya formateado desde Blade: se alinea el oculto.
                    sincronizarMoneda(visible);
                });

                // El select buscable guarda su valor en Alpine: se actualiza ahí para que
                // el label visible y el input oculto queden sincronizados.
                const fijarArea = (valor) => {
                    if (! areaWrap || ! window.Alpine || typeof window.Alpine.$data !== 'function') {
                        return;
                    }

                    // Si Alpine aún no inicializó el control, no debe romper la apertura del modal.
                    try {
                        window.Alpine.$data(areaWrap).value = valor ? String(valor) : '';
                    } catch (_e) {
                        // sin sincronización visual; el input oculto conserva el valor previo
                    }
                };

                const abrirEditar = (boton, conservarValores) => {
                    if (! formEditar) {
                        return;
                    }

                    const datos = boton.dataset;

                    formEditar.action = datos.empleadoUpdateUrl || '';
                    if (formEditar.elements.empleado_edit_id) {
                        formEditar.elements.empleado_edit_id.value = datos.empleadoId || '';
                    }

                    if (cedulaEditar) {
                        cedulaEditar.textContent = datos.empleadoCedula || '—';
                    }

                    // Al volver con errores de validación se conservan los valores escritos.
                    if (! conservarValores) {
                        if (campoNombre) campoNombre.value = datos.empleadoNombre || '';
                        if (campoNotas) campoNotas.value = datos.empleadoNotas || '';
                        if (campoSalario) fijarMoneda(campoSalario, datos.empleadoSalario || '0');
                        if (campoDeducciones) campoDeducciones.value = datos.empleadoDeducciones || '0';
                        if (campoVigente) campoVigente.value = datos.empleadoVigente || hoyLocal();
                        fijarArea(datos.empleadoArea || '');
                    }

                    window.dispatchEvent(new CustomEvent('open-modal', { detail: 'nomina-empleado-editar' }));
                };

                page.querySelectorAll('.js-nomina-empleado-editar').forEach((boton) => {
                    boton.addEventListener('click', () => abrirEditar(boton, false));
                });

                // Los botones de cierre viven dentro del modal, fuera del page-section.
                document.querySelectorAll('[data-empleado-editar-cerrar]').forEach((boton) => {
                    boton.addEventListener('click', cerrarEditar);
                });

                // Tras un error de validación se reabre el modal del empleado que falló.
                const empleadoPendiente = formEditar ? formEditar.dataset.oldId : '';

                if (empleadoPendiente) {
                    const boton = page.querySelector(`.js-nomina-empleado-editar[data-empleado-id="${empleadoPendiente}"]`);

                    if (boton) {
                        abrirEditar(boton, true);
                    }
                }

                aplicar();
            });
        </script>
    @endpush
</x-app-layout>
