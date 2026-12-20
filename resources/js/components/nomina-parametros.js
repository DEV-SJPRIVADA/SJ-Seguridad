/**
 * Parámetros de nómina: pestañas y edición de una vigencia.
 *
 * Las vigencias se listan en Blade; este componente guarda la copia que
 * alimenta el modal de edición (una sola instancia para todas las filas),
 * arma la URL del `PUT` con el id elegido y reabre el modal si el guardado
 * devolvió errores de validación.
 */
export default function nominaParametros(config = {}) {
    return {
        tab: config.tab || 'vigencias',

        /** Copia de la vigencia que se está editando (null = modal cerrado). */
        editando: null,

        /** Valores enlazados a los campos del modal de edición. */
        form: {},

        /** Vigencias disponibles para editar, enviadas desde Blade. */
        parametros: Array.isArray(config.parametros) ? config.parametros : [],

        /** URL base del recurso (`/nomina/parametros`). */
        urlBase: String(config.urlBase || ''),

        /**
         * Tras un error de validación Blade envía `edicion` con los valores
         * digitados: se reabre el modal para corregir sin volver a escribir todo.
         */
        init() {
            if (!config.edicion || !config.edicion.id) {
                return;
            }

            this.editando = { id: Number(config.edicion.id) };
            this.form = { ...config.edicion };
            this.$nextTick(() => this.$dispatch('open-modal', 'nomina-parametro-editar'));
        },

        /** Carga la vigencia en el formulario y abre el modal. */
        abrirEdicion(id) {
            const parametro = this.parametros.find((item) => Number(item.id) === Number(id));

            if (!parametro) {
                return;
            }

            this.editando = parametro;
            this.form = { ...parametro };
            this.$dispatch('open-modal', 'nomina-parametro-editar');
        },

        /** Cierra el modal y libera la vigencia en edición. */
        cerrarEdicion() {
            this.$dispatch('close-modal', 'nomina-parametro-editar');
            this.editando = null;
        },

        /** Destino del formulario: la vigencia en edición o el listado. */
        get accionFormulario() {
            return this.editando ? `${this.urlBase}/${this.editando.id}` : this.urlBase;
        },
    };
}
