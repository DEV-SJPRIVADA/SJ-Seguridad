# Servicio al cliente (FO-GI-22)

Tablero de Calidad para el formato FO-GI-22: casos de petición, queja, reclamo y sugerencia, con seguimiento, evidencia y dashboard.

## Rutas

Prefijo `calidad/servicio-cliente`, nombre `calidad.servicio-cliente.*`, middleware `auth`, `active`, `password.changed`.

| Pestaña | Permiso | Ruta |
| --- | --- | --- |
| Dashboard | `servicio_cliente.fo_gi_22.view` (o `.edit`, `.delete`, `.import`) | `calidad.servicio-cliente.dashboard` |
| FO-GI-22 | el mismo | `calidad.servicio-cliente.fo-gi-22.index` |
| Catálogos | `servicio_cliente.parameters.edit` | `calidad.servicio-cliente.catalogos` |

Permisos de la pestaña FO-GI-22 (cada uno es independiente; ninguno implica otro salvo el bypass):

| Permiso | Alcance |
| --- | --- |
| `servicio_cliente.fo_gi_22.view` | Ver dashboard y listado, filtrar y exportar |
| `servicio_cliente.fo_gi_22.edit` | Crear y editar casos, observaciones y adjuntos |
| `servicio_cliente.fo_gi_22.delete` | Eliminar casos desde el listado (papelera + modal) |
| `servicio_cliente.fo_gi_22.import` | Descargar plantilla, ejecutar la carga masiva y bajar el reporte de errores |

Cualquiera de los cuatro abre la pestaña (`canViewFoGi22` los considera). `manage.users` hace bypass en todos. La migración `2026_12_16_100000_grant_servicio_cliente_delete_and_import_to_existing_editors` otorgó `delete` e `import` a quien ya tenía `edit`, salvo a los roles `super-admin` y `administrador` (esos se asignan a mano en Admin).

El listado incluye el historial de cambios (`fo-gi-22.historial`) para quien puede ver la pestaña. No usa un permiso nuevo.

La pantalla de catálogos reutiliza el tablero de tarjetas de Parámetros de requisiciones. Al abrir un catálogo, el panel completo (alta y tabla) usa el ancho centrado de la bandeja de Compras: el contenido principal en portátil y 1440px en pantallas mayores. La tabla muestra **id** y **nombre** (el texto del selector), más estado y acciones. Código y orden no se editan en la UI; el código se genera al crear y se conserva al editar.

El alta y la edición de FO-GI-22 reutilizan el esquema de Solicitar personal: secciones numeradas, franja de datos y guía lateral. El contenido del formulario mide 1440px en portátil y en pantallas mayores. Las pestañas del tablero no cambian de ancho.

El tablero en el menú usa `view.board.calidad.servicio_cliente`. `manage.users` hace bypass. La clave de tablero solo existe en el área `calidad`.

## Datos

| Tabla | Uso |
| --- | --- |
| `servicio_cliente_tipologias` | Semilla: Petición, Queja, Reclamo, Sugerencia |
| `servicio_cliente_fuentes` | Semilla: Correo electrónico, Encuesta, Página web, Telefónica, WhatsApp |
| `servicio_cliente_procesos` | Proceso afectado del caso. Nace con los procesos del sistema (`calidad_mt_gi_11_procesos`); editable en Catálogos |
| `servicio_cliente_categorias` | Vacío al instalar |
| `servicio_cliente_casos` | Caso. Consecutivo global. Ciudad = `requisition_cities`. Cliente externo = `commercial_clients`, salvo los históricos importados que no existen en la matriz (`commercial_client_id` nulo, nombre en `cliente_nombre`) |
| `servicio_cliente_consecutivos` | Secuencia del folio (una fila, `id = 1`). Arranca en `config('servicio_cliente.consecutivo.inicial') - 1` = 855, así el primer caso es 856 |
| `servicio_cliente_caso_observaciones` | Historial de seguimiento. Alta, edición y eliminación quedan en el log. |
| `servicio_cliente_caso_adjuntos` | PDF, JPG y PNG en disco `local` |

La columna `proceso_id` enlaza cada caso con el catálogo `servicio_cliente_procesos`. Se muestra como columna **Proceso** en el listado FO-GI-22, como selector en el formulario y en el dashboard, y como columna en el Excel. El catálogo nace con los procesos del sistema y se mantiene en la pestaña Catálogos. El filtro por proceso aplica en el listado y en el dashboard.

**Responsable** es texto libre (`servicio_cliente_casos.responsable`, 150 caracteres). No tiene catálogo ni tabla propia: se escribe en el formulario, en la plantilla de carga masiva y se filtra con un campo de texto que busca coincidencias parciales en el listado y en el dashboard. Se persiste en mayúsculas como el resto de textos libres.

**Cliente del caso** (`cliente_nombre`): siempre se guarda el nombre visible. Para un caso externo vinculado se copia de `commercial_clients` en mayúsculas; para interno es `SJSEGURIDAD`. Un caso histórico importado sin coincidencia en la matriz conserva el nombre del Excel con `commercial_client_id` nulo, y el formulario permite vincularlo después.

Regla de seguridad del campo `cliente_nombre`: solo se acepta cuando el caso ya existe **y** no tiene vínculo comercial (caso histórico). En el alta y en casos vinculados la columna se rechaza con la regla `prohibited`, para que el formulario no pueda crear o desvincular casos saltándose la matriz comercial. El importador llena el nombre por el parámetro `clienteNombreHistorico` de `ServicioClienteCasoService::create()`, nunca por el payload del formulario.

## Reglas de cálculo

- **Consecutivo**: monotónico desde `servicio_cliente_consecutivos` (primer folio 856 vía `servicio_cliente.consecutivo.inicial`). Borrar un caso no devuelve el número; la carga masiva puede traerlo en el Excel.
- **Fecha de ejecución** = fecha de recepción. No es editable.
- **Plazo** = 10 días hábiles posteriores a la recepción (ese día no cuenta). Lunes a viernes, sin festivos.
- **Días** = días hábiles inclusivos desde la recepción hasta la verificación (`DIAS.LAB.INTL`, fin de semana sáb-dom). Sin verificación, o si la verificación es anterior, queda vacío.
- **Cliente interno:** nombre fijo `SJSEGURIDAD`. El tipo **Usuario** (`ServicioClienteCaso::TIPO_USUARIO`) tiene el mismo efecto: nombre fijo, `commercial_client_id` nulo y sin selector de la matriz comercial. Los tipos vigentes viven en `config('servicio_cliente.tipos_cliente')` (interno, usuario, externo), y el filtro del listado acepta cualquiera de esas claves. La carga masiva sigue resolviendo solo Interno/Externo.
- **Cerrado:** exige al menos un adjunto en el formulario. No se borra el último archivo de un caso cerrado. Excepción: la carga masiva puede crear un caso cerrado sin evidencia (no sube archivos).
- **Borrado del caso:** definitivo, con modal de aceptación y snapshot en auditoría (`module` `servicio_cliente`). Exige `servicio_cliente.fo_gi_22.delete`: `edit` **no** lo habilita. La papelera del DataTable y el modal de confirmación solo se renderizan con ese permiso; el endpoint responde 403 sin él.
- Textos libres en mayúsculas (`UppercaseFormText`).

## UI

- Listado DataTables `serverSide`. Encabezado del informe consolidado sobre los filtros (`CONSOLIDADO DE PETICIONES, QUEJAS, RECLAMOS, SUGERENCIAS Y FELICITACIONES — Diciembre 2026 — Versión 4`; texto en la vista `fo-gi-22.blade.php`, se actualiza cada versión del formato). Los filtros van en dos líneas: catálogos (tipo, tipología, fuente, proceso) más el responsable en texto arriba y rangos de recepción, verificación y plazo abajo, con Buscar y Limpiar al extremo derecho. La toolbar de la tabla concentra, de izquierda a derecha, Historial de cambios, Exportar, Carga masiva (solo `.import`) y Nuevo caso (solo `.edit`). Eficacia en botones. La columna **Proceso** (`proceso_id`) es ordenable y entra en la búsqueda global; **Responsable** también es ordenable y se busca por texto.
- **Encabezado fijo:** el `div` de la tabla lleva `req-manage-shell__table` y el script de la vista (`setupFoGi22TableScroll`) acota el alto de `.req-manage-table-scroll` al viewport, igual que Cursos registros y Desvinculaciones. El scroll ocurre dentro de la tabla, así el `thead` se mantiene visible al recorrer los registros. El sticky azul lo aporta `areas/compras/041-compras.css` a todo `.req-manage-page`; `114-calidad-servicio-cliente.css` solo evita que el título del consolidado y la toolbar se compriman.
- Export `BaseExport`: hoja Casos y hoja Observaciones, con los filtros activos. Tope `servicio_cliente.export.max_rows` (10000).

### Carga masiva (solo altas)

`ServicioClienteImportService` + `ServicioClienteImportTemplateExport`. Rutas `fo-gi-22.plantilla` (GET), `fo-gi-22.import` (POST) y `fo-gi-22.import-report` (GET, token del reporte). Permiso: `servicio_cliente.fo_gi_22.import` (propio; `edit` ya no lo habilita). El botón de la toolbar y el modal `fo-gi-22-masivos` solo se renderizan con ese permiso.

- Plantilla Excel (fila 1 = claves, fila 2 = etiquetas, datos desde la fila 3): `consecutivo`, `fecha_recepcion`, `tipo_cliente`, `tipologia`, `fuente`, `cliente`, `ciudad`, `descripcion`, `categoria`, `correccion`, `accion_realizar`, `responsable`, `proceso`, `eficacia`, `fecha_verificacion`, `observaciones`.
- Catálogos y cliente externo se resuelven **por nombre** (sin distinguir mayúsculas); solo se aceptan ítems activos. El **responsable** es texto libre y se guarda en mayúsculas; solo se valida que no esté vacío y que no supere 150 caracteres.
- **Clientes de la matriz comercial**: la comparación es tolerante, ignora tildes, puntuación y forma societaria (`SAS`, `S.A.S.`, `LTDA`, `LIMITADA`), para que el historial antiguo coincida con el nombre actual. Si dos fichas de la matriz colapsan a la misma clave (duplicado típico de una re importación), **gana la que tiene servicios activos**, que es la que muestra el listado de Comercial; el estado del cliente se deriva de `activeOperationalServices`, no de una columna. Si el empate persiste (varias activas o ninguna), la fila se reporta para revisión manual en vez de asignarse al azar.
- **Carga inicial histórica** (`servicio_cliente.import.cliente_sin_matriz`, por defecto `true`): un cliente externo que no exista en la matriz entra al caso **sin vínculo comercial** (`commercial_client_id` nulo) y conserva el nombre del Excel en `cliente_nombre`. Al conciliar la matriz, poner la bandera en `false` para volver al modo estricto. Un caso histórico sin vínculo se puede seguir editando y se puede vincular después eligiendo el cliente en el formulario; al vincularlo, el nombre se toma de la matriz comercial.
- **Reporte de errores**: cada fila fallida registra el campo real (`cliente`, `tipologia`, `fuente`, `proceso`, `ciudad`, `responsable`, `tipo_cliente`, `eficacia`, `consecutivo`), no siempre Tipología.
- **Consecutivo**: lo asigna la secuencia `servicio_cliente_consecutivos` (arranque `servicio_cliente.consecutivo.inicial` = 856), no `max(consecutivo)`. Si el Excel trae la columna `consecutivo`, se respeta ese folio y la secuencia avanza si el número es mayor; un número repetido se reporta como fila con error. Borrar el último caso **no** recicla el folio.
- **Observaciones**: varias en una celda separadas con `|`; se guardan en mayúsculas con el usuario que importó.
- **Eficacia Cerrado**: se importa aunque el caso quede sin evidencia (la carga masiva no sube archivos). El formulario sí sigue exigiendo adjunto para cerrar.
- El plazo se calcula igual que en el formulario (10 días hábiles).
- Filas con error no se guardan; el resultado abre `<x-import-result-modal>` con conteos y reporte `.xlsx` descargable. Tope `servicio_cliente.import.max_rows` (2000).
- Dashboard con el chrome de Gestión Humana (`gh-area-dashboard-page`): filtros en panel, seis KPI en una fila y gráficos en filas de 2 + 2 + 1 (tipo de solicitud + estado de proceso; fuente + categoría; Recurrencia sola a todo el ancho). Los botones **Filtrar** y **Limpiar filtros** cierran la fila de filtros al extremo derecho (`__filter-actions` con `margin-left: auto`). JS: `resources/js/servicio-cliente-dashboard-charts.js`.
- Los KPI Abiertos, En proceso, Cerrados y Vencidos abren FO-GI-22 con ese recorte y conservan tipo, tipología, fuente, proceso, responsable y rangos de fecha del dashboard. Vencido es plazo ya cumplido y caso no cerrado (`vencidos=1`).
- Listado FO-GI-22: sin `eficacia` en la URL se asume **En proceso** (`ServicioClienteDatatableService::listFiltersFromRequest`); `eficacia=todos` no filtra. DataTables arranca en `pageLength: 10` (opciones 10, 25, 50, 100).
- Recurrencia: clientes con 2 o más casos, agrupados por mes, trimestre, semestre o año. El panel muestra el gráfico de periodos y, debajo, la lista de clientes recurrentes (no se superponen: el gráfico tiene altura fija y la lista va en su propio bloque con scroll). Con muchos periodos las etiquetas del eje se inclinan y achican para no encimarse.
  - Altura del gráfico: `servicio-cliente-dashboard-charts.js` mide la caja del contenedor (`resolveChartHeight`) y pasa píxeles a Apex. No volver a `chart.height: '100%'`: el padre del gráfico también contiene la lista de clientes, y el `100%` hacía que el SVG creciera sobre la tabla.
- Carga inicial del dashboard: sin `recepcion_desde` / `recepcion_hasta` en la URL, el rango se completa con el **mes en curso** (`ServicioClienteDatatableService::dashboardFiltersFromRequest`). Enviar el formulario con ambas fechas vacías muestra todo el histórico. El listado FO-GI-22 no hereda este valor por defecto.

## Roles

`super-admin` recibe el catálogo completo vía `app:sync-permissions`. El seeder también entrega el paquete al rol `administrador`. No hay permiso anterior que migrar.

## Pruebas

`tests/Unit/Calidad/ServicioClienteBusinessDaysServiceTest.php`  
`tests/Feature/Calidad/ServicioClienteBoardAccessTest.php`  
`tests/Feature/Calidad/ServicioClienteFoGi22Test.php`  
`tests/Feature/Calidad/ServicioClienteDashboardTest.php`  
`tests/Feature/Calidad/ServicioClienteImportTest.php`
