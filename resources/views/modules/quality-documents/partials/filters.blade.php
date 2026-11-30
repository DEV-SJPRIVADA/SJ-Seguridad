@php
    // Partial compartido por Biblioteca y Administrar: filtros GET de documentos de Calidad.
    // `$filterContext` = 'library' | 'admin'. En administración se agregan Área y Activo.
    $isAdmin = ($filterContext ?? 'library') === 'admin';

    // Catálogos del filtro: se normalizan a ['value' => ..., 'label' => ...] para el searchable-select.
    $toOptions = static function (array $catalog): array {
        $options = [];

        foreach ($catalog as $key => $label) {
            $options[] = ['value' => (string) $key, 'label' => $label];
        }

        return $options;
    };

    $processOptions = $toOptions($filterCatalogs['processes'] ?? []);
    $typeOptions = $toOptions($filterCatalogs['types'] ?? []);
    $originOptions = $toOptions($filterCatalogs['origins'] ?? []);
    $resourceOptions = $toOptions($filterCatalogs['resources'] ?? []);
    $documentStatusOptions = $toOptions($filterCatalogs['document_statuses'] ?? []);
    $activityStatusOptions = $toOptions($filterCatalogs['activity_statuses'] ?? []);
    $areaOptions = $isAdmin ? $toOptions($filterCatalogs['areas'] ?? []) : [];
    $activeOptions = $isAdmin ? $toOptions($filterCatalogs['active'] ?? []) : [];

    // Los ids llevan el contexto para no colisionar si ambas vistas se renderizan juntas en tests.
    $idPrefix = 'calidad-docs-'.($filterContext ?? 'library');
    $clearRoute = $isAdmin
        ? route('quality-documents.admin.index', ['module' => $module])
        : route('quality-documents.library.index', ['module' => $module]);
@endphp

{{-- Filtros GET: se aplican al enviar el formulario o al pulsar un botón de estado. --}}
<details class="req-manage-shell__filters req-manage-filters req-manage-filters__panel calidad-documentos-filters" @if ($hasActiveFilters) open @endif>
    <summary class="req-manage-filters__panel-toggle">
        <span>Filtros</span>
        @if ($hasActiveFilters)
            <span class="req-manage-filters__panel-badge">Activos</span>
        @endif
    </summary>

    <div class="req-manage-filters__panel-body">
        <form method="GET" id="{{ $idPrefix }}-filters-form" class="calidad-documentos-filters__form">
            {{-- Fila 1: búsqueda libre y selectores. Origen junto a Recurso; las fechas cierran la fila. --}}
            <div class="req-manage-filters__query-row calidad-documentos-filters__row">
                <div class="req-manage-filters__query-field req-manage-filters__query-field--search">
                    <label class="req-manage-filters__label" for="{{ $idPrefix }}-search">Buscar</label>
                    <input
                        id="{{ $idPrefix }}-search"
                        type="search"
                        name="q"
                        class="form-input"
                        value="{{ $filters['q'] }}"
                        placeholder="Código, título o versión"
                    >
                </div>

                @if ($isAdmin)
                    {{-- Solo administración: área con acceso al documento. --}}
                    <div class="req-manage-filters__query-field req-manage-filters__field--compact">
                        <label class="req-manage-filters__label" for="{{ $idPrefix }}-area">Área</label>
                        <x-searchable-select
                            :id="$idPrefix.'-area'"
                            name="area_key"
                            :options="$areaOptions"
                            :value="$filters['area_key'] ?? ''"
                            placeholder="Todas"
                            searchPlaceholder="Buscar área…"
                        />
                    </div>
                @endif

                <div class="req-manage-filters__query-field req-manage-filters__field--compact">
                    <label class="req-manage-filters__label" for="{{ $idPrefix }}-process">Proceso</label>
                    <x-searchable-select
                        :id="$idPrefix.'-process'"
                        name="process_key"
                        :options="$processOptions"
                        :value="$filters['process_key']"
                        placeholder="Todos"
                        searchPlaceholder="Buscar proceso…"
                    />
                </div>
                <div class="req-manage-filters__query-field req-manage-filters__field--compact">
                    <label class="req-manage-filters__label" for="{{ $idPrefix }}-type">Tipo</label>
                    <x-searchable-select
                        :id="$idPrefix.'-type'"
                        name="document_type"
                        :options="$typeOptions"
                        :value="$filters['document_type']"
                        placeholder="Todos"
                        searchPlaceholder="Buscar tipo…"
                    />
                </div>
                <div class="req-manage-filters__query-field req-manage-filters__field--compact">
                    <label class="req-manage-filters__label" for="{{ $idPrefix }}-resource">Recurso</label>
                    <x-searchable-select
                        :id="$idPrefix.'-resource'"
                        name="resource"
                        :options="$resourceOptions"
                        :value="$filters['resource']"
                        placeholder="Todos"
                        searchPlaceholder="Buscar recurso…"
                    />
                </div>
                <div class="req-manage-filters__query-field req-manage-filters__field--compact">
                    <label class="req-manage-filters__label" for="{{ $idPrefix }}-origin">Origen</label>
                    <x-searchable-select
                        :id="$idPrefix.'-origin'"
                        name="origin"
                        :options="$originOptions"
                        :value="$filters['origin']"
                        placeholder="Todos"
                        searchPlaceholder="Buscar origen…"
                    />
                </div>
                <div class="req-manage-filters__query-field req-manage-filters__field--date">
                    <label class="req-manage-filters__label" for="{{ $idPrefix }}-updated-from">Actualizado desde</label>
                    <input
                        id="{{ $idPrefix }}-updated-from"
                        type="date"
                        name="updated_from"
                        class="form-input"
                        value="{{ $filters['updated_from'] }}"
                    >
                </div>
                <div class="req-manage-filters__query-field req-manage-filters__field--date">
                    <label class="req-manage-filters__label" for="{{ $idPrefix }}-updated-to">Actualizado hasta</label>
                    <input
                        id="{{ $idPrefix }}-updated-to"
                        type="date"
                        name="updated_to"
                        class="form-input"
                        value="{{ $filters['updated_to'] }}"
                    >
                </div>
                {{-- Filtrar / limpiar al final de la fila; el Excel vive en el toolbar de la tabla. --}}
                <div class="calidad-documentos-filters__actions">
                    <button type="submit" class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary" title="Filtrar" aria-label="Filtrar">
                        <x-lucide-search width="18" height="18" aria-hidden="true" />
                    </button>
                    <a href="{{ $clearRoute }}" class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost" title="Limpiar filtros" aria-label="Limpiar filtros">
                        <x-lucide-x width="18" height="18" aria-hidden="true" />
                    </a>
                </div>
            </div>

            {{-- Fila 2: estados (y en administración, activo/inactivo) como botones; se aplican al elegirlos. --}}
            <div class="calidad-documentos-filters__row--states">
                <div class="calidad-documentos-filters__state-group">
                    <p class="req-manage-filters__status-label">Estado documento</p>
                    <div class="calidad-documentos-filters__pills">
                        <label class="calidad-documentos-filters__pill">
                            <input type="radio" name="document_status" value="" @checked($filters['document_status'] === '')>
                            <span class="req-manage-filters__pill">Todos</span>
                        </label>
                        @foreach ($documentStatusOptions as $option)
                            <label class="calidad-documentos-filters__pill">
                                <input type="radio" name="document_status" value="{{ $option['value'] }}" @checked($filters['document_status'] === $option['value'])>
                                <span class="req-manage-filters__pill">{{ $option['label'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="calidad-documentos-filters__state-group">
                    <p class="req-manage-filters__status-label">Estado actividad</p>
                    <div class="calidad-documentos-filters__pills">
                        <label class="calidad-documentos-filters__pill">
                            <input type="radio" name="activity_status" value="" @checked($filters['activity_status'] === '')>
                            <span class="req-manage-filters__pill">Todos</span>
                        </label>
                        @foreach ($activityStatusOptions as $option)
                            <label class="calidad-documentos-filters__pill">
                                <input type="radio" name="activity_status" value="{{ $option['value'] }}" @checked($filters['activity_status'] === $option['value'])>
                                <span class="req-manage-filters__pill">{{ $option['label'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>

                @if ($isAdmin)
                    {{-- Solo administración: visibilidad del registro (activo / inactivo). --}}
                    <div class="calidad-documentos-filters__state-group">
                        <p class="req-manage-filters__status-label">Publicación</p>
                        <div class="calidad-documentos-filters__pills">
                            <label class="calidad-documentos-filters__pill">
                                <input type="radio" name="is_active" value="" @checked(($filters['is_active'] ?? '') === '')>
                                <span class="req-manage-filters__pill">Todos</span>
                            </label>
                            @foreach ($activeOptions as $option)
                                <label class="calidad-documentos-filters__pill">
                                    <input type="radio" name="is_active" value="{{ $option['value'] }}" @checked(($filters['is_active'] ?? '') === $option['value'])>
                                    <span class="req-manage-filters__pill">{{ $option['label'] }}</span>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </form>
    </div>
</details>

@once
    @push('scripts')
        <script>
            // Los estados son botones (radio): al elegir uno se aplica el filtro de inmediato,
            // conservando los demás campos del formulario.
            document.addEventListener('DOMContentLoaded', () => {
                document.querySelectorAll('.calidad-documentos-filters__form').forEach((filterForm) => {
                    filterForm.querySelectorAll('.calidad-documentos-filters__pill input[type="radio"]').forEach((input) => {
                        input.addEventListener('change', () => {
                            filterForm.requestSubmit();
                        });
                    });
                });
            });
        </script>
    @endpush
@endonce
