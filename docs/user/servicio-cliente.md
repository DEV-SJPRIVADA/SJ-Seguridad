# Servicio al cliente — Guía de usuario

## Objetivo

Registrar y hacer seguimiento a las peticiones, quejas, reclamos y sugerencias del formato **FO-GI-22**, ver indicadores y exportar lo filtrado a Excel.

## Alcance

Tablero **Servicio al cliente** en el área **Calidad**, con tres pestañas:

- **Dashboard** — totales, abiertos, en proceso, cerrados, vencidos y promedio de días hábiles; gráficos por tipología, categoría, estado, fuente y recurrencia del mismo cliente.
- **FO-GI-22** — listado, filtros, alta, edición, observaciones, archivos, eliminación y carga masiva. Cada acción de escritura tiene su propio permiso.
- **Catálogos** — tipología, fuente, proceso y categoría. Solo quien tenga permiso de catálogos.

**En esta versión:**

- Arriba de **Filtros** aparece el título del informe: **CONSOLIDADO DE PETICIONES, QUEJAS, RECLAMOS, SUGERENCIAS Y FELICITACIONES — Diciembre 2026 — Versión 4**.
- Los filtros van en **dos líneas**: los selectores (tipo de cliente, tipología, fuente, proceso) y el **responsable** como campo de texto arriba, y las fechas (recepción, verificación y plazo) abajo. Al extremo derecho de esa segunda línea quedan **Buscar** y **Limpiar filtros**; **Exportar**, **Carga masiva** y **Nuevo caso** están en la barra de la tabla, junto al contador de registros y al historial de cambios.
- **Carga masiva** (solo crear casos): descargue la plantilla, llene una fila por caso y súbala. Los catálogos se escriben por nombre y las observaciones se separan con `|`. La columna **N° consecutivo** es opcional: si la deja vacía el sistema numera; si la llena, se respeta ese folio (no puede repetirse). Las filas con error no se guardan y se pueden descargar en un reporte. Requiere el permiso **FO-GI-22: Carga masiva**, que se asigna aparte del de edición.
- **Carga inicial histórica:** si el nombre del cliente del Excel no existe en la matriz comercial de Comercial, el caso **sí se crea**: queda con el nombre tal como vino y sin vínculo al cliente. El sistema reconoce diferencias de escritura (tildes, puntos, `S.A.S.` vs `SAS`, `LTDA`), así que el historial viejo coincide con el cliente actual cuando corresponde. Si el mismo cliente aparece dos veces en la matriz (una ficha activa y otra inactiva), se toma **la activa**. Al abrir uno de esos casos aparece **Vincular a la matriz comercial**: al elegir el cliente, el caso toma el nombre oficial. Solo se reportan para revisarlos a mano los casos en que las dos fichas están activas o ninguna lo está.
- El **reporte de errores** señala la columna real que falló (cliente, tipología, fuente, ciudad, responsable, fecha), no siempre tipología.
- El **consecutivo** lo asigna el sistema y empieza en **856** (el histórico anterior no está en el sistema). El número no se reutiliza: si elimina el último caso, el siguiente sigue avanzando.
- Si el cliente es **interno** o **usuario**, el nombre queda **SJSEGURIDAD**. Si es **externo**, se elige de los clientes de Comercial.
- La **fecha de ejecución** es la misma de recepción.
- El **plazo de respuesta** son 10 días hábiles después de la recepción (sin contar ese día y sin festivos).
- Los **días** son los hábiles de lunes a viernes entre la recepción y la verificación, contando ambos días si son hábiles. Sin verificación, la casilla queda vacía.
- No se puede dejar el caso en **Cerrado** sin un archivo PDF, JPG o PNG al usar el formulario. La carga masiva sí puede crear casos cerrados, pero quedan sin evidencia hasta que suba el archivo.
- Las **observaciones** se agregan, corrigen o eliminan. Cada cambio queda en el log.
- En FO-GI-22, el icono de historial abre los cambios registrados del tablero.
- Eliminar un caso lo borra de verdad, pide confirmación y queda registrado en la auditoría. El icono de la papelera solo aparece si su usuario tiene el permiso **FO-GI-22: Eliminar**; tener permiso de edición no basta.
- El Excel respeta los filtros activos e incluye una hoja de observaciones.
- Tipología y fuente ya vienen cargadas. Los procesos nacen con los del sistema. La categoría se crea en Catálogos antes del primer caso; el **responsable** se escribe directamente en el caso.

## Definiciones

| Término | Significado |
| --- | --- |
| Caso | Un registro FO-GI-22. |
| Eficacia | Abierto, En proceso o Cerrado. |
| Vencido | El plazo ya pasó y el caso no está cerrado. |
| Recurrencia | El mismo cliente aparece más de una vez en el periodo (mes, trimestre, semestre o año). |
| Evidencia | Archivo PDF, JPG o PNG del caso. |
| Proceso | Catálogo con el proceso afectado por el caso (columna **Proceso** del listado). Se mantiene en Catálogos. |

## Responsabilidades

| Quién | Qué hace |
| --- | --- |
| Consulta (`FO-GI-22: Ver`) | Ve el dashboard y el listado, filtra y exporta. No modifica. |
| Edición (`FO-GI-22: Editar`) | Crea y edita casos, comenta y adjunta. No elimina ni ejecuta la carga masiva si no tiene esos permisos. |
| Eliminar (`FO-GI-22: Eliminar`) | Borra casos desde el listado, con confirmación y registro en auditoría. |
| Carga masiva (`FO-GI-22: Carga masiva`) | Descarga la plantilla, importa casos desde Excel y baja el reporte de errores. |
| Catálogos | Mantiene tipología, fuente, proceso y categoría. La tabla muestra el id y el nombre del selector. |
| Administrador de usuarios | Asigna el tablero y los permisos. El rol administrador trae de base Ver, Editar y Catálogos; **Eliminar** y **Carga masiva** se asignan a mano en Admin. |

## Desarrollo

1. Entre a **Calidad → Servicio al cliente**.
2. Si va a registrar casos, cree al menos una **categoría** en Catálogos.
3. En **FO-GI-22**, use **Nuevo caso**. Complete recepción, tipo de cliente, ciudad, tipología, fuente, categoría, **responsable** (texto libre), proceso y los textos.
4. Para cerrar, adjunte la evidencia en el mismo formulario o después, en la sección Adjuntos, y pase la eficacia a **Cerrado**.
5. Agregue observaciones cada vez que haya seguimiento.
6. Filtre el listado y exporte a Excel si necesita el archivo. Al entrar, el listado muestra los casos **En proceso** y la tabla muestra 10 registros por página (puede cambiarla a 25, 50 o 100). Los botones de eficacia están debajo de los demás filtros.
7. Para cargar varios casos, pulse el icono de **Carga masiva** en la barra de la tabla (entre Exportar y Nuevo caso), descargue la **plantilla**, complétela y use **Importar**. Al terminar se abre el resumen con los casos creados y las filas con error; el reporte se descarga desde ese mismo aviso.
8. En el dashboard, elija el grano de **Recurrencia** (mes, trimestre, semestre o año) y el rango de recepción. Al entrar, el rango viene con el **mes en curso**; si limpia las dos fechas y busca, verá todo el histórico. **Abiertos**, **En proceso**, **Cerrados** y **Vencidos** abren el listado FO-GI-22 ya filtrado.
9. En el panel **Recurrencia**, el gráfico de arriba muestra cuántos clientes repitieron por periodo y la lista de abajo detalla cada cliente con **2 o más casos** (pase el mouse sobre un nombre recortado para verlo completo).

## Control de cambios

| Fecha | Cambio |
| --- | --- |
| 2026-11-06 | Primera versión del tablero (FEAT-049). |
| 2026-11-06 | Catálogos: misma pantalla que Parámetros de requisiciones. La tabla muestra id y nombre. |
| 2026-11-06 | Nuevo caso: mismo esquema visual que Solicitar personal. |
| 2026-11-06 | El formulario no muestra ejecución ni días hábiles; esos datos quedan en el listado. |
| 2026-11-06 | Al crear un caso se vuelve al listado. Las observaciones se editan y eliminan con registro en el log. |
| 2026-11-06 | El dashboard sigue el informe de Gestión Humana. Esos cuatro indicadores abren FO-GI-22 filtrado. |
| 2026-11-23 | La columna «Resp. seguimiento» pasa a llamarse **Proceso** en el listado, el formulario y el Excel. |
| 2026-11-23 | **Proceso** deja de ser texto libre: ahora es un selector del catálogo de Procesos, con filtro en el listado y en el dashboard. El catálogo nace con los procesos del sistema. |
| 2026-12-11 | Título del consolidado (Diciembre 2026, Versión 4) arriba de Filtros. Filtros en dos líneas con las acciones al extremo derecho. Nueva **Carga masiva** de casos (solo altas) con plantilla, observaciones por `|` y reporte de errores. |
| 2026-12-15 | **Responsable** deja de ser catálogo: se escribe como texto en el caso y se filtra con un campo de texto en el listado y el dashboard. Los casos existentes conservan su responsable. |
| 2026-12-16 | Nuevo **Tipo de cliente** «Usuario» en el alta y la edición: mismo efecto que **Interno** (el cliente queda en SJSEGURIDAD, sin vínculo a la matriz comercial). |
| 2026-12-16 | Dashboard: **Filtrar** y **Limpiar filtros** pasan al extremo derecho de la fila de filtros. Los gráficos se reordenan en tres filas: tipo de solicitud + estado de proceso, fuente + categoría, y Recurrencia sola a todo el ancho. |
