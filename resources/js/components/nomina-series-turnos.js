/**
 * Series de turnos para la grilla de programación.
 *
 * Se mezcla con `nominaTurnosGrid` para compartir el estado de la grilla y los
 * modales del mismo componente Alpine. Administra el ciclo (días con turnos o
 * descanso) y la aplicación desde un día del empleado hasta fin de mes o año.
 */
export default function nominaSeriesTurnos(config = {}) {
    /** Día del editor en partes de hora (militar 24 h). */
    const diaVacio = () => ({
        descanso: false,
        e1h: '06',
        e1m: '00',
        s1h: '14',
        s1m: '00',
        e2h: '',
        e2m: '00',
        s2h: '',
        s2m: '00',
        notas: '',
    });

    /** Convierte el día del editor (`e1h`…) al formato que viaja al servidor. */
    const diaGuardable = (dia) => {
        if (dia.descanso) {
            return {
                descanso: true,
                entrada1: null,
                salida1: null,
                entrada2: null,
                salida2: null,
                notas: '',
            };
        }

        return {
            descanso: false,
            entrada1: horaEditor(dia, 'e1'),
            salida1: horaEditor(dia, 's1'),
            entrada2: horaEditor(dia, 'e2'),
            salida2: horaEditor(dia, 's2'),
            notas: String(dia.notas ?? ''),
        };
    };

    /** `HH:MM` de las partes de un día del editor. */
    const horaEditor = (dia, prefijo) => {
        const hora = dia[`${prefijo}h`];
        const minuto = dia[`${prefijo}m`] || '00';

        return hora ? `${hora}:${minuto}` : '';
    };

    /** Carga un `HH:MM` en las partes de un día del editor. */
    const ponerHoraEditor = (dia, prefijo, valor) => {
        const [hora, minuto] = String(valor ?? '').split(':');

        dia[`${prefijo}h`] = /^\d{1,2}$/.test(hora ?? '') ? String(hora).padStart(2, '0') : '';
        dia[`${prefijo}m`] = /^\d{1,2}$/.test(minuto ?? '') ? String(minuto).padStart(2, '0') : '00';
    };

    /** Convierte un día guardado de la serie ($entrada1…) al editor. */
    const diaAEditor = (dia) => {
        const editor = diaVacio();

        editor.descanso = Boolean(dia.descanso);
        editor.notas = String(dia.notas ?? '');

        ponerHoraEditor(editor, 'e1', dia.entrada1);
        ponerHoraEditor(editor, 's1', dia.salida1);
        ponerHoraEditor(editor, 'e2', dia.entrada2);
        ponerHoraEditor(editor, 's2', dia.salida2);

        return editor;
    };

    return {
        // ---------- Series ----------
        series: Array.isArray(config.series) ? config.series : [],
        puedeGestionarSeries: Boolean(config.puedeGestionarSeries),
        puedeAplicarSeries: Boolean(config.puedeAplicarSeries),
        serieStoreUrl: config.serieStoreUrl ?? '',
        serieUpdateUrl: config.serieUpdateUrl ?? '',
        serieDeleteUrl: config.serieDeleteUrl ?? '',
        seriePreviewUrl: config.seriePreviewUrl ?? '',
        serieAplicarUrl: config.serieAplicarUrl ?? '',
        serieActiva: null,
        vistaSeries: 'lista',
        filtroSeries: '',
        serieEditandoId: null,
        editorSerie: {
            nombre: '',
            descripcion: '',
            dias: [],
        },
        diaSerie: diaVacio(),
        diaSerieIndice: null,
        diaSerieAbierto: false,
        guardandoSerie: false,
        eliminandoSerieId: null,
        errorSerie: '',
        avisoSerie: '',

        // ---------- Aplicación ----------
        aplicacionSerie: {
            empleadoId: '',
            empleadoNombre: '',
            fecha: '',
            alcance: '',
        },
        pasoAplicacionSerie: 'alcance',
        previewSerie: null,
        cargandoPreviewSerie: false,
        aplicandoSerie: false,
        errorAplicacionSerie: '',

        // ---------- Derivados ----------
        get seriesFiltradas() {
            const consulta = String(this.filtroSeries ?? '').trim().toLowerCase();

            if (consulta === '') {
                return this.series;
            }

            return this.series.filter((serie) => String(serie.nombre).toLowerCase().includes(consulta)
                || String(serie.descripcion).toLowerCase().includes(consulta));
        },

        get urlPreviewSerie() {
            return this.serieActiva && this.seriePreviewUrl
                ? this.seriePreviewUrl.replace('__SERIE__', String(this.serieActiva.id))
                : '';
        },

        get urlAplicarSerie() {
            return this.serieActiva && this.serieAplicarUrl
                ? this.serieAplicarUrl.replace('__SERIE__', String(this.serieActiva.id))
                : '';
        },

        get diaSeriePuedeGuardar() {
            if (this.diaSerie.descanso) {
                return true;
            }

            if (!this.horaValida(horaEditor(this.diaSerie, 'e1'))
                || !this.horaValida(horaEditor(this.diaSerie, 's1'))
                || horaEditor(this.diaSerie, 'e1') === horaEditor(this.diaSerie, 's1')) {
                return false;
            }

            const entrada2 = horaEditor(this.diaSerie, 'e2');
            const salida2 = horaEditor(this.diaSerie, 's2');

            if ((entrada2 === '') !== (salida2 === '')) {
                return false;
            }

            return entrada2 === '' || (this.horaValida(entrada2)
                && this.horaValida(salida2)
                && entrada2 !== salida2);
        },

        get editorSeriePuedeGuardar() {
            return !this.guardandoSerie
                && String(this.editorSerie.nombre).trim() !== ''
                && this.editorSerie.dias.length > 0
                && this.editorSerie.dias.some((dia) => !dia.descanso);
        },

        get aplicacionSerieRango() {
            if (!this.previewSerie) {
                return '';
            }

            return `${this.formatearFecha(this.previewSerie.desde)} — ${this.formatearFecha(this.previewSerie.hasta)}`;
        },

        // ---------- Modal y lista ----------
        abrirModalSeries() {
            this.vistaSeries = 'lista';
            this.filtroSeries = '';
            this.errorSerie = '';
            this.avisoSerie = '';
            this.diaSerieAbierto = false;
            this.eliminandoSerieId = null;
            this.$dispatch('open-modal', 'nomina-series');
        },

        cerrarModalSeries() {
            this.diaSerieAbierto = false;
            this.errorSerie = '';
            this.$dispatch('close-modal', 'nomina-series');
        },

        nuevaSerie() {
            this.serieEditandoId = null;
            this.editorSerie = {
                nombre: '',
                descripcion: '',
                dias: [diaGuardable(diaVacio())],
            };
            this.diaSerieAbierto = false;
            this.diaSerieIndice = null;
            this.errorSerie = '';
            this.avisoSerie = '';
            this.vistaSeries = 'editor';
        },

        editarSerie(serie) {
            this.serieEditandoId = serie.id;
            this.editorSerie = {
                nombre: String(serie.nombre ?? ''),
                descripcion: String(serie.descripcion ?? ''),
                dias: (Array.isArray(serie.dias) ? serie.dias : []).map((dia) => diaGuardable(diaAEditor(dia))),
            };
            this.diaSerieAbierto = false;
            this.diaSerieIndice = null;
            this.errorSerie = '';
            this.avisoSerie = '';
            this.vistaSeries = 'editor';
        },

        volverAListaSeries() {
            this.vistaSeries = 'lista';
            this.diaSerieAbierto = false;
            this.errorSerie = '';
        },

        seleccionarSerie(serie) {
            this.serieActiva = serie;
            // Los modos de eliminación y serie no se mezclan.
            this.modoBorrado = false;
            this.seleccionDias = [];
            this.vistaSeries = 'lista';
            this.$dispatch('close-modal', 'nomina-series');
        },

        cancelarSerie() {
            this.serieActiva = null;
        },

        // ---------- Editor de días ----------
        agregarDiaSerie() {
            this.diaSerieIndice = null;
            this.diaSerie = diaVacio();
            this.diaSerieAbierto = true;
            this.errorSerie = '';
            this.$nextTick(() => this.sincronizarSelectoresSerie());
        },

        editarDiaSerie(indice) {
            const dia = this.editorSerie.dias[indice];

            if (!dia) {
                return;
            }

            this.diaSerieIndice = indice;
            this.diaSerie = diaAEditor(dia);
            this.diaSerieAbierto = true;
            this.errorSerie = '';
            this.$nextTick(() => this.sincronizarSelectoresSerie());
        },

        guardarDiaSerie() {
            if (!this.diaSeriePuedeGuardar) {
                this.errorSerie = 'Complete las horas del turno o marque el día como descanso.';

                return;
            }

            const dia = diaGuardable(this.diaSerie);

            if (this.diaSerieIndice === null) {
                this.editorSerie.dias.push(dia);
            } else {
                this.editorSerie.dias[this.diaSerieIndice] = dia;
            }

            this.diaSerieAbierto = false;
            this.diaSerieIndice = null;
            this.errorSerie = '';
        },

        cancelarDiaSerie() {
            this.diaSerieAbierto = false;
            this.diaSerieIndice = null;
            this.errorSerie = '';
        },

        quitarDiaSerie(indice) {
            this.editorSerie.dias.splice(indice, 1);

            if (this.diaSerieIndice === indice) {
                this.cancelarDiaSerie();
            } else if (this.diaSerieIndice !== null && this.diaSerieIndice > indice) {
                this.diaSerieIndice--;
            }
        },

        subirDiaSerie(indice) {
            if (indice <= 0) {
                return;
            }

            const dias = this.editorSerie.dias;
            [dias[indice - 1], dias[indice]] = [dias[indice], dias[indice - 1]];
            this.cancelarDiaSerie();
        },

        bajarDiaSerie(indice) {
            const dias = this.editorSerie.dias;

            if (indice >= dias.length - 1) {
                return;
            }

            [dias[indice + 1], dias[indice]] = [dias[indice], dias[indice + 1]];
            this.cancelarDiaSerie();
        },

        setParteSerie(clave, event) {
            const valor = event?.detail?.value ?? event?.target?.value ?? '';
            this.diaSerie[clave] = String(valor ?? '');
        },

        sincronizarSelectoresSerie() {
            const pares = {
                serie_dia_entrada1: ['e1h', 'e1m'],
                serie_dia_salida1: ['s1h', 's1m'],
                serie_dia_entrada2: ['e2h', 'e2m'],
                serie_dia_salida2: ['s2h', 's2m'],
            };

            Object.entries(pares).forEach(([base, [claveHora, claveMinuto]]) => {
                this.ponerValorSelectSerie(`${base}_h`, this.diaSerie[claveHora] ?? '');
                this.ponerValorSelectSerie(`${base}_m`, this.diaSerie[claveMinuto] ?? '00');
            });
        },

        ponerValorSelectSerie(id, valor) {
            const input = document.getElementById(id);
            const componente = input ? window.Alpine?.$data(input) : null;

            if (componente && typeof componente.value !== 'undefined') {
                componente.value = String(valor ?? '');
            }
        },

        // ---------- Guardar / eliminar ----------
        async guardarSerie() {
            if (this.guardandoSerie) {
                return;
            }

            this.errorSerie = '';

            if (String(this.editorSerie.nombre).trim() === '') {
                this.errorSerie = 'Indique un nombre para la serie.';

                return;
            }

            if (this.editorSerie.dias.length === 0) {
                this.errorSerie = 'Agregue al menos un día a la serie.';

                return;
            }

            if (!this.editorSerie.dias.some((dia) => !dia.descanso)) {
                this.errorSerie = 'La serie debe incluir al menos un día con turnos.';

                return;
            }

            if (this.diaSerieAbierto) {
                this.errorSerie = 'Guarde o cancele el día que está editando.';

                return;
            }

            this.guardandoSerie = true;

            const url = this.serieEditandoId
                ? this.serieUpdateUrl.replace('__SERIE__', String(this.serieEditandoId))
                : this.serieStoreUrl;

            try {
                const respuesta = await fetch(url, {
                    method: this.serieEditandoId ? 'PUT' : 'POST',
                    headers: this.cabecerasJson(),
                    body: JSON.stringify({
                        nombre: this.editorSerie.nombre,
                        descripcion: this.editorSerie.descripcion,
                        dias: this.editorSerie.dias.map((dia) => ({
                            descanso: Boolean(dia.descanso),
                            entrada1: dia.descanso ? null : dia.entrada1,
                            salida1: dia.descanso ? null : dia.salida1,
                            entrada2: dia.descanso ? null : dia.entrada2,
                            salida2: dia.descanso ? null : dia.salida2,
                            notas: dia.descanso ? '' : String(dia.notas ?? ''),
                        })),
                    }),
                });

                const datos = await respuesta.json().catch(() => ({}));

                if (!respuesta.ok) {
                    this.errorSerie = this.mensajeError(datos);

                    return;
                }

                const guardada = datos.serie;

                if (!guardada) {
                    this.errorSerie = 'No se recibió la serie guardada.';

                    return;
                }

                const indice = this.series.findIndex((serie) => serie.id === guardada.id);

                if (indice >= 0) {
                    this.series.splice(indice, 1, guardada);
                } else {
                    this.series.push(guardada);
                }

                this.series.sort((a, b) => String(a.nombre).localeCompare(String(b.nombre), 'es'));

                if (this.serieActiva?.id === guardada.id) {
                    this.serieActiva = guardada;
                }

                this.avisoSerie = 'Serie guardada.';
                this.serieEditandoId = null;
                this.vistaSeries = 'lista';
            } catch (error) {
                this.errorSerie = 'No se pudo guardar la serie. Intente de nuevo.';
            } finally {
                this.guardandoSerie = false;
            }
        },

        eliminarSerie(serie) {
            this.eliminandoSerieId = serie.id;
        },

        cancelarEliminarSerie() {
            this.eliminandoSerieId = null;
        },

        async confirmarEliminarSerie(serie) {
            this.errorSerie = '';

            try {
                const respuesta = await fetch(
                    this.serieDeleteUrl.replace('__SERIE__', String(serie.id)),
                    {
                        method: 'DELETE',
                        headers: this.cabecerasJson(),
                    },
                );

                const datos = await respuesta.json().catch(() => ({}));

                if (!respuesta.ok) {
                    this.errorSerie = this.mensajeError(datos);

                    return;
                }

                this.series = this.series.filter((item) => item.id !== serie.id);

                if (this.serieActiva?.id === serie.id) {
                    this.serieActiva = null;
                }

                this.eliminandoSerieId = null;
                this.avisoSerie = 'Serie eliminada. Los turnos ya aplicados se conservan.';
            } catch (error) {
                this.errorSerie = 'No se pudo eliminar la serie. Intente de nuevo.';
            }
        },

        // ---------- Aplicación ----------
        abrirAplicarSerie(empleadoId, fecha) {
            if (!this.serieActiva || !this.puedeAplicarSeries) {
                return;
            }

            const empleado = this.empleados.find((item) => String(item.id) === String(empleadoId));

            this.aplicacionSerie = {
                empleadoId: String(empleadoId),
                empleadoNombre: empleado ? String(empleado.nombre) : '',
                fecha,
                alcance: '',
            };
            this.pasoAplicacionSerie = 'alcance';
            this.previewSerie = null;
            this.errorAplicacionSerie = '';
            this.aplicandoSerie = false;
            this.$dispatch('open-modal', 'nomina-serie-aplicar');
        },

        cerrarAplicarSerie() {
            this.$dispatch('close-modal', 'nomina-serie-aplicar');
            this.pasoAplicacionSerie = 'alcance';
            this.previewSerie = null;
            this.aplicacionSerie.alcance = '';
            this.errorAplicacionSerie = '';
            this.aplicandoSerie = false;
        },

        async elegirAlcanceSerie(alcance) {
            if (!this.serieActiva || this.cargandoPreviewSerie) {
                return;
            }

            this.aplicacionSerie.alcance = alcance;
            this.previewSerie = null;
            this.errorAplicacionSerie = '';
            this.cargandoPreviewSerie = true;

            try {
                const respuesta = await fetch(this.urlPreviewSerie, {
                    method: 'POST',
                    headers: this.cabecerasJson(),
                    body: JSON.stringify({
                        empleado_id: this.aplicacionSerie.empleadoId,
                        fecha: this.aplicacionSerie.fecha,
                        alcance,
                    }),
                });

                const datos = await respuesta.json().catch(() => ({}));

                if (!respuesta.ok) {
                    this.errorAplicacionSerie = this.mensajeError(datos);

                    return;
                }

                this.previewSerie = datos.resumen;
                this.pasoAplicacionSerie = 'resumen';
            } catch (error) {
                this.errorAplicacionSerie = 'No se pudo calcular el resumen. Intente de nuevo.';
            } finally {
                this.cargandoPreviewSerie = false;
            }
        },

        volverAlcanceSerie() {
            this.pasoAplicacionSerie = 'alcance';
            this.previewSerie = null;
            this.errorAplicacionSerie = '';
        },

        confirmarAplicarSerie() {
            if (!this.serieActiva || !this.previewSerie || this.aplicandoSerie) {
                return;
            }

            this.aplicandoSerie = true;
            this.$refs.formAplicarSerie?.requestSubmit();
        },

        // ---------- Utilidades ----------
        cabecerasJson() {
            return {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '',
            };
        },

        mensajeError(datos) {
            const errores = datos?.errors;

            if (errores && typeof errores === 'object') {
                const primero = Object.values(errores).flat()[0];

                if (primero) {
                    return String(primero);
                }
            }

            return String(datos?.message ?? 'No se pudo completar la operación.');
        },

        resumenSerie(serie) {
            const dias = Array.isArray(serie.dias) ? serie.dias : [];
            const conTurnos = dias.filter((dia) => !dia.descanso).length;
            const descansos = dias.length - conTurnos;

            return `${dias.length} día(s) · ${conTurnos} con turnos · ${descansos} de descanso`;
        },

        resumenCicloSerie(serie) {
            const dias = Array.isArray(serie.dias) ? serie.dias : [];
            const partes = dias.slice(0, 5).map((dia) => this.resumenDiaSerie(dia));

            if (dias.length > 5) {
                partes.push(`+${dias.length - 5}`);
            }

            return partes.join(' · ');
        },

        resumenDiaSerie(dia) {
            if (dia.descanso) {
                return 'Descanso';
            }

            const turnos = [];

            if (dia.entrada1 && dia.salida1) {
                turnos.push(`${dia.entrada1}–${dia.salida1}`);
            }

            if (dia.entrada2 && dia.salida2) {
                turnos.push(`${dia.entrada2}–${dia.salida2}`);
            }

            return turnos.join(' + ') || 'Sin turno';
        },

        duracionDiaSerie(dia) {
            if (dia.descanso) {
                return '';
            }

            const minutos = (dia.entrada1 && dia.salida1 ? this.minutos(dia.entrada1, dia.salida1) : 0)
                + (dia.entrada2 && dia.salida2 ? this.minutos(dia.entrada2, dia.salida2) : 0);

            if (minutos <= 0) {
                return '';
            }

            const horas = Math.floor(minutos / 60);
            const resto = minutos % 60;

            return resto === 0 ? `${horas} h` : `${horas} h ${String(resto).padStart(2, '0')} min`;
        },

        formatearFecha(fecha) {
            const partes = String(fecha ?? '').split('-');

            return partes.length === 3 ? `${partes[2]}/${partes[1]}/${partes[0]}` : String(fecha ?? '');
        },

        formatearNumero(valor) {
            return Number(valor ?? 0).toLocaleString('es-CO');
        },
    };
}
