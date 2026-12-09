{{--
    Aviso de cruce entre novedades al registrar un alta.

    Se abre solo cuando el endpoint `reportes-novedades.cruces` detecta que la cédula
    ya tiene novedades de otras hojas en el mismo rango de fechas. El usuario debe
    marcar la confirmación para continuar: el servidor exige `novedad_conflict_ack`.

    Requiere estar dentro del x-data de la página (usa `overlapConflicts`,
    `overlapAck`, `confirmCreateWithOverlap()` y `cancelOverlapConfirm()`).

    Variables:
    - $modalName (string): nombre del modal.
    - $sheetLabel (string): hoja que se está registrando.
--}}
@php
    $modalName = $modalName ?? 'rn-novedad-cruce';
    $sheetLabel = $sheetLabel ?? 'la hoja';
@endphp

<x-modal :name="$modalName" maxWidth="lg" focusable>
    <div class="modal-card ficha-empleados-masivos-modal rn-novedad-modal rn-cruce-modal">
        <div class="ficha-empleados-masivos-modal__header rn-novedad-modal__header">
            <div class="ficha-empleados-masivos-modal__heading">
                <span class="ficha-empleados-masivos-modal__heading-icon rn-cruce-modal__icon" aria-hidden="true">
                    <x-lucide-triangle-alert width="18" height="18" aria-hidden="true" />
                </span>
                <div>
                    <p class="rn-novedad-modal__eyebrow">Reportes de novedades</p>
                    <h3 class="ficha-empleados-masivos-modal__title">Novedades que se cruzan</h3>
                    <p class="ficha-empleados-masivos-modal__lead">
                        Esta persona ya tiene novedades registradas en las mismas fechas.
                    </p>
                </div>
            </div>
            <button
                type="button"
                class="ficha-empleados-masivos-modal__close"
                aria-label="Cerrar"
                x-on:click="cancelOverlapConfirm()"
            >
                <x-lucide-x width="18" height="18" aria-hidden="true" />
            </button>
        </div>

        <div class="rn-cruce-modal__body">
            {{-- Detalle de las novedades detectadas en otras hojas. --}}
            <ul class="rn-cruce-modal__list">
                <template x-for="conflict in overlapConflicts" :key="conflict.sheet + '-' + conflict.id">
                    <li class="rn-cruce-modal__item">
                        <span class="rn-cruce-modal__sheet" x-text="conflict.sheet_label"></span>
                        <span class="rn-cruce-modal__detail" x-text="conflict.detail"></span>
                    </li>
                </template>
            </ul>

            <p class="rn-cruce-modal__hint">
                Revise con Gestión Humana y Nómina antes de continuar. El registro en
                <strong>{{ $sheetLabel }}</strong> quedará marcado como aprobado con cruce en la auditoría.
            </p>

            {{-- Confirmación obligatoria: el servidor rechaza el alta sin esta marca. --}}
            <label class="rn-cruce-modal__ack" for="{{ $modalName }}_ack">
                <input
                    type="checkbox"
                    id="{{ $modalName }}_ack"
                    class="rn-cruce-modal__check"
                    x-model="overlapAck"
                >
                <span>Registro la novedad de todos modos pese al cruce</span>
            </label>
        </div>

        <div class="ficha-empleados-masivos-modal__footer rn-novedad-modal__footer">
            <button type="button" class="btn btn--ghost" x-on:click="cancelOverlapConfirm()">
                <x-lucide-x width="16" height="16" aria-hidden="true" />
                Volver al formulario
            </button>
            <button
                type="button"
                class="btn btn--primary"
                x-on:click="confirmCreateWithOverlap()"
                x-bind:disabled="! overlapAck"
            >
                <x-lucide-save width="16" height="16" aria-hidden="true" />
                Registrar de todos modos
            </button>
        </div>
    </div>
</x-modal>
