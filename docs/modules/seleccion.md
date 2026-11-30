# Modulo Selección

> Documentacion tecnica para IAs y desarrolladores. Ubicacion: `docs/modules/seleccion.md`.
> Feature: FEAT-035. Observaciones **cerradas** 2026-11-04 ([`cierre-observaciones-gestion-humana-2026-11-04.md`](../informes/cierre-observaciones-gestion-humana-2026-11-04.md)).

## Objetivo

Tablero de area **Gestion Humana** para operar dos flujos independientes — **Ingreso** y **Examen ocupacional** — con Dashboard de KPIs/graficos, listados CRUD (filtros, DataTables server-side, export Excel) y administracion de catalogos compartidos/propios.

## Alcance actual

- Tablero sidebar **Selección** (`board` key `seleccion`, hogar `gestion_humana`, `base_area_tab => false`).
- Pestanas: **Dashboard**, **Ingreso**, **Examen ocupacional**, **Catálogos** (esta ultima solo con `seleccion.edit`).
- Permisos: `view.board.gestion_humana.seleccion`, `seleccion.view`, `seleccion.edit`. Bypass runtime: `manage.users`. Roles `administrador` / `usuario` **sin** paquete por defecto; `super-admin` via `app:sync-permissions`.
- Dos tablas independientes (`seleccion_ingresos`, `seleccion_examenes_ocupacionales`): varios registros por cedula OK; borrado **duro**; sin bridge a Ficha ni Requisiciones.
- Duplicado cedula opcion **B**: aviso + `confirm_duplicate=1` obligatorio; scope **misma tabla** (no cruzado Ingreso↔Examen).
- Ingreso create/update: obligatorios CEDULA, NOMBRE, TELEFONO, CIUDAD, CARGO, ESTADO y RESPONSABLE. **CORREO, REEMPLAZA A y JEFE OPE ASIGNADO son opcionales** (v1.9); cliente, tipo de dotación, tallas, RH y fecha de ingreso solo se exigen con estado CONTRATADO; FECHA ASISTENCIA, REFERIDO y OBSERVACIONES tambien son opcionales. Examen mantiene todos sus campos obligatorios (incluido CORREO).
- Catalogos: whitelist 9 tipos en `payroll_catalog_items`; tipos nuevos `blood_type`, `marital_status`, `seleccion_solicitud_status`, `ingreso_estado`, `jefe_operativo` excluidos de UI Ficha (`ficha_admin_excluded_catalog_types`).
- Ingreso (v1.1): FECHA ASISTENCIA, ESTADO, JEFE OPERATIVO, OBSERVACIONES en tabla + filtros asistencia (rango) y estado. Opcionales (marcados «(opcional)» en el form): REFERIDO, FECHA ASISTENCIA, OBSERVACIONES y, desde v1.9, **CORREO, JEFE OPE ASIGNADO y REEMPLAZA A**. Los vacios se persisten como `''` (`referido` tiene default `''`; `email`, `reemplaza_a`, `jefe_ope_code` y el snapshot `jefe_ope` tambien quedan en `''` porque sus columnas son NOT NULL y no se agrego migracion).
- Modal Nuevo/Editar ingreso (partial `seleccion/partials/ingreso-form-fields.blade.php`): 3 secciones en tarjeta (`seleccion-ingresos-form__section`, patrón Nuevo acreditado) — **Datos del aspirante** (cédula, nombre, correo, teléfono, RH, ciudad, cargo + aviso de duplicado), **Cliente y dotación** (cliente, tipo dotación, tallas), **Proceso de selección** (fechas, estado, responsable, jefe ope, referido, reemplaza a, observaciones); grid 3 columnas (1 en móvil); pie con **Cancelar** + **Guardar/Actualizar ingreso**. Nombres de campos sin cambios.
- `x-on:submit` de Ingreso/Examen usa `guardSubmit($event, …)` **sin** `return` (Alpine no admite `return` en expresiones; `guardSubmit` ya llama `preventDefault()`).
- Audit: `SeleccionAuditLogService` → `SystemAuditService` (`module=seleccion`, `area=gestion_humana`). Solo mutaciones.
- Selectores: `<x-searchable-select>` (prohibido Select2). Export: `BaseExport` + `<x-export-excel>` (prohibido `excelHtml5`).
- **Carga masiva Ingreso (v2.2):** `SeleccionIngresoImportService` en modo **append** — valida todas las filas, inserta solo las válidas y **nunca** borra ni actualiza (`seleccion_ingresos` admite varias filas por cédula, así que un duplicado también se inserta). Catálogos de Selección (ciudad, cargo, estado, RH, jefe operativo) se autocrean con `SeleccionCatalogService::makeUniqueCode`/`nextSortOrder`; **cliente** (`commercial_clients`) y **tipo de dotación** (`requisition_uniforms`, activos) deben existir y se resuelven por id, nombre o NIT. Comparaciones de texto se hacen **en PHP** (`Str::ascii` + mayúsculas), porque `UPPER()` de SQLite no normaliza tildes. Los snapshots de catálogo se guardan tal cual del catálogo (exceptuados de `UppercaseFormText`); los textos libres se persisten en MAYÚSCULAS.
- "Fuera V1: sync Ficha/Requisiciones, soft-delete, notificaciones, CRUD clientes/uniforms, catalogo servicio/sector. (v1.1 incorporo el catalogo jefe OPE; servicio/sector sigue fuera; **v2.2 incorpora la carga masiva de Ingreso, solo append**)."
- Dashboard (v2.0): shell alineado al Dashboard de área GH — título de cabecera, filtros con **rangos rápidos** (Mes actual, Últimos 30 días, Año actual, Todo el histórico), **4 KPIs clicables** que abren Ingreso/Examen con los filtros vigentes y grilla de charts **3 + 1** (donut de estado de solicitud + rankings top 8 de cliente/responsable + tendencia mensual). Al abrir sin fechas en la URL, el tablero aplica por defecto **Mes actual**.

## Rutas

Archivo: `routes/areas/gestion_humana.php`  
Prefijo: `/gestion-humana/seleccion` · nombre `gestion-humana.seleccion.`  
Middleware grupo: `auth`, `active` (via `web.php`) + `password.changed`.

| Metodo | URI | Nombre | Permiso / notas |
| --- | --- | --- | --- |
| GET | `/` | `index` | Redirect a `dashboard`. `seleccion.view` |
| GET | `/dashboard` | `dashboard` | Vista KPIs/graficos. `seleccion.view` |
| GET | `/dashboard/metrics` | `dashboard.metrics` | JSON filtros → KPIs/charts. `seleccion.view` |
| GET | `/ingresos` | `ingresos` | Shell listado. `seleccion.view` |
| GET | `/ingresos/datatable` | `ingresos.datatable` | JSON DataTables. `seleccion.view` |
| GET | `/ingresos/lookup-cedula` | `ingresos.lookup-cedula` | Matches misma tabla. `seleccion.edit` |
| GET | `/ingresos/exportar` | `ingresos.export` | Excel filtrado. `seleccion.view` |
| GET | `/ingresos/plantilla-importacion` | `ingresos.import-template` | Plantilla Excel vacía de la carga masiva. `seleccion.edit` |
| POST | `/ingresos/importar` | `ingresos.import` | Carga masiva (append). `seleccion.edit` |
| GET | `/ingresos/importar/reporte/{token}` | `ingresos.import-report` | Reporte Excel de filas con error. `seleccion.edit` |
| POST | `/ingresos` | `ingresos.store` | Crear (+ `confirm_duplicate`). `seleccion.edit` |
| PATCH | `/ingresos/{seleccionIngreso}` | `ingresos.update` | Editar. `seleccion.edit` |
| DELETE | `/ingresos/{seleccionIngreso}` | `ingresos.destroy` | Borrado duro. `seleccion.edit` |
| GET | `/examenes` | `examenes` | Shell listado. `seleccion.view` |
| GET | `/examenes/datatable` | `examenes.datatable` | JSON. `seleccion.view` |
| GET | `/examenes/lookup-cedula` | `examenes.lookup-cedula` | Matches misma tabla. `seleccion.edit` |
| GET | `/examenes/exportar` | `examenes.export` | Excel. `seleccion.view` |
| POST | `/examenes` | `examenes.store` | Crear. `seleccion.edit` |
| PATCH | `/examenes/{seleccionExamenOcupacional}` | `examenes.update` | Editar. `seleccion.edit` |
| DELETE | `/examenes/{seleccionExamenOcupacional}` | `examenes.destroy` | Borrado duro. `seleccion.edit` |
| GET | `/ingresos/lookup-perfil` | `ingresos.lookup-perfil` | `?cedula=` → `{found, full_name}` desde Ficha (`ReportesNovedadesFichaLookupService`) para autollenar «Reemplaza a». `seleccion.edit` |
| GET | `/examenes/lookup-ingreso` | `examenes.lookup-ingreso` | `?cedula=` → ingreso más reciente + campos coincidentes para Nuevo examen. `seleccion.edit` |
| GET | `/examenes?desde_ingreso={id}` | `examenes` | Acción «Pasar a examen» (icono en filas de Ingreso): abre Nuevo examen prellenado (`createPrefill`). Solo `seleccion.edit` |
| GET | `/examenes/historial` | `examenes.historial` | JSON auditoría Examen: global (`q`, `user_id`, `action`, `date_from`, `date_to`) o `?id=` por registro. `seleccion.edit` |
| GET | `/catalogos` | `catalogos` | Tablero catalogos (`?catalog=`). `seleccion.edit` |
| POST | `/catalogos/{type}` | `catalogos.store` | Crear item whitelist. `seleccion.edit` |
| PATCH | `/catalogos/{type}/{item}` | `catalogos.update` | Editar. `seleccion.edit` |
| DELETE | `/catalogos/{type}/{item}` | `catalogos.destroy` | Eliminar si sin refs Seleccion. `seleccion.edit` |

## Permisos

| Permiso | Uso |
| --- | --- |
| `view.board.gestion_humana.seleccion` | Ver tablero **Selección** en sidebar GH |
| `seleccion.view` | Dashboard, listados, filtros, export (tambien implica view si tiene `seleccion.edit`) |
| `seleccion.edit` | CRUD Ingreso/Examen + Catálogos + lookup cedula |

**Paquetes recomendados:** consulta = board + `seleccion.view`; operativo = board + view + edit.

Config: `config/access.php` (`system_permissions`, `boards`, `board_canonical_areas`, `seleccion_tabs`, `admin_permission_groups`). Sync: `php artisan app:sync-permissions` + re-login.

## Controladores y requests

| Clase | Responsabilidad |
| --- | --- |
| `App\Http\Controllers\GestionHumana\SeleccionController` | Dashboard, ingresos, examenes, catalogos (vertical slice) |
| `StoreSeleccionIngresoRequest` / `UpdateSeleccionIngresoRequest` | Validacion Ingreso (todos required; codes payroll activos; cliente/uniform/responsable) |
| `ImportSeleccionIngresosRequest` | Valida el archivo de la carga masiva (`extensions:xlsx,xls,csv`, máx. 50 MB) y exige `seleccion.edit` |
| `StoreSeleccionExamenRequest` / `UpdateSeleccionExamenRequest` | Validacion Examen |
| `StoreSeleccionCatalogItemRequest` / `UpdateSeleccionCatalogItemRequest` | CRUD catalogo whitelist |

## Vistas

| Vista | Descripcion |
| --- | --- |
| `areas/gestion_humana/seleccion/dashboard.blade.php` | Dashboard: cabecera, filtros + rangos rápidos, KPIs clicables y ApexCharts (donut + rankings + tendencia) |
| `areas/gestion_humana/seleccion/ingresos.blade.php` | Shell DT server-side + CRUD modal (modales Nuevo/Editar con secciones y botones icono; filtros asistencia/estado) + carga masiva |
| `areas/gestion_humana/seleccion/partials/import-modal.blade.php` | Modal de carga masiva (plantilla, archivo, confirmación, overlay) |
| `areas/gestion_humana/seleccion/examenes.blade.php` | Shell DT server-side + CRUD modal |
| `areas/gestion_humana/seleccion/catalogos.blade.php` | Tablero tarjetas (`?catalog=`) |
| `areas/gestion_humana/seleccion/partials/subnav.blade.php` | Pestanas `.module-tab` |
| `areas/gestion_humana/seleccion/partials/ingreso-form-fields.blade.php` | Campos formulario Ingreso |
| `areas/gestion_humana/seleccion/partials/examen-form-fields.blade.php` | Campos formulario Examen |

## Modelos y tablas

| Modelo | Tabla | Notas |
| --- | --- | --- |
| `SeleccionIngreso` | `seleccion_ingresos` | Sin unique en cedula; FK cliente, uniform, responsable (`restrictOnDelete`). Columnas v1.1: `fecha_asistencia`, `estado_code`/`estado_name`, `jefe_ope_code` (snapshot `jefe_ope`), `observaciones` |
| `SeleccionExamenOcupacional` | `seleccion_examenes_ocupacionales` | Sin unique en cedula; FK cliente, responsable |
| `PayrollCatalogItem` | `payroll_catalog_items` | Catalogos; binding por **id** (codes RH con `+`/`-` OK) |

### Catalog types (`catalog_type`)

| `catalog_type` | Label UI | Uso |
| --- | --- | --- |
| `blood_type` | RH / Grupo sanguíneo | Ingreso |
| `ingreso_estado` | Estado ingreso | Ingreso (`estado_code`/`estado_name`); semillas: CONTRATADO, EN_PROCESO, EN_RESERVA, DESISTE_DEL_PROCESO, NO_CONTRATADO |
| `jefe_operativo` | Jefe operativo | Ingreso (`jefe_ope_code`); `jefe_ope` queda como snapshot del nombre |
| `marital_status` | Estado civil | Examen |
| `seleccion_solicitud_status` | Estado solicitud | Examen (SOLICITUD) |
| `city`, `position`, `eps`, `afp` | (existentes) | Dual-edit Ficha + Seleccion |

KPI «examenes en proceso»: `solicitud_status_code = EN_PROCESO` (`config('seleccion.solicitud_en_proceso_code')`).

### Referencias externas (no CRUD desde Seleccion)

- Cliente → `commercial_clients`
- Tipo dotacion → `requisition_uniforms` (activos)
- Responsable → usuarios activos con `requisitions.selection_officer` via `RequisitionSelectionOfficerAccessService::selectableSelectionOfficers()`

## Servicios / jobs / mail

| Clase | Rol |
| --- | --- |
| `SeleccionAccessService` | Board / view / edit + tabs visibles |
| `HasSeleccionTabs` | Trait vistas (tab activa / subnav) |
| `SeleccionAuditLogService` | Wrapper audit (`seleccion_ingreso`, `seleccion_examen`, `seleccion_catalog`) |
| `SeleccionIngresoService` | Persistencia Ingreso + snapshot nombres catalogo (estado/jefe operativo) + filtros asistencia/estado |
| `SeleccionIngresoImportService` | Carga masiva append: parsea Excel, valida filas, autocrea catálogos de Selección, inserta por chunks y devuelve `failures` |
| `SeleccionExamenService` | Persistencia Examen |
| `SeleccionIngresoDatatableService` | DT server-side Ingreso |
| `SeleccionExamenDatatableService` | DT server-side Examen |
| `SeleccionDashboardService` | Metrics KPIs/charts (filtros fechas/cliente/responsable) |
| `SeleccionCatalogService` | Whitelist + CRUD + bloqueo DELETE si refs en tablas Seleccion |

Nav: `NavigationResolver`, `SidebarVisibilityService`, `User::defaultSeleccionBoardUrl()` (patron Cursos).

## Reglas de negocio

1. Usuario solo `seleccion.view` (+ board): ve Dashboard/Ingreso/Examen y export; **sin** mutaciones ni pestana Catálogos.
2. Ingreso campos required: CEDULA, NOMBRE, TELEFONO, CIUDAD, CARGO, ESTADO (`ingreso_estado` activo) y RESPONSABLE. Opcionales: **CORREO** (`nullable`, `email`, <=150), **REEMPLAZA A** (`nullable`, <=255) y **JEFE OPE** (`jefe_operativo` activo cuando viene; `nullable`), REFERIDO, FECHA ASISTENCIA (date) y OBSERVACIONES (<=1000 char). CLIENTE, tallas, TIPO DOTACION, RH y FECHA INGRESO solo se exigen con estado CONTRATADO. Los opcionales vacios se guardan como `''` (columnas NOT NULL; sin migracion) y `jefe_ope` (snapshot) queda `''` si no hay jefe. El correo sigue siendo obligatorio en Examen (`email:rfc,filter`).
3. Examen campos required: CEDULA, NOMBRE, CARGO, SERVICIO/SECTOR, CLIENTE, EPS, AFP, FECHA NACIMIENTO, CIUDAD, DIRECCION, CORREO (`email:rfc,filter` + `type=email`/pattern en UI), CELULAR, ESTADO CIVIL, FECHA ARL, ESTADO, SOLICITUD, RESPONSABLE.
   - **ESTADO** (columna `estado`, lista fija en `SeleccionExamenOcupacional::ESTADO_LABELS`, no catálogo): `solicitado` (default alta y registros previos), `agendado`, `aprobado`, `no_aprobado`, `cancelado`. Pill `status-pill--examen-{estado}` (guiones) en tabla y pills de filtro (`?estado=`) como Requisiciones.
   - Tabla/export: todas las columnas del formulario; orden … ESTADO CIVIL, FECHA ARL, **ESTADO**, **CORREO**, SOLICITUD, RESPONSABLE (+ Acciones). Fechas con `DisplayDate`.
   - **Historial** (`SeleccionExamenHistorialService`, solo `seleccion.edit`): lee `audit_logs` `module=seleccion`, `event_type=seleccion_examen`; alta guarda snapshot inicial (`logModelChange` before null), edición before/after (`SeleccionExamenService::auditSnapshot`, fechas Y-m-d); cambios campo a campo con labels, nombres de cliente/responsable y estado legible. Toolbar (global, filtro por usuario) + icono por fila.
   - Modales Nuevo/Editar: mismo partial por secciones (Datos del aspirante · Cargo y afiliaciones · Proceso del examen) con clases `seleccion-ingresos-form*` y pie icon-only.
4. Duplicado: misma tabla; sin `confirm_duplicate` → 422 con matches; con flag → persiste.
5. Dashboard filtros: Ingreso por `fecha_ingreso`; Examen por `fecha_arl`; ambos + cliente + responsable. Sin mutaciones. **Default al abrir:** si la URL no trae `date_from`/`date_to`, `SeleccionController::dashboard` los completa con el **mes actual** (día 1 → hoy) antes de calcular el payload; el endpoint `dashboard.metrics` **no** aplica ese default (permite «Todo el histórico»). Los **rangos rápidos** solo ajustan `date_from`/`date_to` del tablero (no persisten). Los **KPIs clicables** abren el listado correspondiente con los filtros vigentes (`date_from`, `date_to`, `commercial_client_id`, `responsable_user_id`); «Ingresos del mes» fuerza el rango del mes en curso y «Exámenes en proceso» agrega `solicitud_status_code = config('seleccion.solicitud_en_proceso_code')`.
6. KPIs: totales Ingreso/Examen; conteo por SOLICITUD; ingresos del mes calendario; examenes `EN_PROCESO`. Charts: donut por estado de solicitud, top 8 de clientes y responsables (mismo conteo Ingreso + Examen) y tendencia mensual de ingresos (máx. 24 meses).
7. Catalogos: DELETE bloqueado si hay referencias en tablas Seleccion (ingreso_estado via `estado_code`, jefe_operativo via `jefe_ope_code`); se permite desactivar (`is_active=false`). Unique `(catalog_type, code)`.
8. Catalogos **codeless** (`config('seleccion.codeless_catalog_types')`: `blood_type`, `marital_status`, `seleccion_solicitud_status`, `ingreso_estado`, `jefe_operativo`): UI sin Codigo ni Orden. Alta: `SeleccionCatalogService::makeUniqueCode` (ASCII mayúsculas, espacios→`_`, conserva `+`/`-`; sufijo `_2…` si choca) + `nextSortOrder` (max+1). Edicion: conserva `code` y `sort_order` (Ingreso/Examen referencian por code). Nombre unique por tipo. Tabla sin fila vacia con colspan (DataTables `errMode=throw`).
8. **Dual-edit city/position/eps/afp:** cambios desde Seleccion o Ficha afectan la misma tabla; el bloqueo de DELETE en Seleccion **solo** mira refs en tablas Seleccion (no Ficha). Documentado como riesgo aceptado (review obs. #6).

## JavaScript / assets

- Entry Vite: `resources/js/seleccion-dashboard-charts.js` + `apex-defaults.js`. Donut con total al centro (porcentajes solo si hay ≤6 estados), rankings horizontales top 8 con etiquetas numéricas y truncado de nombres, tendencia tipo área con etiquetas verticales cuando hay >6 meses. El entry emite `seleccion-dashboard-charts-ready` para evitar el primer paint vacío (mismo patrón que el Dashboard de área GH).
- Estilos del dashboard: `resources/css/areas/gestion-humana/115-gh-seleccion.css` (capa 115; pisa las reglas de la capa 101).
- DataTables `serverSide: true` en ingresos/examenes (tope length; sin `-1`). 18 col + acciones (v1.1: fecha asistencia, estado badge, jefe operativo, observaciones). **Ingresos** abre sin `order` fija en la vista: el servidor devuelve `created_at DESC, id DESC` (registro más reciente primero).
- `searchable-select` transversal: dropdown teleportado a `<body>` con `position: fixed` (JS) + reposicion en scroll/resize; corrige opciones recortadas en modales/overflow. `resources/js/components/searchable-select.js`.
- Confirmacion UI borrado duro y duplicado cedula.

## Export Excel

| Clase | Uso |
| --- | --- |
| `App\Exports\SeleccionIngresosExport` | Export Ingreso filtrado |
| `App\Exports\SeleccionIngresoImportTemplateExport` | Plantilla vacía de la carga masiva (21 columnas de `config('seleccion.ingreso_import.columns')`) |
| `App\Exports\SeleccionExamensExport` | Export Examen (nombre clase con typo `Examens`; follow-up opcional) |

Ambas extienden `BaseExport`. Boton `<x-export-excel>`. Auth: `seleccion.view`.

> Observacion review: export actual puede N+1 en relaciones; follow-up sugerido eager-load.

## Validacion local

1. `php artisan migrate` (aditivo) + `php artisan app:sync-permissions`.
2. Asignar manualmente board + view (+ edit) a usuario GH; verificar sidebar y pestanas.
3. CRUD Ingreso/Examen; aviso duplicado B; export Excel.
4. **Carga masiva**: descargar plantilla, subir archivo con el botón de importar (probar una fila válida, una con cliente inexistente y una vacía) y revisar el modal de resultado + reporte Excel.
5. Dashboard: cambiar filtros → refresh AJAX metrics; probar rangos rápidos y KPIs clicables.
6. Catalogos: CRUD tipo nuevo y `city`; verificar exclusion en Ficha Catalogos.
7. `php artisan test --compact --filter=Seleccion` (o `tests/Feature/GestionHumana/Seleccion*`).
8. `npm run build` si falta entry charts en Vite manifest.

## Riesgos y pendientes

| Riesgo / pendiente | Notas |
| --- | --- |
| Dashboard metrics en memoria (`->get()`) | Review obs. #1: a escala, preferir agregaciones SQL |
| Export N+1 | Review obs. #2: eager-load en export |
| Test `administrador` sin paquete | Review obs. #3: asercion espejo pendiente |
| Dual-edit catalogos Ficha↔Seleccion | DELETE solo bloquea refs Seleccion |
| RESPONSABLE vacio | Si no hay `selection_officer`, no se puede crear registro |
| Metadata audit con `document_number` | Aceptable; endurecer PII si politica lo exige |
| Sin bridge Ficha | Independiente por diseno V1 |

## Archivos clave

- Config: `config/seleccion.php`, `config/access.php`, `config/employee_ficha.php`, `config/audit.php`
- Componente transversal: `resources/views/components/searchable-select.blade.php` + `resources/js/components/searchable-select.js`
- Migrations: `*_create_seleccion_ingresos_table`, `*_create_seleccion_examenes_ocupacionales_table`, `*_seed_seleccion_payroll_catalog_defaults`, `*_add_referido_to_seleccion_ingresos_table`, `2026_10_20_000001_add_asistencia_estado_observaciones_to_seleccion_ingresos_table`, `2026_10_20_000002_seed_seleccion_ingreso_estado_catalog`, `2026_10_20_000003_add_estado_to_seleccion_examenes_ocupacionales_table`
- Factories: `SeleccionIngresoFactory`, `SeleccionExamenOcupacionalFactory`
- Tests: `tests/Feature/GestionHumana/Seleccion*.php`, `SeleccionIngresoImportTest.php`
- Vistas: `resources/views/areas/gestion_humana/seleccion/`

## Referencias

- Feature Brief: [`docs/briefs/FEAT-035.md`](../briefs/FEAT-035.md)
- Review: [`docs/reviews/FEAT-035.md`](../reviews/FEAT-035.md)
- Doc usuario: [`docs/user/seleccion.md`](../user/seleccion.md)
- Access: [`docs/ACCESS_CONTROL.md`](../ACCESS_CONTROL.md)
- Ownership: [`docs/ARCHITECTURE.md`](../ARCHITECTURE.md)

## Control de cambios (tecnico)

| Ver | Fecha | Cambio |
| --- | --- | --- |
| 2.2 | 2026-11-30 | Ingresos: **carga masiva por Excel en modo append**. Nuevas rutas `ingresos.import-template`, `ingresos.import` e `ingresos.import-report` (todas con `seleccion.edit`), `ImportSeleccionIngresosRequest`, `SeleccionIngresoImportService`, `SeleccionIngresoImportTemplateExport` y partial `seleccion/partials/import-modal.blade.php` (plantilla + archivo + confirmación + overlay, patrón Formación/Cliente interno). Columnas y reglas en `config/seleccion.php` → `ingreso_import`. Resolución de valores: catálogos de Selección (ciudad, cargo, estado, RH, jefe operativo) se autocrean; cliente y tipo de dotación deben existir y se resuelven por id, nombre o NIT comparando en PHP (`Str::ascii`) porque `UPPER()` falla con tildes en SQLite. Los errores por fila se reportan con `ImportFailureRow` + `<x-import-result-modal>` y reporte Excel descargable (`HandlesImportFailureReports`). La vista recibe `importUrl`, `importTemplateUrl`, `totalIngresos` y `showImportModal`; el modal Nuevo ingreso ya no se reabre cuando el error es del import. Pruebas: `tests/Feature/GestionHumana/SeleccionIngresoImportTest.php` (9 casos). |
| 2.1 | 2026-11-30 | Ingresos: el listado abre ordenado por **registro más reciente** (`created_at` desc, luego `id` desc) en vez de `fecha_ingreso` desc, para que un ingreso nuevo sin fecha de ingreso no quede al final. `SeleccionIngresoService::filteredQuery($ordered)` y `SeleccionIngresoDatatableService::applyOrdering` (default y columna sin mapear) usan el nuevo criterio; la vista deja `order: []` para no forzar el orden de la columna FECHA INGRESO. El orden manual de FECHA INGRESO sigue disponible al hacer clic en el encabezado. Prueba nueva `test_datatable_orders_newest_registered_first_by_default`. |
| 2.0 | 2026-11-09 | Dashboard de Selección rediseñado con el lenguaje del Dashboard de área GH: título de cabecera + subtítulo, filtros con rangos rápidos y sello de actualización, **apertura por defecto en «Mes actual»** (solo en la vista; `dashboard.metrics` sigue sin default), 4 KPIs con icono/hint clicables (abren Ingreso/Examen con los filtros vigentes) y charts en grilla 3 + 1 (donut de estado con total al centro, rankings horizontales top 8, tendencia tipo área). Nueva capa CSS `115-gh-seleccion.css`; `SeleccionController::dashboard` agrega `ingresosUrl`, `examenesUrl`, `solicitudEnProcesoCode` y `today`. Sin cambios de datos ni de permisos. |
| 1.9 | 2026-11-03 | Ingreso (Nuevo y Editar): **CORREO, JEFE OPE ASIGNADO y REEMPLAZA A pasan a opcionales**. `Store/UpdateSeleccionIngresoRequest`: reglas `nullable` y `?: null` en `prepareForValidation` (si queda `''`, la regla `email` falla; `nullable` solo omite `null`). UI: se quita `required`/`:required` y se agrega «(opcional)»; se elimina el aviso que exigia jefe operativo para guardar. `SeleccionIngresoService` persiste `''` (no `null`) en `email`/`reemplaza_a` y en `jefe_ope_code`/`jefe_ope` para respetar las columnas NOT NULL; **sin migracion**. Prueba nueva `test_email_jefe_ope_and_reemplaza_a_are_optional`. El correo sigue obligatorio en Examen. |
| 1.5 | 2026-10-20 | Ingreso: se quita la alerta verde de `session('status')` encima de filtros (queda solo el toast global del layout). |
| 1.4 | 2026-10-20 | Ingreso: REFERIDO pasa a opcional (`nullable` en Store/Update; sin migración). |
| 1.3 | 2026-10-20 | Ingreso: rediseño del modal Nuevo/Editar (3 secciones en tarjeta + pie Cancelar/Guardar). Fix Alpine `x-on:submit` (sin `return`) en Ingreso y Examen. |
| 1.0 | 2026-09-22 | FEAT-035: tablero Seleccion (Dashboard, Ingreso, Examen, Catalogos). |
| 1.8 | 2026-10-23 | Ingreso (Nuevo y Editar): Cliente y dotación (cliente, tipo dotación, tallas), RH y fecha de ingreso obligatorios solo si `estado_code = CONTRATADO` (`SeleccionIngreso::HIRING_FIELDS` / `estadoRequiresHiringData`); migración `2026_10_23_000001` los deja nullable. UI: «(opcional)» dinámico y required según estado (`syncHiringRequired`). Forms `novalidate` + `validateForm()`: lista de campos faltantes/inválidos dentro del modal (antes el input oculto de searchable-select bloqueaba el envío sin mensaje). Errores de servidor al editar se muestran arriba de la página; estilo `.alert--danger` agregado. |
| 1.7 | 2026-10-20 | Ingreso → Examen: icono «Pasar a examen ocupacional» en Acciones de Ingreso (`?desde_ingreso=`) y autollenado al digitar cédula en Nuevo examen (`examenes.lookup-ingreso`). Campos coincidentes (`SeleccionExamenService::prefillFromIngreso`): cédula, nombre, correo, teléfono→celular, ciudad, cargo, cliente, responsable (selects solo si la opción existe). Sin vínculo persistido entre registros. |
| 1.6 | 2026-10-20 | Ingreso: campo opcional `reemplaza_cedula` (migración `2026_10_20_000004`) antes de REEMPLAZA A; al cambiar la cédula se consulta `ingresos.lookup-perfil` y, si hay perfil en Ficha, se llena «Reemplaza a» (ambos campos siguen editables; sin coincidencia solo avisa). Export: columna CÉDULA REEMPLAZO. |
| 1.5 | 2026-10-20 | Examen: campo ESTADO fijo (SOLICITADO/AGENDADO/APROBADO/NO APROBADO/CANCELADO, default SOLICITADO; migración `2026_10_20_000003`), tabla con todos los campos (ESTADO y CORREO tras FECHA ARL), pills de estado, correo `email:rfc,filter`, historial de auditoría por usuario/registro (`examenes.historial`, `seleccion.edit`), modales Nuevo/Editar rediseñados por secciones, filtros en 2 filas + export en toolbar. |
| 1.4 | 2026-10-20 | Ingreso filtros: `.seleccion-ingresos-filters` en 2 filas (grande/portatil): fila 1 Buscar + 4 fechas + filtrar/limpiar a la derecha; fila 2 los 5 selectores; <1024px auto-fit. Export Excel movido a la toolbar de la tabla, a la izquierda de Nuevo ingreso (mismo `exportUrl` con filtros aplicados; visible tambien para solo consulta). |
| 1.3 | 2026-10-20 | Catalogos: modificador `.seleccion-catalogs-page` (gestion max 58rem, filas densas, columnas fijas centradas, contador en header). Modal Ingreso: pie icon-only (`req-manage-filters__icon-btn` ghost/primary). Fix transversal searchable-select: `.searchable-select__dropdown` base `position: fixed` (antes `absolute` bajo el viewport mostraba un frame de scrollbar y el modal saltaba ~7px). |
| 1.2 | 2026-10-20 | Catalogos codeless (RH, estado civil, estado solicitud, estado ingreso, jefe operativo): sin Codigo/Orden en UI; code autogenerado desde nombre, orden al final, nombre unico; fix fila vacia colspan en DataTables. |
| 1.1 | 2026-10-20 | Ingresos: columnas FECHA ASISTENCIA (editable/nullable), ESTADO (catalogo `ingreso_estado`, badge), JEFE OPERATIVO (catalogo `jefe_operativo`, reemplaza texto libre `jefe_ope` por `jefe_ope_code` + snapshot) y OBSERVACIONES; filtros asistencia/estado; export ampliado; modales Nuevo/Editar rediseñados con secciones y botón Guardar/Actualizar a icono; fix transversal searchable-select (dropdown `position: fixed` teleportado, sin recortes en modales). Migraciones 2026_10_20_000001/000002. |
