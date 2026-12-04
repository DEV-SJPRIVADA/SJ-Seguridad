# Acreditaciones — Guia de usuario

> Documentacion operativa para usuarios finales. Ubicacion: `docs/user/acreditaciones.md`.

## Objetivo

Apoyar a Gestión Humana en el control del personal acreditado: vigencia de la acreditación, solicitudes en trámite, estados automáticos, el catálogo de cargos (Manager, APO, Informe y Acreditación), el **histórico diario** de los Excel que entrega la APO, las **validaciones** que cruzan Ficha activa, Acreditados y el reporte del día, la generación del archivo **APO SuperVigilancia** para envío externo (**Export Apo**) y la consulta de indicadores en el **Dashboard**.

## Alcance

Aplica al tablero **Acreditaciones** en **Gestión Humana**, con pestañas:

- **Dashboard** — lectura: KPIs por estado, filtros (fecha solicitud, cargo APO, estado en ficha, año) y gráficos. Por defecto solo empleados **activos en ficha**. Los filtros actualizan KPIs y gráficos.
- **Acreditados** — listado paginado, filtros, alta/edición/eliminación, exportar a Excel y carga masiva con plantilla. Con permiso de edición, el icono de cola **Nuevos sin acreditación** muestra personas que entraron a ficha y aún no tienen registro acreditado (acciones icon-only: **Nuevo acreditado** u **Omitir** si no aplica; icono Excel para exportar la cola).
- **Reporte Diario** — carga diaria de uno o dos Excel de la APO (En proceso y/o Acreditados APO), consulta por fecha, filtros, exportar e histórico de cargas. Es un **archivo histórico** de lo que envió la APO ese día; **no** actualiza por sí solo el listado de Acreditados ni Ficha.
- **Validaciones** — solo con permiso de edición: elige una fecha de reporte, comprueba que ese día tenga **ambos** Excel APO cargados, ejecuta el cruce y obtiene **cuatro colas** para actuar (abrir Ficha, editar o crear acreditado) y exportar. Los resultados viven **solo en pantalla** de esa corrida (no hay histórico de validaciones guardado).
- **Export Apo** — solo con permiso de edición. Grilla editable como Cartas: agregar/quitar filas, pegar varias cédulas, completar a mano o con prefill de ficha/acreditado. Los datos fijos de empresa se toman del Catálogo. Desde Acreditados o Validaciones, **Cargar en Export Apo** abre esta pestaña con las filas ya precargadas (si marca varios cargos de la misma persona, llega una fila por cada uno).
- **Catálogo** — solo con permiso de edición: administrar las filas de cargos (Manager / APO / Informe / Acreditación) y los **parámetros de empresa** usados en Export Apo (Nit, razón social, direcciones, etc.; una sola fila editable).

**En esta versión (Acreditados):**

- Si la cédula está en **Ficha empleados**, el nombre y el cargo se toman de la ficha. Si no, puede capturarlos a mano o traerlos en el Excel de importación.
- El **tipo** de acreditación es el **CARGO APO** del catálogo. Una misma persona puede tener varias acreditaciones si el CARGO APO es distinto.
- Si se vuelve a cargar la misma cédula con el mismo CARGO APO, el sistema **actualiza** el registro existente (no duplica).
- El **estado** (ACREDITADO, EN PROCESO, POR VENCER, DESACREDITADO) lo calcula el sistema; no se elige en el formulario ni en el Excel.
- Debe indicarse al menos una fecha: vigencia de acreditación **o** fecha de solicitud.
- El campo **CARGO** se toma del cargo en **Ficha**; no se edita a mano ni se toma del Excel de importación.
- Al eliminar un registro, se borra de forma definitiva (no queda en papelera).
- Los estados se recalculan también de forma automática cada noche según el calendario.

**En esta versión (Reporte Diario):**

- Se pueden subir **uno o los dos** archivos en la misma operación (En proceso, Acreditados APO, o ambos).
- La **fecha del reporte** es la del día del Excel APO (hoy o hacia atrás; no se permiten fechas futuras). Por defecto es hoy.
- Si esa fecha y ese origen ya tenían datos, el sistema pide **confirmar el reemplazo**. Al reemplazar solo se pisa el origen que se vuelve a subir; el otro se conserva.
- No hace falta que la cédula exista en Ficha. En **En proceso** el Estado del Excel se guarda tal cual. En **Acreditado APO**, si la fila trae fecha Vigen.Acr, el Estado (APO) queda como **ACREDITADO**.
- No hay versiones del mismo día: la última carga de ese origen **reemplaza** la anterior.

**En esta versión (Validaciones):**

- Solo quien tiene permiso de **edición** ve y usa esta pestaña (igual que Catálogo y Export Apo).
- Antes de ejecutar, el día elegido debe tener cargados **En proceso** y **Acreditado APO** en Reporte Diario. Si falta uno, el sistema lo indica y no corre el cruce.
- Hay que pulsar **Ejecutar validaciones**; no se corre solo al abrir la pantalla ni al cambiar la fecha.
- Las cuatro colas muestran pendientes de cruce y de vigencia; desde ellas se puede abrir Ficha (si tiene permiso de Ficha), editar un acreditado o crear uno con la cédula ya cargada.
- Se puede exportar cada cola o un Excel consolidado (una hoja por cola). Si sale y vuelve, o pasa mucho tiempo, debe volver a ejecutar.

**En esta versión (Export Apo):**

- Solo con permiso de **edición**. Quien solo consulta **no** ve esta pestaña.
- Usted arma la grilla (filas + varias cédulas). Si la cédula está en acreditado o ficha, se precarga; si no, completa a mano. Los campos fijos de empresa (Nit, dirección, etc.) no se editan aquí.
- Desde Acreditados o Validaciones, **Cargar en Export Apo** trae las filas seleccionadas ya completadas (una fila por acreditado; si la cola no tiene acreditado, por cédula).
- El nombre del archivo sigue el patrón `APO` + Nit + fecha + correlativo del día.
- Género en el archivo: **1** (masculino) o **2** (femenino).

**En esta versión (Dashboard):**

- Visible con permiso de **consulta**. Muestra KPIs por estado, filtros y gráficos (estado, cargo APO, tendencia). No permite generar ni editar desde aquí.

## Definiciones

| Término | Significado |
| --- | --- |
| Acreditado | Registro de una persona acreditada (o en trámite) para un tipo de cargo APO concreto. |
| Cédula | Número de documento. En Acreditados debe existir en Ficha empleados. |
| Nombre completo | En Acreditados: de la ficha si existe; si no, del formulario o Excel. En Reporte Diario: nombre armado desde el Excel APO. |
| CARGO | Cargo del empleado en Ficha. Se completa al buscar la cédula; en import se ignora la columna Excel. |
| CARGO APO | Tipo de acreditación (por ejemplo VIGILANTE, ESCOLTA). Define la unicidad junto con la cédula en Acreditados. En Validaciones es el valor que se compara con el **Cargo** del Excel APO. En Export Apo define el número de cargo de acreditación (Gestionar cargos) y con él los tipos de curso válidos (Tipos de curso con ese número en «cargo acredit»). |
| VIGEN.ACR | Fecha de **vencimiento** de la acreditación (Acreditados o columna del Excel Acreditados APO). |
| Fecha de solicitud | Fecha en que se inició un trámite de acreditación o renovación. |
| Renovaciones | Campo manual del trámite de renovación: **Solicitado** o **Renovado** (opcional). |
| ACREDITADO | Estado calculado en Acreditados: vigencia vigente y sin solicitud en curso (más de 21 días hasta el vencimiento). |
| EN PROCESO | Estado calculado en Acreditados: hay fecha de solicitud (tiene prioridad aunque la vigencia esté vencida). |
| POR VENCER | Estado calculado en Acreditados: la vigencia vence en 21 días o menos (y no hay solicitud). |
| DESACREDITADO | Estado calculado en Acreditados: la vigencia ya venció (y no hay solicitud). |
| Catálogo de cargos | Lista de filas Manager / APO / Informe / Acreditación que validan el CARGO APO usable. |
| Parámetros Export Apo | Datos de empresa (Nit, razón social, teléfono, direcciones, etc.) que se repiten en todas las filas del archivo SuperVigilancia. Se editan en Catálogo. |
| Plantilla de importación | Archivo Excel vacío con columnas listas para carga masiva de Acreditados. |
| Reporte Diario | Histórico de snapshots diarios de los Excel que entrega la APO (Enproceso y Acreditados APO). |
| Fecha de reporte | Día al que pertenece el Excel APO (no necesariamente el día en que se subió el archivo). También es la fecha que se valida en Validaciones. |
| Origen | Tipo de archivo del snapshot: **Enproceso** o **Acreditado APO**. |
| Reemplazo | Volver a cargar un origen en una fecha que ya tenía datos; borra la versión anterior de ese origen. |
| Validaciones | Cruce operativo entre Ficha activa, Acreditados y el Reporte Diario de un día. |
| Gate / condición de carga | Requisito de que ese día tenga **ambos** orígenes APO cargados antes de poder ejecutar. |
| Cola | Listado de resultados de una validación (hay cuatro tipos). |
| Ficha activa sin acreditación | Empleado activo en Ficha que no tiene ninguna acreditación registrada. |
| Ausente del reporte | Acreditado cuyo par cédula + CARGO APO no aparece en el reporte del día (ni en Enproceso ni en Acreditado APO). |
| EN PROCESO ya acreditado en APO | Acreditado en estado EN PROCESO en el sistema cuyo par sí figura como Acreditado APO en el reporte del día. |
| Vencidas / por vencer | Acreditados en DESACREDITADO o POR VENCER (según el estado del sistema; no depende del reporte). |
| Export Apo | Generación del archivo SuperVigilancia (`.xls`) a partir de candidatos seleccionados. **No** es el botón de exportar el listado de Acreditados, el de Reporte Diario ni el de Validaciones. |
| Vista previa (preview) | Revisión en pantalla de Valida / motivo **antes** de descargar el `.xls`. |
| Novedad blanda | Problema corregible o aceptable (sin curso, código vacío, etc.). El aviso puede permitir incluirla en el archivo. |
| Novedad dura / bloqueo | Ficha incompleta (faltan datos de identidad obligatorios). Esa fila **nunca** se exporta. |
| Política de vigencia (cursos) | Criterio para aceptar el curso: solo **VIGENTE**, o **VIGENTE + ACTUALIZAR**. |
| CódigoCurso | Código APO del tipo de curso (campo CURSOS en Catálogo Cursos). |
| Dashboard | Pantalla de lectura con KPIs, filtros y gráficos de acreditados. |

## Responsabilidades

| Perfil | Puede |
| --- | --- |
| Consulta (ver tablero + permiso de consulta) | Ver **Dashboard**, Acreditados y Reporte Diario (filtrar, exportar, ver listado de cargas). No crea, edita ni elimina; no ve Catálogo, **Validaciones** ni **Export Apo**; no importa ni carga reportes. |
| Operativo (permiso de edición) | Todo lo anterior + crear/editar/eliminar acreditados, descargar plantilla, importar Excel de Acreditados, administrar Catálogo (cargos y parámetros Export Apo), **cargar o reemplazar** los Excel del Reporte Diario, **usar Validaciones** y **generar Export Apo** (Validar, modal de novedades, descarga). |
| Con permiso de gestión en Ficha | Además, desde Validaciones puede usar **Abrir Ficha** cuando la cédula está vinculada a una ficha. Sin ese permiso la cola se ve igual, pero la acción no aparece. |
| Administración de usuarios | Asignar el tablero y los permisos de Acreditaciones (y Ficha, si aplica) a quienes correspondan (no vienen por defecto al rol usuario/administrador). |

## Desarrollo

### Entrar al tablero

1. En el menú de **Gestión Humana**, abra **Acreditaciones**.
2. Por defecto entra a la pestaña **Acreditados**.
3. Use las pestañas superiores: **Dashboard** (consulta), Acreditados, **Reporte Diario**, y —si tiene edición— **Validaciones**, **Export Apo** y **Catálogo**.

### Consultar el Dashboard

1. Abra la pestaña **Dashboard**.
2. Use los filtros (fecha de solicitud, cargo APO, estado en ficha, año de tendencia) si quiere acotar el universo. Por defecto solo se cuentan empleados **activos en ficha** (alineado con Acreditados/export); elija «Desvinculados» o «Todos (ficha)» para ampliar.
3. Revise los KPIs por estado y los gráficos (incluye tendencia de solicitudes y de vencimientos VIGEN.ACR); al cambiar un filtro se actualizan juntos. Pulse un KPI para abrir **Acreditados** ya filtrado (estado del KPI y los filtros activos del dashboard: cargo APO, estado ficha y fechas de solicitud).
4. Esta pantalla es solo lectura; para generar el archivo use **Export Apo**.

### Registrar o editar un acreditado

1. En **Acreditados**, pulse el botón para agregar (o el lápiz de una fila para editar).
2. Indique la **cédula**: el sistema busca el nombre en Ficha. Si la cédula no está en Ficha, no podrá guardar. En edición la identidad queda bloqueada; use el icono de cambiar persona si debe corregir cédula.
3. El **CARGO** se completa solo desde Ficha (solo lectura). Elija el **CARGO APO** del listado del catálogo (buscador) y, si aplica, observaciones.
4. Indique al menos una fecha: **VIGEN.ACR** y/o **fecha de solicitud**.
5. Revise el **estado** que muestra el sistema (solo lectura; se recalcula al guardar) y pulse **Guardar cambios**.
6. Si ya existía la misma cédula con el mismo CARGO APO, estará editando ese registro (no se crea otro).
7. Al guardar una edición, la lista conserva los **filtros activos** (búsqueda, cargo, CARGO APO, fechas, chips de perfil y estado en ficha): puede seguir revisando el mismo subconjunto sin volver a filtrar.
8. Si edita desde un listado filtrado, el registro editado queda **fijado** en la vista aunque su nuevo estado, cargo o vigencia ya no cumpla el filtro. Así puede editar uno por uno sin que las filas desaparezcan. Verá un aviso con el número de **registros fijados** y el botón **Actualizar vista**. La vista de trabajo se descarta al cambiar o limpiar los filtros, al recargar la página o al pulsar **Actualizar vista**. El Excel y la selección masiva respetan esa misma vista; el aviso no cambia los datos.

### Filtrar, exportar y eliminar (Acreditados)

1. Use los filtros (estado de acreditación, cédula, **varias cédulas** con el icono de lista, cargo, CARGO APO, rango de fechas de vigencia) y los chips **En perfil / Sin perfil** y **Activos / Desvinculados / Todos (ficha)**. Por defecto aparecen **todos** los acreditados (con o sin ficha); la columna **EN PERFIL** indica si la cédula está en Ficha. Si una **cédula** tiene más de un registro (por ejemplo varios CARGO APO), aparece en **rojo** en la columna Cédula. El filtro de varias cédulas es exacto (coma, salto de línea o `;`, máximo 500) y **no** guarda historial. En pantallas de escritorio y portátil los campos van en la primera fila y los botones en la segunda: **chips de texto a la izquierda** y **botones de icono a la derecha** (filtrar, varias cédulas, limpiar y exportar; pase el cursor para ver la ayuda). En laptop, la columna **Acciones** queda fija a la derecha al desplazar la tabla horizontalmente, para que **Editar/Eliminar** sigan visibles.
2. Con permiso de edición puede marcar filas (o «seleccionar todos» del filtro, todas las páginas) y usar **Actualizar seleccionados** para poner la misma observación, fecha de solicitud, **VIGEN.ACR** y/o renovaciones a varios a la vez. Los campos vacíos del modal no se cambian; si pone fecha de solicitud, el estado pasa a EN PROCESO. Si pone **VIGEN.ACR** (con o sin Renovado), se **borra** la fecha de solicitud de cada fila y, si tenía una, se agrega en observaciones una línea `Última solicitud: dd/mm/yyyy` (sin borrar el resto del texto; si escribió observaciones en el modal, primero se aplica ese texto y luego la línea). El mismo criterio aplica al **editar** un acreditado cuando cambia VIGEN.ACR.
3. Con filas marcadas, el botón icono **Cargar en Export Apo** abre Export Apo con esas personas ya en la grilla (una fila por registro, conservando el cargo). El botón **Actualizar** sigue sirviendo para cambiar observaciones, fechas o renovaciones en el listado, no para exportar.
4. Use **Nuevo** o **Editar** para un registro puntual. El estado se calcula solo; no se elige a mano.
5. Para Excel del listado, use el icono de Excel: se descarga según los filtros actuales. Incluye el estado calculado.
6. Para eliminar, confirme en el aviso: el registro desaparece de forma permanente.

### Carga masiva de Acreditados (importación)

1. Con permiso de edición, descargue la **plantilla** de importación.
2. Complete las filas a partir de la fila de datos (no borre los encabezados). Incluya cédula y CARGO APO. En **VIGEN.ACR** puede ir una fecha, quedar vacío o decir «en proceso» (queda sin vigencia y el estado pasa a **EN PROCESO**). El nombre y el **CARGO** en Excel se ignoran (el sistema usa Ficha). No agregue columna de estado.
3. Suba el archivo desde el modal de carga masiva.
4. Revise el resumen: filas nuevas, actualizadas y fallidas. Si hay fallos, descargue el reporte mientras esté disponible.
5. Causas frecuentes de fallo: sin nombre/cargo cuando la cédula no está en Ficha, CARGO APO no activo en catálogo, o texto inválido en VIGEN.ACR (que no sea fecha ni «enproceso»).

### Cargar el Reporte Diario (Excel APO)

1. Abra la pestaña **Reporte Diario**. Por defecto verá las filas del **día de hoy** (si aún no hay carga, la tabla estará vacía).
2. Con permiso de edición, pulse la acción para **cargar reporte**.
3. Elija la **fecha del reporte** (hoy o un día anterior; no se admite futuro).
4. Adjunte el archivo de **Enproceso**, el de **Acreditados APO**, o ambos. Debe subir al menos uno.
5. Confirme el envío. Al terminar verá un resumen (filas correctas y con error por cada origen). Si hay fallos, puede descargar el reporte de errores mientras esté disponible.
6. Si la fecha ya tenía datos, el modal muestra el aviso **antes** de enviar: marque **Confirmar reemplazo**, elija el/los Excel y pulse Cargar. Si envía sin confirmar, el navegador bloquea el envío (sin perder los archivos); marque el check y vuelva a pulsar Cargar. Solo si la página se recarga por un error del servidor deberá volver a elegir los archivos.
7. Las filas sin número de documento (IdNum) u otros errores de fila no detienen toda la carga: se omiten y aparecen en el reporte de fallos. Si los encabezados del Excel no coinciden con lo esperado, **no se guarda** ningún cambio de esa carga (debe corregir el archivo).
8. No es necesario que la persona exista en Ficha. Este listado **no** alimenta la pestaña Acreditados por sí solo; el cruce se hace en **Validaciones**.

### Consultar histórico, filtrar y exportar (Reporte Diario)

1. Cambie la **fecha** del filtro para ver otro día ya cargado.
2. Filtre por **origen** (Todos, Enproceso o Acreditado APO) y use la búsqueda por cédula, nombre o cargo.
3. Use **Ver cargas** para ver el historial de fechas cargadas (quién cargó cada origen, cuándo y cuántas filas). Al elegir una fecha se muestra su listado.
4. Exporte a Excel con el icono correspondiente: se descarga según los filtros activos (fecha, origen y búsqueda).

### Ejecutar Validaciones

1. Con permiso de edición, abra la pestaña **Validaciones**.
2. Elija la **fecha de reporte** (por defecto hoy; no se admite futuro).
3. El sistema indica si ese día tiene **ambos** orígenes APO cargados:
   - Si no hay carga o falta Enproceso / Acreditado APO, verá el mensaje y un enlace a **Reporte Diario**. Complete la carga allí y vuelva.
   - Si ambos están cargados, podrá usar **Ejecutar validaciones**.
4. Pulse **Ejecutar validaciones**. No se ejecuta solo al entrar ni al cambiar la fecha; al cambiar la fecha se limpian los resultados hasta una nueva ejecución.
5. Tras ejecutar verá el resumen de conteos y las **cuatro colas**. En las colas de Acreditados **no** entran desvinculados; las cédulas **sin perfil sí** aparecen. La cola **Ficha activa sin acreditación** sigue siendo solo personal activo en Ficha. Si una **cédula** aparece más de una vez en la misma cola (por ejemplo varios CARGO APO), se muestra en **rojo** en la columna Cédula. Cada cola tiene **filtros** propios (cédula, **varias cédulas**, nombre y campos de la cola); en **Ficha activa sin acreditación** el **Cargo Ficha** es un selector con los cargos activos del catálogo de Ficha; en **EN PROCESO en sistema / ACREDITADO en APO** puede filtrar también por **VIGEN.ACR APO** (fecha). El **Cargo Ficha** (el cargo que figura en la Ficha del empleado) aparece como columna justo después de **Nombre** en las cuatro colas, se puede filtrar en todas y también sale en los **exports** (por cola y consolidado). Use la lupa para aplicar y la X para limpiar. Los resultados son de esa corrida en pantalla; si sale y vuelve, o la sesión de resultados expiró, debe ejecutar de nuevo.
6. Las **cuatro colas** tienen casilla por fila y «seleccionar todos» del filtro actual (todas las páginas del filtro). **Cargar en Export Apo** abre la grilla de Export Apo: en colas con acreditado, una fila por registro (con su cargo); en **Ficha activa sin acreditación**, por cédula. También puede crear el registro con **Nuevo**.
7. En **Acreditado ausente del reporte del día** y **EN PROCESO en sistema / ACREDITADO en APO**, al marcar una o varias filas aparece el botón **Actualizar** (con el número de seleccionados). Abre el mismo modal **Actualizar seleccionados** de la pestaña Acreditados: complete observaciones, fecha de solicitud, **VIGEN.ACR** y/o renovaciones y pulse **Aplicar cambios**. Se procesan todos los seleccionados y vuelve a esta misma corrida con el mensaje de confirmación; los campos vacíos no se modifican. Después, **vuelva a ejecutar validaciones** para refrescar las colas.

### Interpretar las cuatro colas

| Cola | Qué significa | Qué puede hacer |
| --- | --- | --- |
| Ficha activa sin acreditación | Persona **activa** en Ficha que no tiene ninguna acreditación en el sistema. Muestra **Cargo Ficha** y **Tipo** (Operativo si el área de la requisición es Operaciones; Administrativo si tiene otra área; vacío si no hay requisición vinculada). No incluye desvinculados. | Abrir Ficha (si tiene permiso) o **Nuevo acreditado** con la cédula ya precargada. |
| Acreditado ausente del reporte del día | Hay acreditación en el sistema, pero ese par cédula + **CARGO APO** no aparece en el Excel APO del día (ni Enproceso ni Acreditado APO). Muestra **Cargo Ficha** si hay perfil. No incluye desvinculados; **sí** incluye cédulas sin perfil. | Abrir Ficha, **Editar** el acreditado o marcar varias filas y usar **Actualizar** para aplicar los mismos datos de acreditación. Revise si el texto del Cargo en el Excel coincide con el CARGO APO (mismo texto normalizado; no basta con que «contenga» palabras parecidas). |
| EN PROCESO en sistema / ACREDITADO en APO | En el sistema sigue EN PROCESO y en el reporte del día (origen Acreditado APO) ya figura ese par. Muestra **Cargo Ficha** y **VIGEN.ACR APO**. No incluye desvinculados; **sí** incluye sin perfil. | Abrir Ficha, **Editar** o marcar varias filas y usar **Actualizar** (por ejemplo actualizar vigencia / solicitud de varios según el trámite real). |
| Vencidas / por vencer | Acreditados en DESACREDITADO o POR VENCER. No depende del reporte del día. Muestra **Cargo Ficha**. No incluye desvinculados; **sí** incluye sin perfil. | Abrir Ficha o **Editar**. |

Tras crear o editar desde una cola, conviene **volver a ejecutar** para refrescar los listados. No hay marca de «revisado».

### Exportar resultados de Validaciones

1. Con una corrida activa (después de Ejecutar), use el export de **cada cola** o el **consolidado** (un archivo con una hoja por cola). Cada export incluye **Cargo Ficha** con el mismo orden de la tabla (justo después de Nombre).
2. Si no ha ejecutado o los resultados ya no están disponibles, el sistema pedirá que ejecute de nuevo antes de descargar.

### Generar Export Apo (SuperVigilancia)

1. Con permiso de edición, abra la pestaña **Export Apo**. Si llegó con **Cargar en Export Apo**, las filas ya vienen precargadas (una por acreditado seleccionado, con su cargo; o por cédula si no hay acreditado).
2. Use **+** para agregar filas, la basura para quitar, o el icono de lista para **pegar varias cédulas**. Al salir de la cédula (o al pegar el lote) el sistema intenta precargar desde acreditado/ficha; si no hay datos, complete la grilla a mano. **Fecha vinc.** sale siempre como el **día anterior** (no la fecha de ingreso de la ficha) y se puede editar. **Código curso, NIT escuela y Nro** se traen de la pestaña Cursos: el curso de expedición más reciente cuyo tipo corresponda al número de cargo de acreditación (Gestionar cargos → Tipos de curso), **sin importar si está vigente, por actualizar o vencido**. Si la cédula no está en Acreditados se usa el cargo del perfil. Debajo de la cédula aparecen avisos en naranja (no impiden generar): cargo de Acreditados distinto al del perfil, cargo que no está en Gestionar cargos (debe registrarlo en el catálogo) o sin registro en Acreditados. Si no hay curso del cargo, esos campos quedan vacíos para completarlos a mano. Si la persona tiene varias acreditaciones (por ejemplo ESCOLTA y SUPERVISOR) y usted **cambia el Cargo** de la fila, el sistema busca automáticamente el curso de esa cédula para el nuevo cargo y reemplaza Código curso, NIT escuela y Nro (mientras busca aparece «Buscando curso…»); si no tiene curso de ese cargo, esos campos quedan vacíos con el aviso correspondiente.
3. Use **Acreditar .xls** o **Retirar**. Confirme la descarga `.xls` (hojas ApoDatos + Retiros). El correlativo del día es único para esa fecha.

### Administrar Catálogo (solo edición)

1. Abra la pestaña **Catálogo**.
2. Cree o edite filas: CARGO MANAGER, CARGO APO, CARGO INFORME, CARGO ACREDITACIÓN, activo y orden.
3. Si un CARGO APO está en uso en acreditados, el sistema **no permite** eliminarlo cuando es la última fila activa de ese APO, ni renombrarlo. Puede desactivar la fila o ajustar Manager / Informe / Acreditación.
4. Los valores de CARGO APO activos son los que aparecen al registrar o importar acreditados. En Validaciones el cruce usa ese CARGO APO frente al Cargo del Excel APO: conviene que coincidan en redacción.
5. En la misma pestaña, revise o edite la sección **Parámetros Export Apo** (Nit, razón social, tipo documento, establecimiento, teléfono, direcciones, departamento, ciudad, educación y discapacidad). Es una sola fila: esos valores se repiten en todas las filas del archivo SuperVigilancia. Guarde los cambios antes de generar un export.

### Cómo se calcula el estado (referencia — solo Acreditados)

Sin intervención manual:

1. Si hay **fecha de solicitud** → **EN PROCESO**.
2. Si no hay vigencia (**VIGEN.ACR** vacío) → **EN PROCESO**.
3. Si no hay solicitud y la **vigencia ya venció** → **DESACREDITADO**.
4. Si no hay solicitud y la vigencia vence en **21 días o menos** → **POR VENCER**.
5. En cualquier otro caso con vigencia vigente → **ACREDITADO**.

El sistema también recalcula estos estados de madrugada según el calendario.
En **Reporte Diario** el estado o la vigencia del Excel se muestran tal como vienen de la APO; no pasan por este cálculo.  
En **Validaciones**, la cola de vencidas usa el estado ya calculado del acreditado; el resto de colas cruzan datos de Ficha, Acreditados y el snapshot del día.  
En **Export Apo** no hay universo automático: usted arma las filas. El curso se toma el más reciente del cargo, aunque esté vencido.

## Control de cambios

| Version | Fecha | Autor | Descripcion del cambio |
| --- | --- | --- | --- |
| 1.44 | 2026-12-04 | Feature | Validaciones: **Cargo Ficha** como columna justo después de Nombre en las colas **EN PROCESO en sistema / ACREDITADO en APO** y **Vencidas / por vencer**, con filtro propio en ambas y también en los exports (por cola y consolidado). |
| 1.43 | 2026-11-17 | Feature | Validaciones: en las colas **Acreditado ausente del reporte del día** y **EN PROCESO en sistema / ACREDITADO en APO** puede seleccionar varias filas y usar **Actualizar** para guardar los datos de acreditación en todas a la vez. |
| 1.42 | 2026-11-13 | Feature | Export Apo queda solo la grilla (desaparece Automática). **Cargar en Export Apo** precarga las filas seleccionadas, una por acreditado/cargo. |
| 1.41 | 2026-10-22 | Corrección | Export Apo Manual: la lista de opciones de Cargo, Género, Código curso y NIT escuela se abre debajo del campo (antes salía sobre el menú de procesos). |
| 1.40 | 2026-10-22 | Feature | Export Apo Manual: al cambiar el Cargo de una fila se trae el curso de esa cédula para el nuevo cargo (código, NIT escuela y Nro). |
| 1.39 | 2026-10-20 | Feature | Acreditados: todos los botones del filtro quedan en la segunda fila (botones de texto a la izquierda, iconos a la derecha). |
| 1.38 | 2026-10-19 | Feature | Acreditados: vista de trabajo al editar un listado filtrado; los registros editados quedan fijados y visibles, con aviso y botón **Actualizar vista**. |
| 1.37 | 2026-10-19 | Feature | Acreditados: columna Acciones fija a la derecha al desplazar la tabla, visible en laptop. |
| 1.36 | 2026-10-19 | Feature | Acreditados: botones de filtro en segunda fila (chips a la izquierda, iconos a la derecha) y la edición conserva los filtros activos al guardar. |
| 1.35 | 2026-10-16 | Feature | Validaciones: cédulas que se repiten en la misma cola se marcan en rojo. |
| 1.34 | 2026-10-16 | Feature | Export Apo: acepta cursos familia E (p. ej. E.VIGILANCIA EDUCATIVA) además de F y R. |
| 1.33 | 2026-10-16 | Feature | Acreditados: al poner/cambiar VIGEN.ACR se limpia la fecha de solicitud y se guarda en observaciones como «Última solicitud». |
| 1.32 | 2026-10-16 | Feature | Validaciones: en colas de Acreditados solo se excluyen desvinculados (sin perfil sí entra). |
| 1.31 | 2026-10-16 | Feature | Validaciones: excluye desvinculados. Export Apo Automática: candidatos POR VENCER y DESACREDITADO (sin EN PROCESO). |
| 1.30 | 2026-10-16 | Feature | Acreditados: cédulas con más de un registro se marcan en rojo. |
| 1.29 | 2026-10-16 | Feature | Dashboard Acreditaciones: gráficos con etiquetas de valores y títulos centrados. |
| 1.28 | 2026-10-16 | Feature | Dashboard Acreditaciones: clic en KPI abre Acreditados con el filtro correspondiente. |
| 1.29 | 2026-10-22 | Fix | Export Apo: curso según número de cargo de acreditación (Gestionar cargos → Tipos de curso); aviso si el cargo de Acreditados y del perfil no coinciden o no están en el catálogo. Manual: cualquier vigencia y también sin acreditado. |
| 1.27 | 2026-10-16 | Feature | Validaciones: Ficha activa sin acreditación con casillas por cédula; Cargar en Export Apo abre Manual precargado. |
| 1.29 | 2026-10-16 | Feature | Al eliminar un acreditado o cargo del catálogo aparece un modal de confirmación. |
| 1.28 | 2026-10-16 | Feature | Export Apo: Fecha vinc. por defecto = día anterior (Automática y Manual). |
| 1.27 | 2026-10-16 | Feature | Cola Nuevos sin acreditación: exportar a Excel (cédula, nombre, cargo, encolado). |
| 1.26 | 2026-10-16 | Feature | Validaciones: selección de fila / todos del filtro en las 4 colas; filtro VIGEN.ACR APO en EN PROCESO ya acreditado. |
| 1.25 | 2026-10-16 | Feature | Acreditados: Actualizar seleccionados permite cambiar también VIGEN.ACR. |
| 1.24 | 2026-10-16 | Feature | Export Apo Manual: fechas con selector de fecha; Género, Cargo, Código curso y NIT escuela con búsqueda; diseño de grilla mejorado. |
| 1.23 | 2026-10-16 | Feature | Export Apo Manual: modo Automática/Manual, grilla editable, prefill ficha/acreditado, Acreditar/Retirar sin Valida. |
| 1.22 | 2026-10-15 | Feature | Acreditados: columna EN PERFIL, chips En perfil/Sin perfil y estado ficha; alta e import sin ficha (nombre/cargo manual o Excel). |
| 1.21 | 2026-10-14 | Feature | Export Apo: Acreditar/Retirar con aviso de éxito; Retirar limpia; Acreditar revalida sin borrar el preview. |
| 1.20 | 2026-10-02 | Feature | Cola Nuevos sin acreditación: acciones de fila y volver pasan a iconos. |
| 1.19 | 2026-09-29 | Feature | Filtro varias cédulas (modal, exacto, max 500, sin historial) en Acreditados, Validaciones, Export Apo preview y Cursos registros; export respeta el filtro. |
| 1.18 | 2026-09-29 | Feature | Dashboard: por defecto solo empleados activos en ficha; filtro Estado ficha (activos/desvinculados/todos). |
| 1.17 | 2026-09-29 | Feature | Dashboard: quita candidatos/novedad/corridas Export Apo; filtros + gráficos ApexCharts. |
| 1.16 | 2026-09-28 | Feature | Acreditados/Validaciones: Cargar en Export Apo; quitar fila en preview; fuera de universo = bloqueo. |
| 1.15 | 2026-09-28 | Feature | Export Apo: se elimina listado DT/filtros; Validar muestra solo preview con columnas APO. |
| 1.14 | 2026-09-28 | Feature | Export Apo: se restaura Preview SuperVigilancia; match F\|R acepta `cargo_acredit` como código de catálogo. |
| 1.13 | 2026-09-28 | Feature | Export Apo: pantalla vacía hasta Validar; columnas tipo/estado curso solo en vista. |
| 1.12 | 2026-09-28 | Documentador | FEAT-039: Export Apo (preview, modal novedades, `.xls`, parámetros en Catálogo) + Dashboard; Genero 1/2; sin placeholders. |
| 1.11 | 2026-09-25 | Feature | CARGO (Acreditados/masivos) derivado de Ficha `position_name`; columna Excel CARGO se ignora. |
| 1.10 | 2026-09-25 | Feature | Validaciones: filtros por cola; cola sin acreditación muestra Cargo Ficha + Tipo (admin/operativo vía área requisición). |
| 1.9 | 2026-09-25 | Documentador | FEAT-038: Validaciones operativa (gate ambos orígenes, Ejecutar, 4 colas, acciones, export cola+consolidado). Placeholders restantes: Dashboard, Export Apo. |
| 1.8 | 2026-09-24 | Documentador | FEAT-037: Reporte Diario APO (carga 1–2 Excel, replace parcial, histórico, filtros y export). Placeholders restantes: Dashboard, Validaciones, Export Apo. |
| 1.7 | 2026-09-24 | Feature | Import masivo: VIGEN.ACR vacío o «enproceso» carga con vigencia vacía y estado EN PROCESO. |
| 1.6 | 2026-09-24 | Feature | Acreditados: columna/filtro RENOVACIONES (Solicitado / Renovado); orden FECHA SOLICITUD → OBSERVACIONES; también en Actualizar seleccionados. |
| 1.5 | 2026-09-24 | UI | Modal «Actualizar seleccionados»: chrome unificado, preview de filas, Aplicar cambios. |
| 1.4 | 2026-09-24 | UI | Modal editar acreditado: chrome unificado, identidad bloqueable, CARGO APO searchable-select. |
| 1.3 | 2026-09-24 | Feature | Acreditados: selección masiva + modal observaciones/fecha solicitud. |
| 1.2 | 2026-09-24 | Feature | Acreditados: filtro «Estado en ficha» (por defecto solo activos; opción desvinculados/todos). |
| 1.1 | 2026-09-23 | UI | Acciones de Acreditados (filtros, export, modales) como iconos Lucide. |
| 1.0 | 2026-09-23 | Documentador | Version inicial FEAT-036: tablero Acreditaciones (Acreditados, Catálogo, import/export; placeholders Dashboard/Reporte/Validaciones/Export Apo). |
