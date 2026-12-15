/**
 * Modal de detalle de una liquidación del histórico.
 *
 * Pide el JSON de la quincena al endpoint de detalle y pinta el cuerpo que
 * devuelve el servidor (`html`), ya renderizado con el mismo partial de la
 * calculadora. Solo se ocupa del estado de carga, error y metadatos.
 *
 * La petición lleva timeout: con `php artisan serve` sin workers una petición
 * colgada dejaría el modal «cargando» para siempre, así que se aborta y se
 * ofrece reintentar.
 */
export default function nominaLiquidacionDetalle() {
    return {
        cargando: false,
        error: '',
        html: '',
        titulo: '',
        subtitulo: '',
        empleado: '',
        periodoLabel: '',
        calculadoAt: '',
        autor: '',
        sinDetalle: false,
        exportUrl: '',
        puedeExportar: false,
        /** Última URL cargada, para reintentar sin volver a la tabla. */
        urlActual: '',

        /**
         * Carga el detalle desde la URL de la fila y abre el modal.
         */
        async cargar(url) {
            if (!url) {
                return;
            }

            this.urlActual = url;
            this.reiniciar();
            this.cargando = true;
            this.$dispatch('open-modal', 'nomina-liquidacion-detalle');

            // Sin timeout, una respuesta que nunca llega deja el modal cargando.
            const controlador = new AbortController();
            const temporizador = setTimeout(() => controlador.abort(), 15000);

            try {
                const respuesta = await fetch(url, {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    signal: controlador.signal,
                });

                if (!respuesta.ok) {
                    this.error = respuesta.status === 404
                        ? 'La liquidación no existe o pertenece a otra área.'
                        : `No se pudo cargar el detalle (error ${respuesta.status}).`;

                    return;
                }

                const datos = await respuesta.json();

                this.titulo = datos.empleado
                    ? `${datos.quincena_label} · ${datos.empleado}`
                    : (datos.quincena_label || 'Detalle de la liquidación');
                this.subtitulo = [datos.periodo_label, datos.programacion, datos.area]
                    .filter((valor) => valor)
                    .join(' · ');
                this.empleado = datos.cedula ? `${datos.empleado} · ${datos.cedula}` : (datos.empleado || '');
                this.periodoLabel = datos.periodo_label || '';
                this.calculadoAt = datos.calculado_at || '';
                this.autor = datos.autor || '';
                this.sinDetalle = Boolean(datos.sin_detalle);
                this.exportUrl = datos.export_url || '';
                this.puedeExportar = Boolean(datos.puede_exportar);
                this.html = datos.html || '';
            } catch (e) {
                this.error = e?.name === 'AbortError'
                    ? 'El servidor tardó demasiado en responder. Intente de nuevo.'
                    : 'No se pudo cargar el detalle de la liquidación.';
            } finally {
                clearTimeout(temporizador);
                this.cargando = false;
            }
        },

        /** Vuelve a pedir el detalle de la última fila abierta. */
        reintentar() {
            this.cargar(this.urlActual);
        },

        /** Limpia el estado antes de cargar otra fila. */
        reiniciar() {
            this.error = '';
            this.html = '';
            this.titulo = '';
            this.subtitulo = '';
            this.empleado = '';
            this.periodoLabel = '';
            this.calculadoAt = '';
            this.autor = '';
            this.sinDetalle = false;
            this.exportUrl = '';
            this.puedeExportar = false;
        },

        /** Cierra el modal. */
        cerrar() {
            this.$dispatch('close-modal', 'nomina-liquidacion-detalle');
        },
    };
}
