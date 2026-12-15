{{--
    Modal de detalle de una liquidación guardada.
    El cuerpo lo renderiza el servidor con el mismo partial de la calculadora
    (`calculadora.partials.quincena-cuerpo`), así no hay markup duplicado.
--}}
<x-modal name="nomina-liquidacion-detalle" maxWidth="4xl" focusable>
    <div
        class="modal-card ficha-empleados-masivos-modal nomina-liquidacion-detalle"
        x-data="nominaLiquidacionDetalle"
        x-on:nomina-liquidacion-open.window="cargar($event.detail?.url)"
    >
        <div class="ficha-empleados-masivos-modal__header nomina-turno-modal__header">
            <div class="ficha-empleados-masivos-modal__heading">
                <span class="ficha-empleados-masivos-modal__heading-icon nomina-turno-modal__icon" aria-hidden="true">
                    <x-lucide-receipt-text width="18" height="18" aria-hidden="true" />
                </span>
                <div>
                    <p class="nomina-turno-modal__eyebrow">Liquidación</p>
                    <h3 class="ficha-empleados-masivos-modal__title" x-text="titulo || 'Detalle de la liquidación'">Detalle de la liquidación</h3>
                    <p class="ficha-empleados-masivos-modal__lead">
                        <span x-text="subtitulo"></span>
                    </p>
                </div>
            </div>
            <button
                type="button"
                class="ficha-empleados-masivos-modal__close"
                aria-label="Cerrar"
                x-on:click="cerrar()"
            >
                <x-lucide-x width="18" height="18" aria-hidden="true" />
            </button>
        </div>

        <div class="nomina-liquidacion-detalle__body">
            {{-- Cargando --}}
            <div class="nomina-liquidacion-detalle__state" x-show="cargando" x-cloak>
                <span class="nomina-liquidacion-detalle__spinner" aria-hidden="true"></span>
                <p>Cargando el detalle de la liquidación…</p>
            </div>

            {{-- Error --}}
            <div class="alert alert--danger" role="alert" x-show="error !== '' && ! cargando" x-cloak>
                <p x-text="error"></p>
                <button type="button" class="btn btn--secondary btn--sm nomina-liquidacion-detalle__retry" x-on:click="reintentar()">
                    Reintentar
                </button>
            </div>

            {{-- Quincena sin desglose por día (registros previos) --}}
            <div class="alert alert--warning" role="alert" x-show="sinDetalle && ! cargando" x-cloak>
                Esta liquidación no tiene el desglose por día guardado: se muestran solo los totales del periodo.
            </div>

            {{-- Metadatos del registro --}}
            <dl class="nomina-liquidacion-detalle__meta" x-show="! cargando && error === ''" x-cloak>
                <div>
                    <dt>Empleado</dt>
                    <dd x-text="empleado || '—'"></dd>
                </div>
                <div>
                    <dt>Periodo</dt>
                    <dd x-text="periodoLabel || '—'"></dd>
                </div>
                <div>
                    <dt>Calculado</dt>
                    <dd x-text="calculadoAt || '—'"></dd>
                </div>
                <div>
                    <dt>Validado por</dt>
                    <dd x-text="autor || '—'"></dd>
                </div>
            </dl>

            {{-- Cuerpo renderizado por Blade (advertencias, devengos, deducciones y días) --}}
            <div
                class="nomina-liquidacion-detalle__contenido"
                x-show="! cargando && error === ''"
                x-html="html"
                x-cloak
            ></div>
        </div>

        <div class="ficha-empleados-masivos-modal__footer nomina-turno-modal__footer">
            <button type="button" class="btn btn--secondary btn--sm" x-on:click="cerrar()">Cerrar</button>
            <a
                class="btn btn--primary btn--sm"
                x-show="exportUrl !== '' && puedeExportar && ! cargando"
                x-bind:href="exportUrl"
                x-cloak
            >
                <x-selfhst-microsoft-excel-2013 width="15" height="15" aria-hidden="true" />
                Exportar a Excel
            </a>
        </div>
    </div>
</x-modal>
