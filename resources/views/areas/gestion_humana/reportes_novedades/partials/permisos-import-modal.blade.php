{{--
    Carga masiva de la hoja Permisos (MT-GH-04) desde Excel.

    Dos estados en el mismo modal:
    1) Subida del archivo (.xlsx) con la plantilla descargable.
    2) Confirmación de cruces: cuando alguna fila se cruza con Vacaciones,
       Incapacidades o Retiros, el lote queda en caché y aquí se aprueba.

    Variables:
    - $importTemplateUrl, $importUrl, $importConfirmUrl (string)
    - $importMaxRows (int), $importColumns (list<string>)
    - $show (bool)
    - $conflictRows (list<array>) y $importToken (string|null): los llena el controlador
      tras una carga con cruces detectados.
--}}
@php
    $show = (bool) ($show ?? false);
    $conflictRows = $conflictRows ?? session('permisos_import_conflicts', []);
    $importToken = $importToken ?? session('permisos_import_token');
    $hasConflicts = is_array($conflictRows) && $conflictRows !== [] && filled($importToken);
@endphp

<x-modal name="rn-permisos-import" maxWidth="lg" :show="$show" focusable>
    <div class="modal-card ficha-empleados-masivos-modal rn-novedad-modal rn-cruce-modal">
        <div class="ficha-empleados-masivos-modal__header rn-novedad-modal__header">
            <div class="ficha-empleados-masivos-modal__heading">
                <span class="ficha-empleados-masivos-modal__heading-icon rn-novedad-modal__icon{{ $hasConflicts ? ' rn-cruce-modal__icon' : '' }}" aria-hidden="true">
                    @if ($hasConflicts)
                        <x-lucide-triangle-alert width="18" height="18" aria-hidden="true" />
                    @else
                        <x-lucide-file-spreadsheet width="18" height="18" aria-hidden="true" />
                    @endif
                </span>
                <div>
                    <p class="rn-novedad-modal__eyebrow">Reportes de novedades</p>
                    <h3 class="ficha-empleados-masivos-modal__title">
                        {{ $hasConflicts ? 'Novedades que se cruzan' : 'Carga masiva de permisos' }}
                    </h3>
                    <p class="ficha-empleados-masivos-modal__lead">
                        @if ($hasConflicts)
                            {{ count($conflictRows) }} fila(s) del archivo se cruzan con novedades registradas en las mismas fechas.
                        @else
                            Solo agrega registros nuevos: no borra ni actualiza los existentes.
                        @endif
                    </p>
                </div>
            </div>
            <button
                type="button"
                class="ficha-empleados-masivos-modal__close"
                aria-label="Cerrar"
                x-on:click="$dispatch('close-modal', 'rn-permisos-import')"
            >
                <x-lucide-x width="18" height="18" aria-hidden="true" />
            </button>
        </div>

        @if ($hasConflicts)
            {{-- Paso 2: el usuario aprueba los cruces y el lote en caché se inserta. --}}
            <div class="rn-cruce-modal__body">
                <ul class="rn-cruce-modal__list">
                    @foreach ($conflictRows as $row)
                        @foreach (($row['conflicts'] ?? []) as $conflict)
                            <li class="rn-cruce-modal__item">
                                <span class="rn-cruce-modal__sheet">
                                    Fila {{ $row['row'] }} · {{ $row['employee_name'] ?: 'Sin nombre' }} · cédula {{ $row['document_number'] }}
                                </span>
                                <span class="rn-cruce-modal__detail">
                                    {{ $conflict['sheet_label'] }}: {{ $conflict['detail'] }}
                                </span>
                            </li>
                        @endforeach
                    @endforeach
                </ul>

                <p class="rn-cruce-modal__hint">
                    Revise con Gestión Humana y Nómina antes de continuar. Las filas aprobadas
                    quedarán marcadas como registradas con cruce en la auditoría.
                </p>

                <form id="rn-permisos-import-confirm" method="POST" action="{{ $importConfirmUrl }}" data-rn-import-confirm-form>
                    @csrf
                    <input type="hidden" name="token" value="{{ $importToken }}">

                    <label class="rn-cruce-modal__ack" for="rn-permisos-import-ack">
                        <input
                            type="checkbox"
                            id="rn-permisos-import-ack"
                            class="rn-cruce-modal__check"
                            name="novedad_conflict_ack"
                            value="1"
                            required
                            data-rn-import-ack
                        >
                        <span>Registro las novedades de todos modos pese a los cruces</span>
                    </label>
                </form>
            </div>

            <div class="ficha-empleados-masivos-modal__footer rn-novedad-modal__footer">
                <button type="button" class="btn btn--ghost" x-on:click="$dispatch('close-modal', 'rn-permisos-import')">
                    <x-lucide-x width="16" height="16" aria-hidden="true" />
                    Cancelar carga
                </button>
                <button type="submit" form="rn-permisos-import-confirm" class="btn btn--primary" data-rn-import-confirm-submit disabled>
                    <x-lucide-save width="16" height="16" aria-hidden="true" />
                    Confirmar y cargar
                </button>
            </div>
        @else
            <div class="rn-cruce-modal__body">
                <p class="ficha-empleados-masivos-modal__card-note">
                    Columnas: {{ implode(', ', $importColumns) }}.
                    La <strong>cédula</strong>, la <strong>novedad</strong> y la <strong>fecha inicio</strong> son obligatorias.
                    Un registro que ya exista con la misma cédula, fecha inicio y novedad se omite y se reporta.
                    Máximo {{ number_format($importMaxRows) }} filas por archivo.
                </p>

                @if ($errors->has('import_file'))
                    <div class="alert alert--danger">{{ $errors->first('import_file') }}</div>
                @endif

                @if ($errors->has('token'))
                    <div class="alert alert--danger">{{ $errors->first('token') }}</div>
                @endif

                <form
                    method="POST"
                    action="{{ $importUrl }}"
                    enctype="multipart/form-data"
                    class="ficha-empleados-masivos-modal__import-form"
                    data-rn-import-form
                >
                    @csrf

                    <input
                        type="file"
                        id="rn-permisos-import-file"
                        name="import_file"
                        accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
                        class="ficha-empleados-masivos-modal__file-input"
                        required
                        hidden
                        data-rn-import-file
                    >

                    <div class="formacion-import-modal__toolbar">
                        <a
                            href="{{ $importTemplateUrl }}"
                            class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                            title="Descargar plantilla vacía"
                            aria-label="Descargar plantilla vacía"
                        >
                            <x-selfhst-microsoft-excel-2013 width="18" height="18" aria-hidden="true" />
                        </a>
                        <span class="ficha-empleados-masivos-modal__file-name formacion-import-modal__file-name" data-rn-import-name>Sin archivo seleccionado</span>
                        <div class="ficha-empleados-masivos-modal__import-actions formacion-import-modal__actions">
                            <label
                                for="rn-permisos-import-file"
                                class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                title="Elegir archivo"
                                aria-label="Elegir archivo"
                            >
                                <x-lucide-file-up width="18" height="18" aria-hidden="true" />
                            </label>
                            <button
                                type="submit"
                                class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary"
                                title="Cargar permisos"
                                aria-label="Cargar permisos"
                                data-rn-import-submit
                                disabled
                            >
                                <x-lucide-upload width="18" height="18" aria-hidden="true" />
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        @endif

        <div class="ficha-empleados-masivos-modal__loading" data-rn-import-loading hidden aria-live="polite" aria-busy="true">
            <div class="ficha-empleados-masivos-modal__loading-card">
                <span class="ficha-empleados-masivos-modal__spinner" aria-hidden="true"></span>
                <p class="ficha-empleados-masivos-modal__loading-title">Cargando permisos</p>
                <p class="ficha-empleados-masivos-modal__loading-text">Validando filas, duplicados y cruces. No cierre esta ventana.</p>
            </div>
        </div>
    </div>
</x-modal>
