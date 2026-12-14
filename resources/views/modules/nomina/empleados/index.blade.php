@php
    $totalEmpleados = $empleados->count();
    $totalActivos = $empleados->where('activo', true)->count();
    $totalInactivos = $totalEmpleados - $totalActivos;
    $salarioPromedio = $totalEmpleados > 0
        ? (int) round($empleados->avg(fn ($empleado) => (int) ($empleado->salarios->first()?->salario ?? 0)) ?? 0)
        : 0;
    $panelNuevoAbierto = $empleados->isEmpty() || $errors->any();
@endphp

<x-app-layout>
    <div class="page-section req-manage-page nomina-page nomina-page--empleados">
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
                                        <input class="form-input" type="number" min="0" step="1" id="salario" name="salario" value="{{ old('salario', 1750905) }}" required>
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

                aplicar();
            });
        </script>
    @endpush
</x-app-layout>
