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
import nominaSeriesTurnos from './nomina-series-turnos';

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
        // Novedad del día que se registra desde el mismo modal.
        novedadTipoId: '',
        novedadHasta: '',
        novedadNotas: '',
    });

    const grid = {
        anio: config.anio ?? null,
        mes: config.mes ?? null,
        mesNombre: config.mesNombre ?? '',
        dias: Array.isArray(config.dias) ? config.dias : [],
        empleados: Array.isArray(config.empleados) ? config.empleados : [],
        turnos: config.turnos ?? {},
        // Novedades por empleado y fecha (mismo shape que `turnos`).
        novedades: config.novedades ?? {},
        // Tipos de novedad activos para el registro desde el modal.
        tiposNovedad: Array.isArray(config.tiposNovedad) ? config.tiposNovedad : [],
        // Catálogo de empleados activos del área para la novedad por rango.
        empleadosNovedad: Array.isArray(config.empleadosNovedad) ? config.empleadosNovedad : [],
        novedadDeleteUrl: config.novedadDeleteUrl ?? '',
        guardando: false,
        // Catálogo de empleados activos que aún no están programados en el mes.
        disponibles: Array.isArray(config.disponibles) ? config.disponibles : [],
        // IDs seleccionados en el modal «Programar empleados».
        seleccionados: [],
        filtroProgramar: '',
        // Modo eliminación: selecciona días completos (empleado + fecha).
        modoBorrado: false,
        seleccionDias: [],
        // Arrastre: clic sostenido y desplazamiento para marcar varios días.
        arrastrando: false,
        arrastreSelecciona: true,
        arrastreInicio: null,
        arrastreBase: [],
        ultimoPunto: null,
        autoScrollDir: 0,
        autoScrollFrame: null,
        // Atajos de jornadas frecuentes, siempre en hora militar 24 h.
        atajos: [
            { label: 'D 06–14', entrada: '06:00', salida: '14:00' },
            { label: 'T 14–22', entrada: '14:00', salida: '22:00' },
            { label: 'N 18–06', entrada: '18:00', salida: '06:00' },
            { label: 'N 22–06', entrada: '22:00', salida: '06:00' },
            { label: 'L 06–18', entrada: '06:00', salida: '18:00' },
        ],
        form: formularioInicial(),

        /* ---------- Novedad por rango (botón de la barra) ---------- */

        // Estado del modal de novedad por rango de días.
        novedadRango: {
            empleadoId: '',
            tipoId: '',
            desde: '',
            hasta: '',
            notas: '',
        },

        formularioVacio() {
            return formularioInicial();
        },

        init() {
            // Si la validación del modal falló, se reabre con lo enviado.
            const abrir = config.abrir;

            if (config.abrirFormularioProgramacion === 'crear' || config.abrirFormularioProgramacion === 'editar') {
                this.$nextTick(() => {
                    this.$dispatch(
                        'open-modal',
                        config.abrirFormularioProgramacion === 'crear'
                            ? 'nomina-programacion-crear'
                            : 'nomina-programacion-editar',
                    );
                });
            }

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

            // La novedad del día se registra desde este mismo modal.
            this.form.novedadHasta = fecha;

            this.guardando = false;
            this.$dispatch('open-modal', 'nomina-turno-dia');
            this.$nextTick(() => {
                this.sincronizarSelectores();
                this.sincronizarNovedadSelect();
            });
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

        /* ---------- Novedad del día (se registra desde el modal) ---------- */

        /** Empuja el tipo elegido al buscador de tipos del modal. */
        sincronizarNovedadSelect() {
            this.ponerValorSelect('turno_novedad_tipo', this.form.novedadTipoId ?? '');
        },

        /** Novedades ya registradas del empleado y fecha abiertos. */
        get novedadesDia() {
            return this.novedades[String(this.form.empleadoId)]?.[this.form.fecha] ?? [];
        },

        /** La novedad se registra sobre el día abierto (o un rango desde él). */
        get puedeRegistrarNovedad() {
            return this.form.novedadTipoId !== ''
                && this.form.fecha !== ''
                && (this.form.novedadHasta || this.form.fecha) >= this.form.fecha;
        },

        /** URL de eliminación de una novedad concreta. */
        urlEliminarNovedad(id) {
            return String(this.novedadDeleteUrl).replace('__NOVEDAD__', String(id));
        },

        /** Selecciona el tipo de novedad desde el buscador (evento propio o nativo). */
        setTipoNovedad(event) {
            this.form.novedadTipoId = String(event?.detail?.value ?? event?.target?.value ?? '');
        },

        /** Empleado elegido en el modal de novedad por rango. */
        setEmpleadoNovedadRango(event) {
            this.novedadRango.empleadoId = String(event?.detail?.value ?? event?.target?.value ?? '');
        },

        /** Tipo elegido en el modal de novedad por rango. */
        setTipoNovedadRango(event) {
            this.novedadRango.tipoId = String(event?.detail?.value ?? event?.target?.value ?? '');
        },

        /* ---------- Modal de novedad por rango ---------- */

        /** Abre el modal de novedad por rango dentro del periodo visible. */
        abrirNovedadRango() {
            const primerDia = this.dias[0]?.fecha ?? '';
            const ultimoDia = this.dias[this.dias.length - 1]?.fecha ?? '';
            // Se sugiere la fecha de hoy cuando el periodo visible la contiene.
            const hoy = new Date().toISOString().slice(0, 10);
            const dentroDelMes = hoy >= primerDia && hoy <= ultimoDia;
            const primerEmpleado = this.empleadosNovedad[0] ?? null;

            this.novedadRango = {
                empleadoId: primerEmpleado ? String(primerEmpleado.id) : '',
                tipoId: '',
                desde: dentroDelMes ? hoy : primerDia,
                hasta: dentroDelMes ? hoy : ultimoDia,
                notas: '',
            };

            this.$dispatch('open-modal', 'nomina-novedad-rango');
            this.$nextTick(() => {
                this.ponerValorSelect('novedad_rango_empleado', this.novedadRango.empleadoId);
                this.ponerValorSelect('novedad_rango_tipo', this.novedadRango.tipoId);
            });
        },

        /** Cierra el modal de novedad por rango. */
        cerrarNovedadRango() {
            this.$dispatch('close-modal', 'nomina-novedad-rango');
        },

        /**
         * Mantiene el rango coherente sin bloquear los campos.
         *
         * Los dos selectores de fecha son libres: si el usuario pasa «Desde» más
         * adelante que «Hasta», la fecha final lo acompaña (un día como mínimo),
         * y si adelanta «Hasta» por debajo de «Desde», el inicio se ajusta.
         */
        normalizarRangoNovedad() {
            const { desde, hasta } = this.novedadRango;

            if (desde === '' || hasta === '') {
                return;
            }

            // La última fecha editada manda; el otro extremo se acomoda.
            if (desde > hasta) {
                this.novedadRango.hasta = desde;
            } else if (hasta < desde) {
                this.novedadRango.desde = hasta;
            }
        },

        /** Rango válido: empleado, tipo y fechas con desde ≤ hasta. */
        get novedadRangoPuedeGuardar() {
            return this.novedadRango.empleadoId !== ''
                && this.novedadRango.tipoId !== ''
                && this.novedadRango.desde !== ''
                && this.novedadRango.hasta !== ''
                && this.novedadRango.desde <= this.novedadRango.hasta;
        },

        /** Días que abarca el rango (inclusive) para el resumen del modal. */
        get novedadRangoDias() {
            if (this.novedadRango.desde === '' || this.novedadRango.hasta === '') {
                return 0;
            }

            const desde = new Date(`${this.novedadRango.desde}T00:00:00`);
            const hasta = new Date(`${this.novedadRango.hasta}T00:00:00`);

            if (Number.isNaN(desde.getTime()) || Number.isNaN(hasta.getTime()) || hasta < desde) {
                return 0;
            }

            return Math.round((hasta - desde) / 86400000) + 1;
        },

        /** Nombre del empleado elegido en el rango (resumen del modal). */
        get novedadRangoEmpleadoNombre() {
            const empleado = this.empleadosNovedad
                .find((item) => String(item.id) === String(this.novedadRango.empleadoId));

            return empleado ? empleado.nombre : '';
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
            this.finArrastre();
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

        /** Índice de la fila del empleado en la grilla. */
        indiceEmpleado(empleadoId) {
            return this.empleados.findIndex((empleado) => String(empleado.id) === String(empleadoId));
        },

        /** Índice de la columna del día en la grilla. */
        indiceDia(fecha) {
            return this.dias.findIndex((dia) => dia.fecha === fecha);
        },

        /**
         * Claves de los días con turnos dentro del rectángulo que forman el
         * punto inicial del arrastre y el día bajo el cursor.
         */
        clavesRectangulo(inicio, fin) {
            const filaInicio = this.indiceEmpleado(inicio.empleadoId);
            const filaFin = this.indiceEmpleado(fin.empleadoId);
            const columnaInicio = this.indiceDia(inicio.fecha);
            const columnaFin = this.indiceDia(fin.fecha);

            if (filaInicio < 0 || filaFin < 0 || columnaInicio < 0 || columnaFin < 0) {
                return [];
            }

            const filaMin = Math.min(filaInicio, filaFin);
            const filaMax = Math.max(filaInicio, filaFin);
            const columnaMin = Math.min(columnaInicio, columnaFin);
            const columnaMax = Math.max(columnaInicio, columnaFin);
            const claves = [];

            for (let fila = filaMin; fila <= filaMax; fila++) {
                const empleadoId = this.empleados[fila].id;

                for (let columna = columnaMin; columna <= columnaMax; columna++) {
                    const fecha = this.dias[columna].fecha;

                    if (this.tieneTurnosDia(empleadoId, fecha)) {
                        claves.push(this.claveDia(empleadoId, fecha));
                    }
                }
            }

            return claves;
        },

        /**
         * Arranca la selección con clic sostenido.
         *
         * Si el día inicial ya estaba marcado, el arrastre desmarca; si no,
         * marca. Se guarda una copia de la selección para poder encoger el
         * rectángulo al volver atrás sin perder lo seleccionado antes.
         */
        iniciarArrastre(empleadoId, fecha, event) {
            // `detail > 1` descarta el segundo clic de un doble clic para que
            // no deshaga la selección hecha con el primero.
            if (! this.modoBorrado || event?.button !== 0 || event?.detail > 1 || ! this.tieneTurnosDia(empleadoId, fecha)) {
                return;
            }

            event.preventDefault();
            this.comenzarArrastre(empleadoId, fecha);
        },

        /** Igual que `iniciarArrastre`, para pantallas táctiles. */
        iniciarToque(empleadoId, fecha, event) {
            if (! this.modoBorrado || ! this.tieneTurnosDia(empleadoId, fecha)) {
                return;
            }

            event.preventDefault();
            this.comenzarArrastre(empleadoId, fecha);
            this.ultimoPunto = this.puntoToque(event);
            this.actualizarAutoScroll();
        },

        /** Estado común del arrastre (ratón o toque). */
        comenzarArrastre(empleadoId, fecha) {
            const clave = this.claveDia(empleadoId, fecha);

            this.arrastrando = true;
            this.arrastreSelecciona = ! this.seleccionDias.includes(clave);
            this.arrastreInicio = { empleadoId: String(empleadoId), fecha };
            this.arrastreBase = [...this.seleccionDias];

            this.aplicarArrastre(this.arrastreInicio);
        },

        /** Extiende la selección con el ratón y activa el autodesplazamiento. */
        moverRaton(event) {
            if (! this.arrastrando) {
                return;
            }

            // Si se soltó fuera de la ventana, `mouseup` se pierde.
            if (event.buttons !== 1) {
                this.finArrastre();

                return;
            }

            this.ultimoPunto = { x: event.clientX, y: event.clientY };
            this.aplicarPunto(this.ultimoPunto);
            this.actualizarAutoScroll();
        },

        /** Extiende la selección con el dedo y activa el autodesplazamiento. */
        moverToque(event) {
            if (! this.arrastrando) {
                return;
            }

            const punto = this.puntoToque(event);

            if (! punto) {
                return;
            }

            event.preventDefault();
            this.ultimoPunto = punto;
            this.aplicarPunto(punto);
            this.actualizarAutoScroll();
        },

        /** Punto del primer dedo activo. */
        puntoToque(event) {
            const toque = event?.touches?.[0];

            return toque ? { x: toque.clientX, y: toque.clientY } : null;
        },

        /** Aplica la selección del rectángulo según el punto de pantalla. */
        aplicarPunto(punto) {
            const celda = document.elementFromPoint(punto.x, punto.y)?.closest?.('[data-empleado][data-fecha]');

            if (! celda) {
                return;
            }

            this.aplicarArrastre({
                empleadoId: String(celda.dataset.empleado),
                fecha: celda.dataset.fecha,
            });
        },

        /** Recalcula la selección del rectángulo sobre la copia inicial. */
        aplicarArrastre(fin) {
            if (! this.arrastrando || ! this.arrastreInicio) {
                return;
            }

            const claves = this.clavesRectangulo(this.arrastreInicio, fin);

            if (this.arrastreSelecciona) {
                this.seleccionDias = [...new Set([...this.arrastreBase, ...claves])];

                return;
            }

            const quitar = new Set(claves);
            this.seleccionDias = this.arrastreBase.filter((clave) => ! quitar.has(clave));
        },

        /**
         * Desplaza la grilla cuando el puntero se acerca al borde mientras se
         * arrastra, para alcanzar días fuera de la vista sin soltar el botón.
         */
        actualizarAutoScroll() {
            const contenedor = this.$refs.gridWrap;

            if (! contenedor || ! this.ultimoPunto) {
                this.autoScrollDir = 0;

                return;
            }

            const area = contenedor.getBoundingClientRect();
            const margen = 48;
            const x = this.ultimoPunto.x;

            if (x < area.left + margen) {
                this.autoScrollDir = -1;
            } else if (x > area.right - margen) {
                this.autoScrollDir = 1;
            } else {
                this.autoScrollDir = 0;
            }

            this.programarAutoScroll();
        },

        /** Encadena cuadros de animación mientras haga falta desplazar. */
        programarAutoScroll() {
            if (this.autoScrollFrame !== null || this.autoScrollDir === 0) {
                return;
            }

            this.autoScrollFrame = window.requestAnimationFrame(() => this.pasoAutoScroll());
        },

        /** Desplaza la grilla y recalcula el rectángulo en el nuevo punto. */
        pasoAutoScroll() {
            this.autoScrollFrame = null;

            const contenedor = this.$refs.gridWrap;

            if (! this.arrastrando || this.autoScrollDir === 0 || ! contenedor) {
                return;
            }

            const anterior = contenedor.scrollLeft;
            contenedor.scrollLeft = anterior + this.autoScrollDir * 18;

            if (contenedor.scrollLeft === anterior) {
                this.autoScrollDir = 0;

                return;
            }

            if (this.ultimoPunto) {
                this.aplicarPunto(this.ultimoPunto);
            }

            this.autoScrollFrame = window.requestAnimationFrame(() => this.pasoAutoScroll());
        },

        /** Termina el arrastre y detiene el autodesplazamiento. */
        finArrastre() {
            this.arrastrando = false;
            this.arrastreInicio = null;
            this.arrastreBase = [];
            this.ultimoPunto = null;
            this.autoScrollDir = 0;

            if (this.autoScrollFrame !== null) {
                window.cancelAnimationFrame(this.autoScrollFrame);
                this.autoScrollFrame = null;
            }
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

    // Series reutilizables: comparten el estado de la grilla (empleados, días
    // visibles, modo eliminación) desde el mismo componente Alpine. Se copian
    // con descriptores para conservar los getters reactivos (spread los evalúa).
    Object.defineProperties(grid, Object.getOwnPropertyDescriptors(nominaSeriesTurnos(config)));

    return grid;
}
