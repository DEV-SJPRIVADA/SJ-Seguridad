{{--
  Variables: $importTemplateUrl, $importUrl, $show, $totalIngresos.

  Carga masiva de ingresos (Selección): solo inserta filas nuevas, nunca borra ni
  actualiza registros existentes. Patrón visual del modal de importación de
  Formación / Cliente interno (ficha-empleados-masivos-modal).
--}}
@php
    $show = (bool) ($show ?? false);
    $totalIngresos = (int) ($totalIngresos ?? 0);
@endphp
<x-modal name="seleccion-ingreso-import" maxWidth="md" :show="$show" focusable>
    <div class="modal-card ficha-empleados-masivos-modal formacion-import-modal">
        <div class="ficha-empleados-masivos-modal__header">
            <div class="ficha-empleados-masivos-modal__heading">
                <span class="ficha-empleados-masivos-modal__heading-icon" aria-hidden="true">
                    <x-lucide-upload width="18" height="18" aria-hidden="true" />
                </span>
                <div>
                    <h3 class="ficha-empleados-masivos-modal__title">Carga masiva de ingresos</h3>
                    <p class="ficha-empleados-masivos-modal__lead">
                        Agrega los ingresos del archivo. <strong>No borra ni actualiza</strong> los {{ number_format($totalIngresos) }} registro(s) existentes.
                    </p>
                </div>
            </div>
            <button
                type="button"
                class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                title="Cerrar"
                aria-label="Cerrar"
                x-on:click="$dispatch('close-modal', 'seleccion-ingreso-import')"
            >
                <x-lucide-x width="18" height="18" aria-hidden="true" />
            </button>
        </div>

        @if ($errors->has('import_file'))
            <div class="alert alert--danger ficha-empleados-masivos-modal__alert">{{ $errors->first('import_file') }}</div>
        @endif

        <div class="ficha-empleados-masivos-modal__cards">
            <section class="ficha-empleados-masivos-modal__card ficha-empleados-masivos-modal__card--import">
                <div class="ficha-empleados-masivos-modal__card-head">
                    <span class="ficha-empleados-masivos-modal__card-icon ficha-empleados-masivos-modal__card-icon--import" aria-hidden="true">
                        <x-lucide-file-spreadsheet width="18" height="18" aria-hidden="true" />
                    </span>
                    <div>
                        <h4 class="ficha-empleados-masivos-modal__card-title">Plantilla e importar</h4>
                        {{-- Columnas y reglas de resolución de valores del archivo --}}
                        <p class="ficha-empleados-masivos-modal__card-note">
                            Columnas: cédula, apellidos y nombre, correo, teléfono, ciudad, cargo, cliente, tallas,
                            tipo de dotación, fechas, estado, RH, cédula reemplazo, reemplaza a, responsable, referido,
                            jefe operativo y observaciones.
                            La <strong>cédula</strong> es obligatoria en todas las filas; las demás obligatorias son
                            apellidos y nombre, teléfono, ciudad, cargo, estado y responsable.
                            Los catálogos de ciudad, cargo, estado, RH y jefe operativo se crean si no existen;
                            el <strong>cliente</strong> y el <strong>tipo de dotación</strong> deben estar creados previamente.
                            Formatos: .xlsx, .xls o .csv (máx. 50 MB).
                        </p>
                    </div>
                </div>

                <div class="ficha-empleados-masivos-modal__import">
                    <form
                        method="POST"
                        action="{{ $importUrl }}"
                        enctype="multipart/form-data"
                        class="ficha-empleados-masivos-modal__import-form"
                        data-seleccion-ingreso-import-form
                    >
                        @csrf

                        <input
                            type="file"
                            id="seleccion-ingreso-import-file"
                            name="import_file"
                            accept=".xlsx,.xls,.csv"
                            class="ficha-empleados-masivos-modal__file-input"
                            required
                            hidden
                            data-seleccion-ingreso-import-file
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
                            <span class="ficha-empleados-masivos-modal__file-name formacion-import-modal__file-name" data-seleccion-ingreso-import-name>Sin archivo seleccionado</span>
                            <div class="ficha-empleados-masivos-modal__import-actions formacion-import-modal__actions">
                                <label
                                    for="seleccion-ingreso-import-file"
                                    class="req-manage-filters__icon-btn req-manage-filters__icon-btn--ghost"
                                    title="Elegir archivo"
                                    aria-label="Elegir archivo"
                                >
                                    <x-lucide-file-up width="18" height="18" aria-hidden="true" />
                                </label>
                                <button
                                    type="submit"
                                    class="req-manage-filters__icon-btn req-manage-filters__icon-btn--primary"
                                    title="Importar ingresos"
                                    aria-label="Importar ingresos"
                                    data-seleccion-ingreso-import-submit
                                    disabled
                                >
                                    <x-lucide-upload width="18" height="18" aria-hidden="true" />
                                </button>
                            </div>
                        </div>

                        <label class="formacion-import-modal__confirm">
                            <input
                                type="checkbox"
                                name="confirm_import"
                                value="1"
                                class="formacion-import-modal__checkbox"
                                data-seleccion-ingreso-import-confirm
                            >
                            <span class="formacion-import-modal__confirm-text">
                                Confirmo que se agregarán los ingresos del archivo a los ya existentes
                            </span>
                        </label>
                    </form>
                </div>
            </section>
        </div>

        <div class="ficha-empleados-masivos-modal__loading" data-seleccion-ingreso-import-loading hidden aria-live="polite" aria-busy="true">
            <div class="ficha-empleados-masivos-modal__loading-card">
                <span class="ficha-empleados-masivos-modal__spinner" aria-hidden="true"></span>
                <p class="ficha-empleados-masivos-modal__loading-title">Importando archivo</p>
                <p class="ficha-empleados-masivos-modal__loading-text">Validando filas y agregando los ingresos. No cierre esta ventana.</p>
            </div>
        </div>
    </div>
</x-modal>
