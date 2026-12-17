<x-app-layout>
    <x-slot name="header">
        @include('modules.quality-documents.partials.subnav', ['subTabs' => $subTabs])
    </x-slot>

    <div class="page-section calidad-documentos-page calidad-documentos-page--admin req-manage-page">
        <div class="app-container">
            @if (session('success'))
                <div class="alert alert--success" role="alert">{{ session('success') }}</div>
            @endif

            <div class="panel">
                <div class="panel__header panel__header--compact">
                    <div class="calidad-documentos-page__header-row">
                        <div>
                            <h3 class="panel-title">Listado Maestro de Documentos y Registros - Diciembre del 2026 - Versión 12.0</h3>
                            <p class="panel-text calidad-documentos-page__subtitle">
                                Publica archivos o enlaces y define áreas o usuarios que pueden consultarlos.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="panel__body req-manage-shell">
                    @include('modules.quality-documents.partials.filters', [
                        'filterContext' => 'admin',
                        'filterCatalogs' => $filterCatalogs,
                        'filters' => $filters,
                        'hasActiveFilters' => $hasActiveFilters,
                    ])

                    {{-- Toolbar: conteo del filtro + acciones icon-only (export Excel de lo filtrado y alta de documento). --}}
                    <div class="calidad-documentos-toolbar">
                        <p class="req-manage-filters__meta">
                            <strong>{{ number_format($documents->count()) }}</strong>
                            {{ $documents->count() === 1 ? 'documento' : 'documentos' }}
                            @if ($hasActiveFilters)
                                · Filtro aplicado
                            @endif
                        </p>

                        <div class="calidad-documentos-toolbar__actions">
                            <x-export-excel
                                route="{{ $exportUrl }}"
                                label=""
                                class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                title="Exportar Excel de los documentos filtrados"
                                aria-label="Exportar Excel de los documentos filtrados"
                            />
                            {{-- Alta de documento: icono + a la derecha del export. --}}
                            <a
                                href="{{ route('quality-documents.admin.create', ['module' => $module]) }}"
                                class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary"
                                title="Nuevo documento"
                                aria-label="Nuevo documento"
                            >
                                <x-lucide-plus width="18" height="18" aria-hidden="true" />
                            </a>
                        </div>
                    </div>

                    @if ($documents->isEmpty())
                        <p class="panel-text text-muted calidad-documentos-empty">
                            @if ($hasActiveFilters)
                                No hay documentos que coincidan con los filtros seleccionados.
                            @else
                                No hay documentos registrados.
                            @endif
                        </p>
                    @else
                        <div class="data-table-wrap req-manage-shell__table quality-documents-admin-table-wrap">
                            <table class="supply-table js-datatable quality-documents-admin-table" data-dt-responsive="false" data-dt-compact="true" data-dt-body-scroll="true">
                                <thead>
                                    <tr>
                                        <th class="quality-documents-admin-table__col-code">Código</th>
                                        <th class="quality-documents-admin-table__col-title">Nombre</th>
                                        <th>Proceso</th>
                                        <th>Tipo</th>
                                        <th>Origen</th>
                                        <th>Estado doc.</th>
                                        <th>Estado act.</th>
                                        <th>Almacenamiento</th>
                                        <th>Versión</th>
                                        <th>Últ. actualización</th>
                                        <th>Áreas con acceso</th>
                                        <th>Activo</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($documents as $document)
                                        <tr>
                                            <td class="quality-documents-admin-table__col-code"><strong>{{ $document->code ?? '—' }}</strong></td>
                                            <td class="quality-documents-admin-table__col-title">
                                                {{ $document->title }}
                                                @if ($document->original_name)
                                                    <p class="text-small text-muted block-spaced-sm">{{ $document->original_name }}</p>
                                                @endif
                                            </td>
                                            <td>{{ $document->processLabel() ?? '—' }}</td>
                                            <td>{{ $document->documentTypeLabel() ?? '—' }}</td>
                                            <td>{{ $document->originLabel() ?? '—' }}</td>
                                            <td>{{ $document->documentStatusLabel() ?? '—' }}</td>
                                            <td>{{ $document->activityStatusLabel() ?? '—' }}</td>
                                            <td>{{ $document->storageTypeLabel() ?? '—' }}</td>
                                            <td>{{ $document->current_version ?? '—' }}</td>
                                            <td><x-date-table :value="$document->last_updated_at" /></td>
                                            <td>
                                                @forelse ($document->areas as $area)
                                                    <span class="status-pill status-pill--info">{{ config("access.areas.{$area->area_key}") }}</span>
                                                @empty
                                                    <span class="text-muted">—</span>
                                                @endforelse
                                            </td>
                                            <td>
                                                <span class="status-pill {{ $document->is_active ? 'status-pill--success' : 'status-pill--warning' }}">
                                                    {{ $document->is_active ? 'Activo' : 'Inactivo' }}
                                                </span>
                                            </td>
                                            <td class="table-actions">
                                                {{-- Acciones de fila icon-only: editar, activar/inactivar y eliminar. --}}
                                                <div class="calidad-documentos-admin-table__actions">
                                                    <a
                                                        href="{{ route('quality-documents.admin.edit', ['module' => $module, 'qualityDocument' => $document->id]) }}"
                                                        class="cursos-catalogo-page__icon-btn"
                                                        title="Editar"
                                                        aria-label="Editar"
                                                    >
                                                        <x-lucide-pencil width="16" height="16" aria-hidden="true" />
                                                    </a>
                                                    <form action="{{ route('quality-documents.admin.toggle', ['module' => $module, 'qualityDocument' => $document->id]) }}" method="POST" class="cursos-catalogo-page__delete-form">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button
                                                            type="submit"
                                                            class="cursos-catalogo-page__icon-btn {{ $document->is_active ? 'cursos-catalogo-page__icon-btn--danger' : 'cursos-catalogo-page__icon-btn--success' }}"
                                                            title="{{ $document->is_active ? 'Inactivar' : 'Activar' }}"
                                                            aria-label="{{ $document->is_active ? 'Inactivar' : 'Activar' }}"
                                                        >
                                                            @if ($document->is_active)
                                                                <x-lucide-power-off width="16" height="16" aria-hidden="true" />
                                                            @else
                                                                <x-lucide-power width="16" height="16" aria-hidden="true" />
                                                            @endif
                                                        </button>
                                                    </form>
                                                    <form action="{{ route('quality-documents.admin.destroy', ['module' => $module, 'qualityDocument' => $document->id]) }}" method="POST" class="cursos-catalogo-page__delete-form" onsubmit="return confirm('¿Eliminar este documento?');">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="cursos-catalogo-page__icon-btn cursos-catalogo-page__icon-btn--danger" title="Eliminar" aria-label="Eliminar">
                                                            <x-lucide-trash-2 width="16" height="16" aria-hidden="true" />
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
