<x-app-layout>
    <x-slot name="header">
        @include('areas.gestion_humana.partials.ficha-empleados-subnav', ['subTabs' => $subTabs])
    </x-slot>

    <div class="page-section ficha-empleados-catalogs-page">
        <div class="app-container">
            @if (session('status'))
                <div class="alert alert--success ficha-empleados-catalogs-page__alert">{{ session('status') }}</div>
            @endif

            {{-- Política de ficha: solo visible para quien define apertura de colas y carta. --}}
            @if ($canConfigurePolicy)
                <section class="panel ficha-empleados-policy" aria-labelledby="ficha-policy-title">
                    <header class="ficha-empleados-policy__head">
                        <span class="ficha-empleados-policy__head-icon" aria-hidden="true">
                            <x-lucide-sliders-horizontal width="20" height="20" />
                        </span>
                        <div class="ficha-empleados-policy__head-copy">
                            <h2 class="ficha-empleados-policy__title" id="ficha-policy-title">Política de ficha</h2>
                            <p class="ficha-empleados-policy__lead">
                                Define cuándo se abren las colas operativas y si la carta de contratación exige ficha completa.
                            </p>
                        </div>
                        <span class="ficha-empleados-policy__head-tag">
                            <x-lucide-shield-check width="14" height="14" aria-hidden="true" />
                            Parámetro global
                        </span>
                    </header>

                    <form method="POST"
                          action="{{ route('gestion-humana.ficha-empleados.catalogs.policy.update') }}"
                          class="ficha-empleados-policy__form">
                        @csrf
                        @method('PATCH')

                        <div class="ficha-empleados-policy__items">
                            {{-- Interruptor 1: apertura de las colas operativas. --}}
                            @php
                                // Textos de ambas consecuencias: el JS los alterna al mover el switch.
                                $queueTextOn = 'Las colas se abren al pasar a ficha (Gestionar empleado, carta con ficha completa o alta manual). Quien está en Pendientes no aparece en Cursos, Acreditaciones ni Validaciones de psicofísicos.';
                                $queueTextOff = 'Las colas se abren al marcar Contratado, aunque la persona siga en Pendientes. Pasar a ficha sigue habilitando el vínculo, las desvinculaciones y el archivo.';
                                $contractTextOn = 'La carta de Pendientes queda inactiva hasta guardar Gestionar empleado. El registro sale de Pendientes al generar la carta. El import masivo no exige carta.';
                                $contractTextOff = 'Gestionar empleado pasa a En ficha de inmediato, como ahora. La carta de Pendientes se puede generar sin ficha completa.';
                            @endphp
                            <div class="ficha-empleados-policy__item {{ $queuesRequireFicha ? 'is-on' : 'is-off' }}"
                                 data-policy-item
                                 data-text-on="{{ $queueTextOn }}"
                                 data-text-off="{{ $queueTextOff }}">
                                <div class="ficha-empleados-policy__state">
                                    <div class="ficha-empleados-policy__state-head">
                                        <h3 class="ficha-empleados-policy__item-title">Apertura de colas</h3>
                                        <span class="ficha-empleados-policy__badge {{ $queuesRequireFicha ? 'ficha-empleados-policy__badge--on' : 'ficha-empleados-policy__badge--off' }}" data-policy-badge>
                                            {{ $queuesRequireFicha ? 'Activado' : 'Desactivado' }}
                                        </span>
                                    </div>
                                    <p class="ficha-empleados-policy__text" data-policy-text>
                                        {{ $queuesRequireFicha ? $queueTextOn : $queueTextOff }}
                                    </p>
                                </div>

                                <label class="ficha-empleados-policy__toggle" for="queues_require_ficha">
                                    <input type="hidden" name="queues_require_ficha" value="0">
                                    <input type="checkbox"
                                           id="queues_require_ficha"
                                           name="queues_require_ficha"
                                           value="1"
                                           class="ficha-empleados-policy__switch-input"
                                           @checked($queuesRequireFicha)>
                                    <span class="ficha-empleados-policy__switch" aria-hidden="true">
                                        <span class="ficha-empleados-policy__switch-thumb"></span>
                                    </span>
                                    <span class="ficha-empleados-policy__toggle-text">Exigir que la persona esté en ficha para abrir las colas</span>
                                </label>
                            </div>

                            {{-- Interruptor 2: carta de contratación con ficha completa. --}}
                            <div class="ficha-empleados-policy__item {{ $contractRequiresCompleteFicha ? 'is-on' : 'is-off' }}"
                                 data-policy-item
                                 data-text-on="{{ $contractTextOn }}"
                                 data-text-off="{{ $contractTextOff }}">
                                <div class="ficha-empleados-policy__state">
                                    <div class="ficha-empleados-policy__state-head">
                                        <h3 class="ficha-empleados-policy__item-title">Carta de contratación</h3>
                                        <span class="ficha-empleados-policy__badge {{ $contractRequiresCompleteFicha ? 'ficha-empleados-policy__badge--on' : 'ficha-empleados-policy__badge--off' }}" data-policy-badge>
                                            {{ $contractRequiresCompleteFicha ? 'Activado' : 'Desactivado' }}
                                        </span>
                                    </div>
                                    <p class="ficha-empleados-policy__text" data-policy-text>
                                        {{ $contractRequiresCompleteFicha ? $contractTextOn : $contractTextOff }}
                                    </p>
                                </div>

                                <label class="ficha-empleados-policy__toggle" for="contract_requires_complete_ficha">
                                    <input type="hidden" name="contract_requires_complete_ficha" value="0">
                                    <input type="checkbox"
                                           id="contract_requires_complete_ficha"
                                           name="contract_requires_complete_ficha"
                                           value="1"
                                           class="ficha-empleados-policy__switch-input"
                                           @checked($contractRequiresCompleteFicha)>
                                    <span class="ficha-empleados-policy__switch" aria-hidden="true">
                                        <span class="ficha-empleados-policy__switch-thumb"></span>
                                    </span>
                                    <span class="ficha-empleados-policy__toggle-text">Exigir ficha completa para generar la carta de contratación</span>
                                </label>
                            </div>
                        </div>

                        {{-- Pie del formulario: aviso de alcance + guardado único de ambos interruptores. --}}
                        <div class="ficha-empleados-policy__actions">
                            <p class="ficha-empleados-policy__hint">
                                <x-lucide-info width="15" height="15" aria-hidden="true" />
                                Aplica a todo el equipo al guardar.
                            </p>
                            <button type="submit" class="btn btn--primary btn--sm">
                                <x-lucide-save width="16" height="16" aria-hidden="true" />
                                Guardar
                            </button>
                        </div>
                    </form>
                </section>

                {{-- Sincroniza badge y descripción al mover cada interruptor (antes de guardar). --}}
                <script>
                    (function () {
                        var items = document.querySelectorAll('[data-policy-item]');

                        items.forEach(function (item) {
                            var input = item.querySelector('.ficha-empleados-policy__switch-input');
                            var badge = item.querySelector('[data-policy-badge]');
                            var text = item.querySelector('[data-policy-text]');

                            if (!input || !badge || !text) {
                                return;
                            }

                            function refresh() {
                                var active = input.checked;
                                item.classList.toggle('is-on', active);
                                item.classList.toggle('is-off', !active);
                                badge.textContent = active ? 'Activado' : 'Desactivado';
                                badge.classList.toggle('ficha-empleados-policy__badge--on', active);
                                badge.classList.toggle('ficha-empleados-policy__badge--off', !active);
                                text.textContent = active
                                    ? item.getAttribute('data-text-on')
                                    : item.getAttribute('data-text-off');
                            }

                            input.addEventListener('change', refresh);
                            refresh();
                        });
                    })();
                </script>
            @endif

            @if ($canManage)
            <div id="ficha-catalog-selector-screen">
                <div class="page-header-inner ficha-empleados-catalogs-page__head">
                    <h2 class="page-title">Catálogos de empleados</h2>
                    <p class="page-subtitle">Valores de los selectores en crear/editar ficha e importación masiva.</p>
                </div>

                <div class="ficha-empleados-catalogs-page__grid">
                    @foreach ($catalogs as $catalog)
                        <button type="button" class="ficha-empleados-catalogs-page__card" data-catalog-key="{{ $catalog['key'] }}">
                            <span class="ficha-empleados-catalogs-page__card-icon" aria-hidden="true">
                                <x-lucide-list width="22" height="22" aria-hidden="true" />
                            </span>
                            <span class="ficha-empleados-catalogs-page__card-title">{{ $catalog['label'] }}</span>
                            <span class="ficha-empleados-catalogs-page__card-count">{{ count($catalog['items']) }} registrados</span>
                        </button>
                    @endforeach
                </div>
            </div>

            <div id="ficha-catalog-management-screen" class="ficha-empleados-catalogs-page__manage" hidden>
                <button type="button" class="ficha-empleados-catalogs-page__back" data-catalog-back>
                    <x-lucide-arrow-left width="18" height="18" aria-hidden="true" />
                    Volver al tablero
                </button>

                @foreach ($catalogs as $catalog)
                    <section id="section-{{ $catalog['key'] }}" class="ficha-empleados-catalogs-page__section" hidden>
                        <div class="panel">
                            <div class="panel__header">
                                <h3 class="panel-title">Gestionar: {{ $catalog['label'] }}</h3>
                                <p class="panel-text">{{ $catalog['columnLabels']['code'] }} y {{ $catalog['columnLabels']['name'] }} usados en formularios de ficha de empleado.</p>
                            </div>

                            <div class="panel__body section-stack">
                                <form
                                    method="POST"
                                    action="{{ route('gestion-humana.ficha-empleados.catalogs.store', ['type' => $catalog['key']]) }}"
                                    class="ficha-empleados-catalogs-page__create-form"
                                >
                                    @csrf
                                    <div class="ficha-empleados-catalogs-page__create-row">
                                        <div class="form-field">
                                            <label class="form-label" for="code_new_{{ $catalog['key'] }}">{{ $catalog['columnLabels']['code'] }}</label>
                                            <input
                                                id="code_new_{{ $catalog['key'] }}"
                                                name="code"
                                                type="text"
                                                class="form-input"
                                                maxlength="50"
                                                required
                                                placeholder="{{ $catalog['columnLabels']['code'] }}"
                                            >
                                        </div>
                                        <div class="form-field ficha-empleados-catalogs-page__name-field">
                                            <label class="form-label" for="name_new_{{ $catalog['key'] }}">{{ $catalog['columnLabels']['name'] }}</label>
                                            <input
                                                id="name_new_{{ $catalog['key'] }}"
                                                name="name"
                                                type="text"
                                                class="form-input"
                                                maxlength="255"
                                                required
                                                placeholder="{{ $catalog['columnLabels']['name'] }}"
                                            >
                                        </div>
                                        <div class="form-field ficha-empleados-catalogs-page__sort-field">
                                            <label class="form-label" for="sort_new_{{ $catalog['key'] }}">Orden</label>
                                            <input
                                                id="sort_new_{{ $catalog['key'] }}"
                                                name="sort_order"
                                                type="number"
                                                min="0"
                                                max="9999"
                                                class="form-input"
                                                value="0"
                                            >
                                        </div>
                                        @if ($catalog['hasGroup'])
                                            {{-- Grupo del centro de trabajo (catálogo de Grupos). --}}
                                            <div class="form-field ficha-empleados-catalogs-page__group-field">
                                                <label class="form-label" for="group_new_{{ $catalog['key'] }}">Grupo</label>
                                                <x-searchable-select
                                                    id="group_new_{{ $catalog['key'] }}"
                                                    name="commercial_client_group_id"
                                                    :options="$catalog['groupOptions']"
                                                    placeholder="Sin grupo"
                                                    searchPlaceholder="Buscar grupo…"
                                                />
                                            </div>
                                        @endif
                                        <div class="ficha-empleados-catalogs-page__create-actions">
                                            <label class="ficha-empleados-catalogs-page__active-check">
                                                <input type="checkbox" name="is_active" value="1" class="form-check" checked>
                                                <span>Activo</span>
                                            </label>
                                            <button
                                                type="submit"
                                                class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary"
                                                title="Agregar"
                                                aria-label="Agregar"
                                            >
                                                <x-lucide-plus width="18" height="18" aria-hidden="true" />
                                            </button>
                                        </div>
                                    </div>
                                </form>

                                <div class="data-table-wrap">
                                    <table class="data-table js-datatable" style="width:100%">
                                        <thead>
                                            <tr>
                                                <th>{{ $catalog['columnLabels']['code'] }}</th>
                                                <th>{{ $catalog['columnLabels']['name'] }}</th>
                                                @if ($catalog['hasGroup'])
                                                    {{-- Solo el catálogo de centros de trabajo se clasifica por Grupo. --}}
                                                    <th style="width:130px;">Grupo</th>
                                                @endif
                                                <th style="width:80px;">Orden</th>
                                                <th style="width:100px;">Estado</th>
                                                <th style="width:180px;">Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse ($catalog['items'] as $item)
                                                <tr>
                                                    <td><code>{{ $item->code }}</code></td>
                                                    <td>{{ $item->name }}</td>
                                                    @if ($catalog['hasGroup'])
                                                        <td>
                                                            @if ($item->group)
                                                                <span class="status-pill status-pill--muted">{{ $item->group->name }}</span>
                                                            @else
                                                                —
                                                            @endif
                                                        </td>
                                                    @endif
                                                    <td>{{ $item->sort_order ?? 0 }}</td>
                                                    <td>
                                                        <span class="status-pill {{ $item->is_active ? 'status-pill--success' : 'status-pill--muted' }}">
                                                            {{ $item->is_active ? 'Activo' : 'Inactivo' }}
                                                        </span>
                                                    </td>
                                                    <td class="table-actions">
                                                        <div class="cursos-catalogo-page__row-actions">
                                                            <button
                                                                type="button"
                                                                class="cursos-catalogo-page__icon-btn btn-ficha-catalog-edit"
                                                                title="Editar"
                                                                aria-label="Editar"
                                                                data-label="{{ $catalog['label'] }}"
                                                                data-code="{{ $item->code }}"
                                                                data-name="{{ $item->name }}"
                                                                data-active="{{ $item->is_active ? '1' : '0' }}"
                                                                data-sort="{{ $item->sort_order ?? 0 }}"
                                                                data-group="{{ $item->commercial_client_group_id ?? '' }}"
                                                                data-has-group="{{ $catalog['hasGroup'] ? '1' : '0' }}"
                                                                data-code-label="{{ $catalog['columnLabels']['code'] }}"
                                                                data-name-label="{{ $catalog['columnLabels']['name'] }}"
                                                                data-update-url="{{ route('gestion-humana.ficha-empleados.catalogs.update', ['type' => $catalog['key'], 'item' => $item->id]) }}"
                                                            >
                                                                <x-lucide-pencil width="16" height="16" aria-hidden="true" />
                                                            </button>

                                                            <form
                                                                method="POST"
                                                                action="{{ route('gestion-humana.ficha-empleados.catalogs.destroy', ['type' => $catalog['key'], 'item' => $item->id]) }}"
                                                                class="cursos-catalogo-page__delete-form"
                                                                onsubmit="return confirm('¿Eliminar este registro del catálogo?')"
                                                            >
                                                                @csrf
                                                                @method('DELETE')
                                                                <button
                                                                    type="submit"
                                                                    class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--danger"
                                                                    title="Eliminar"
                                                                    aria-label="Eliminar"
                                                                >
                                                                    <x-lucide-trash-2 width="16" height="16" aria-hidden="true" />
                                                                </button>
                                                            </form>
                                                        </div>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr>
                                                    <td colspan="{{ $catalog['hasGroup'] ? 6 : 5 }}" class="text-muted">Sin registros en este catálogo.</td>
                                                </tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </section>
                @endforeach
            </div>
            @endif
        </div>
    </div>

    @if ($canManage)
    <div id="ficha-catalog-modal" class="ficha-empleados-catalogs-page__modal" hidden>
        <div class="ficha-empleados-catalogs-page__modal-backdrop" data-catalog-modal-close></div>
        <div
            class="panel ficha-empleados-catalogs-page__modal-card"
            role="dialog"
            aria-modal="true"
            aria-labelledby="ficha-catalog-modal-title"
        >
            <div class="ficha-empleados-catalogs-page__modal-header">
                <div class="ficha-empleados-catalogs-page__modal-heading">
                    <span class="ficha-empleados-catalogs-page__modal-heading-icon" aria-hidden="true">
                        <x-lucide-pencil width="20" height="20" />
                    </span>
                    <div>
                        <h3 class="ficha-empleados-catalogs-page__modal-title" id="ficha-catalog-modal-title">Editar catálogo</h3>
                        <p class="ficha-empleados-catalogs-page__modal-lead">
                            Actualice código, nombre, orden y si el valor permanece activo en los formularios.
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    class="ficha-empleados-catalogs-page__modal-close"
                    data-catalog-modal-close
                    title="Cerrar"
                    aria-label="Cerrar"
                >
                    <x-lucide-x width="18" height="18" aria-hidden="true" />
                </button>
            </div>
            <form method="POST" id="ficha-catalog-edit-form" class="ficha-empleados-catalogs-page__modal-body">
                @csrf
                @method('PATCH')
                <div class="ficha-empleados-catalogs-page__modal-fields">
                    <div class="form-field">
                        <label class="form-label" for="ficha-catalog-edit-code"><span id="ficha-modal-code-label">Código</span></label>
                        <input id="ficha-catalog-edit-code" name="code" type="text" class="form-input" maxlength="50" required>
                    </div>
                    <div class="form-field">
                        <label class="form-label" for="ficha-catalog-edit-name"><span id="ficha-modal-name-label">Nombre</span></label>
                        <input id="ficha-catalog-edit-name" name="name" type="text" class="form-input" maxlength="255" required>
                    </div>
                    <div class="ficha-empleados-catalogs-page__modal-meta">
                        <div class="form-field">
                            <label class="form-label" for="ficha-catalog-edit-sort">Orden</label>
                            <input id="ficha-catalog-edit-sort" name="sort_order" type="number" min="0" max="9999" class="form-input">
                        </div>
                        {{-- Grupo: solo visible cuando el catálogo es Centro de trabajo. --}}
                        <div class="form-field" id="ficha-catalog-edit-group-wrap" hidden>
                            <label class="form-label" for="ficha-catalog-edit-group">Grupo</label>
                            @php
                                $editGroupOptions = collect($catalogs)->firstWhere('hasGroup', true)['groupOptions'] ?? [];
                            @endphp
                            <x-searchable-select
                                id="ficha-catalog-edit-group"
                                name="commercial_client_group_id"
                                :options="$editGroupOptions"
                                placeholder="Sin grupo"
                                searchPlaceholder="Buscar grupo…"
                            />
                        </div>
                        <label class="ficha-empleados-catalogs-page__modal-active" for="ficha-catalog-edit-active">
                            <input type="checkbox" id="ficha-catalog-edit-active" name="is_active" value="1" class="form-check">
                            <span>
                                <span class="ficha-empleados-catalogs-page__modal-active-title">Activo en formularios</span>
                                <span class="ficha-empleados-catalogs-page__modal-active-text">Si está inactivo no aparece en los selectores.</span>
                            </span>
                        </label>
                    </div>
                </div>
                <div class="ficha-empleados-catalogs-page__modal-actions">
                    <button
                        type="button"
                        class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                        data-catalog-modal-close
                        title="Cancelar"
                        aria-label="Cancelar"
                    >
                        <x-lucide-x width="18" height="18" aria-hidden="true" />
                    </button>
                    <button
                        type="submit"
                        class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary"
                        title="Guardar cambios"
                        aria-label="Guardar cambios"
                    >
                        <x-lucide-save width="18" height="18" aria-hidden="true" />
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var selectorScreen = document.getElementById('ficha-catalog-selector-screen');
            var manageScreen = document.getElementById('ficha-catalog-management-screen');
            var modal = document.getElementById('ficha-catalog-modal');
            var editForm = document.getElementById('ficha-catalog-edit-form');

            // Con solo el permiso de apertura de colas no hay catálogos que operar.
            if (!selectorScreen || !manageScreen || !modal || !editForm) {
                return;
            }

            var modalTitle = document.getElementById('ficha-catalog-modal-title');
            var editCode = document.getElementById('ficha-catalog-edit-code');
            var editName = document.getElementById('ficha-catalog-edit-name');
            var editSort = document.getElementById('ficha-catalog-edit-sort');
            var editActive = document.getElementById('ficha-catalog-edit-active');
            var editGroupWrap = document.getElementById('ficha-catalog-edit-group-wrap');
            var editGroup = document.getElementById('ficha-catalog-edit-group');

            function catalogQueryKey() {
                var fromQuery = new URLSearchParams(window.location.search).get('catalog');
                if (fromQuery) {
                    return fromQuery;
                }

                var hash = window.location.hash.replace('#', '');
                if (hash.indexOf('section-') === 0) {
                    return hash.replace('section-', '');
                }

                return null;
            }

            function setCatalogQuery(key) {
                var url = new URL(window.location.href);
                if (key) {
                    url.searchParams.set('catalog', key);
                } else {
                    url.searchParams.delete('catalog');
                }
                url.hash = '';
                window.history.replaceState({}, '', url.toString());
            }

            function showSection(key) {
                selectorScreen.hidden = true;
                manageScreen.hidden = false;
                document.querySelectorAll('.ficha-empleados-catalogs-page__section').forEach(function (section) {
                    section.hidden = section.id !== 'section-' + key;
                });
                setCatalogQuery(key);
                window.scrollTo(0, 0);
            }

            function showSelector() {
                selectorScreen.hidden = false;
                manageScreen.hidden = true;
                setCatalogQuery(null);
            }

            function openModal() {
                modal.hidden = false;
            }

            function closeModal() {
                modal.hidden = true;
            }

            // Asigna el valor al searchable-select (su estado vive en Alpine, no en el DOM).
            function setSearchableValue(inputId, value) {
                var input = document.getElementById(inputId);
                if (!input || !window.Alpine) {
                    return;
                }

                var wrap = input.closest('.searchable-select-wrap');
                var data = wrap ? window.Alpine.$data(wrap) : null;
                if (data) {
                    data.value = value === null || value === undefined ? '' : String(value);
                }
            }

            document.querySelectorAll('[data-catalog-key]').forEach(function (button) {
                button.addEventListener('click', function () {
                    showSection(button.getAttribute('data-catalog-key'));
                });
            });

            document.querySelectorAll('[data-catalog-back]').forEach(function (button) {
                button.addEventListener('click', showSelector);
            });

            document.querySelectorAll('[data-catalog-modal-close]').forEach(function (button) {
                button.addEventListener('click', closeModal);
            });

            document.querySelectorAll('.btn-ficha-catalog-edit').forEach(function (button) {
                button.addEventListener('click', function () {
                    modalTitle.textContent = 'Editar: ' + button.getAttribute('data-label');
                    editCode.value = button.getAttribute('data-code') || '';
                    editName.value = button.getAttribute('data-name') || '';
                    editSort.value = button.getAttribute('data-sort') || '0';
                    editActive.checked = button.getAttribute('data-active') === '1';

                    // El grupo solo aplica y se muestra en el catálogo de centros de trabajo.
                    var hasGroup = button.getAttribute('data-has-group') === '1';
                    if (editGroupWrap) {
                        editGroupWrap.hidden = !hasGroup;
                    }
                    if (editGroup) {
                        setSearchableValue('ficha-catalog-edit-group', hasGroup ? (button.getAttribute('data-group') || '') : '');
                    }

                    editForm.action = button.getAttribute('data-update-url') || '';
                    var codeLabel = document.getElementById('ficha-modal-code-label');
                    var nameLabel = document.getElementById('ficha-modal-name-label');
                    if (codeLabel) { codeLabel.textContent = button.getAttribute('data-code-label') || 'Código'; }
                    if (nameLabel) { nameLabel.textContent = button.getAttribute('data-name-label') || 'Nombre'; }
                    openModal();
                    editName.focus();
                });
            });

            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') {
                    closeModal();
                }
            });

            var openCatalog = catalogQueryKey();
            if (openCatalog && document.getElementById('section-' + openCatalog)) {
                showSection(openCatalog);
            }
        });
    </script>
</x-app-layout>
