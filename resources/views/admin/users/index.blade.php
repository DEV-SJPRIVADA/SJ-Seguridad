<x-app-layout>
    <div class="page-section admin-users-page">
        <div class="app-container page-stack admin-users-page__stack">
            <div class="panel users-panel">
                <div class="users-grid">
                    <aside class="users-sidebar">
                        <div class="panel__header">
                            {{-- KPIs compactos encima del listado --}}
                            <div class="users-kpi-stack users-kpi-stack--sidebar" aria-label="Resumen de usuarios">
                                <div class="card kpi-card">
                                    <p class="kpi-card__label text-muted">Total</p>
                                    <p class="kpi-card__value">{{ $stats['total'] }}</p>
                                </div>
                                <div class="card card--success kpi-card">
                                    <p class="kpi-card__label kpi-card__label--success">Activos</p>
                                    <p class="kpi-card__value kpi-card__value--success">{{ $stats['active'] }}</p>
                                </div>
                                <div class="card card--danger kpi-card">
                                    <p class="kpi-card__label kpi-card__label--danger">Bloqueados</p>
                                    <p class="kpi-card__value kpi-card__value--danger">{{ $stats['inactive'] }}</p>
                                </div>
                            </div>
                            <div class="users-list-header">
                                <p class="text-caption">Lista de usuarios</p>
                                <p class="panel-text">{{ $users->total() }} registros encontrados</p>
                            </div>
                            <form method="GET" action="{{ route('admin.users.index') }}" class="users-list-toolbar block-spaced-sm">
                                <div class="search-bar users-list-toolbar__search">
                                    <input
                                        type="text"
                                        name="q"
                                        value="{{ $filters['q'] ?? '' }}"
                                        placeholder="Buscar por nombre, cédula o correo"
                                        class="form-input"
                                        aria-label="Buscar usuarios"
                                    >
                                    <button
                                        type="submit"
                                        class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary"
                                        title="Filtrar"
                                        aria-label="Filtrar"
                                    >
                                        <x-lucide-search width="18" height="18" aria-hidden="true" />
                                    </button>
                                    <a
                                        href="{{ route('admin.users.index') }}"
                                        class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                        title="Limpiar filtros"
                                        aria-label="Limpiar filtros"
                                    >
                                        <x-lucide-x width="18" height="18" aria-hidden="true" />
                                    </a>
                                </div>
                                <div class="users-filter-actions">
                                    <label class="users-filter-toggle">
                                        <input
                                            type="checkbox"
                                            name="include_inactive"
                                            value="1"
                                            @checked($filters['include_inactive'] ?? false)
                                            onchange="this.form.submit()"
                                        >
                                        <span>Mostrar usuarios inactivos</span>
                                    </label>
                                    {{-- Acciones chrome: Editar (si hay selección) + Nuevo --}}
                                    <div class="users-filter-actions__icons" role="group" aria-label="Acciones de usuario">
                                        @if ($selectedUser)
                                            <a
                                                href="{{ route('admin.users.edit', $selectedUser) }}"
                                                class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                                aria-label="Editar usuario"
                                                title="Editar usuario"
                                            >
                                                <x-lucide-pencil width="18" height="18" aria-hidden="true" />
                                            </a>
                                        @else
                                            <span
                                                class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost users-filter-actions__icon--disabled"
                                                aria-disabled="true"
                                                title="Seleccione un usuario para editar"
                                                aria-label="Editar usuario (seleccione uno en la lista)"
                                            >
                                                <x-lucide-pencil width="18" height="18" aria-hidden="true" />
                                            </span>
                                        @endif
                                        <a
                                            href="{{ route('admin.users.create') }}"
                                            class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary"
                                            aria-label="Nuevo usuario"
                                            title="Nuevo usuario"
                                        >
                                            <x-lucide-plus width="18" height="18" aria-hidden="true" />
                                        </a>
                                    </div>
                                </div>
                            </form>
                        </div>

                        <div class="users-list">
                            @forelse ($users as $user)
                                <a
                                    id="user-list-item-{{ $user->id }}"
                                    href="{{ route('admin.users.index', array_filter([
                                        'q' => $filters['q'] ?? null,
                                        'include_inactive' => ($filters['include_inactive'] ?? false) ? '1' : null,
                                        'selected' => $user->id,
                                        'page' => $users->currentPage(),
                                    ])) }}"
                                    class="users-list-item {{ $selectedUser?->id === $user->id ? 'users-list-item--active' : '' }}"
                                    data-edit-url="{{ route('admin.users.edit', $user) }}"
                                    title="Clic para ver el resumen · doble clic para editar el usuario"
                                >
                                    <div class="users-list-item__top">
                                        <div>
                                            <p class="users-list-item__title">{{ $user->name }}</p>
                                            <p class="users-list-item__meta">{{ $user->email }}</p>
                                            <p class="users-list-item__meta">{{ $user->roles->pluck('name')->implode(', ') ?: 'Sin rol asignado' }}</p>
                                        </div>

                                        <span class="status-dot {{ $user->is_active ? 'status-dot--success' : 'status-dot--danger' }}"></span>
                                    </div>

                                    <p class="users-list-item__meta">
                                        {{ $user->areaLabel() ?: 'Sin área base asignada' }}
                                    </p>

                                    @if ($user->must_change_password)
                                        <span class="status-pill status-pill--warning block-spaced">Cambio pendiente</span>
                                    @endif
                                </a>
                            @empty
                                <div class="panel__body text-small text-muted">
                                    No hay usuarios para mostrar con el filtro actual.
                                </div>
                            @endforelse
                        </div>
                    </aside>

                    <section class="users-content">
                        @if ($selectedUser)
                            @php
                                $sections = $permissionForm['sections'] ?? [];
                                $permissionLabels = collect($sections['assigned_area']['permissions'] ?? [])
                                    ->merge(collect($sections['global']['groups'] ?? [])->flatMap(fn (array $group) => $group['permissions'] ?? []))
                                    ->merge(collect($sections['other_areas']['areas'] ?? [])->flatMap(fn (array $area) => $area['permissions'] ?? []))
                                    ->keyBy('name');

                                $assignedPermissionLabels = $selectedUser->permissions
                                    ->pluck('name')
                                    ->map(fn (string $name) => $permissionLabels->get($name, ['label' => $name])['label'])
                                    ->sort()
                                    ->values();
                            @endphp

                            <div class="users-content__header">
                                <div class="panel__header">
                                    <div class="action-row">
                                        <div>
                                            <p class="text-caption">Resumen del usuario</p>
                                            <h3 class="page-title page-title--sm title-spaced">{{ $selectedUser->name }}</h3>
                                            <p class="page-subtitle">{{ $selectedUser->email }}</p>
                                            @if ($selectedUser->document_number)
                                                <p class="page-subtitle">Cédula: {{ $selectedUser->document_number }}</p>
                                            @endif
                                        </div>

                                        <div class="form-actions__group">
                                            <span class="status-pill {{ $selectedUser->is_active ? 'status-pill--success' : 'status-pill--danger' }}">
                                                {{ $selectedUser->is_active ? 'Activo' : 'Bloqueado' }}
                                            </span>
                                            <span class="status-pill status-pill--muted">
                                                {{ $selectedUser->roles->pluck('name')->implode(', ') ?: 'Sin rol' }}
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="users-content__body">
                                <div class="panel__body split-grid">
                                    <div class="section-stack">
                                        <div class="card card--muted">
                                            <h4 class="panel-title">Ficha operativa</h4>
                                            <div class="detail-grid block-spaced">
                                                <div class="card">
                                                    <p class="text-caption">Cédula</p>
                                                    <p class="text-small text-small--strong block-spaced-sm">{{ $selectedUser->document_number ?: 'Sin cédula registrada' }}</p>
                                                </div>
                                                <div class="card">
                                                    <p class="text-caption">Área base</p>
                                                    <p class="text-small text-small--strong block-spaced-sm">{{ $selectedUser->areaLabel() ?: 'Sin área asignada' }}</p>
                                                </div>
                                                <div class="card">
                                                    <p class="text-caption">Último acceso</p>
                                                    <p class="text-small text-small--strong block-spaced-sm"><x-date-table :value="$selectedUser->last_login_at" datetime empty="Sin acceso registrado" /></p>
                                                </div>
                                                <div class="card">
                                                    <p class="text-caption">Creado por</p>
                                                    <p class="text-small text-small--strong block-spaced-sm">{{ $selectedUser->creator?->name ?? 'Seeder / sistema' }}</p>
                                                </div>
                                                <div class="card">
                                                    <p class="text-caption">Cambio de contraseña</p>
                                                    <p class="text-small text-small--strong block-spaced-sm">{{ $selectedUser->must_change_password ? 'Pendiente al siguiente ingreso' : 'No requerido' }}</p>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="card card--muted">
                                            <h4 class="panel-title">Permisos asignados</h4>
                                            @if (! empty($accessSummary['notes'] ?? []))
                                                <div class="user-access-notes block-spaced-sm">
                                                    @foreach ($accessSummary['notes'] as $note)
                                                        <p class="text-small text-muted" style="margin: 0 0 0.35rem;">{{ $note }}</p>
                                                    @endforeach
                                                </div>
                                            @endif
                                            @if ($assignedPermissionLabels->isNotEmpty())
                                                <ul class="user-permission-tags">
                                                    @foreach ($assignedPermissionLabels as $label)
                                                        <li class="user-permission-tag">{{ $label }}</li>
                                                    @endforeach
                                                </ul>
                                            @else
                                                <p class="text-small text-muted block-spaced-sm">Este usuario no tiene permisos adicionales asignados.</p>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="section-stack">
                                        <div class="card card--info">
                                            <h4 class="panel-title">Área base</h4>
                                            <p class="text-small text-small--info block-spaced-sm">{{ $selectedUser->areaLabel() ?: 'Sin área asignada' }}</p>
                                        </div>

                                        <div class="card card--warning">
                                            <h4 class="panel-title warning-text">Acción rápida</h4>
                                            <p class="text-small block-spaced warning-text">
                                                Desde la edición puedes ajustar rol, área base, activación y toda la matriz detallada de permisos del usuario.
                                            </p>
                                            <a href="{{ route('admin.users.edit', $selectedUser) }}" class="btn btn--info">
                                                Abrir formulario de edición
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @else
                            <div class="panel__body text-small text-muted">
                                No hay usuarios disponibles para administrar.
                            </div>
                        @endif
                    </section>
                </div>

                @if ($users->hasPages())
                    <div class="panel__body panel__body--compact panel-divider-top users-panel__pagination pagination-wrap">
                        {{ $users->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const list = document.querySelector('.users-list');
                if (! list) {
                    return;
                }

                const storageKey = 'admin-users-list-scroll';
                const savedScroll = sessionStorage.getItem(storageKey);

                if (savedScroll !== null) {
                    list.scrollTop = Number.parseInt(savedScroll, 10) || 0;
                    sessionStorage.removeItem(storageKey);
                }

                // Temporizador para distinguir clic simple (seleccionar) de doble clic (editar).
                let clickTimer = null;

                list.querySelectorAll('a.users-list-item').forEach((link) => {
                    // Un clic simple selecciona el usuario (resumen); doble clic abre la edición.
                    link.addEventListener('click', (event) => {
                        event.preventDefault();
                        sessionStorage.setItem(storageKey, String(list.scrollTop));

                        // Segundo clic del doble clic: cancela la selección y va a editar.
                        if (event.detail >= 2) {
                            clearTimeout(clickTimer);
                            clickTimer = null;
                            if (link.dataset.editUrl) {
                                window.location.href = link.dataset.editUrl;
                            }

                            return;
                        }

                        clearTimeout(clickTimer);
                        clickTimer = setTimeout(() => {
                            window.location.href = link.href;
                        }, 300);
                    });
                });
            });
        </script>
    @endpush
</x-app-layout>
