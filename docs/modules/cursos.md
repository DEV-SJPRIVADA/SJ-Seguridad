# Modulo Cursos

> Documentacion tecnica para IAs y desarrolladores. Ubicacion: `docs/modules/cursos.md`.
> Feature: FEAT-032.

## Objetivo

Tablero de area **Gestion Humana** para controlar cursos por persona (vigencia automatica, estado de tramite, documento adjunto, catalogo de tipos, plantilla/import Excel y consulta desde Ficha empleados).

## Alcance actual

- Pestanas **Dashboard**, **Cursos** (registros), **Validaciones** y **Catalogo** (tablero de tarjetas: tipos + escuelas; `?catalog=`).
- Permisos: `view.board.gestion_humana.cursos`, `cursos.view`, `cursos.edit` (bypass `manage.users`). **Validaciones** reutiliza `cursos.view` / `cursos.edit` (sin claves nuevas por pestana).
- **Validaciones** (colas en vivo, DataTables server-side):
  - `sin_curso`: perfiles Ficha **activo** con `requires_courses = true` y sin ninguna fila en `employee_cursos`.
  - `por_actualizar_vencidos`: una fila por curso con vigencia `ACTUALIZAR` o `VENCIDO` de personas activas.
  - Acciones con `cursos.edit`: Agregar curso (sin curso), editar + marcar SOLICITADO (por actualizar/vencidos).
  - Filtros: cédula/nombre en ambas colas; **cargo** (`position_name` exacto, opciones de la cola) solo en `sin_curso`; tipo/vigencia/estado en `por_actualizar_vencidos`. Un solo botón Export Excel (icono selfhst) sobre las colas, enlazado a `activeCola`; respeta filtros. DataTables se inicializa al mostrar la cola e incluye buscador (`search.value`). `?cola=` abre la cola indicada.
  - Coexiste con la cola operativa `?cola=nuevos-sin-curso` en Registros (`employee_curso_pending`; solo `cursos.edit`; encola al **Contratado** vía `EmployeeFichaOnHiredBootstrap` y también al entrar a En ficha / import; idempotente). **Apertura de colas (parámetro `employee_ficha_operation_settings.queues_require_ficha`, default activo):** con el parámetro activado la cola, su contador, el alta de curso por cédula y las colas de **Validaciones** (`sin_curso`, `por_actualizar_vencidos`) excluyen a quien tiene entrada **pendiente** en Ficha (`EmployeeOperationalGate`); desactivado se comporta como antes. Alternar el parámetro no borra ni reencola filas. Ver [`ficha-empleados.md`](ficha-empleados.md#apertura-de-colas-ficha_empleadospolicy). Acciones de fila icon-only: Agregar curso (`plus`) / Omitir (`ban`); volver a registros con icono `arrow-left`.
  - Ficha: `employee_ficha_profiles.requires_courses` (default true). Modal «Nuevo registro»: con check activo exige datos de curso; desactivado solo actualiza ficha (`requires_courses=false`) y omite pending si existe. Editable en ficha solo con `ficha_empleados.manage` (desde 2026-10-28 ya no exige `cursos.edit`).
  - Servicios: `EmployeeCursoValidacionesService`, `EmployeeCursoValidacionesDatatableService`.
- Dashboard: KPIs + graficos ApexCharts; filtros con refresh AJAX (sin boton). **Solo personal activo en Ficha** (`EmployeeCursoListService` con `solo_activos_ficha=true`).
  - KPIs **clicables** → pestaña **Cursos** (`registros`) con el contexto del dashboard (`curso_tipo_id`, fechas, vigencia/estado si aplica) + dimensión del KPI (`vigencia`, `estado` o `sin_documento=1`) y `solo_activos_ficha=1` para alinear el universo del KPI.
  - Graficos con **dataLabels** visibles, títulos centrados y colores por vigencia/estado (mismo criterio que dashboards GH / Acreditaciones).
  - Grafico **Por actualizar / vencidos sin solicitar**: cursos con vigencia `ACTUALIZAR` o `VENCIDO` cuyo estado **no** es `SOLICITADO`, apilados por tipo de curso.
- Registros / export / bulk-selectable: por defecto **solo personal activo en Ficha** (`solo_activos_ficha=1`; se puede desactivar con el chip). Columna **EN PERFIL** (Sí/No según exista fila en `employee_ficha_profiles`). Columna **CARGO** (entre NOMBRE COMPLETO y TIPO CURSO): se lee **en vivo** desde `employee_ficha_profiles.position_name` por la cédula del curso (no se congela en `employee_cursos`); tiene filtro searchable `cargo` (catálogo de cargos distintos de Ficha), entra en el buscador global del DataTable y en el export (`CARGO`). Columna **Cédula**: si la misma cédula tiene más de un registro en `employee_cursos`, se muestra en rojo (`.gh-cedula-duplicate`). Chips: Todos / En perfil / Sin perfil + **Solo ACTUALIZAR** / **Sin documento** / **Solo activos Ficha**. Acepta query `fecha_desde` / `fecha_hasta` (desde dashboard). Alta e import permiten cédulas sin perfil (nombre obligatorio en Excel/manual); si hay ficha se enlaza `employee_ficha_profile_id`.
- Unicidad de registro: `(document_number, numero_curso)`.
- Filtro multi-cédula: query `document_numbers` (exacto, max 500, modal compartido `<x-multi-cedula-filter>`; sin historial). Coexiste con `document_number` parcial.
- Al crear/editar registro: seleccionar **escuela** del catalogo (solo nombre en el selector); se guardan snapshot `escuela_codigo`, `escuela_nit` y `escuela_nombre` (mas FK `curso_escuela_id`).
- Import masivo: la escuela se resuelve automaticamente desde `No.CURSO` (digitos a la izquierda del primer `-`, p. ej. `ECSP0015-M256412` → codigo `15` / `015`).
- Listado Registros: si el snapshot viene vacío (cargas antiguas), la tabla resuelve en caliente desde No.CURSO + catálogo. Para persistir: `php artisan cursos:backfill-escuelas`.
- Vigencia calculada (no persistida):
  - **VENCIDO** si `fecha_expedicion + 1 año ≤ hoy` (aniversario cumplido).
  - **ACTUALIZAR** si aún no venció pero `fecha_expedicion < (hoy + 30d) − 365d` (ventana ~30 días antes).
  - **VIGENTE** en caso contrario.
- Estado de tramite (persistido): `SOLICITADO` / `ACTUALIZADO` / `PENDIENTE`.
  - Import y sync: VIGENTE → `ACTUALIZADO`; ACTUALIZAR/VENCIDO → `PENDIENTE` si no es `SOLICITADO`.
  - `SOLICITADO` solo se asigna manualmente en el formulario; el job diario lo conserva.
  - Comando `cursos:sync-estados` (schedule diario 06:15 America/Bogota); `--backfill` fuerza VIGENTE → ACTUALIZADO (ajuste inicial).
  - La plantilla Excel **no** incluye columna ESTADO.
  - Listado: marcado masivo a `SOLICITADO` con checkboxes (uno a uno / todos elegibles del filtro vía endpoint `bulk-selectable`), modal con listado previo, aviso de no reversión y checkbox de confirmación obligatoria.
  - **Rendimiento:** la pestana Cursos usa DataTables **server-side** (`EmployeeCursoDatatableService`); no se renderizan todas las filas en el HTML inicial. Ver regla [`.cursor/rules/datatables-server-side.mdc`](../../.cursor/rules/datatables-server-side.mdc).
- Documento: 1 archivo por registro (PDF/JPG/PNG/WEBP); no viaja en Excel.
- Bridge Ficha: listar/descargar cursos del empleado (sin mutar desde Ficha).
- Import masivo: ver seccion Import abajo. Export listado respeta filtros (sin columna de renovacion).
- **Integración Export Apo (Acreditaciones, FEAT-039):** el campo `curso_tipos.cursos` (UI Catálogo «CURSOS») es el **CodigoCurso** APO emitido en el `.xls` SuperVigilancia. El campo `curso_tipos.cargo_acredit` participa en el **match F|R** del mismo cargo: puede ser el nombre APO (`ESCOLTA`) **o** el código `cargo_acreditacion` (`2`), junto con `tipo_curso` tipo `F.{APO}` / `R.{APO}`. Vacío en `cursos` → novedad blanda en preview Export Apo; no se inventan códigos desde Acreditaciones. **NitEscuela:** usa `employee_cursos.escuela_nit`; si falta, resuelve por código embebido en No.CURSO (`ECSP0015-…` → `15`) contra catálogo Escuelas (misma lógica que el import).

## Rutas

Archivo: `routes/areas/gestion_humana.php`  
Prefijo: `/gestion-humana/cursos` · nombre `gestion-humana.cursos.`

| Metodo | URI | Nombre | Notas |
| --- | --- | --- | --- |
| GET | `/` | `index` | Redirect a **dashboard** |
| GET | `/dashboard` | `dashboard` | Vista KPIs/graficos. `cursos.view` |
| GET | `/dashboard/metrics` | `dashboard.metrics` | JSON filtros → KPIs/charts |
| GET | `/registros` | `registros` | Shell listado + filtros (sin filas HTML; DataTables server-side) |
| GET | `/registros/datatable` | `registros.datatable` | JSON DataTables (`draw` / `recordsFiltered`). `cursos.view` |
| GET | `/registros/bulk-selectable` | `registros.bulk-selectable` | JSON elegibles para marcado masivo (filtro actual). `cursos.edit` |
| POST | `/registros/marcar-solicitado` | `registros.bulk-mark-solicitado` | Marca masiva a `SOLICITADO` (ids seleccionados). `cursos.edit`. Requiere confirmación. |
| GET | `/registros/exportar` | `registros.export` | Excel filtrado (`BaseExport`) |
| GET | `/registros/plantilla-importacion` | `registros.import-template` | Plantilla vacia. `cursos.edit` |
| POST | `/registros/importar` | `registros.import` | Carga masiva. `cursos.edit` |
| GET | `/registros/importar/reporte/{token}` | `registros.import-report` | Fallos (token ~1 h) |
| GET | `/registros/...` | CRUD + documento | Segun permiso |
| GET | `/validaciones` | `validaciones` | Colas sin curso / por actualizar·vencidos |
| GET | `/validaciones/datatable` | `validaciones.datatable` | JSON DataTables por `cola` |
| GET | `/validaciones/exportar` | `validaciones.export` | Excel de la cola (`cola` + filtros) |
| GET | `/validaciones/bulk-selectable` | `validaciones.bulk-selectable` | Elegibles SOLICITADO en cola vencidos. `cursos.edit` |
| GET | `/catalogo` | `catalogo` | Tablero de catalogos (`?catalog=tipos|escuelas` abre seccion) |
| POST/PATCH/DELETE | `/catalogo/...` | `catalogo.*` | CRUD tipos |
| POST/PATCH/DELETE | `/catalogo/escuelas/...` | `catalogo.escuelas.*` | CRUD escuelas (codigo, nit, nombre) |
| Bridge Ficha | rutas ficha `.../cursos` | list/download | Lectura por cedula del perfil |

## Import masivo

Servicio: `App\Services\GestionHumana\EmployeeCursoImportService`  
Columnas: `config/cursos.php` → `import.columns` (fila 1 claves, fila 2 labels, datos desde fila 3).

| Clave | Obligatorio valor | Notas |
| --- | --- | --- |
| `cedula` | Si | Puede no existir en Ficha |
| `nombre_completo` | Si sin ficha; con ficha opcional | Si hay perfil se usa el nombre de Ficha; si no, el del Excel (obligatorio) |
| `tipo_curso` | Si | Match catalogo case-insensitive |
| `fecha_expedicion` | Si | Fecha valida |
| `numero_curso_anterior` | No (opcional) | Clave de renovacion |
| `numero_curso` | Si | Numero nuevo / vigente. Debe incluir codigo de escuela a la izquierda del `-` (ej. `ECSP0015-M256412` → escuela `015`). |
| `estado` | No (no va en plantilla) | Se calcula interno: VIGENTE → `ACTUALIZADO`; ACTUALIZAR/VENCIDO → `PENDIENTE`. Valores validos: `SOLICITADO` / `ACTUALIZADO` / `PENDIENTE` (SOLICITADO solo manual en UI). |
| `observaciones` | No | |

### Reglas de match

1. **`numero_curso_anterior` vacio** → upsert por `(cedula, numero_curso)`: existe → update; no existe → insert.
2. **`numero_curso_anterior` con valor** → solo renovacion/update:
   - Buscar `(cedula, numero_curso_anterior)`.
   - Si **no** hay match → **falla la fila** (mensaje: no se encontro el curso a renovar; **no crea** registro nuevo).
   - Si hay match → actualiza in-place (tipo, fecha, estado, observaciones, `numero_curso` al nuevo).
   - Si `numero_curso_anterior` === `numero_curso` → update normal del mismo numero.
   - Si el nuevo `numero_curso` ya pertenece a **otra** fila de la misma cedula → **falla** (no duplicar / no pisar).
3. Updates **no** tocan `document_*`.
4. No borra filas ausentes del Excel.
5. Continua ante errores de fila; reporte + token.

## Archivos clave

- Controllers: `CursosController`, `CursosCatalogController`
- Models: `EmployeeCurso`, `CursoTipo`
- Services: `EmployeeCursoImportService`, `EmployeeCursoListService`, `EmployeeCursoDashboardService`, `EmployeeCursoEstadoSyncService`, `EmployeeCursoDocumentService`, `CursosAccessService`, `CursosAuditLogService`
- Command: `cursos:sync-estados` (`SyncEmployeeCursoEstadosCommand`)
- Config: `config/cursos.php`, permisos en `config/access.php`, audit en `config/audit.php`
- Vistas: `resources/views/areas/gestion_humana/cursos/`
- Tests: `tests/Feature/GestionHumana/Cursos*.php`

## Control de cambios

| Ver | Fecha | Cambio |
| --- | --- | --- |
| 1.21 | 2026-12-02 | Registros: columna **CARGO** (Ficha `position_name`, en vivo) entre NOMBRE COMPLETO y TIPO CURSO, filtro searchable `cargo`, buscador global y columna en export. |
| 1.20 | 2026-11-04 | Validaciones: filtro cargo en Activos sin curso; buscador DataTables (init al mostrar cola); export Excel en toolbar de cada tabla. |
| 1.19 | 2026-10-16 | Eliminar registro/documento/catálogo: modal de confirmación (`js-confirm-delete` + `<x-confirm-delete-modal>`). |
| 1.18 | 2026-10-16 | Registros: cédulas con más de un registro se marcan en rojo en la columna Cédula (DT). |
| 1.17 | 2026-10-16 | Registros: `solo_activos_ficha` activo por defecto (mismo universo que Dashboard); opt-out con chip (`0`). |
| 1.16 | 2026-10-16 | Dashboard: KPIs clicables → Registros (vigencia/estado/sin_documento + `solo_activos_ficha`); charts con dataLabels; chips Sin documento / Solo activos Ficha. |
| 1.15 | 2026-09-29 | Registros: filtro varias cédulas (`document_numbers`, exacto, max 500, sin historial); export respeta el filtro. |
| 1.14 | 2026-09-28 | Registros: fallback UI escuela desde No.CURSO; comando `cursos:backfill-escuelas`. |
| 1.13 | 2026-09-28 | Export Apo NitEscuela: fallback código desde No.CURSO → catálogo Escuelas. |
| 1.12 | 2026-09-28 | Match Export Apo: `cargo_acredit` acepta nombre APO o código `cargo_acreditacion`. |
| 1.11 | 2026-09-28 | Nota FEAT-039: `cursos` = CodigoCurso APO; `cargo_acredit` usado en match Export Apo. |
| 1.10 | 2026-09-17 | Selector escuela solo nombre; import resuelve escuela desde No.CURSO. |
| 1.9 | 2026-09-17 | Registros: escuela obligatoria; guarda codigo y NIT en el curso. |
| 1.8 | 2026-09-17 | Catalogo reorganizado como tablero de tarjetas (patron ficha-empleados/catalogos). |
| 1.7 | 2026-09-17 | Catalogo: CRUD escuelas (codigo, NIT, nombre). |
| 1.6 | 2026-09-16 | Registros: marcado masivo a SOLICITADO con selección, preview y confirmación irreversible. |
| 1.5 | 2026-09-16 | Dashboard: grafico de ACTUALIZAR/VENCIDO no solicitados por tipo de curso. |
| 1.4 | 2026-09-16 | Estado: `PENDIENTE` + sync por vigencia (comando diario / import sin columna ESTADO). |
| 1.3 | 2026-09-16 | Vigencia: estado **VENCIDO** cuando `fecha_expedicion + 1 año ≤ hoy`; ACTUALIZAR queda como ventana previa (~30 días). |
| 1.2 | 2026-09-16 | Pestaña Dashboard (KPIs, gráficos, filtros AJAX, tendencia mensual nuevos/actualizaciones). |
| 1.1 | 2026-09-16 | Import: columna `numero_curso_anterior` para renovar (cambia No.CURSO / fecha / tipo sin duplicar). Nombre siempre desde Ficha; cedula obligatoria en Ficha. |
| 1.0 | 2026-09-15 | FEAT-032: tablero, catalogo, documento, import/export, bridge Ficha. |
