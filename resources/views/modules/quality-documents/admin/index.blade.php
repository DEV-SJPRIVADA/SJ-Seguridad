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
                            <h3 class="panel-title">Administración de documentos</h3>
                            <p class="panel-text calidad-documentos-page__subtitle">
                                Publica archivos o enlaces y define áreas o usuarios que pueden consultarlos.
                            </p>
                        </div>
                        <div class="calidad-documentos-page__header-actions">
                            <a href="{{ route('quality-documents.admin.create', ['module' => $module]) }}" class="btn btn--primary">
                                Nuevo documento
                            </a>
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

                    {{-- Toolbar: conteo del filtro + export Excel de lo filtrado (mismo query string). --}}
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
                                                <a href="{{ route('quality-documents.admin.edit', ['module' => $module, 'qualityDocument' => $document->id]) }}" class="btn btn--secondary btn--sm">
                                                    Editar
                                                </a>
                                                <form action="{{ route('quality-documents.admin.toggle', ['module' => $module, 'qualityDocument' => $document->id]) }}" method="POST" style="display: inline;">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn btn--info btn--sm">
                                                        {{ $document->is_active ? 'Inactivar' : 'Activar' }}
                                                    </button>
                                                </form>
                                                <form action="{{ route('quality-documents.admin.destroy', ['module' => $module, 'qualityDocument' => $document->id]) }}" method="POST" style="display: inline;" onsubmit="return confirm('¿Eliminar este documento?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn--danger btn--sm">Eliminar</button>
                                                </form>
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
