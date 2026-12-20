# Nómina — Guía de usuario

> Documentación operativa para usuarios finales. Ubicación: `docs/user/nomina.md`.

## Objetivo

Validar el costo de nómina por quincena (turnos, recargos, horas extras, novedades y TVF) antes de la liquidación oficial, con el mismo resultado que la calculadora de Excel y un histórico consultable y exportable.

## Alcance

Aplica al módulo **Nómina** del menú lateral. Es transversal: un usuario de Programación, Planeación o Comercial puede recibirlo con permisos. Cada usuario opera **los datos de su propia área** (ver más abajo). La liquidación oficial de Administración y Financieros será un permiso y una pantalla aparte.

Pestañas disponibles según permisos:

- **Calculadora** — elige empleado, año, mes y modo de cálculo; opcionalmente registra el área que valida y el TVF de cada quincena; calcula y guarda.
- **Turnos** — registra uno o dos turnos por día, importa turnos desde Excel/CSV y descarga la plantilla.
- **Novedades** — lista las novedades registradas por empleado, tipo y rango de fechas. La captura se hace en **Turnos**.
- **Empleados** — catálogo del módulo con cédula, nombre, salario y deducción fija.
- **Parámetros** — vigencias de SMMLV, auxilio, porcentajes, divisores y festivos.
- **Histórico** — liquidaciones guardadas, con filtros, búsqueda y export a Excel.

### Aislamiento por área

El módulo respeta el área del usuario (`area_key` del usuario). Cada persona ve y edita **solo** los empleados, turnos, novedades, programaciones y liquidaciones de **su área**; un administrador ve todas. Como consecuencia:

- Los empleados que usted registra quedan en su área y no aparecen a otras áreas.
- Si un enlace apunta a un empleado de otra área, la acción se rechaza.
- **Parámetros**, **Festivos** y **Tipos de novedad** son de toda la empresa: los ve y los comparte todo el mundo, sin importar el área.
- Si su usuario no tiene área asignada, las pantallas muestran un aviso y no listan registros: solicite el ajuste a un administrador.
- Si la liquidación de un empleado y quincena ya la guardó **otra área**, el sistema no la sobrescribe: muestra el área y el autor que la validó antes.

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

Un administrador asigna estos perfiles en **Administración → Usuarios → Acceso y permisos**, en el grupo **Simulador Nómina** de *Funcionalidades transversales*. Se combinan con el área base del usuario, que es la que limita los datos que ve.

## Desarrollo

### 1. Registrar empleados

En **Empleados**, registre cédula, nombre, salario mensual, deducción fija por quincena y fecha de vigencia. El módulo es independiente de la ficha de Gestión Humana: puede validar sin esperar a que la ficha esté completa.

Con `nomina.parametros.edit` cada fila ofrece tres acciones:

- **Editar (lápiz):** abre el modal con nombre, notas, área (solo el administrador la puede mover), salario, deducción fija y fecha de vigencia. La **cédula no se edita**: identifica a la persona en toda la empresa. Si cambia el salario o la deducción y elige una fecha posterior a la vigencia actual, el sistema cierra el tramo anterior el día previo y guarda una **nueva vigencia**, así los periodos ya liquidados conservan su salario. Si solo corrige el nombre o la fecha no cambia, no se crea un registro nuevo.
- **Activar / inactivar (ícono de usuario):** retira al empleado de los listados sin borrar nada.
- **Eliminar (papelera):** pide confirmación y borra el empleado junto con sus turnos, novedades, TVF y vigencias de salario. **No se permite si el empleado ya tiene liquidaciones en el Histórico**: en ese caso la papelera aparece deshabilitada y el sistema sugiere inactivarlo para conservar las validaciones guardadas.

### 2. Programar turnos del mes

En **Turnos** la pantalla muestra la programación completa del mes: una fila por **empleado programado** en ese mes con su cédula, nombre, cargo y teléfono, y una columna por día (1 al 31) más la columna **HRS** con el total de horas. Los meses son independientes: programar a alguien en enero no lo muestra en febrero.

- **Capturar un día:** haga doble clic en la celda del día (o ubíquela con el tabulador y pulse Enter). Se abre el modal con los turnos que ya tenía esa fecha; elija la **hora** y los **minutos** de entrada y salida en los selectores (formato militar 24 h, por ejemplo 06:00 o 18:30), y si aplica el segundo turno. El modal muestra la duración del día y, si la salida es menor o igual a la entrada, el turno termina al día siguiente. Al guardar se reemplazan los turnos de ese día.
- **Jornadas frecuentes:** los botones D 06–14, T 14–22, N 18–06, N 22–06 y L 06–18 completan entrada y salida de una vez; **Quitar turno** limpia el segundo turno.
- **Vaciar un día:** dentro del mismo modal use **Vaciar día** para dejar la fecha sin programación.
- **Programar empleados:** el botón de la barra superior abre un modal con las personas que ya existen en el catálogo de nómina y aún no están en el mes. Busque por cédula o nombre, marque una o varias casillas (o **Marcar todos**) y pulse **Agregar a la programación**. Aquí no se crean empleados: si la persona no existe, regístrela primero en la pestaña **Empleados**.
- **Quitar de la programación:** cada fila tiene un botón para retirar a la persona del mes; el sistema pide confirmación. Sus turnos guardados se conservan y la persona vuelve a quedar disponible para programarla después.
- **Eliminar turnos de varios días:** pulse el ícono de papelera de la barra. La grilla entra en modo eliminación: haga clic en cada día que quiera borrar o mantenga presionado y arrastre para marcar varios días de una vez (con ratón o pantalla táctil; al llegar al borde la grilla se desplaza sola). Se eliminan todos los turnos de ese empleado en esas fechas. También puede usar **Seleccionar todo el mes** o **Limpiar selección**. El botón **Borrar seleccionados (n)** pide una sola confirmación antes de eliminar.
- **Cambiar de periodo:** use el filtro **Periodo** para elegir mes y año; el resumen superior indica cuántos empleados tienen programación y cuántas horas suma el mes.
- **Domingos y festivos** se resaltan en la grilla para ubicar los turnos con recargo.
- **Masivo:** descargue la **plantilla**, llene `FECHA`, `CEDULA`, `ENTRADA1`, `SALIDA1` y, cuando aplique, `ENTRADA2` y `SALIDA2`, y suba el archivo con el ícono de carga. Cada fila reemplaza los turnos de ese día para ese empleado.

#### Programaciones con nombre

Un mes puede tener **varias programaciones con nombre** (por ejemplo «GRUPO NORTE» y «GRUPO SUR»), cada una con su lista de empleados. Sirven para organizar el trabajo y para liquidar un grupo completo de una sola vez.

1. En la barra de Turnos pulse el botón de **Nueva programación** y escriba un nombre (obligatorio) y notas (opcionales). El nombre es único dentro del mes.
2. Con la programación activa, use **Programar empleados** para agregarle personas del catálogo.
3. El filtro **Programación** limita la grilla a una programación o muestra **Todas**.
4. Con una programación activa puede **renombrarla** o **eliminarla**. Al eliminarla se borran también los turnos de sus empleados en ese mes; otros meses y otras programaciones no se tocan.

Un empleado pertenece a **una sola programación por mes**: si lo agrega a otra, se mueve.

#### Series de turnos (ciclos reutilizables)

Una **serie** es un ciclo con nombre que se repite desde un día del empleado. Sirve para rotaciones (por ejemplo, 4 días de trabajo y 4 de descanso) sin capturar día por día.

1. Pulse el **ícono de capas** en la barra de Turnos para abrir **Series de turnos**.
2. Con **Nueva serie** escriba un nombre, una descripción opcional y agregue los días del ciclo. Cada día puede ser **de descanso** o tener hasta dos turnos; se guardan con selectores de hora y minuto. Use las flechas para cambiar el orden y el lápiz para editar un día.
3. Guarde la serie. En la lista puede **Usar** la serie, **Editar** sus días o **Eliminarla** (los turnos ya aplicados no se borran).
4. Al pulsar **Usar**, la grilla entra en **modo serie**: haga clic en el día del empleado desde el que desea empezar.
5. Elija el alcance: **Hasta fin de mes** o **Hasta fin de año**. El sistema repite el ciclo en todos los días calendario (incluidos domingos y festivos).
6. Revise el resumen (fechas, días con turnos, descansos, turnos a registrar y turnos existentes que se reemplazan) y pulse **Confirmar y aplicar**. Los turnos del rango se reemplazan y, si elige año, el empleado queda programado en todos los meses hasta diciembre.

Para salir del modo serie use **Salir del modo serie** o cambie de serie con **Cambiar serie**.

### 3. Registrar novedades

La captura de novedades vive en **Turnos**; la pestaña **Novedades** es solo de consulta.

**Por día (recomendado)**

1. Haga doble clic en el día del empleado en la grilla de Turnos.
2. En la sección **Novedad del día** elija el **Tipo**, la fecha **Hasta** (por defecto el mismo día) y, si aplica, una nota.
3. Pulse **Registrar novedad**. La novedad aparece como chip ámbar en la celda y en la lista del propio modal, donde también puede eliminarla.

**Por rango de días**

1. Pulse el ícono de **calendario con más** en la barra de Turnos.
2. Elija el empleado, el tipo, las fechas **Desde** y **Hasta** (hasta 62 días) y una nota opcional.
3. Confirme con **Registrar novedad**: se crea una fila por cada día del rango.

**Consultar**

En **Novedades** filtre por empleado, tipo de novedad y rango de fechas. La tabla muestra empleado, cédula, fecha, tipo, si descuenta auxilio, los efectos y las notas. La columna **Acciones** permite eliminar un registro mal digitado.

La columna **Efectos** indica el impacto que trae el tipo:

- **Descuenta auxilio:** el día no paga auxilio de transporte.
- **Salario:** el día no se paga como salario base de la quincena.
- **Base de horas:** el día no se trabaja; sus turnos no cuentan y ese tiempo no se convierte en hora extra.

Las banderas se copian del tipo al registrar la novedad, así que un cambio posterior en el catálogo no altera lo ya registrado.

### 4. Calcular

En **Calculadora** elija primero qué desea liquidar en el campo **Liquidar**:

**Un empleado**

1. Seleccione el empleado, año, mes y modo de cálculo (exacto para operación, compatible para conciliar con el Excel).
2. Opcionalmente registre el área que valida y el TVF de cada quincena.
3. Deje marcado **Guardar resultado en el histórico** si quiere conservar la validación.
4. Pulse **Calcular quincenas**.

El resultado muestra el neto del mes, recargos + extras, deducciones y, para cada quincena, salario, valor hora, recargos, extras, auxilio, TVF, IBC, salud + pensión, otras deducciones, T-DEV y el detalle por día (básica, recargos, extras y total trabajado).

**Cómo se reparte la base de horas:** la quincena se liquida en dos bloques (semana 1: días 1 al 7; semana 2: días 8 al 14) más el día 15 suelto. Cada semana consume únicamente sus propias `horas base semana` configuradas en Parámetros: al completarlas, las horas siguientes de esa misma semana se pagan como extra. Una semana **no** hereda horas de la otra, así que un excedente en la primera no reduce la base de la segunda. Es el mismo criterio de la hoja del simulador.

**Programación completa**

1. En **Liquidar** elija **Programación completa**.
2. Seleccione la programación. El año y el mes se ajustan solos al periodo de esa programación.
3. Elija el modo de cálculo, el área que valida y si desea guardar el resultado.
4. Pulse **Calcular quincenas**.

El resultado muestra las tarjetas del grupo (neto, empleados liquidados, T-DEV y deducciones) y un desplegable por empleado con sus dos quincenas. Si alguien no se pudo liquidar (por ejemplo, está inactivo o no tiene ningún salario registrado), aparece en un aviso con el motivo y el resto se liquida igual. Al guardar, cada empleado queda en el histórico con el nombre de la programación.

**Ingresos a mitad de mes:** si la persona tiene salario registrado pero su vigencia empieza después del día 1, el sistema sí la liquida: paga salario base solo por los días cubiertos y muestra una advertencia con los días sin salario. No es necesario que el salario exista desde el inicio del mes.

Si falta un dato obligatorio, el mensaje aparece en rojo arriba y también debajo del campo correspondiente.

### 5. Consultar y exportar

**Ver el detalle de una quincena guardada**

1. En **Histórico**, ubique la fila (una fila = una quincena del empleado).
2. Pulse el **ícono del ojo** de la columna **Acciones**.
3. El modal muestra el mismo desglose de la calculadora: neto de la quincena, advertencias del cálculo, **Devengos**, **Deducciones y bases** y el desplegable **Ver detalle por día** con turnos, novedades y horas por categoría.
4. Desde el pie del modal puede **Exportar a Excel** esa quincena (mismas tres hojas del export general) o **Cerrar**.

Si la liquidación es antigua y no guardó el desglose por día, el modal lo avisa y muestra solo los totales del periodo.

**Eliminar una quincena del histórico**

1. En **Histórico**, ubique la fila del periodo que quedó mal guardado.
2. Pulse el **ícono de la papelera** de la columna **Acciones** (solo aparece si puede calcular y guardar validaciones).
3. Confirme en el aviso: se indica el empleado, el periodo y la quincena, y se advierte que la acción no se puede deshacer.
4. La fila desaparece del histórico y el sistema deja el registro en la auditoría. Si necesita el cálculo de nuevo, vuelva a generarlo desde la **Calculadora**.

Solo se puede eliminar registros de su área; los de otra área no aparecen ni se pueden borrar por enlace.

**Exportar el cálculo antes de guardarlo**

En **Calculadora**, después de revisar el resultado, use **Exportar a Excel** junto a *Calcular quincenas*. Descarga el cálculo con los datos del formulario sin guardarlo en el histórico; funciona igual para un empleado y para una programación completa.

**Histórico**

En **Histórico** filtre por empleado, año y mes; busque por nombre o cédula desde el buscador de la tabla y descargue el Excel completo con las hojas **Liquidaciones**, **Detalle días** y **Segmentos**.

### 6. Administrar parámetros

En **Parámetros** registre una nueva vigencia cuando cambie el SMMLV, el auxilio, los porcentajes o los divisores. Cada periodo usa la vigencia que corresponde a sus fechas.

Si una vigencia quedó mal digitada, corríjala o elimínela desde la columna **Acciones** de la tabla:

- **Editar (lápiz):** abre una ventana con todos los valores de esa vigencia (fechas, SMMLV, auxilio, jornada, porcentajes, IBC, TVF y notas). Guarde con **Guardar cambios**.
- **Eliminar (papelera):** pide confirmación y borra la vigencia. Úselo solo para filas creadas por error.

Las liquidaciones que ya están en el **Histórico** no cambian: cada una guardó los parámetros con los que se calculó. Después de editar o eliminar una vigencia, vuelva a calcular la quincena si necesita reflejar los valores nuevos. También puede agregar o eliminar festivos.

En la sección **Tipos de novedad** puede crear tipos nuevos y editar sus banderas (descuenta auxilio, afecta salario, afecta base de horas, activo y orden). Los cambios aplican solo a novedades nuevas: las ya registradas conservan las banderas con las que se crearon.

### 7. Cómo moverse por las pantallas

- **Filtros:** se abren con la franja **Filtros** sobre la tabla. Los desplegables (empleado, mes) traen buscador; el botón de la lupa aplica y la **X** limpia.
- **Empleados:** la barra superior permite buscar por cédula o nombre y filtrar por estado (Todos / Activos / Inactivos) sin recargar; el botón `+` abre el formulario de registro y la **X** lo cierra. Cada fila tiene lápiz (editar), ícono de usuario (activar/inactivar) y papelera (eliminar, deshabilitada si el empleado tiene histórico).
- **Parámetros:** use las pestañas **Vigencias**, **Festivos** y **Tipos de novedad**; cada pestaña muestra su contador.
- **Calculadora:** el resultado aparece como tarjetas de resumen (neto, T-DEV, recargos + extras, deducciones) y, por quincena, un bloque de devengos y otro de deducciones con el detalle por día en «Ver detalle por día».
- **Acciones de fila:** el lápiz edita (en **Empleados**, abre la ventana de edición; en **Vigencias**, la vigencia); el ícono de usuario activa o inactiva un empleado; la papelera elimina un empleado sin histórico o una vigencia de parámetros; el disquete guarda los cambios de un tipo de novedad.

## Control de cambios

| Fecha | Cambio |
| --- | --- |
| 2026-12-10 | Primera entrega del módulo: calculadora, turnos (manual e importación), novedades, empleados, parámetros, histórico con export y auditoría. |
| 2026-12-10 | Turnos pasa a programación mensual en grilla: cédula, nombre y turnos de todo el mes con total de horas, modal por día (doble clic), vaciar día y opción de agregar empleados. |
| 2026-12-10 | Las novedades indican su impacto (auxilio, salario o base de horas) y se guarda una copia al registrarlas, para que cambios posteriores del tipo no alteren lo ya registrado. |
| 2026-12-10 | Turnos permite programar el mes con empleados que ya existen (sin crearlos) y quitar a cada persona de la programación sin borrar sus turnos. Las horas se eligen con selectores de hora y minuto en formato militar. |
| 2026-12-11 | Turnos incorpora el modo eliminación: seleccione varios días con el ícono de papelera (clic o arrastre, también táctil) y bórrelos con una sola confirmación. |
| 2026-12-11 | Turnos incorpora **series de turnos**: cree ciclos con nombre (días de turno o descanso), úselos sobre un empleado y elíjalos hasta fin de mes o de año con resumen y confirmación previos. |
| 2026-12-11 | En Parámetros puede crear y editar los tipos de novedad y sus banderas (auxilio, salario y base de horas). |
| 2026-12-11 | El IBC ya no incluye el TVF: se calcula solo con salario de la quincena, recargos y horas extras. |
| 2026-12-11 | Las pantallas de Calculadora, Empleados, Parámetros e Histórico estrenan el mismo diseño de Turnos: filtros plegables, pestañas, tarjetas de resumen y tablas con acciones por fila. |
| 2026-12-14 | El simulador queda aislado por **área**: cada usuario ve y edita solo los empleados, turnos, novedades, programaciones y liquidaciones de su área; un administrador ve todas. Parámetros, festivos y tipos de novedad siguen siendo de toda la empresa. Si el usuario no tiene área, la pantalla lo avisa y no lista registros. Una liquidación ya validada por otra área no se sobrescribe. |
| 2026-12-17 | **La base de horas se liquida por semana**: cada bloque (semana 1 y semana 2) consume su propio presupuesto de `horas_base_semana` y lo que excede es hora extra; una semana ya no arrastra horas a la siguiente. Corrige el desfase frente a la hoja del simulador en turnos de 12 h con descansos. |
| 2026-12-17 | **IBC corregido:** el piso y el tope se interpretan como múltiplos del SMMLV (1 y 25). Antes se leían como porcentaje y casi todas las quincenas quedaban topadas en el mismo valor, subestimando salud y pensión. Las liquidaciones guardadas conservan su cálculo: vuelva a calcular la quincena para tomar el valor corregido. |
| 2026-12-17 | El detalle por día marca **Descanso** en todo día sin turnos ni novedad (antes solo si además era festivo). |
| 2026-12-17 | Una novedad que afecta la base de horas descuenta solo la semana a la que pertenece el día. |
| 2026-12-17 | El **Histórico** permite eliminar una quincena guardada desde la papelera de la fila (permiso `nomina.validar`, solo dentro del área propia). La eliminación pide confirmación, queda en la auditoría y no afecta turnos, novedades ni parámetros. |
| 2026-12-17 | En **Parámetros → Vigencias** puede editar (lápiz) o eliminar (papelera) una vigencia registrada. Editar abre una ventana con todos los valores; eliminar pide confirmación. Las liquidaciones ya guardadas conservan los parámetros con los que se calcularon. |
| 2026-12-17 | En **Empleados** cada fila permite **editar** (lápiz) y **eliminar** (papelera). La edición cambia nombre, notas, área (solo administrador) y salario; si el salario cambia con fecha posterior se guarda una nueva vigencia y el tramo anterior queda en el historial. La cédula no se edita. El borrado se bloquea cuando el empleado tiene liquidaciones en el Histórico y, en ese caso, se sugiere inactivarlo. |
