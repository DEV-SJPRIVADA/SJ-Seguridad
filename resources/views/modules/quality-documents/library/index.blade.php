<x-app-layout>
    <x-slot name="header">
        @include('modules.quality-documents.partials.subnav', ['subTabs' => $subTabs])
    </x-slot>

    <div class="page-section calidad-documentos-page calidad-documentos-page--library req-manage-page">
        <div class="app-container">
            <div class="panel">
                <div class="panel__header panel__header--compact">
                    <div class="calidad-documentos-page__header-row">
                        <div>
                            <h3 class="panel-title">Documentos y Registros en Listados Maestros Calidad</h3>
                            <p class="panel-text calidad-documentos-page__subtitle">
                                Documentos de Calidad disponibles para el área {{ config("access.areas.{$module}") }}.
                            </p>
                        </div>
                    </div>
                </div>

                <div class="panel__body req-manage-shell">
                    @include('modules.quality-documents.partials.filters', [
                        'filterContext' => 'library',
                        'filterCatalogs' => $filterCatalogs,
                        'filters' => $filters,
                        'hasActiveFilters' => $hasActiveFilters,
                    ])

                    {{-- Toolbar sobre la tabla: conteo del filtro y export Excel de lo filtrado. --}}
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
                                No hay documentos activos asignados a esta área.
                            @endif
                        </p>
                    @else
                        <div class="data-table-wrap req-manage-shell__table">
                            <table class="supply-table js-datatable" data-dt-responsive="false" data-dt-compact="true" data-dt-body-scroll="true">
                                <thead>
                                    <tr>
                                        <th>Código</th>
                                        <th>Título</th>
                                        <th>Proceso</th>
                                        <th>Tipo documento</th>
                                        <th>Origen</th>
                                        <th>Estado doc.</th>
                                        <th>Versión</th>
                                        <th>Recurso</th>
                                        <th>Actualizado</th>
                                        <th>Publicado</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($documents as $document)
                                        <tr>
                                            <td><strong>{{ $document->code ?? '—' }}</strong></td>
                                            <td>
                                                {{ $document->title }}
                                                @if ($document->description)
                                                    <p class="text-small text-muted block-spaced-sm">{{ $document->description }}</p>
                                                @endif
                                            </td>
                                            <td>{{ $document->processLabel() ?? '—' }}</td>
                                            <td>{{ $document->documentTypeLabel() ?? '—' }}</td>
                                            <td>{{ $document->originLabel() ?? '—' }}</td>
                                            <td>
                                                @if ($document->document_status)
                                                    <span class="status-pill status-pill--info">{{ $document->documentStatusLabel() }}</span>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                            <td>{{ $document->current_version ?? '—' }}</td>
                                            <td>{{ $document->isFile() ? 'Archivo' : 'Enlace' }}</td>
                                            <td><x-date-table :value="$document->last_updated_at" /></td>
                                            <td><x-date-table :value="$document->created_at" /></td>
                                            <td>
                                                @if ($document->isFile())
                                                    <a href="{{ route('quality-documents.library.download', ['module' => $module, 'qualityDocument' => $document->id]) }}" class="btn btn--secondary btn--sm">
                                                        Descargar
                                                    </a>
                                                @else
                                                    <a href="{{ route('quality-documents.library.open', ['module' => $module, 'qualityDocument' => $document->id]) }}" class="btn btn--info btn--sm" target="_blank" rel="noopener noreferrer">
                                                        Abrir enlace
                                                    </a>
                                                @endif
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
