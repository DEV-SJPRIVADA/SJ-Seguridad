# Modulo MT-GH-04 Novedades

> Documentacion tecnica para IAs y desarrolladores. Ubicacion: `docs/modules/reportes-novedades.md`.
> Feature: FEAT-040. Observaciones **cerradas** 2026-11-04 ([`cierre-observaciones-gestion-humana-2026-11-04.md`](../informes/cierre-observaciones-gestion-humana-2026-11-04.md)).
> Clave interna: `reportes_novedades`. Label UI / sidebar: **MT-GH-04 Novedades**.

## Objetivo

Tablero de area **Gestion Humana** para registrar y exportar las cuatro hojas de novedades del Excel operativo MT-GH-04 (Vacaciones, Incapacidades, Retiros, Permisos), con canal de **review** de Nómina sobre columnas finales. Sin workflow de estados: edicion libre segun permisos. Los **Retiros** se alimentan automaticamente al crear un followup de desvinculacion y se anulan (soft-delete) al revertir.

## Alcance actual

- Tablero sidebar **MT-GH-04 Novedades** (`reportes_novedades`) en `gestion_humana`.
- Pestanas exactas: **Vacaciones**, **Incapacidades**, **Retiros**, **Permisos**.
- Permisos por hoja: `.view` / `.edit` / `.review` + board `view.board.gestion_humana.reportes_novedades`.
- CRUD GH (columnas GH) + review Nómina (columnas Nómina) + export Excel por hoja + historial audit por pestana (modal; sin pestana Auditoria global).
- Lookup cedula → Ficha (nombre, cargo, destino, fecha ingreso / tipo segun aplique).
- **Carga masiva de Permisos** desde Excel `.xlsx` (append, duplicados omitidos y confirmación de cruces): ver regla 20.
- Catalogos fijos en `config/reportes_novedades.php` (sin pantallas de administracion V1).
- DataTables `serverSide: true`; `<x-searchable-select>`; `BaseExport` + `<x-export-excel>` (sin Select2 / sin `excelHtml5`).
- Hook Desvinculaciones: alta Retiros en `ensureForClosedPeriod`; soft-delete en `revert`. El **cruce** de Vacaciones / Incapacidades / Permisos con un retiro ya no bloquea la desvinculación individual (Ficha): exige aprobación con motivo y se audita; en **Masivos** sigue bloqueando la fila. Detalle: [`desvinculaciones.md`](desvinculaciones.md).

**Fuera de alcance V1:** import `.xlsm`, dashboard KPI, correos, BD FERIADOS / Tabla1, workflow estados, pestana Auditoria del tablero, admin UI de catalogos, roles Spatie nuevos (`nomina`), backfill historico Excel.

## Rutas

Archivo: `routes/areas/gestion_humana.php`  
Prefijo: `/gestion-humana/reportes-novedades` · nombre `gestion-humana.reportes-novedades.`  
Middleware grupo area: `password.changed` (mas `auth` / `active` del grupo `web.php`).

| Metodo | URI | Nombre | Permiso / notas |
| --- | --- | --- | --- |
| GET | `/` | `index` | Redirect a primera pestana visible |
| POST | `/lookup` | `lookup` | Cedula → Ficha. Requiere `canEditAnySheet` |
| GET | `/cruces` | `overlaps` | Chequeo en vivo de cruce entre novedades (JSON). Requiere `edit` de la hoja origen; `retiros` no es origen válido |
| GET | `/{hoja}` | `{hoja}` | Vista. view∨edit∨review de la hoja |
| GET | `/{hoja}/datatable` | `{hoja}.datatable` | JSON server-side |
| GET | `/{hoja}/exportar` | `{hoja}.export` | Excel. view (implica edit/review) |
| GET | `/{hoja}/historial` | `{hoja}.historial` | JSON audit hoja/fila (`id` opcional) |
| POST | `/{hoja}` | `{hoja}.store` | create GH. edit |
| PATCH | `/{hoja}/{row}` | `{hoja}.update` | update GH. edit (no persiste cols Nómina) |
| PATCH | `/{hoja}/{row}/review` | `{hoja}.review` | cols Nómina. review |
| PATCH | `/permisos/{permiso}/marca-gh` | `permisos.marca-gh` | Toggle **Marca GH** desde el listado. **edit** (JSON) |
| GET | `/permisos/plantilla-importacion` | `permisos.import-template` | Plantilla `.xlsx` de la carga masiva (hojas Plantilla + Instrucciones). **edit** |
| POST | `/permisos/importar` | `permisos.import` | **Paso 1**: valida el Excel sin persistir; si hay cruces sin confirmar deja el lote en caché y muestra el aviso. **edit** |
| POST | `/permisos/importar/confirmar` | `permisos.import-confirm` | **Paso 2**: confirma los cruces e inserta el lote en caché (`token`, un solo uso). **edit** |
| GET | `/permisos/importar/reporte/{token}` | `permisos.import-report` | Reporte `.xlsx` de filas con error/omitidas de la última carga. **edit** |
| DELETE | `/{hoja}/{row}` | `{hoja}.destroy` | edit (Retiros: soft-delete) |
| GET | `/vacaciones/{vacacion}/carta-word` | `vacaciones.carta-word` | Descarga .docx carta vacaciones (plantilla `cartas_vacaciones`). **edit** vacaciones |
| GET | `/incapacidades/{incapacidad}/adjuntos` | `incapacidades.attachments.index` | JSON de adjuntos. view∨edit∨review |
| POST | `/incapacidades/{incapacidad}/adjuntos` | `incapacidades.attachments.store` | Sube PDF/JPG (lote). **edit** |
| GET | `/incapacidades/{incapacidad}/adjuntos/{adjunto}` | `incapacidades.attachments.download` | Descarga. view∨edit∨review. 404 si el archivo no es de esa fila |
| GET | `/incapacidades/{incapacidad}/adjuntos/{adjunto}/vista-previa` | `incapacidades.attachments.preview` | Vista previa inline (PDF/JPG). view∨edit∨review. 404 si el archivo no es de esa fila |
| DELETE | `/incapacidades/{incapacidad}/adjuntos/{adjunto}` | `incapacidades.attachments.destroy` | Borra archivo. **edit** |

Hojas: `vacaciones`, `incapacidades`, `retiros`, `permisos`. Parametros de ruta: `{vacacion}`, `{incapacidad}`, `{retiro}`, `{permiso}`.

**Hooks sin rutas nuevas** (Desvinculaciones / Ficha):

| Flujo | Punto | Efecto Retiros |
| --- | --- | --- |
| Create followup | `EmployeeTerminationFollowupService::ensureForClosedPeriod` | `ReportesNovedadesRetiroSyncService::ensureFromFollowup` (idempotente) |
| Revertir | `EmployeeTerminationFollowupService::revert` | `annulFromFollowup` (soft-delete + audit) **antes** de borrar followup |

Side-effect Retiros auto/annul corre bajo el flujo ya autorizado de Desvinculaciones/Ficha (**no** exige `reportes_novedades.retiros.edit`).

## Permisos

| Permiso | Uso |
| --- | --- |
| `view.board.gestion_humana.reportes_novedades` | Ver tablero en sidebar GH |
| `reportes_novedades.{hoja}.view` | Ver / filtrar / export / historial RO |
| `reportes_novedades.{hoja}.edit` | CRUD columnas GH |
| `reportes_novedades.{hoja}.review` | Editar columnas Nómina (+ ver/export via implicacion) |

Hojas: `vacaciones` \| `incapacidades` \| `retiros` \| `permisos` (12 keys funcionales + board).

### Implicaciones (`ReportesNovedadesAccessService`)

| Otorgado | Efecto runtime |
| --- | --- |
| `.edit` | Puede `.view` (aunque Spatie no tenga view) |
| `.review` | Puede `.view` + export; **no** implica `.edit` |
| `.edit` | **No** escribe cols Nómina |
| `.review` | **No** create/delete ni muta cols GH |

### Paquetes tipicos (asignacion manual Admin)

| Perfil | Permisos |
| --- | --- |
| GH operativo | board + 4× (`view`+`edit`) |
| Nómina | board + 4× `.review` |
| Solo consulta hoja | `.view` (+ board recomendado) |

**Sidebar:** visible con board **o** cualquier `.view`/`.edit`/`.review` de hoja (patron Gestion Clientes). Bypass: `manage.users`.

**Seed:** `super-admin` todos; `administrador` / `usuario` **sin** paquete por defecto.

Config: `config/access.php` (`system_permissions`, `boards`, `board_canonical_areas`, `reportes_novedades_tabs`, Admin subgroup **MT-GH-04 Novedades** bajo Gestion humana). `PermissionCatalog` acepta board solo en `gestion_humana`.

## Controladores y requests

| Clase | Responsabilidad |
| --- | --- |
| `ReportesNovedadesController` | Index redirect + lookup Ficha + chequeo de cruces (`overlaps`) |
| `ReportesNovedadesVacacionesController` | Vista / DT / CRUD / review / export / historial Vacaciones; pasa `holidayDates` para sugerir fecha fin |
| `ReportesNovedadesIncapacidadesController` | Idem Incapacidades |
| `ReportesNovedadesRetirosController` | Idem Retiros (destroy soft) |
| `ReportesNovedadesPermisosController` | Idem Permisos + **carga masiva** (`importTemplate` / `import` / `importConfirm` / `importReport`) |
| `LookupFichaRequest` | Auth edit any sheet; `document_number` |
| `Store*Request` / `Update*Request` | Validacion cols GH + catalogos `Rule::in` |
| `ImportPermisosRequest` | Carga masiva Permisos: `import_file` (.xlsx) + `novedad_conflict_ack` opcional; autoriza con `edit` de permisos |
| `Review*Request` | Solo cols Nómina por hoja |
| `CheckNovedadOverlapRequest` | Chequeo de cruce: `sheet` ∈ {vacaciones, incapacidades, permisos} + `edit` de esa hoja; `document_number`, `fecha_inicio`, `fecha_fin?` |

Namespace requests: `App\Http\Requests\GestionHumana\ReportesNovedades\`.

## Vistas

| Vista | Descripcion |
| --- | --- |
| `areas/gestion_humana/reportes_novedades/vacaciones.blade.php` | Listado DT + filtros + modal Nuevo (`rn-novedad-modal`: header con acento, body scroll, footer fijo; fecha fin sugerida por días hábiles) |
| `.../incapacidades.blade.php` | Idem |
| `.../retiros.blade.php` | Idem |
| `.../permisos.blade.php` | Idem |
| `.../partials/subnav.blade.php` | Pestanas module-tab |
| `.../partials/*-form-fields.blade.php` | Campos por hoja en secciones numeradas (Empleado / Novedad / …) |
| `.../partials/employee-lookup-fields.blade.php` | Lookup cedula compartido (paso 1) |
| `.../partials/period-filters.blade.php` | Filtros compartidos: mes (`type=month` YYYY-MM) + quincena + rango fechas + limpiar. Incapacidades pasa `showExtemporaneaFilter` para el select Sí/No |
| `.../partials/historial-modal.blade.php` | Modal Historial compartido (timeline de auditoría) |
| `.../partials/overlap-confirm-modal.blade.php` | Aviso de cruce entre novedades (`rn-{hoja}-cruce`): lista el detalle y exige la casilla antes de **Registrar de todos modos**. Solo Vacaciones / Incapacidades / Permisos |
| `.../partials/permisos-import-modal.blade.php` | Carga masiva de Permisos (`rn-permisos-import`): estado 1 subida del `.xlsx` + plantilla; estado 2 confirmación de cruces del lote en caché |

## Modelos y tablas

| Modelo | Tabla | Notas |
| --- | --- | --- |
| `ReportesNovedadesVacacion` | `reportes_novedades_vacaciones` | Col Nómina: `observacion_nomina`. Campos fecha: `fecha_inicio` + `fecha_fin` (obligatorios en formulario; backfill legacy = inicio + días − 1). |
| `ReportesNovedadesIncapacidad` | `reportes_novedades_incapacidades` | Col Nómina: `observacion_nomina`. `dias_entrega` **calculado** (no editable): si hay `fecha_envio_final` → envío−inicio; si no → hoy−inicio (`diasEntregaCalculados()`). Al borrar la fila, `deleting` elimina sus adjuntos (archivo en disco) antes del cascade SQL. |
| `ReportesNovedadesIncapacidadAdjunto` | `reportes_novedades_incapacidad_adjuntos` | PDF/JPG privados (`config reportes_novedades.incapacidades_adjuntos`, disco `local`). `uploaded_by` nullable. El nombre original no se pasa a mayúsculas (es nombre de archivo). |
| `ReportesNovedadesRetiro` | `reportes_novedades_retiros` | SoftDeletes; FK `employee_termination_followup_id` unique; col Nómina `observacion_nomina` |
| `ReportesNovedadesPermiso` | `reportes_novedades_permisos` | Col Nómina: `observacion_nomina`; `marca_gh` boolean |

Convenciones: `created_by` / `updated_by` (FK users `nullOnDelete`), timestamps, indices en `document_number` y fechas relevantes. Migraciones aditivas multi-driver (MySQL + sqlite).

### Ownership de columnas (resumen)

- **GH:** datos de empleado, catalogos, fechas, dias, observaciones GH, flags operativos.
- **Nómina:** `observacion_nomina` (todas). En Incapacidades, `dias_entrega` es calculado (no review).
- Update GH **no** incluye cols Nómina en fillable del request; review **solo** cols Nómina.

## Servicios / access / audit

| Clase | Rol |
| --- | --- |
| `ReportesNovedadesAccessService` | Board / view / edit / review / export + bypass `manage.users`; `visibleTabsFor` |
| `ReportesNovedadesAuditLogService` | Wrapper `module=reportes_novedades`, `area=gestion_humana` |
| `ReportesNovedadesFichaLookupService` | Cedula → prefill |
| `ReportesNovedadesHistorialService` | Lectura `audit_logs` filtrada por modulo + hoja/fila |
| `ReportesNovedades*DatatableService` | Query + format row por hoja (tope length 100) |
| `ReportesNovedadesIncapacidadAdjuntoService` | Guarda PDF/JPG de una incapacidad en disco privado con nombre UUID |
| `ReportesNovedadesPeriodFilter` | Resuelve mes/quincena (default actuales) vs `fecha_desde`/`fecha_hasta` (priman si hay al menos uno); aplica a `fecha_inicio` o `fecha_retiro` |
| `ReportesNovedadesSearch` | Une el `q` del panel y `search[value]` del DataTable en una búsqueda AND sobre `document_number` / `employee_name` (las cuatro hojas) |
| `ReportesNovedadesRetiroSyncService` | `ensureFromFollowup` / `annulFromFollowup` |
| `NovedadesOverlapService` | Cruce entre hojas al dar de alta: solape inclusivo de rangos, excluye la hoja de origen y usa `fecha_retiro` para Retiros (sin contar anulados). `assertAcknowledged` exige `novedad_conflict_ack`. `findOverlapsForBatch` resuelve varias filas con una consulta por hoja (carga masiva) |
| `ReportesNovedadesPermisosImportService` | Carga masiva Permisos: `preview()` valida el Excel (cédula, novedad de catálogo, fechas, días, nombre desde Ficha si falta) y detecta duplicados; `commit()` inserta solo las filas válidas y descarta duplicados aparecidos tras la previsualización |
| `ReportesNovedadesPermisosImportTemplateExport` | Plantilla `.xlsx` (hoja **Permisos** con obligatorias marcadas + hoja **Instrucciones**) |

Config: `config/reportes_novedades.php` (catalogos + `retiros_novedad_default` = `RETIRO` + `permisos_import` con columnas, obligatorias, `max_rows` = 1000 y `max_kilobytes`). Audit: `config/audit.php` → modulo `reportes_novedades`.

Nav: `NavigationResolver`, `SidebarVisibilityService`, `User::defaultReportesNovedadesBoardUrl()`.

### Lookup destino (centro de trabajo)

- `destino` guarda el **nombre del centro de trabajo** del empleado (texto libre en BD).
- Path principal (entry + requisition): `destino` = `clientName()` del entry de Ficha, que prioriza `profile.work_center_name`.
- Fallback sin entry (solo perfil): `destino` = `work_center_name` del perfil.
- La ficha captura el centro con selector sobre el catálogo `payroll_catalog_items` (`catalog_type = work_center`, campo `payroll_extra[work_center_code]`), y el nombre se sincroniza desde el catálogo vía `EmployeeFichaProfileCatalogSync`.
- Si cedula no existe: alta manual permitida con mensaje (campos editables vacios). Lookup exige `canEditAnySheet`.
- En la UI el campo se rotula **Centro de trabajo** (no «Destino») desde 2026-12-04.

### Auditoria (eventos tipicos)

| Evento / action | Cuando |
| --- | --- |
| `{sheet}_novedad` / `create`\|`update`\|`delete`\|`review` | Mutaciones CRUD/review |
| `incapacidades_adjunto` / `create`\|`delete` | Alta o borrado de adjuntos de una incapacidad |
| `export` / `{sheet}_excel` | Export Excel |
| `retiro_auto` / `create`\|`annul` | Hook desvinculacion |
| `import` / `permisos_import` | Resumen de una carga masiva de Permisos (agregados, omitidas, duplicadas, vacías) |

Historial UI: endpoint por pestana; lectura con view∨edit∨review de esa hoja. El modal de **historial de hoja** (toolbar) admite filtros `q` (cédula/usuario), `action` y `date_from`/`date_to`. El historial por fila no muestra filtros.

## Reglas de negocio

1. Labels exactos: tablero **MT-GH-04 Novedades**; pestanas **Vacaciones** / **Incapacidades** / **Retiros** / **Permisos**.
2. Sin estados de flujo; fila editable de inmediato segun permisos.
3. Catalogos fijos MT-GH-04 (ver `config/reportes_novedades.php`).
4. Export disponible a quien pueda ver la hoja; exporta **todas** las columnas (GH + Nómina); escritura sigue segregada.
5. Retiros auto: un followup → como maximo una fila activa (no soft-deleted); `observacion_nomina` null hasta review; motivo mapeado desde causal si hay match, si no null.
6. Alta manual Retiros permitida (sin FK followup).
7. Filas soft-deleted Retiros **no** aparecen en DT/export por defecto.
8. Destroy Retiros (GH): soft-delete (alinea con annul auto).
9. Filtros de listado/export (todas las hojas):
   - Por defecto: **mes** actual (`YYYY-MM`) + **quincena** actual (#1 = 01–15, #2 = 16–fin de mes).
   - Columna filtrada: `fecha_inicio` (Vacaciones / Incapacidades / Permisos) o `fecha_retiro` (Retiros).
   - Si hay `fecha_desde` **o** `fecha_hasta`, el rango prima y se vacían mes/quincena en la UI.
   - Al cambiar mes/quincena se vacían los datepickers de rango.
   - Limpiar vuelve a la URL sin query → mes + quincena actuales.
   - Tras alta, edición, revisión o eliminación, el redirect al listado conserva los mismos parámetros (`mes`, `quincena`, `q`, rango de fechas y `extemporanea` en Incapacidades) mediante query en URLs de edición, campos ocultos en formularios POST y `ReportesNovedadesPeriodFilter::redirectParamsFromRequest`. Las pestañas del subnav también arrastran el periodo activo.
   - Incapacidades: query `extemporanea` (`1`/`0`; vacío = todas). Solo esa hoja; el DataTable y el export lo aplican con `where('extemporanea', …)`. El panel de filtros se marca activo si hay valor.
10. `observacion_nomina` con valor: celda del listado en pill verde (`status-pill--success`); input del modal con fondo verde (`.rn-novedad-form__input--nomina-filled`).
11. Vacaciones (alta/edición GH): al ingresar **días** y **fecha inicio**, el modal sugiere `fecha_fin` = inicio + N días hábiles (sin domingos ni festivos CO) y `fecha_reintegro` = día siguiente a fin; el usuario puede editar ambas. También persisten **períodos** y **firma** (`signatory_id`, catálogo `firmas`) para regenerar la carta Word; no se muestran en el listado.
12. Vacaciones: acción **Descargar carta Word** por fila (solo `reportes_novedades.vacaciones.edit`); usa `ClienteInternoCartasVacacionesGeneratorService` + plantilla activa `cartas_vacaciones`.
13. Permisos: la columna **Marca GH** del listado es un checkbox que persiste al instante vía `PATCH /permisos/{permiso}/marca-gh` (JSON). Solo `edit`; para `review`/`view` se muestra deshabilitado. Genera evento de auditoría `update` con `metadata.field = marca_gh`.
14. Incapacidades: acción **Adjuntos** en cada fila. Quien ve la hoja (ver, editar o revisar) consulta, previsualiza (PDF/JPG en overlay) y descarga. Solo **edit** sube (PDF o JPG, en lote o en varios envíos; máx. 10 por envío y 10 MB c/u) o elimina un archivo. Borrar la incapacidad borra sus archivos. No van al Excel.
15. Incapacidades: en el modal (alta/edición GH), al ingresar **días** y **fecha inicio**, `calcFechaFin()` (Alpine) recalcula automáticamente `form.fecha_fin` = inicio + (N − 1) días corridos (incluye el día de inicio); el usuario puede editar la fecha fin manualmente. El listado muestra **Extemporánea** (Sí/No) inmediatamente después de **Días entrega**, y a continuación **Obs. devolución** (`observacion_devolucion`; guion si está vacío); el boolean `extemporanea` es ordenable (índice 11) y la obs. de devolución ordena por `observacion_devolucion` (índice 12). El filtro GET `extemporanea` (`1`/`0`) acota listado y export; vacío = todas.
15.1. **Incapacidades — columna Grupo (2026-12-04):** después de **Centro de trabajo** se muestra **Grupo**, resuelto **en vivo** desde el catálogo de centros de trabajo (`payroll_catalog_items`, `catalog_type = work_center` → `commercial_client_groups`) mediante `App\Services\GestionHumana\WorkCenterGroupResolver`. El cruce es por nombre: `UPPER(TRIM(destino))` = `UPPER(TRIM(payroll_catalog_items.name))`, porque la fila guarda el nombre del centro como texto. No se persiste en la fila: si el centro cambia de grupo en **Gestión Humana → Ficha empleados → Catálogos → Centro de trabajo**, el listado muestra el valor nuevo. Si el destino no coincide con ningún centro del catálogo, o el centro no tiene grupo, la celda muestra `—`. La columna es ordenable (índice 4) con subconsulta correlacionada; **Días entrega** pasa a índice 10 (no ordenable), **Extemporánea** 11, **Obs. devolución** 12 y **Obs. Nómina** 13, y **Acciones** queda en 14. La resolución se hace con una sola consulta por página visible. No se agregó al export Excel.
15.2. **«Destino» pasa a rotularse Centro de trabajo (2026-12-04):** el campo `destino` conserva su nombre interno en BD (sin migración de columna) pero en la UI del listado y del modal se muestra como **Centro de trabajo**, que es lo que realmente representa. La fuente es el catálogo `work_center` de Ficha.
15.3. **Cargo y Centro de trabajo con selector de catálogo (2026-12-04):** en el modal de Incapacidades (alta y edición) ambos campos usan `<x-searchable-select>` alimentado desde `payroll_catalog_items` (`position` y `work_center`, solo `is_active = true`), administrados en Gestión Humana → Ficha empleados → Catálogos. El controlador expone `cargoOptions` y `workCenterOptions` vía `ReportesNovedadesIncapacidadesController::payrollCatalogOptions()` (solo si el usuario puede editar o revisar). El `value` guardado sigue siendo el **nombre** del catálogo, por compatibilidad con la columna de texto existente y el cruce de Grupo. Al precargar por cédula, `setSearchableValue()` sincroniza el estado Alpine del selector y agrega el valor como opción si no está en el catálogo (registros históricos), evitando que el label quede vacío. La validación de `cargo`/`destino` **no** cambió a `Rule::in` para no romper históricos ni la importación. Vacaciones y Retiros conservan texto libre (el partial recibe las opciones vacías y hace fallback al `<input type="text">`).
15.4. **Opciones únicas por nombre (2026-12-04):** el catálogo `position` tiene 151 registros activos pero solo 84 nombres distintos (67 duplicados: `GUARDA` 009 y `GUARDA` 049, `ESCOLTA` 007 y 048, …). Como el `value` del selector es el nombre, esas filas producían opciones idénticas y Alpine las colapsaba (`x-for :key="opt.value"`), dejando visible un solo cargo. Correcciones: (a) `payrollCatalogOptions()` deduplica con `unique()` sobre el nombre en mayúsculas, y (b) `<x-searchable-select>` usa una clave compuesta `index + '::' + opt.value`, de modo que cualquier catálogo con valores repetidos siga renderizando todas sus opciones. Aplica a toda la app por ser componente compartido. `work_center` no tenía duplicados (128/128).
16. Cédula duplicada: en el listado filtrado de cada una de las cuatro hojas, si la **cédula** aparece en más de una fila del mismo filtro, el valor de la columna Cédula se muestra en **rojo** (clase `.rn-cedula-duplicada`). La detección se calcula sobre el conjunto completo filtrado (todas las páginas), no solo la página visible. No afecta el export a Excel.
17. Orden de listado (las cuatro hojas): DataTables es `serverSide: true`, por lo que el orden lo resuelve el backend. Cada `ReportesNovedades*DatatableService` implementa `applyOrdering()` y respeta `order[0][column]` / `order[0][dir]` con **lista blanca** de columnas (índice → columna real; la dirección solo puede ser `asc`/`desc`). Sin `order` explícito, o en columnas no ordenables (Acciones y, en Incapacidades, **Días entrega** calculada), cae al default `fecha_inicio desc, id desc` (Retiros: `fecha_retiro desc, id desc`). En Incapacidades: **Grupo** (índice 4) ordena por el grupo del centro de trabajo resuelto en vivo con subconsulta, **Extemporánea** (índice 11) ordena por `extemporanea`, **Obs. devolución** (índice 12) por `observacion_devolucion` y **Obs. Nómina** queda en el índice 13. El `filteredQuery()` recibe un `?Request` opcional: el export lo omite y conserva el orden por defecto.
18. Buscador del listado (las cuatro hojas): el endpoint `datatable` atiende **dos** términos de búsqueda y los combina con AND — el `q` del panel de filtros (GET del formulario) y `search[value]`, que es el que envía la caja de búsqueda propia del DataTable (`dom: … lf …`). Ambos se aplican sobre `document_number` y `employee_name` vía `App\Support\ReportesNovedadesSearch` (términos vacíos o repetidos se descartan). El export sigue usando solo `q`. Sin este puente, escribir en el buscador de la tabla no acotaba nada porque el backend solo leía `q`.
19. **Cruce entre novedades al dar de alta (2026-12-09).** Aplica a **Vacaciones**, **Incapacidades** y **Permisos**; **Retiros queda fuera** porque ese flujo ya se valida desde Desvinculaciones (`TerminationNovedadesConflictService`).
   - Al pulsar **Guardar**, el front consulta `GET /cruces` con `sheet`, `document_number`, `fecha_inicio` y `fecha_fin`. Si hay cruce, abre el modal `rn-{hoja}-cruce` con el detalle; el usuario debe marcar la casilla y pulsar **Registrar de todos modos**.
   - **Criterio:** solape **inclusivo** de rangos (basta compartir un día). Un rango sin `fecha_fin` cuenta como abierto hacia adelante.
   - **Alcance:** se compara contra las otras tres hojas; la hoja de origen se excluye (dos vacaciones del mismo empleado no se marcan entre sí). Retiros solo actúa como **fuente**, usando `fecha_retiro` y omitiendo los anulados (soft delete).
   - **Servidor:** `NovedadesOverlapService::assertAcknowledged()` recalcula el cruce y, si existe, exige `novedad_conflict_ack=1` (422 si falta). El campo se descarta antes de persistir. Con confirmación, el evento `create` de auditoría lleva `novedad_conflict_approved`, `novedad_conflict_count` y `novedad_conflicts[]`.
   - **Validación del campo:** `['sometimes', 'nullable', 'boolean']`. El formulario **siempre** envía el input oculto `novedad_conflict_ack`; sin marcar viaja con `value=""` y el middleware global `ConvertEmptyStringsToNull` lo entrega como `null`. Sin `nullable`, el rule `boolean` lo rechaza con `validation.boolean` (bug corregido 2026-12-09).
   - **Solo alta:** edición y revisión Nómina no avisan. El chequeo del front es UX; la autoridad es el backend.

20. **Carga masiva de Permisos desde Excel (2026-12-11).** Disponible en la pestaña **Permisos** con `reportes_novedades.permisos.edit` (no crea claves nuevas). Botón icon-only de carga (`upload`) en la toolbar + modal `rn-permisos-import`.
   - **Formato:** solo `.xlsx`, máximo 1 000 filas y 10 MB (`config('reportes_novedades.permisos_import')`). Columnas: CÉDULA, NOMBRE, TIPO, CARGO, NOVEDAD, DÍAS, FECHA INICIO, FECHA FIN, MARCA GH. Obligatorias: CÉDULA, NOVEDAD, FECHA INICIO. La comparación de encabezados ignora tildes, mayúsculas y el `*` de obligatoria.
   - **Modo append:** solo inserta; nunca borra ni actualiza. Un registro con la misma **cédula + fecha inicio + novedad** (en BD o repetido en el archivo) se **omite** y se reporta como *Duplicada*.
   - **Normalización:** si NOMBRE viene vacío se toma de Ficha empleados (sin ficha es obligatorio); `fecha_fin` vacía = `fecha_inicio`; `días` vacío se calcula como días inclusivos del rango; `MARCA GH` acepta Sí/No/1/0/X. Los textos libres se guardan en MAYÚSCULAS UTF-8 (`UppercaseFormText`).
   - **Cruces (dos pasos):** al subir el archivo, `NovedadesOverlapService::findOverlapsForBatch` revisa Vacaciones / Incapacidades / Retiros con una consulta por hoja. Sin cruces se inserta de inmediato. Con cruces, el lote queda en caché una hora (clave `permisos_import_batch_{token}`, ligada al usuario) y el modal pasa al estado de confirmación; `POST /permisos/importar/confirmar` exige `novedad_conflict_ack=1`, consume el token y recién ahí inserta.
   - **Auditoría:** cada fila creada emite `permisos_novedad / create` con `metadata.source = import`, `import_row` y —si hubo cruce aprobado— los campos `novedad_conflict_*` de `approvalAuditMetadata()`. Al final se registra `import / permisos_import` con el resumen.
   - **Resultado:** modal reutilizable `<x-import-result-modal>` (agregados, omitidas, duplicadas, vacías) + reporte `.xlsx` descargable de filas con error (`/permisos/importar/reporte/{token}`).
   - **Alcance:** únicamente la hoja Permisos; Vacaciones / Incapacidades / Retiros siguen con captura manual.

## JavaScript / assets

- Alpine + DataTables server-side embebidos en vistas Blade (patron GH).
- Vacaciones: `syncFechaFin()` (Alpine) recalcula `form.fecha_fin` y `form.fecha_reintegro` desde `dias_novedad` + `fecha_inicio` usando `holidaySet` (festivos CO enviados por el controller).
- Incapacidades: `calcFechaFin()` (Alpine) recalcula `form.fecha_fin` = `fecha_inicio` + (días − 1) días corridos al cambiar `form.dias` o `form.fecha_inicio` (`x-on:input`). Adjuntos: `openPreview()` abre overlay JPG (`img`) o PDF (`iframe`) con `Content-Disposition: inline`.
- Selectores catalogo: `<x-searchable-select>`.
- Cruce entre novedades (Vacaciones / Incapacidades / Permisos): `submitCreate()` valida con `reportValidity()`, limpia `novedad_conflict_ack`, consulta `overlapsUrl` y —si hay cruce— abre `rn-{hoja}-cruce`. `confirmCreateWithOverlap()` escribe el `ack` con `setOverlapAck()` antes de `requestSubmit()`, y `submitCreateForm()` usa `bypassOverlapCheck` para no repetir la consulta.
- Carga masiva Permisos (`permisos.blade.php`): habilita el submit solo con archivo elegido, muestra el nombre y bloquea la pantalla con el overlay de carga; en el estado de confirmación de cruces el botón **Confirmar y cargar** depende de la casilla `[data-rn-import-ack]`.
- Botones icon-only: `.req-manage-filters__icon-btn` / `.cursos-catalogo-page__icon-btn`.
- Subnav: `.module-tab` / branding GH.

## Export Excel

Clases `App\Exports\ReportesNovedades{Vacaciones|Incapacidades|Retiros|Permisos}Export` extendiendo `BaseExport`. Boton `<x-export-excel>`. No `excelHtml5`.

## Validacion local

1. `php artisan migrate` (sin fresh).
2. Asignar paquete GH y/o Nómina en Admin (subgroup MT-GH-04 Novedades).
3. Vacaciones: CRUD + review + export + historial; sugerencia de fecha fin por días hábiles; smoke otras hojas.
4. Desvincular (Ficha o Masivos) → fila en Retiros; revertir → desaparece.
5. `php artisan test --compact --filter=ReportesNovedades` (+ unit `ReportesNovedadesPeriodFilter`).
6. `vendor/bin/pint --dirty --format agent` tras PHP.

## Riesgos y pendientes (incl. observaciones del review)

| Riesgo / obs. | Estado documentado |
| --- | --- |
| Unique `employee_termination_followup_id` incluye soft-deleted (obs. #1) | Si GH soft-deletea un retiro auto y `ensure` vuelve a correr con el mismo followup vivo, el create puede chocar. Follow-up: restore/`withTrashed` o unique parcial |
| Sin test Feature dedicado de lookup (obs. #2) | Servicio + request cableados; test post-cierre opcional |
| Fallback destino = `work_center_name` (obs. #3) | Path entry usa cliente; documentado arriba |
| Cobertura Incapacidades menos granular (obs. #4) | Smoke V1 OK |
| Export grande Hostinger | Filtros fecha V1; sin cola |
| Mapeo causal → `motivo_retiro` | Si no match 1:1, null; GH completa |

## Referencias

- Feature Brief: [`docs/briefs/FEAT-040.md`](../briefs/FEAT-040.md)
- Plan: [`docs/briefs/FEAT-040-plan.md`](../briefs/FEAT-040-plan.md)
- Review: [`docs/reviews/FEAT-040.md`](../reviews/FEAT-040.md)
- Doc usuario: [`docs/user/reportes-novedades.md`](../user/reportes-novedades.md)
- Desvinculaciones: [`docs/modules/desvinculaciones.md`](desvinculaciones.md)
- Ficha empleados: [`docs/modules/ficha-empleados.md`](ficha-empleados.md)
- Audit: [`docs/modules/audit-log.md`](audit-log.md)
- Acceso: [`docs/ACCESS_CONTROL.md`](../ACCESS_CONTROL.md)
- Guia documentacion: [`docs/DOCUMENTATION.md`](../DOCUMENTATION.md)
