# Nómina — Guía de usuario

> Documentación operativa para usuarios finales. Ubicación: `docs/user/nomina.md`.

## Objetivo

Validar el costo de nómina por quincena (turnos, recargos, horas extras, novedades y TVF) antes de la liquidación oficial, con el mismo resultado que la calculadora de Excel y un histórico consultable y exportable.

## Alcance

Aplica al módulo **Nómina** del menú lateral. Es transversal: un usuario de Programación, Planeación o Comercial puede recibirlo con permisos, sin pertenecer a una sola área. La liquidación oficial de Administración y Financieros será un permiso y una pantalla aparte.

Pestañas disponibles según permisos:

- **Calculadora** — elige empleado, año, mes y modo de cálculo; opcionalmente registra el área que valida y el TVF de cada quincena; calcula y guarda.
- **Turnos** — registra uno o dos turnos por día, importa turnos desde Excel/CSV y descarga la plantilla.
- **Novedades** — registra novedades por rango de días.
- **Empleados** — catálogo del módulo con cédula, nombre, salario y deducción fija.
- **Parámetros** — vigencias de SMMLV, auxilio, porcentajes, divisores y festivos.
- **Histórico** — liquidaciones guardadas, con filtros, búsqueda y export a Excel.

## Definiciones

| Término | Significado |
| --- | --- |
| Quincena 1 (Q1) | Días 1 a 15 del mes. |
| Quincena 2 (Q2) | Días 16 al último día del mes. |
| RN / RFD / RFN | Recargo nocturno, festivo diurno y festivo nocturno. |
| HED / HEN / HEFD / HEFN | Horas extras diurnas, nocturnas, festivas diurnas y festivas nocturnas. |
| T-DEV | Total devengado de la quincena (salario, recargos, extras y TVF constitutivo). |
| TVF | Variable adicional por quincena; puede o no constituir salario. Nunca entra al IBC. |
| IBC | Base sobre la que se calculan salud y pensión: salario de la quincena, recargos y horas extras. |
| Modo exacto | Cálculo en minutos con precisión decimal. |
| Modo compatible | Replica el redondeo del Excel (décimas de hora). |

## Responsabilidades

| Perfil | Puede |
| --- | --- |
| Consulta (`nomina.view`) | Ver la calculadora, turnos, novedades, empleados, parámetros e histórico. |
| Validación (`nomina.validar`) | Todo lo anterior + registrar turnos y novedades, importar turnos, calcular y guardar validaciones. |
| Parámetros (`nomina.parametros.edit`) | Administrar empleados, parámetros legales y festivos. |
| Exportación (`nomina.exportar`) | Descargar el Excel de liquidaciones. |
| Liquidación oficial (`nomina.liquidar`) | Reservado para la liquidación oficial futura. |

## Desarrollo

### 1. Registrar empleados

En **Empleados**, registre cédula, nombre, salario mensual, deducción fija por quincena y fecha de vigencia. El módulo es independiente de la ficha de Gestión Humana: puede validar sin esperar a que la ficha esté completa.

### 2. Programar turnos del mes

En **Turnos** la pantalla muestra la programación completa del mes: una fila por **empleado programado** en ese mes con su cédula, nombre, cargo y teléfono, y una columna por día (1 al 31) más la columna **HRS** con el total de horas. Los meses son independientes: programar a alguien en enero no lo muestra en febrero.

- **Capturar un día:** haga doble clic en la celda del día (o ubíquela con el tabulador y pulse Enter). Se abre el modal con los turnos que ya tenía esa fecha; elija la **hora** y los **minutos** de entrada y salida en los selectores (formato militar 24 h, por ejemplo 06:00 o 18:30), y si aplica el segundo turno. El modal muestra la duración del día y, si la salida es menor o igual a la entrada, el turno termina al día siguiente. Al guardar se reemplazan los turnos de ese día.
- **Jornadas frecuentes:** los botones D 06–14, T 14–22, N 18–06, N 22–06 y L 06–18 completan entrada y salida de una vez; **Quitar turno** limpia el segundo turno.
- **Vaciar un día:** dentro del mismo modal use **Vaciar día** para dejar la fecha sin programación.
- **Programar empleados:** el botón de la barra superior abre un modal con las personas que ya existen en el catálogo de nómina y aún no están en el mes. Busque por cédula o nombre, marque una o varias casillas (o **Marcar todos**) y pulse **Agregar a la programación**. Aquí no se crean empleados: si la persona no existe, regístrela primero en la pestaña **Empleados**.
- **Quitar de la programación:** cada fila tiene un botón para retirar a la persona del mes; el sistema pide confirmación. Sus turnos guardados se conservan y la persona vuelve a quedar disponible para programarla después.
- **Eliminar turnos de varios días:** pulse el ícono de papelera de la barra. La grilla entra en modo eliminación: haga clic en cada día que quiera borrar (se eliminan todos los turnos de ese empleado en esa fecha), use **Seleccionar todo el mes** o **Limpiar selección**. El botón **Borrar seleccionados (n)** pide una sola confirmación antes de eliminar.
- **Cambiar de periodo:** use el filtro **Periodo** para elegir mes y año; el resumen superior indica cuántos empleados tienen programación y cuántas horas suma el mes.
- **Domingos y festivos** se resaltan en la grilla para ubicar los turnos con recargo.
- **Masivo:** descargue la **plantilla**, llene `FECHA`, `CEDULA`, `ENTRADA1`, `SALIDA1` y, cuando aplique, `ENTRADA2` y `SALIDA2`, y suba el archivo con el ícono de carga. Cada fila reemplaza los turnos de ese día para ese empleado.

### 3. Registrar novedades

En **Novedades**, elija el tipo, el rango de días y una nota. Cada novedad se expande a una fila por día. La columna **Efectos** indica el impacto que trae el tipo:

- **Descuenta auxilio:** el día no paga auxilio de transporte.
- **Salario:** el día no se paga como salario base de la quincena.
- **Base de horas:** el día no se trabaja; sus turnos no cuentan y ese tiempo no se convierte en hora extra.

Las banderas se copian del tipo al registrar la novedad, así que un cambio posterior en el catálogo no altera lo ya registrado.

### 4. Calcular

En **Calculadora**:

1. Elija empleado, año, mes y modo de cálculo (exacto para operación, compatible para conciliar con el Excel).
2. Opcionalmente registre el área que valida y el TVF de cada quincena.
3. Deje marcado **Guardar resultado en el histórico** si quiere conservar la validación.
4. Pulse **Calcular quincenas**.

El resultado muestra el neto del mes, recargos + extras, deducciones y, para cada quincena, salario, valor hora, recargos, extras, auxilio, TVF, IBC, salud + pensión, otras deducciones, T-DEV y el detalle por día (básica, recargos, extras y total trabajado).

### 5. Consultar y exportar

En **Histórico** filtre por empleado, año y mes; busque por nombre o cédula desde el buscador de la tabla y descargue el Excel con las hojas **Liquidaciones**, **Detalle días** y **Segmentos**.

### 6. Administrar parámetros

En **Parámetros** registre una nueva vigencia cuando cambie el SMMLV, el auxilio, los porcentajes o los divisores. No se edita el pasado: cada periodo usa la vigencia que corresponde a sus fechas. También puede agregar o eliminar festivos.

En la sección **Tipos de novedad** puede crear tipos nuevos y editar sus banderas (descuenta auxilio, afecta salario, afecta base de horas, activo y orden). Los cambios aplican solo a novedades nuevas: las ya registradas conservan las banderas con las que se crearon.

## Control de cambios

| Fecha | Cambio |
| --- | --- |
| 2026-12-10 | Primera entrega del módulo: calculadora, turnos (manual e importación), novedades, empleados, parámetros, histórico con export y auditoría. |
| 2026-12-10 | Turnos pasa a programación mensual en grilla: cédula, nombre y turnos de todo el mes con total de horas, modal por día (doble clic), vaciar día y opción de agregar empleados. |
| 2026-12-10 | Las novedades indican su impacto (auxilio, salario o base de horas) y se guarda una copia al registrarlas, para que cambios posteriores del tipo no alteren lo ya registrado. |
| 2026-12-10 | Turnos permite programar el mes con empleados que ya existen (sin crearlos) y quitar a cada persona de la programación sin borrar sus turnos. Las horas se eligen con selectores de hora y minuto en formato militar. |
| 2026-12-11 | Turnos incorpora el modo eliminación: seleccione varios días con el ícono de papelera y bórrelos con una sola confirmación. |
| 2026-12-11 | En Parámetros puede crear y editar los tipos de novedad y sus banderas (auxilio, salario y base de horas). |
| 2026-12-11 | El IBC ya no incluye el TVF: se calcula solo con salario de la quincena, recargos y horas extras. |
