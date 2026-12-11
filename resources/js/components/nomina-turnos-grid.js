/**
 * Programación mensual de turnos de nómina.
 *
 * Mantiene el estado del modal de un día (empleado + fecha + hasta dos turnos)
 * y del modal «Programar empleados», que incorpora al mes personas que ya
 * existen en el catálogo. Las horas se capturan con selectores de hora y
 * minuto en formato militar (24 h), de modo que nunca se guarda un valor
 * inválido. El resumen del día se calcula en vivo.
 *
 * El modo eliminación selecciona días completos (empleado + fecha): al pulsar
 * una celda con turnos se marcan todos los turnos de ese día y un único botón
 * envía la selección al servidor.
 */
export default function nominaTurnosGrid(config = {}) {
    /** Estado inicial del modal: partes de hora y minuto por turno. */
    const formularioInicial = () => ({
        empleadoId: '',
        fecha: '',
        // Partes del primer turno (jornada diurna por defecto, 06:00–14:00).
        e1h: '06',
        e1m: '00',
        s1h: '14',
        s1m: '00',
        // Partes del segundo turno (opcional).
        e2h: '',
        e2m: '00',
        s2h: '',
        s2m: '00',
        notas: '',
    });

    return {
        anio: config.anio ?? null,
        mes: config.mes ?? null,
        mesNombre: config.mesNombre ?? '',
        dias: Array.isArray(config.dias) ? config.dias : [],
        empleados: Array.isArray(config.empleados) ? config.empleados : [],
        turnos: config.turnos ?? {},
        guardando: false,
        // Catálogo de empleados activos que aún no están programados en el mes.
        disponibles: Array.isArray(config.disponibles) ? config.disponibles : [],
        // IDs seleccionados en el modal «Programar empleados».
        seleccionados: [],
        filtroProgramar: '',
        // Modo eliminación: selecciona días completos (empleado + fecha).
        modoBorrado: false,
        seleccionDias: [],
        // Atajos de jornadas frecuentes, siempre en hora militar 24 h.
        atajos: [
            { label: 'D 06–14', entrada: '06:00', salida: '14:00' },
            { label: 'T 14–22', entrada: '14:00', salida: '22:00' },
            { label: 'N 18–06', entrada: '18:00', salida: '06:00' },
            { label: 'N 22–06', entrada: '22:00', salida: '06:00' },
            { label: 'L 06–18', entrada: '06:00', salida: '18:00' },
        ],
        form: formularioInicial(),

        formularioVacio() {
            return formularioInicial();
        },

        init() {
            // Si el servidor devolvió errores del modal, se reabre con lo enviado.
            const abrir = config.abrir;

            if (abrir && abrir.fecha && abrir.empleadoId) {
                this.form = this.formularioVacio();
                this.form.empleadoId = String(abrir.empleadoId);
                this.form.fecha = String(abrir.fecha);
                this.form.notas = abrir.prefill?.notas ?? '';

                this.ponerHora('e1', abrir.prefill?.entrada1 || '06:00');
                this.ponerHora('s1', abrir.prefill?.salida1 || '14:00');
                this.ponerHora('e2', abrir.prefill?.entrada2);
                this.ponerHora('s2', abrir.prefill?.salida2);

                this.$nextTick(() => {
                    this.$dispatch('open-modal', 'nomina-turno-dia');
                    this.$nextTick(() => this.sincronizarSelectores());
                });
            }
        },

        /** Abre el modal de un día con los turnos ya registrados de esa fecha. */
        cargarDia(empleadoId, fecha) {
            const existentes = this.turnos[String(empleadoId)]?.[fecha] ?? [];
            const primero = existentes[0] ?? {};
            const segundo = existentes[1] ?? {};

            this.form = this.formularioVacio();
            this.form.empleadoId = String(empleadoId);
            this.form.fecha = fecha;
            this.form.notas = primero.notas ?? '';

            // Sin turnos guardados se conserva la jornada diurna sugerida.
            if (primero.entrada) {
                this.ponerHora('e1', primero.entrada);
            }

            if (primero.salida) {
                this.ponerHora('s1', primero.salida);
            }

            this.ponerHora('e2', segundo.entrada);
            this.ponerHora('s2', segundo.salida);

            this.guardando = false;
            this.$dispatch('open-modal', 'nomina-turno-dia');
            this.$nextTick(() => this.sincronizarSelectores());
        },

        /** Cierra el modal del día. */
        cerrar() {
            this.$dispatch('close-modal', 'nomina-turno-dia');
        },

        /**
         * Refleja `form` en los selectores de hora y minuto.
         *
         * Cada `<x-searchable-select>` es un componente Alpine independiente que
         * solo lee su `value` al inicializarse; al abrir un día con turnos ya
         * guardados hay que empujarle el valor para que la etiqueta coincida.
         */
        sincronizarSelectores() {
            const pares = {
                turno_entrada1: ['e1h', 'e1m'],
                turno_salida1: ['s1h', 's1m'],
                turno_entrada2: ['e2h', 'e2m'],
                turno_salida2: ['s2h', 's2m'],
            };

            Object.entries(pares).forEach(([base, [claveHora, claveMinuto]]) => {
                this.ponerValorSelect(`${base}_h`, this.form[claveHora] ?? '');
                this.ponerValorSelect(`${base}_m`, this.form[claveMinuto] ?? '00');
            });
        },

        /** Asigna el valor a un `<x-searchable-select>` por el ID de su input oculto. */
        ponerValorSelect(id, valor) {
            const input = document.getElementById(id);
            const componente = input ? window.Alpine?.$data(input) : null;

            if (componente && typeof componente.value !== 'undefined') {
                componente.value = String(valor ?? '');
            }
        },

        /**
         * Carga un `HH:MM` de la base en las partes del selector indicado.
         * `prefijo` es `e1`, `s1`, `e2` o `s2`.
         */
        ponerHora(prefijo, valor) {
            const [hora, minuto] = String(valor ?? '').split(':');

            this.form[`${prefijo}h`] = /^\d{1,2}$/.test(hora ?? '') ? String(hora).padStart(2, '0') : '';
            this.form[`${prefijo}m`] = /^\d{1,2}$/.test(minuto ?? '') ? String(minuto).padStart(2, '0') : '00';
        },

        /**
         * Guarda una parte de la hora (`e1h`, `e1m`, `s1h`…) desde el selector.
         *
         * El componente emite un evento propio con `detail.value`; se tolera
         * también el `change` nativo del input oculto (`target.value`).
         */
        setParte(clave, event) {
            const valor = event?.detail?.value ?? event?.target?.value ?? '';
            this.form[clave] = String(valor ?? '');
        },

        /** `HH:MM` que se envía al servidor; vacío mientras falte la hora. */
        horaDe(prefijo) {
            const hora = this.form[`${prefijo}h`];
            const minuto = this.form[`${prefijo}m`] || '00';

            return hora ? `${hora}:${minuto}` : '';
        },

        get horaEntrada1() {
            return this.horaDe('e1');
        },

        get horaSalida1() {
            return this.horaDe('s1');
        },

        get horaEntrada2() {
            return this.horaDe('e2');
        },

        get horaSalida2() {
            return this.horaDe('s2');
        },

        get empleadoActual() {
            return this.empleados.find((empleado) => String(empleado.id) === String(this.form.empleadoId)) ?? null;
        },

        get tituloDia() {
            const dia = this.dias.find((item) => item.fecha === this.form.fecha);

            if (!dia) {
                return this.form.fecha;
            }

            return `${dia.numero} ${String(dia.abrev).toLowerCase()} · ${this.mesNombre} ${this.anio}`;
        },

        get diaFestivo() {
            return this.dias.find((item) => item.fecha === this.form.fecha)?.festivo ?? null;
        },

        get diaTieneTurnos() {
            return (this.turnos[String(this.form.empleadoId)]?.[this.form.fecha] ?? []).length > 0;
        },

        /** Reemplaza la jornada base del modal con un atajo predefinido. */
        aplicarAtajo(atajo) {
            this.ponerHora('e1', atajo.entrada);
            this.ponerHora('s1', atajo.salida);
            this.$nextTick(() => this.sincronizarSelectores());
        },

        /** Quita el segundo turno (vuelve a jornada corrida). */
        quitarSegundoTurno() {
            this.ponerHora('e2', '');
            this.ponerHora('s2', '');
            this.$nextTick(() => this.sincronizarSelectores());
        },

        /** `HH:MM` válido en 24 h. */
        horaValida(valor) {
            return /^([01]\d|2[0-3]):[0-5]\d$/.test(String(valor ?? ''));
        },

        /**
         * Minutos de un rango. Si la salida es menor o igual a la entrada, el
         * turno termina al día siguiente (misma regla del motor PHP).
         */
        minutos(entrada, salida) {
            if (!this.horaValida(entrada) || !this.horaValida(salida) || entrada === salida) {
                return 0;
            }

            const [hInicio, mInicio] = entrada.split(':').map(Number);
            const [hFin, mFin] = salida.split(':').map(Number);

            const inicio = hInicio * 60 + mInicio;
            let fin = hFin * 60 + mFin;

            if (fin <= inicio) {
                fin += 24 * 60;
            }

            return fin - inicio;
        },

        get minutosTurno1() {
            return this.minutos(this.horaEntrada1, this.horaSalida1);
        },

        get minutosTurno2() {
            return this.horaEntrada2 && this.horaSalida2
                ? this.minutos(this.horaEntrada2, this.horaSalida2)
                : 0;
        },

        get duracionDia() {
            const total = this.minutosTurno1 + this.minutosTurno2;

            if (total <= 0) {
                return '0 h';
            }

            const horasTotales = Math.floor(total / 60);
            const resto = total % 60;

            return resto === 0 ? `${horasTotales} h` : `${horasTotales} h ${String(resto).padStart(2, '0')} min`;
        },

        /** El segundo turno se envía completo o vacío. */
        get segundoTurnoParcial() {
            return Boolean(this.horaEntrada2) !== Boolean(this.horaSalida2);
        },

        get puedeGuardar() {
            if (this.form.empleadoId === '' || this.form.fecha === '' || this.guardando) {
                return false;
            }

            if (!this.horaValida(this.horaEntrada1) || !this.horaValida(this.horaSalida1)) {
                return false;
            }

            if (this.segundoTurnoParcial) {
                return false;
            }

            if (this.horaEntrada2 !== '' && (!this.horaValida(this.horaEntrada2) || !this.horaValida(this.horaSalida2))) {
                return false;
            }

            return true;
        },

        /** Abre el modal para programar empleados existentes en el mes. */
        abrirProgramar() {
            this.seleccionados = [];
            this.filtroProgramar = '';
            this.$dispatch('open-modal', 'nomina-turno-empleado');
        },

        /** Catálogo del modal filtrado por cédula o nombre. */
        get disponiblesFiltrados() {
            const consulta = String(this.filtroProgramar ?? '').trim().toLowerCase();

            if (consulta === '') {
                return this.disponibles;
            }

            return this.disponibles.filter((empleado) => String(empleado.nombre).toLowerCase().includes(consulta)
                || String(empleado.cedula).toLowerCase().includes(consulta));
        },

        /** Marca o desmarca un empleado del catálogo disponible. */
        toggleSeleccion(id) {
            const valor = String(id);
            const indice = this.seleccionados.indexOf(valor);

            if (indice >= 0) {
                this.seleccionados.splice(indice, 1);

                return;
            }

            this.seleccionados.push(valor);
        },

        /** Selecciona todos los empleados que coinciden con la búsqueda actual. */
        marcarTodos() {
            this.seleccionados = this.disponiblesFiltrados.map((empleado) => String(empleado.id));
        },

        /** Vacía la selección del modal. */
        limpiarSeleccion() {
            this.seleccionados = [];
        },

        /** Activa o desactiva el modo eliminación y limpia la selección. */
        alternarBorrado() {
            this.modoBorrado = !this.modoBorrado;
            this.seleccionDias = [];
        },

        /** Clave única del día seleccionado (`empleadoId|fecha`). */
        claveDia(empleadoId, fecha) {
            return `${String(empleadoId)}|${fecha}`;
        },

        /** ¿El día del empleado está marcado para eliminar? */
        estaSeleccionado(empleadoId, fecha) {
            return this.seleccionDias.includes(this.claveDia(empleadoId, fecha));
        },

        /** ¿La celda tiene turnos que se puedan borrar? */
        tieneTurnosDia(empleadoId, fecha) {
            return (this.turnos[String(empleadoId)]?.[fecha] ?? []).length > 0;
        },

        /** Marca o desmarca un día completo (solo si tiene turnos). */
        alternarDia(empleadoId, fecha) {
            if (! this.tieneTurnosDia(empleadoId, fecha)) {
                return;
            }

            const clave = this.claveDia(empleadoId, fecha);
            const indice = this.seleccionDias.indexOf(clave);

            if (indice >= 0) {
                this.seleccionDias.splice(indice, 1);

                return;
            }

            this.seleccionDias.push(clave);
        },

        /** Selecciona todos los días del mes visible que tengan turnos. */
        marcarTodoElMes() {
            const claves = [];

            Object.entries(this.turnos ?? {}).forEach(([empleadoId, fechas]) => {
                Object.entries(fechas ?? {}).forEach(([fecha, lista]) => {
                    if (Array.isArray(lista) && lista.length > 0) {
                        claves.push(this.claveDia(empleadoId, fecha));
                    }
                });
            });

            this.seleccionDias = claves;
        },

        /** Limpia la selección sin salir del modo eliminación. */
        limpiarDias() {
            this.seleccionDias = [];
        },

        /** Texto del modal corporativo de confirmación. */
        get mensajeBorrado() {
            const dias = this.seleccionDias.length;

            return `Se eliminarán todos los turnos de ${dias} día(s) seleccionado(s) en ${this.mesNombre} ${this.anio}. Esta acción no se puede deshacer.`;
        },

        /** Envía el formulario de eliminación (el modal global lo intercepta). */
        confirmarBorrado() {
            if (this.seleccionDias.length === 0) {
                return;
            }

            this.$refs.formBorrado?.requestSubmit();
        },

        enviar() {
            this.guardando = true;
        },
    };
}
