# Modulo Ficha empleados

## Objetivo

Llevar la lista de espera de personas contratadas por Gestion Humana (capturadas en `personal_requisitions` al marcar **Contratado**) hasta su ingreso informativo a una ficha de empleados, mediante un tablero unico de area (`gestion_humana`) con permisos independientes de `requisitions.tab.gestion`.

## Alcance V1

- Funcionalidad de **area unica** de Gestion Humana (no compartida entre areas como `requisitions`); sigue el patron de Comercial → Gestion Clientes.
- Tablero `ficha_empleados` (etiqueta **Ficha empleados**) con una unica pestaña **Empleados** (`ficha_empleados_tabs.empleados`).
- Pestaña Empleados: pills **Pendientes | En ficha** (default Pendientes), busqueda `q` (cedula, nombre, codigo de requisicion), export Excel.
- Accion **Gestionar Empleado** (solo `ficha_empleados.manage`, desde FEAT-022): abre el formulario de ficha precargado con los datos de la requisicion; el registro solo se mueve de Pendientes a En ficha cuando el usuario confirma el formulario con **Crear empleado** (ver seccion "Flujo Gestionar Empleado").
- Accion **Carta de contratación** desde Pendientes (`ficha_empleados.manage`): formulario corto + generación Word **sin** mover a En ficha (ver seccion "Carta rápida de contratación").
- **Fuera de V1:** modulo real de alta/ingreso de empleados (usuario, nomina, expediente); notificaciones por correo; edicion/eliminacion de registros desde la UI de Ficha empleados (las correcciones se hacen reabriendo la requisicion en Gestion).

## Modelo de datos

### `personal_requisitions` (columnas nuevas, ver `docs/modules/requisitions.md`)

- `hired_document` `string(50)` nullable — cedula de la persona contratada, independiente de `replacement_document`.
- `hired_full_name` `string(255)` nullable — nombre completo, independiente de `replacement_name`.

### `personal_requisition_ficha_entries`

Relacion **1:1** con `personal_requisitions`. No duplica columnas de contexto (cargo, cliente, ciudad, codigo): se leen via `requisition` para evitar desincronizacion.

| Columna | Tipo | Notas |
| --- | --- | --- |
| `id` | bigint PK | |
| `personal_requisition_id` | bigint FK → `personal_requisitions.id`, **unique**, `cascadeOnDelete` | Relacion 1:1 |
| `hired_document` | `string(50)` | Copia operativa; permite reasignar sin tocar la requisicion original en caso de duplicado |
| `hired_full_name` | `string(255)` | Idem |
| `moved_to_ficha_at` | `timestamp` nullable | `null` = pendiente (lista de espera); no nulo = en ficha |
| `moved_to_ficha_by` | bigint FK nullable → `users.id`, `nullOnDelete` | Quien guardo el formulario que movio el registro a ficha (**Gestionar Empleado** o alta manual) |
| `created_by` | bigint FK nullable → `users.id`, `nullOnDelete` | Quien marco Contratado (normalmente `managed_by` en ese momento) |
| `timestamps` | | |

Indice adicional: `index('hired_document')` (no unico — la unicidad practica la gobierna la regla de negocio de duplicado, no un constraint de BD).

### Modelo `App\Models\PersonalRequisitionFichaEntry`

- `requisition(): BelongsTo` → `PersonalRequisition`
- `movedBy(): BelongsTo` → `User` (`moved_to_ficha_by`)
- `creator(): BelongsTo` → `User` (`created_by`)
- Scopes: `scopePending()` → `whereNull('moved_to_ficha_at')`; `scopeInFicha()` → `whereNotNull('moved_to_ficha_at')`
- `isRehirePending()`: pendiente + al menos un periodo **cerrado** (independiente de `employment_status` del perfil)
- Accessors delegados a `requisition` (evitan N+1 con `loadMissing`/`with` en el controlador): `requisitionCode()`, `positionName()`, `clientName()`, `cityName()`

### `App\Models\PersonalRequisition` (relacion nueva)

- `fichaEntry(): HasOne` → `PersonalRequisitionFichaEntry`
- `$fillable` incluye `hired_document`, `hired_full_name`

## Sincronizacion con la requisicion (`App\Services\Requisitions\PersonalRequisitionFichaSync`)

Invocado desde `RequisitionController::update` dentro de la misma transaccion, cuando GH guarda una requisicion en Gestion:

1. **`status` distinto de `contratado`:** si la entrada propia (`personal_requisition_id` = requisicion actual) esta **pendiente**, se ejecuta cleanup (`EmployeeFichaOnHiredBootstrap::cleanupBeforePendingEntryDelete`: descarta colas abiertas de cursos/acreditación y borra el perfil — el FK del perfil es `nullOnDelete`, no cascade) y luego se **elimina** la entry. Si ya esta **en ficha**, se **conserva** (caso raro documentado abajo).
2. **`status = contratado` sin duplicado:** upsert de la entry + **`EmployeeFichaOnHiredBootstrap`**: perfil mínimo (`requires_courses` / `requires_acreditacion` / `requires_psicofisicos` = true, `employment_status` = activo), encola Cursos y Acreditaciones si aplica. **No** setea `moved_to_ficha_at` ni abre periodo laboral. Plantilla masivos sigue excluyendo Pendientes. Si se **corrige** cédula o nombre al re-guardar Contratado, `realignOpenPendingsForFichaEntry` (Cursos/Acreditaciones) actualiza las filas abiertas de esa entrada y `enqueueIfEligible` refresca metadata si la cola ya existía (misma cédula).
3. **`status = contratado` con cedula duplicada y `confirm_duplicate_hired=1`:** la entrada de la **otra** requisicion se **reasigna** + bootstrap de perfil/colas. Si la entrada reasignada ya estaba **en ficha**, conserva ese estado.
4. **Reingreso recontratable:** limpia `moved_to_ficha_at`, reactiva perfil a activo, re-encola si elegible. `isRehirePending()` se basa en periodos **cerrados** + aún pendiente (no en `employment_status` desvinculado), porque bootstrap/carta dejan el perfil activo. También aplica si el usuario **confirma** un desvinculado **sin Seguimientos** (`isUntrackedDesvinculado` + `confirm_duplicate_hired=1`). Un No explícito (`is_rehireable === false`) nunca entra por este camino.

Servicio: `App\Services\GestionHumana\EmployeeFichaOnHiredBootstrap`. Tests: `tests/Feature/GestionHumana/EmployeeFichaOnHiredBootstrapTest.php` + `EmployeeFichaEmploymentPeriodTest`.

### Deteccion de duplicado (`App\Rules\Requisitions\HiredDocumentNotDuplicated`)

- Aplica solo cuando `status = contratado`.
- Busca una entrada de `personal_requisition_ficha_entries` con el mismo `hired_document` y `personal_requisition_id` distinto al de la requisicion actual (incluye huérfanas con RQ null).
- **Desvinculado no recontratable** (`isExplicitlyNotRehireable`: último periodo cerrado con `is_rehireable = false`): falla con `REHIRE_NOT_ALLOWED:` y **no** admite confirmación (aunque vaya `confirm_duplicate_hired=1`).
- **Desvinculado sin Seguimientos** (`isUntrackedDesvinculado`: perfil desvinculado, sin fila en `employee_termination_followups`, y no es un No explícito): falla con `REHIRE_UNTRACKED:`. El frontend (`edit.blade.php`) muestra SweetAlert2 informativo; al confirmar reenvía con `confirm_duplicate_hired=1` y el sync hace reingreso (limpia `moved_to_ficha_at`).
- **Desvinculado recontratable Sí** (periodo cerrado `is_rehireable = true` y hay seguimiento): deja pasar sin modal.
- Cédula duplicada de activo / otra RQ: `DUPLICATE_HIRED_DOCUMENT:` + el mismo SweetAlert de confirmación.
- El No explícito se evalúa **antes** de honrar `confirm_duplicate_hired`, para que nadie salte el bloqueo reenviando el formulario.
- Duplicado **dentro de la misma requisicion** (guardar de nuevo sin cambiar cedula) no dispara la alerta: la regla excluye `personal_requisition_id` de la propia requisicion.

**Riesgo conocido:** al reasignar una entrada duplicada, la requisicion "perdedora" (la que tenia la cedula antes) queda sin `fichaEntry` hasta que se vuelva a guardar con datos de contratado; es infrecuente (misma cedula en dos requisiciones activas) y reversible reabriendo esa requisicion.

## Permisos (`config/access.php`)

| Permiso | Descripcion |
| --- | --- |
| `view.board.gestion_humana.ficha_empleados` | Ver el tablero **Ficha empleados** en el sidebar de Gestion Humana |
| `ficha_empleados.view` | Ver pestaña Empleados (Pendientes + En ficha), usar filtros, exportar Excel |
| `ficha_empleados.manage` | Todo lo de `ficha_empleados.view` + `create`/`store` de empleados (alta manual y **Gestionar Empleado** desde un pendiente) |
| `ficha_empleados.terminate` | Registrar desvinculacion formal (causal, fechas, recontratable) — cierra el vinculo activo |
| `ficha_empleados.policy` | Definir en **Catalogos** la política de ficha (apertura de colas y carta con ficha completa). **No** lo implica `ficha_empleados.manage` |

- `ficha_empleados.manage` **implica** `ficha_empleados.view` en `FichaEmpleadosAccessService` (no via herencia Spatie).
- Ambos son **independientes** de `requisitions.tab.gestion`: un usuario puede tener cualquier combinacion (Gestion sin Ficha empleados, Ficha empleados sin Gestion, o ambos).
- `manage.users` hace bypass total (ver/gestionar/tablero) — patron identico a `CommercialAccessService`.
- Grupo Admin UI: `admin_ui.other_areas.gestion_humana.subgroups.ficha_empleados` (label "Ficha empleados") junto al subgrupo `boards` existente (que incluye `view.board.gestion_humana.ficha_empleados`).

Servicio: `App\Services\Access\FichaEmpleadosAccessService` — `isAdminBypass()`, `canViewFichaEmpleadosBoard()`, `canView()`, `canManage()`, `canConfigurePolicy()`, `visibleTabsFor()`.

<a id="apertura-de-colas-ficha_empleadospolicy"></a>

### Política de ficha (`ficha_empleados.policy`)

- Tabla `employee_ficha_operation_settings` (fila única, `updated_by`):
  - `queues_require_ficha` default `true`. Lectura sin crear fila: `EmployeeFichaOperationSetting::queuesRequireFicha()`.
  - `contract_requires_complete_ficha` default `false`. Lectura: `EmployeeFichaOperationSetting::contractRequiresCompleteFicha()`.
- Criterio de colas: `App\Services\GestionHumana\EmployeeOperationalGate`.
  - **Activado (default):** Cursos, Acreditaciones y Validaciones MT-ST-04 ocultan a quien tiene una entrada **pendiente** (`moved_to_ficha_at` null). Si la carta no promueve a En ficha, se genera con periodo transitorio (sin abrir vínculo). Los lookups de Inasistencias y Cliente interno no precargan a esa persona.
  - **Desactivado:** comportamiento previo (colas abiertas al marcar Contratado; carta rápida abre vínculo si el segundo parámetro también está apagado). No borra filas de cola ni cierra períodos al alternar.
  - Registros históricos **sin** entrada pendiente (legado / import directo) nunca se ocultan.
- Criterio de carta (`contract_requires_complete_ficha`):
  - **Desactivado (default):** `store()` de Gestionar empleado marca `moved_to_ficha_at` y abre vínculo; la carta de Pendientes se puede generar sin ficha completa y el registro **sigue** en Pendientes.
  - **Activado:** `store()` guarda el perfil **sin** `moved_to_ficha_at` (redirige a Pendientes). El icono de carta queda deshabilitado hasta que existan los campos obligatorios de Gestionar empleado (`EmployeeFichaMandatoryFields`, misma lista que el Form Request: identidad, salario, ingreso, catálogos de cargo/centro/EPS/AFP/banco/cuenta/pago y caja). Al generar la carta se marca En ficha, se abre el vínculo y se encolan cursos/acreditaciones. El **import masivo no exige carta**.
- UI: panel **Política de ficha** en `catalogs/index.blade.php`, arriba del grid. Cabecera con icono, subtítulo y etiqueta «Parámetro global»; cada parámetro va en una tarjeta (`Apertura de colas` / `Carta de contratación`) con badge Activado/Desactivado, texto de consecuencia y switch visual propio sobre el checkbox real (sigue enviando `0`/`1`); pie con nota de alcance y un único botón **Guardar**. Ruta `PATCH .../catalogos/apertura-colas` (`gestion-humana.ficha-empleados.catalogs.policy.update`) guarda **ambos** interruptores. CSS: `.ficha-empleados-policy*` en `resources/css/areas/gestion-humana/028-gh-ficha.css`.
- Acceso: `manage.users` o `ficha_empleados.policy`. `ficha_empleados.manage` **no** implica el permiso. Quien solo tiene `policy` ve únicamente el panel (sin catálogos de nómina) y necesita además `view.board.gestion_humana.ficha_empleados` para el tablero.
- Auditoría: `ficha_operation_setting` / `update` con `queues_require_ficha` y `contract_requires_complete_ficha` antes/después (`EmployeeFichaAuditLogService`).
- Tests: `tests/Feature/GestionHumana/EmployeeFichaQueuePolicyTest.php`, `EmployeeFichaContractPolicyTest.php`, `ContratacionQuickLetterTest.php`.

## Rutas

`routes/areas/gestion_humana.php` (primera area de Gestion Humana en usar el patron `routes/areas/*.php`; registrado explicitamente en `routes/web.php`):

| Metodo | URI | Nombre | Permiso |
| --- | --- | --- | --- |
| GET | `/gestion-humana/ficha-empleados/empleados/nuevo` | `gestion-humana.ficha-empleados.employees.create` | `ficha_empleados.manage` |
| POST | `/gestion-humana/ficha-empleados/empleados/nuevo` | `gestion-humana.ficha-empleados.employees.store` | `ficha_empleados.manage` |
| GET | `/gestion-humana/ficha-empleados/empleados` | `gestion-humana.ficha-empleados.employees.index` | `ficha_empleados.view` |
| GET | `/gestion-humana/ficha-empleados/empleados/exportar` | `gestion-humana.ficha-empleados.employees.export` | `ficha_empleados.view` — Plantilla masivos (En ficha) |
| GET | `/gestion-humana/ficha-empleados/empleados/exportar-pendientes` | `gestion-humana.ficha-empleados.employees.export-pendientes` | `ficha_empleados.view` — listado Pendientes |
| GET | `/gestion-humana/ficha-empleados/empleados/plantilla-importacion` | `gestion-humana.ficha-empleados.employees.import-template` | `ficha_empleados.manage` |
| GET | `/gestion-humana/ficha-empleados/empleados/plantilla-importacion/exportar` | `gestion-humana.ficha-empleados.employees.export-import-template` | `ficha_empleados.manage` |
| POST | `/gestion-humana/ficha-empleados/empleados/importar` | `gestion-humana.ficha-empleados.employees.import` | `ficha_empleados.manage` |
| GET | `/gestion-humana/ficha-empleados/empleados/{fichaEntry}/ficha` | `gestion-humana.ficha-empleados.employees.ficha.edit` | `ficha_empleados.manage` |
| PATCH | `/gestion-humana/ficha-empleados/empleados/{fichaEntry}/ficha` | `gestion-humana.ficha-empleados.employees.ficha.update` | `ficha_empleados.manage` |
| POST | `/gestion-humana/ficha-empleados/empleados/{fichaEntry}/desvincular` | `gestion-humana.ficha-empleados.employees.ficha.terminate` | `ficha_empleados.terminate` |
| GET | `/gestion-humana/ficha-empleados/empleados/{fichaEntry}/desvincular/novedades` | `gestion-humana.ficha-empleados.employees.ficha.terminate.novedades` | JSON con novedades cruzadas (`last_work_day`, `termination_date`); `ficha_empleados.terminate` |
| GET | `/gestion-humana/ficha-empleados/empleados/{fichaEntry}/carta-contratacion` | `gestion-humana.ficha-empleados.employees.contratacion.quick` | `ficha_empleados.manage` — carta rápida desde Pendientes |
| POST | `/gestion-humana/ficha-empleados/empleados/{fichaEntry}/carta-contratacion` | `gestion-humana.ficha-empleados.employees.contratacion.quick.generate` | `ficha_empleados.manage` |
| GET | `/gestion-humana/ficha-empleados/empleados/periodos/{period}/cartas/plantillas` | `gestion-humana.ficha-empleados.employees.period.letters.templates` | `ficha_empleados.terminate` |
| POST | `/gestion-humana/ficha-empleados/empleados/periodos/{period}/cartas/generar` | `gestion-humana.ficha-empleados.employees.period.letters.generate` | `ficha_empleados.terminate` |
| GET | `/gestion-humana/ficha-empleados/empleados/periodos/{period}/cartas/descargar` | `gestion-humana.ficha-empleados.employees.period.letters.download` | `ficha_empleados.terminate` |
| GET | `/gestion-humana/ficha-empleados/catalogos` | `gestion-humana.ficha-empleados.catalogs.index` | `ficha_empleados.manage` |
| POST | `/gestion-humana/ficha-empleados/catalogos/{type}` | `gestion-humana.ficha-empleados.catalogs.store` | `ficha_empleados.manage` |
| PATCH | `/gestion-humana/ficha-empleados/catalogos/{type}/{item}` | `gestion-humana.ficha-empleados.catalogs.update` | `ficha_empleados.manage` |
| DELETE | `/gestion-humana/ficha-empleados/catalogos/{type}/{item}` | `gestion-humana.ficha-empleados.catalogs.destroy` | `ficha_empleados.manage` |

> **FEAT-022 (2026-08-03):** se elimino la ruta `PATCH .../{fichaEntry}/agregar` (`...employees.promote`) y su `PromoteFichaEntryRequest`. `create`/`store` ahora tienen **dos modos** sobre las mismas URIs (ver seccion "Flujo Gestionar Empleado" abajo): sin `desde`/`ficha_entry_id` (alta manual, sin cambios) y con `desde`/`ficha_entry_id` (completar un pendiente existente).

Middleware: `password.changed` (mismo grupo `auth`/`active` global de `routes/web.php`); autorizacion fina resuelta en el controlador (`authorizeView()` para index/export/`editFicha` consulta, `abort_unless($this->canManage(), 403)` / FormRequest `ficha_empleados.manage` para `create`/`store`/`updateFicha`/import/catalogos).

## Controlador (`App\Http\Controllers\GestionHumana\FichaEmpleadosController`)

- `index(Request $request): View` — filtro `estado=pendientes|en_ficha` (default `en_ficha`), busqueda `q` (cedula, nombre o `requisition.code`), eager load `requisition.position`, `requisition.client`, `requisition.city`, `movedBy`, `profile`. En **Pendientes** también acepta `cargo`, `cliente`, `ciudad`, `fecha_desde` y `fecha_hasta` (rango de ingreso vía `hireDateBetween`: **Pendientes** filtra por `requisition.hiring_date`; **En ficha** por `profile.hire_date`). `hireDate()` en Pendientes prioriza la fecha de la RQ (reingreso). Opciones de select desde valores presentes en RQ pendientes.
- `datatable` — server-side via `EmployeeFichaEntryDatatableService`; aplica los mismos filtros que `entryListQuery`. Con `estado=en_ficha` y `employment_status=desvinculado` incluye columna **Recontratable** (`Si`/`No`/`—`) desde el ultimo periodo cerrado (`is_rehireable`). En `estado=pendientes`, el icono de carta rápida usa `.cursos-catalogo-page__icon-btn--success` si el vínculo activo tiene `termination_letter_path`; con `contract_requires_complete_ficha` y ficha incompleta usa `--disabled` (sin enlace).
- `create(Request $request): View` — **dos modos** segun query `desde` (ver "Flujo Gestionar Empleado" abajo):
  - Sin `desde`: alta manual sin requisición — `$fichaEntry = null`, perfil vacio con `document_type='C'`, `employment_status=activo` y los tres flags `requires_courses`/`requires_acreditacion`/`requires_psicofisicos` en `true` (editables en el formulario).
  - Con `desde={fichaEntryId}`: resuelve `$fichaEntry` con `PersonalRequisitionFichaEntry::pending()->findOrFail($desde)` (**404** si no existe o ya esta en ficha) y arma el perfil precargado con `EmployeeFichaProfilePrefill::buildForEntry()` (no persiste nada en el `GET`).
  - En ambos modos quien tiene `ficha_empleados.manage` ve y edita la seccion **Cursos y acreditacion** (misma UI que en edicion), incluido el check **Requiere psicofísicos**. Toolbar de cabecera: iconos Volver / Guardar (`.req-manage-filters__icon-btn`).
- `store(StoreManualEmployeeFichaRequest): RedirectResponse` — bifurca por `ficha_entry_id` (input oculto del formulario):
  - Con `ficha_entry_id`: revalida `pending()` (`findOrFail`, 404/422 si ya fue movida por otro proceso — proteccion doble envio), actualiza `hired_document`/`hired_full_name` y crea o actualiza su `EmployeeFichaProfile`, aplica los tres flags `requires_courses`/`requires_acreditacion`/`requires_psicofisicos` si vienen en el request (solo `ficha_empleados.manage`). **Si `contract_requires_complete_ficha` está apagado (default):** marca `moved_to_ficha_at`/`moved_to_ficha_by`, abre vínculo y redirige a `employees.index` (pill **En ficha**). **Si está activo:** no marca En ficha ni abre vínculo; redirige a Pendientes para generar la carta.
  - Sin `ficha_entry_id` (alta manual): crea fila nueva (`personal_requisition_id = null`) + perfil (incluye flags de requisitos si se enviaron), redirige a `.../{id}/ficha`.
- `exportExcel(Request $request): StreamedResponse|RedirectResponse` — export **Plantilla masivos** solo registros **En ficha**; sin rango de fechas exporta solo **activos**; con `fecha_desde`/`fecha_hasta` filtra por fecha de ingreso.
- `exportPendientes(Request $request): StreamedResponse|RedirectResponse` — export Excel del listado **Pendientes** con la **plantilla de actualización reimportable** (`EmployeeFichaImportTemplateExport` + `PendingEmployeeFichaImportRowMapper`); respeta `q`, `cargo`, `cliente`, `ciudad` y rango `fecha_desde`/`fecha_hasta`; vacío → redirect con error.
- `importTemplate(): StreamedResponse` — plantilla vacía importación SJ (`ficha_empleados.manage`).
- `exportImportTemplate(Request $request): StreamedResponse|RedirectResponse` — exporta empleados en ficha con datos actuales en **mismo formato** que la plantilla de import (round-trip editar → reimportar); mismos filtros que export masivos: sin fechas solo activos; con `fecha_desde`/`fecha_hasta` filtra por ingreso; respeta `q`.
- `import(ImportEmployeeFichaRequest): RedirectResponse` — carga masiva xlsx.
- `editFicha` / `updateFicha` — consulta/edicion de ficha ya en ficha (`employee_ficha_profiles`). `editFicha` exige `canView` (lectura o manage); con solo `ficha_empleados.view` la UI queda en **solo lectura** (sin icono «Habilitar edición» / Guardar) y no ejecuta side-effects de heal (`ensureWorkCity` / `ensureOpenPeriod`). `updateFicha` exige `ficha_empleados.manage`. **No** mueve a ficha (`moved_to_ficha_at` no se toca aqui). **Permisos de requisitos (2026-10-28):** con `ficha_empleados.manage` se editan los **tres** flags (`requires_courses`, `requires_acreditacion`, `requires_psicofisicos`) y `updateFicha` los persiste; ya **no** depende de `cursos.edit` / `acreditaciones.edit` (`CursosAccessService` / `AcreditacionesAccessService` no intervienen en ficha). **Identificación:** todos los campos de identidad son editables; la **cédula** (`hired_document` / `document_number`) se muestra de solo lectura porque es la llave con Cursos, Acreditaciones y Psicofísicos. Toolbar de acciones en cabecera: iconos `.req-manage-filters__icon-btn` (cursos, **acreditación**, **psicofísicos** si `requires_psicofisicos`, historial, desvinculacion, editar/guardar, volver). Modales consulta cursos/acreditaciones/psicofísicos MT-ST-04 (`.ficha-empleados-consult-modal`): paneles anchos (`4xl`/`5xl`), scroll horizontal+vertical y thead sticky; filas por cédula solo lectura (`ficha_empleados.view`). El icono/modal de psicofísicos solo se muestra cuando el perfil tiene `requires_psicofisicos`. Seccion **Cursos y acreditacion** va primero en el formulario.

> **FEAT-022:** se elimino `promote(PromoteFichaEntryRequest, PersonalRequisitionFichaEntry)` (setear `moved_to_ficha_at` de un clic sin formulario). Toda promocion de un pendiente pasa ahora por `create`/`store` en modo `desde`.

## Flujo "Gestionar Empleado" (FEAT-022 — completar un pendiente via formulario)

Reemplaza el antiguo flujo de un clic (`promote`, `PATCH .../{fichaEntry}/agregar` + SweetAlert). Reutiliza las mismas rutas/vista de alta manual (`create`/`store`, `create-ficha.blade.php`) en un segundo modo, sin URIs nuevas.

1. **Entrada:** en el listado de Pendientes, el icono **Gestionar Empleado** (`.cursos-catalogo-page__icon-btn`, title/aria-label) es un enlace `GET` (no un formulario) a `gestion-humana/ficha-empleados/empleados/nuevo?desde={fichaEntryId}`.
2. **`create()` con `desde`:** resuelve la fila con `PersonalRequisitionFichaEntry::query()->pending()->find($desde)`. Si el `id` no existe o la fila ya esta **en ficha**, redirige al listado de **Pendientes** con mensaje de error (no 404 opaco).
3. **Prefill sin persistir (FEAT-028 — honesto):** `EmployeeFichaProfilePrefill::buildForEntry()` sugiere en el formulario solo campos editables no exportables de forma silenciosa: sexo, salario, fecha ingreso, cargo (mapeo nómina si existe). **No** precarga centro de costo, ciudad residencia, centro de trabajo ni tipo contrato desde requisición — esos datos van al bloque **Referencia de requisición** (`ficha-requisition-reference.blade.php`), un **panel informativo** (cabecera con icono, badge «Solo consulta» y grilla `<dl>` de 8 datos con `.ficha-empleados-form__reference-item` / `--value`), sin `<input>` ni apariencia de campo editable. Si el pendiente ya tiene perfil persistido, se reutiliza tal cual.
4. **Formulario:** `create-ficha.blade.php` muestra la referencia informativa (código requisición, cliente, cargo, salario/fecha sugeridos, texto centro costo, ciudad), titulo dinamico **"Gestionar empleado — {hired_full_name}"**, campo oculto `ficha_entry_id`, seccion **Cursos y acreditacion** (checks editables con `ficha_empleados.manage`), y el formulario completo FEAT-028 (`ficha-form-fields.blade.php`). Acciones de cabecera icon-only (Volver / Guardar). **En reingreso** (`isRehirePending()`) los campos de identificación ya **no** se bloquean (`lockIdentityFields = false`); la cédula sigue en `readonly`. Validacion visible (ver "Validación visible del formulario"). Si la validacion del servidor falla, muestra alerta en español con la lista de errores, mensajes bajo el campo y hace scroll al primer error.
5. **`store()` con `ficha_entry_id`:** dentro de una transaccion, revalida `pending()->findOrFail()` (protege contra doble envio/doble pestaña — si ya fue movida, captura la excepcion y vuelve al formulario con mensaje). Actualiza `hired_document`, `hired_full_name` y crea/actualiza su `EmployeeFichaProfile`. Con el segundo parámetro **apagado** (default): `moved_to_ficha_at = now()`, abre vínculo con `openOrSyncActivePeriod()` y redirige a En ficha. **Activado:** el registro permanece en Pendientes (sin vínculo nuevo) y el mensaje pide generar la carta. Errores de negocio y tecnicos: ver "Diagnostico de fallos al guardar".
6. **Cedula duplicada:** `StoreManualEmployeeFichaRequest` valida `hired_document` con `Rule::unique('personal_requisition_ficha_entries', 'hired_document')->ignore($fichaEntryId)` — permite guardar sin cambiar la cedula propia, pero bloquea si se cambia a una cedula que ya pertenece a **otra** fila (mensaje en español bajo el campo y en la alerta superior).
7. **No propagacion:** ninguna escritura de este flujo toca `personal_requisitions.hired_document`/`hired_full_name`; esos campos siguen reflejando lo capturado al marcar Contratado en la requisicion.
8. **Alta manual sin requisicion** (`/nuevo` sin `desde`) sigue exactamente igual: crea fila nueva, redirige a `/{id}/ficha`.
9. **Mensajes de validacion:** atributos y plantillas en español viven en `EmployeeFichaProfileFieldRules` (compartidos por create/update); locale de app puede seguir en `en`.

## Controlador catálogos (`App\Http\Controllers\GestionHumana\FichaEmpleadosCatalogController`)

- `index(): View` — tablero de catálogos nómina (`payroll_catalog_items`).
- `store` / `update` / `destroy` — CRUD por `catalog_type` (`config/employee_ficha.catalog_type_labels`).
- Servicio compartido: `EmployeeFichaCatalogService` (opciones formulario + admin).
- Pestaña **Catalogos** visible con `ficha_empleados.manage` **o** `ficha_empleados.policy` (`FichaEmpleadosAccessService::visibleTabsFor()`). Con solo `policy` se muestra únicamente el panel **Política de ficha**; el CRUD de catálogos y el modal siguen exigiendo `manage`.

## Modelo `employee_ficha_profiles`

Perfil 1:1 con `personal_requisition_ficha_entry` (nullable si import masivo crea entrada sin requisición). Campos alineados a `EMPLEADOS.xlsx` + `employment_status` (`activo`|`desvinculado`) y `termination_date` (snapshot del ultimo cierre).

**Bootstrap al Contratado:** puede existir perfil con entry aún **Pendiente** (`moved_to_ficha_at` null) — identidad + flags `requires_*` + estado activo, **sin** periodo abierto. Con el parámetro de apertura **activado** (default) ese perfil **no** aparece en Cursos / Acreditaciones / Validaciones MT-ST-04 hasta pasar a ficha; con el parámetro **desactivado** se comporta como antes (ver "Política de ficha"). **No** implica En ficha ni filas en Plantilla masivos.

**Ciudad de trabajo:** columnas `work_city_code` / `work_city_name` (catalogo `city`). Prefill desde la ciudad de la requisicion (`EmployeeFichaProfilePrefill`; upsert al catalogo Ciudad si no existe). Editable en formulario. Incluidas en plantilla de **importacion / exportar datos para actualizar** (`codigo_ciudad_trabajo`, `ciudad_trabajo`). **No** forman parte de `PlantillaMasivosMapper` / export nómina.

### `employee_ficha_employment_periods` (vinculos laborales)

Cada fila = un contrato/vinculo con la empresa (secuencia 1, 2, 3…). Solo un periodo `activo` por empleado.

**Invariante:** perfil `employment_status = activo` (ficha ya movida) **debe** tener periodo abierto. Si falta (legado / import / fecha retiro vaciada), `ensureOpenPeriodIfProfileActive` lo crea al abrir la ficha, al guardar, en **import masivo SJ**, o al lookup de Desvinculaciones masivos. Backfill: `php artisan ficha:backfill-active-periods`.

**Reglas de unicidad (un vínculo no se duplica):**

1. **Misma requisición o misma fecha de ingreso** (mismo `personal_requisition_ficha_entry_id`): el periodo existente se **actualiza** (`fill` + `save`), no se incrementa `sequence`. Implementado en `EmployeeFichaEmploymentPeriodService::openPeriod()` + `findPeriodMatchingLinkage()` (comparación de `hire_date` por día calendario).
2. **Periodo nuevo** (`sequence` siguiente) solo si hay un periodo **cerrado** con desvinculación y el `hire_date` del nuevo es **estrictamente posterior** a `termination_date` (o `last_work_day`) de ese cierre (`assertCanOpenNewPeriod()`). Si no, `ValidationException` con mensaje en español.
3. **Un cierre formal no se reabre implícitamente:** si el periodo coincidente está cerrado y tiene `employee_termination_followups`, `openPeriod()` exige revertir la desvinculación o registrar un reingreso con fecha posterior.
4. **Guardar la ficha de un desvinculado no abre vínculo.** `syncActivePeriodFromProfileAttributes()` solo sincroniza/abre si los atributos describen un vínculo vigente (`employment_status = activo` y sin `termination_date`). El orden en `FichaEmpleadosController::updateFicha()` es: guardar perfil → aplicar `termination_date` y `syncEmploymentStatusFromTerminationDate()` → sincronizar periodo. `syncProfileFromActivePeriod()` solo se aplica con vínculo **activo**, para no revertir en silencio cambios de cargo/salario de un desvinculado.
5. `ensureClosedPeriodIfProfileDesvinculado()` e `HistoricalTerminationImportService::resolveOrCreateClosedPeriod()` buscan el periodo coincidente antes de crear un cerrado sintético.

**Auditoría / reparación:** `php artisan ficha:audit-employment-periods` reporta empleados con más de un vínculo activo, vínculos activos con perfil desvinculado, secuencias duplicadas y periodos con misma requisición o fecha de ingreso. Con `--fix` (previa autorización y backup, por ser operación sobre datos): elimina el vínculo `activo` **duplicado** (misma requisición o fecha de ingreso, sin seguimiento) y, cuando el vínculo activo es el **único** registro de un desvinculado, lo **cierra** con la fecha de retiro del perfil en vez de borrarlo. Nunca toca vínculos con seguimiento ni periodos con fecha de ingreso distinta. Servicio: `EmployeeFichaEmploymentPeriodAuditService`.

| Campo clave | Notas |
| --- | --- |
| `personal_requisition_id` | Requisicion origen del vinculo (reingreso siempre por requisicion) |
| `status` | `activo` \| `cerrado` |
| Condiciones variables | cargo, salario, centro de costo, EPS, AFP, cliente, etc. |
| Cierre | `termination_cause_code`, `is_rehireable`, `last_work_day`, `termination_date`, `termination_notes` |
| Cartas generadas | `termination_letter_path` (disco `local` privado); `termination_letter_type` = `docx` \| `zip` |

Servicio periodos: `App\Services\GestionHumana\EmployeeFichaEmploymentPeriodService`.
Tests: `tests/Feature/GestionHumana/EmployeeFichaEmploymentPeriodTest.php`.

## Cartas de desvinculacion Word (FEAT-029; evoluciona FEAT-027)

- **Generar:** periodo `cerrado` de **cualquier** causal; permiso `ficha_empleados.terminate`. Abre modal con plantillas de tipo `desvinculacion` (code en `config/employee_ficha.word_document_type_codes`) que tengan archivo en disco. Seleccion minima 1.
- **Salida:** 1 plantilla → descarga y persiste `.docx` (`termination_letter_type = docx`); 2+ → `.zip` (`zip`). Generar **siempre reemplaza** path/tipo previos del periodo (borra archivo anterior si existia).
- **Descargar:** sirve el ultimo archivo persistido; 404 si no hay path o archivo ausente; **no** regenera. No hay boton **Regenerar** aparte (volver a Generar abre el modal y sobrescribe).
- **Admin de plantillas:** tablero sidebar **Plantillas Word** (permisos `plantillas_word.*` + board). **Catalogos → Causal** ya **no** administra plantillas; rutas legacy de upload/download/delete → 404.
- Plantillas: tabla `termination_letter_document_templates` con FK `word_document_type_id` (sin amarre a causal/packs). Contenido legacy RENUNCIA **no** migrado — hay que re-subir. Ver [`plantillas-word.md`](plantillas-word.md).
- Placeholders canónicos: `${NOMBRE_COMPLETO}`, `${DOCUMENTO}`, `${FECHA_TERMINACION_PERFIL}`, `${FECHA_TERMINACION_VINCULO}` (mayúsculas en pack desvinculación), `${FECHA_TERMINACION_VINCULO_MINUSCULAS}`, `${FECHA_ENTREGA_DOTACION}` (= terminación vínculo + 3 días hábiles lun–vie, sin sábados/domingos ni festivos CO), etc. — catálogo `letter_placeholders` (UI Plantillas Word). Motor: `LetterVariableBuilder` + `TerminationLetterDocxRenderer` (también fallback temporal `[CLAVE]`). Firmante: `termination_letter_signatory` (env `FICHA_LETTER_SIGNATORY_*`).
- Dependencia: `phpoffice/phpword` (`TemplateProcessor`, macros `${}`). Temp en `storage/app/tmp/phpword` (`WordTempDirectory`); escape XML habilitado en `AppServiceProvider`.
- Servicios: `App\Services\GestionHumana\TerminationLetter\*` + `App\Services\GestionHumana\Letter\LetterVariableBuilder` (compartido con contratación y futuros tipos).
- Controlador: `TerminationLetterController` — `templates` (JSON), `generate` (body `template_ids`), `download`.
- Rutas: `GET .../periodos/{period}/cartas/plantillas`, `POST .../cartas/generar`, `GET .../cartas/descargar` — `ficha_empleados.terminate`.
- UI: `termination-letter-actions.blade.php` (`iconOnly` en toolbar de ficha junto a Historial; `compact` iconos en modal historial) + modal `termination-letter-generate-modal.blade.php`.
- Audit: `termination_letter_pack` (generate/download, metadata `template_ids` / `output_type`). Mutaciones de plantillas/tipos: audit en modulo Plantillas Word.
- Tests: `tests/Feature/GestionHumana/TerminationLetterPackTest.php`.

### Hooks FEAT-031 (tablero Desvinculaciones)

Tras un `terminate` exitoso, `FichaEmpleadosController` llama a `EmployeeTerminationFollowupService::ensureForClosedPeriod` para crear (si no existe) el registro en `employee_termination_followups` con `letter_generated=false`. Tras un `TerminationLetterController::generate` exitoso, se llama `markLetterGenerated` (`letter_generated=true`; crea el followup si faltaba por datos legacy). Detalle del tablero: [`desvinculaciones.md`](desvinculaciones.md). Regenerar carta sigue en Ficha con `ficha_empleados.terminate` (Seguimientos solo muestra el flag).

Reingreso: requisicion Contratado con cedula desvinculada **recontratable** devuelve el registro a **Pendientes** (badge Reingreso); **Gestionar reingreso** abre nuevo periodo al guardar.

Catálogo **Causal desvinculacion** (`termination_cause`) en pestaña Catalogos.

Catálogos nómina en `payroll_catalog_items` (`catalog_type`, `code`, `name`, **`commercial_client_group_id`**). Puente cargo: `requisition_position_payroll_maps`. UI admin: pestaña **Catálogos** en Ficha empleados; modal edición `.ficha-empleados-catalogs-page__modal-card` (cabecera con icono, orden/activo en fila, pie de acciones); tras CRUD se permanece en el catálogo activo (`?catalog=`); **Volver al tablero** regresa al grid. Seed alternativo: `php artisan employee-ficha:seed-catalogs`.

**Grupo del centro de trabajo (2026-12-04):** la columna `commercial_client_group_id` (FK nullable → `commercial_client_groups`) solo aplica al tipo `work_center`; los demás tipos la dejan en null y no la ven en la UI. En el catálogo **Centro de trabajo** aparece la columna **Grupo**, un `<x-searchable-select>` en el alta y en el modal de edición (`#ficha-catalog-edit-group`, oculto cuando el catálogo no maneja grupo vía `data-has-group`). El valor se valida con `Rule::exists('commercial_client_groups','id')->where('is_active', true)` y se ignora en los demás tipos (`FichaEmpleadosCatalogController::groupFromRequest`). Este grupo es el que consume la columna **Grupo** de Incapacidades en MT-GH-04.

Ruta desvinculacion: `POST .../empleados/{fichaEntry}/desvincular` (`ficha.terminate`) — requiere `ficha_empleados.terminate`.

**Cruce con novedades MT-GH-04 (2026-11-19):** `FichaEmpleadosController::terminate` llama a `TerminationNovedadesConflictService::assertAcknowledged(documentNumber, lastWorkDay, terminationDate, ack, reason)`. Si hay solape con Vacaciones / Incapacidades / Permisos:
- Sin `novedades_conflict_ack=1` → `ValidationException` en `novedades_conflict_ack` (el modal lista las novedades y el vínculo sigue activo).
- Con `ack` pero sin `novedades_conflict_reason` (texto no vacío) → `ValidationException` en `novedades_conflict_reason`.
- Con ambos → cierra el vínculo normal y audita: `employment_period`/`close` incluye `novedades_conflict_approved` + detalle, y se escribe `termination_novedades`/`approve` con `approved_by_user_id`, `approved_by_name`, `reason` y `novedades_conflicts[]`.

**Sin permiso nuevo:** cualquier usuario con `ficha_empleados.terminate` puede aprobar (decisión del usuario 2026-11-19). El bloqueo duro por fila queda solo en **Desvinculaciones → Masivos** (`assertNoConflictsOrForced`, con `force_novedades_conflict` para super-admin). Request: `novedades_conflict_ack` (`sometimes|boolean`) y `novedades_conflict_reason` (`nullable|string|max:500`, normalizado a MAYÚSCULAS).

## Carta rápida de contratación (desde Pendientes)

Permite generar cartas Word de tipo `contratacion` **antes** de mover el registro a En ficha, con un formulario corto (sin exigir el formulario completo FEAT-028).

### Flujo

1. En **Pendientes**, icono **Carta de contratación** (contrataciones nuevas y reingresos).
2. Formulario mínimo + plantillas + firmante.
3. Al generar: guarda/actualiza `EmployeeFichaProfile` con esos campos (en reingreso pasa a `activo` y limpia `termination_date`), abre o sincroniza periodo `activo` vía `EmployeeFichaEmploymentPeriodService::openOrSyncPeriodForQuickLetter` (secuencia nueva si solo había vínculos cerrados), genera el pack Word y descarga.
4. **Con `contract_requires_complete_ficha` apagado (default):** `moved_to_ficha_at` permanece `null` — el empleado sigue en Pendientes. Luego completa con **Gestionar Empleado** / **Gestionar reingreso**.
4b. **Apertura de colas activada (default) y segundo parámetro apagado:** la carta no abre periodo. Se arma un vínculo **transitorio en memoria** solo para las variables Word (`EmployeeFichaEmploymentPeriodService::transientActivePeriodFromProfileAttributes`) y el archivo se guarda en `ficha-empleados/contratacion-letters/pendientes/{entry}/`. La auditoría `contratacion_letter_pack`/`generate_quick` registra `opens_period=false` y `period_id=null`. Con apertura de colas desactivada se abre/sincroniza el periodo como antes.
4c. **`contract_requires_complete_ficha` activado:** el icono de carta en Pendientes se deshabilita hasta ficha completa. GET/POST de la carta redirigen o validan con `EmployeeFichaMandatoryFields`. Al generar: marca `moved_to_ficha_at`, abre vínculo persistido, genera el pack sobre ese periodo y encola cursos/acreditaciones. Auditoría extra `ficha_entry`/`promote` con `source=contratacion_letter_quick`.
5. Temp Word: prioriza `sys_get_temp_dir` (como el generador original); `WordTempDirectory` solo cae a `storage/framework/cache` si el temp del sistema no es usable. Escape XML activo. Si la generación falla, `generateQuick` redirige al formulario con mensaje (y log) en lugar de 500 opaco.
6. Si el pendiente no tiene perfil pero la cédula ya existe en otra entrada (reingreso mal sincronizado), reasigna perfil + periodos al pendiente actual; bloquea si la cédula sigue activa en ficha.

### Campos del formulario (variables Word)

`${NOMBRE_COMPLETO}`, `${DOCUMENTO}`, `${LUGAR_NACIMIENTO}`, `${DIRECCION}`, `${CIUDAD_RESIDENCIA}`, `${TELEFONO}`, `${EMAIL}`, `${FECHA_NACIMIENTO}`, `${SALARIO}`, `${FECHA_INGRESO}`, `${CIUDAD_REQUISICION}` (solo lectura desde RQ), `${CARGO}`.

### Componentes

| Pieza | Ubicación |
| --- | --- |
| Servicio | `App\Services\GestionHumana\ContratacionLetter\ContratacionQuickLetterService` |
| FormRequest | `GenerateQuickContratacionLetterRequest` |
| Controller | `ContratacionLetterController::quickForm` / `generateQuick` |
| Vista | `employees/carta-contratacion.blade.php` |
| Permiso | Reutiliza `ficha_empleados.manage` (sin claves Spatie nuevas) |
| Audit | `contratacion_letter_pack` / `generate_quick` (`still_pending`, `promoted_to_ficha`) |
| Tests | `tests/Feature/GestionHumana/ContratacionQuickLetterTest.php` |

### Persistencia en mayúsculas (2026-10-15)

Al guardar desde **alta manual** (`StoreManualEmployeeFichaRequest`, POST `empleados/nuevo`) y desde **carta rápida** (`GenerateQuickContratacionLetterRequest`), los textos validados se normalizan a mayúsculas UTF-8 vía el trait `App\Http\Requests\Concerns\UppercasesValidatedText` y `App\Support\UppercaseFormText`. Se excluyen correos, códigos de catálogo (`*_code`), `sex`, `document_type` y demás claves técnicas listadas en `UppercaseFormText::DEFAULT_EXCEPT`.

### Fecha de nacimiento desde requisición (2026-10-15)

`personal_requisitions.hired_birth_date` (capturada en Gestión al marcar Contratado) alimenta `employee_ficha_profiles.birth_date` vía `EmployeeFichaOnHiredBootstrap` / `EmployeeFichaProfilePrefill`. Si el usuario cambia la fecha en la RQ, el perfil se actualiza; en carta rápida / Gestionar empleado se precarga cuando el perfil aún no la tiene.

### Sección Archivo en alta (2026-10-15)

En `empleados/nuevo` (alta manual y Gestionar desde pendiente) hay una sección final **Archivo**: `archive_shelf` (estante, opcional) y `archive_box` (caja, obligatoria). Se persisten en `employee_ficha_profiles` y se muestran en Archivo → Historias laborales. No aparece en edición de ficha.

## Modal Generar Cartas (desde ficha En ficha)

Icono de barra **Generar Cartas** (visible con vínculo **activo** + `ficha_empleados.manage` **o** con vínculo **cerrado** + `ficha_empleados.terminate`). Ambos iconos abren el **mismo modal** (`ficha-generate-cartas`); el de desvinculación preselecciona tipo `desvinculacion` y el de activo preselecciona `contratacion`. El download del último pack de desvinculación se mantiene aparte.

### Comportamiento

1. Lista **todos los tipos activos** de `word_document_types` (Plantillas Word).
2. Tipos con reglas especiales:
   - `contratacion` → período **activo** + `ficha_empleados.manage` (rutas `contratacion.*`).
   - `desvinculacion` → período **cerrado** + `ficha_empleados.terminate` (rutas `period.letters.*`; masivos/pendientes no cambian).
3. **Resto de tipos** del catálogo (p. ej. Cliente interno, certificado): habilitados con vínculo **activo** (`manage`) o **cerrado** (`manage` o `terminate`). Prioriza período activo si ambos aplican. Rutas `type-letters.*` (`/periodos/{period}/tipos/{typeCode}/…`). El icono **Generar Cartas** en fichas desvinculadas aparece con `manage` o `terminate` (antes solo con `terminate`). Si el desvinculado no tiene período cerrado (import/legado), `ensureClosedPeriodIfProfileDesvinculado` lo crea o cierra el activo al abrir la ficha.
4. El generador genérico (`FichaTypeLetterPackGeneratorService`) **no** sobrescribe `termination_letter_path` (preserva packs de contratación/desvinculación).
5. Al elegir un tipo habilitado se cargan plantillas/firmas y el POST usa la URL del tipo.
6. UI: cards de tipo, cards compactas de plantilla, pie con iconos Cancelar / Generar y descargar.

### Piezas

| Pieza | Ubicación |
| --- | --- |
| Payload tipos | `FichaLetterGenerateTypesBuilder` |
| Generador genérico | `App\Services\GestionHumana\Letter\FichaTypeLetterPackGeneratorService` |
| Controller genérico | `FichaTypeLetterController` |
| Icono | `partials/contratacion-letter-actions.blade.php` |
| Modal | `partials/contratacion-letter-generate-modal.blade.php` |
| Tests | `ContratacionLetterGenerateModalTest`, `FichaTypeLetterPackTest` |

## Formulario ficha alineado a Plantilla masivos (FEAT-028)

**Principio:** captura = exportación. El mismo formulario completo se usa en alta manual, **Gestionar empleado** y editar ficha.

### UI (`ficha-form-fields.blade.php`)

Siete secciones: Identificación, Contacto, Contrato y nómina, Centros, Seguridad social, Pagos, Nómina avanzada. Partial reutilizable `ficha-catalog-select.blade.php` (envuelve `<x-searchable-select>`, formato `codigo — nombre`). Campos con par código/nombre **no** tienen input duplicado para el nombre — el sistema completa el homólogo al guardar.

### Validación visible del formulario (2026-10-28)

Los formularios de alta (`create-ficha.blade.php`) y edición (`edit-ficha.blade.php`) usan **`novalidate`** y muestran los errores en una alerta con lista (`validationErrors` + `.ficha-empleados-form__error-list`), resaltando el campo con `.ficha-empleados-form__field--invalid`.

**Motivo:** los `<x-searchable-select required>` incluyen un input proxy oculto (`data-ss-proxy="1"`, clase `.searchable-select__required-proxy`) que antes medía 0×0. Con la validación nativa, Chrome enfocaba ese proxy y **bloqueaba el envío sin mostrar ningún mensaje** (el evento `submit` ni siquiera se disparaba). Ahora el proxy cubre el control visible (`inset: 0`, `opacity: 0`, `pointer-events: none`), de modo que el aviso nativo se ancla al select.

Validador compartido: `window.fichaEmpleadosValidateForm(form)` en `partials/ficha-form-scripts.blade.php` — recorre `input/select/textarea`, resuelve el valor real de los selects buscables por su `input[type=hidden]`, arma `{ messages, firstField }`, marca los contenedores y hace scroll/focus al primero. El submit de Alpine (`handleFichaSubmit`) lo invoca antes de enviar.

### Diagnóstico de fallos al guardar (2026-10-28)

`FichaEmpleadosController::store()` distingue tres salidas de error para que el aviso genérico no oculte la causa:

| Caso | Comportamiento |
| --- | --- |
| `ValidationException` (regla de negocio, p. ej. un reingreso sobre un vínculo que sigue abierto) | Se **relanza**; Laravel vuelve al formulario con el mensaje real bajo `.ficha-empleados-form__error-list` (clave `employment_period`). Antes la capturaba el `catch (Throwable)` y el usuario solo veía el mensaje genérico. |
| `ModelNotFoundException` (pendiente ya movido a ficha / doble envío) | Vuelve con error en `ficha_entry_id`. |
| Cualquier otro `Throwable` (BD, catálogos, etc.) | Genera **código de incidente** `FICHA-YYYYMMDD-His-XXXX`, lo registra en `Log::error` con `incident_code`, `user_id`, `ficha_entry_id`, `hired_document`, clase y mensaje de la excepción. El usuario ve el código y debe reportarlo a soporte; si además tiene `manage.users`, el mensaje incluye el detalle técnico (`Clase: mensaje`). |

**Soporte:** buscar el `incident_code` en `storage/logs/laravel.log` para obtener el stack trace completo. Regresión cubierta por `test_store_moves_pending_entry_that_already_has_active_period_from_quick_letter` en `tests/Feature/GestionHumana/EmployeeFichaFormFe028Test.php`.

### Vínculo abierto antes de mover a ficha (2026-10-28)

**Síntoma reportado en producción:** al pulsar **Guardar** en *Gestionar Empleado*, el sistema respondía «El empleado ya tiene un vinculo laboral activo» y el empleado **no aparecía** en la pestaña *En ficha*.

**Causa:** la **carta rápida de contratación** desde *Pendientes* (`ContratacionQuickLetterService`) abre o sincroniza el periodo `activo` con `openOrSyncPeriodForQuickLetter()` **sin** tocar `moved_to_ficha_at`, por diseño. Después, `store()` llamaba a `openPeriod()`, que aborta si ya hay un periodo activo — bloqueando el paso a ficha de forma permanente.

**Corrección:** `store()` (ambos modos: alta manual y `?desde=`) usa el nuevo `EmployeeFichaEmploymentPeriodService::openOrSyncActivePeriod()`: si no hay vínculo lo abre; si ya existe, lo **reutiliza y sincroniza** con los datos del formulario (misma lógica que la carta rápida). Nunca duplica vínculos activos y `openPeriod()` sigue siendo estricto para reingresos con vínculo abierto. No requiere limpieza de datos: al volver a guardar, el registro pasa a ficha y el periodo queda actualizado.

Regresión: `test_store_moves_pending_entry_that_already_has_active_period_from_quick_letter` verifica un solo periodo activo reutilizado, cédula con `moved_to_ficha_at` y salario sincronizado.

### Requisitos y edición (2026-10-28)

- Los checks **Requiere cursos**, **Requiere acreditación** y **Requiere psicofísicos** se habilitan solo con `ficha_empleados.manage` (`$canEditRequires* = $canManage` en `create` y `editFicha`); `updateFicha`/`store` los persisten con ese mismo permiso. Ya no dependen de `cursos.edit` ni `acreditaciones.edit`.
- Antes, en edición, `requires_psicofisicos` se renderizaba deshabilitado y se enviaba como `0`, por lo que **se reseteaba en cada guardado**; quedó corregido al pasar el flag al partial y persistirlo.
- Los campos de identificación son editables en alta y edición (incluido reingreso). La **cédula** se muestra de solo lectura: es la llave que une perfil, Cursos, Acreditaciones y Psicofísicos.

### Campos obligatorios (store + update)

Cédula, nombre (create), **lugar de nacimiento** (`birth_place`, máx. 255), sexo, fecha ingreso, cargo (`position_code`), salario, centro de costo (`cost_center_code`), EPS, AFP, caja compensación (`payroll_extra.ccf_code`), forma de pago, banco, tipo cuenta, número cuenta. Columna BD nullable (legados); el formulario UI (alta, `?desde=` y edición) lo exige. El import SJ acepta esos datos si vienen en el Excel, pero no los exige. Plantilla masivos de nómina y Selección no validan este conjunto. Variable Word `${LUGAR_NACIMIENTO}` vía `LetterVariableBuilder` + `config/employee_ficha.php` → `letter_placeholders`.

Opcional en formulario: **fecha desvinculación** (`termination_date`) — visible junto a fecha ingreso; al guardar se sincroniza `employment_status` (misma regla que el import: fecha ≤ hoy → desvinculado). No cierra periodo ni crea seguimiento; la desvinculación formal sigue en el modal **Registrar desvinculación**.

Validación: trait `EmployeeFichaProfileFieldRules` + regla `PayrollCatalogCode`.

### Sync catálogo

`App\Services\GestionHumana\EmployeeFichaProfileCatalogSync` — tras store/update/import sincroniza nombres desde códigos (perfil + pares en `payroll_extra`). Config: `catalog_profile_code_name_pairs`, `catalog_payroll_extra_code_name_pairs` en `config/employee_ficha.php`.

### Prefill honesto

`EmployeeFichaProfilePrefill::requisitionReferenceForEntry()` alimenta el panel informativo (grilla de solo consulta, sin inputs; salario en `$ 2.100.000` y fecha `dd/mm/aaaa`); `attributesForEntry()` ya no escribe valores exportables desde texto de requisición.

### JSON `payroll_extra`

Campos avanzados de plantilla (centro trabajo, CCF, jornada, retención, sucursal, etc.). El controller fusiona claves existentes en update (`mergeProfilePayrollExtra`).

### Catálogos nuevos (FEAT-028)

`work_center`, `linkage_type`, `account_type`, `risk_level`, `workday`, `ccf`, `withholding_type`, `expense_type`, `destination`, `zone`, `severance_admin`. Tipo documento incluye **CE**. Migración/seed: `2026_08_13_162235_seed_fe028_payroll_catalog_defaults.php`.

## Export Excel — Plantilla masivos (nómina externa)

- Clase: `App\Exports\PlantillaMasivosExport` — carga `storage/templates/plantilla-masivos.xlsx`, conserva filas 1–2, datos desde fila 3.
- Mapper: `App\Services\GestionHumana\PlantillaMasivosMapper` — **solo** `employee_ficha_profiles` + `payroll_extra` guardados; sin fallbacks de requisición (excepto cédula/nombre mínimo desde entry); columna **NITCENTROTB** siempre `null`; sin defaults numéricos en jornada/retención/gasto; **EXCLAUXTRA** = `exclude_transport_allowance` (Excluir auxilio de transporte, 0/1; lee legacy `exclude_overtime`).
- Import row mapper: `EmployeeFichaImportRowMapper` — misma regla (solo perfil persistido).
- Config: `config/employee_ficha.php` (`plantilla_masivos_columns`, `plantilla_masivos_excluded_columns`).
- **Sin rango de fechas:** solo empleados activos en ficha.
- **Con `fecha_desde` + `fecha_hasta`:** filtra por `hire_date` del perfil.
- Archivo: `plantilla_masivos_{Y-m-d}.xlsx`.

### Export Excel — Pendientes (plantilla de actualización)

- Ruta `export-pendientes`; usa `EmployeeFichaImportTemplateExport::downloadWithData($entries, $fileName, $mapRow)` con mapper alterno (misma plantilla reimportable del modal "Exportar datos para actualizar": fila 1 = clave, fila 2 = etiqueta, datos desde fila 3).
- Mapper: `App\Services\GestionHumana\PendingEmployeeFichaImportRowMapper` — base `EmployeeFichaImportRowMapper` (perfil guardado por carta rápida / Gestionar empleado) y **completa desde la requisición solo celdas vacías**: `fecha_nac` (`hired_birth_date`), `fecha_ingreso` (`hiring_date`), `salario` (`base_salary`), `sexo` (`requisition.sex` normalizado), `cargo` (`RequisitionPositionPayrollMap`) y `nombre_cargo`.
- Incluye **todos los pendientes** del filtro activo (búsqueda, cargo, cliente, ciudad, rango de ingreso); quienes no tienen perfil salen solo con cédula/nombre y lo completado de la requisición.
- Archivo: `ficha_empleados_pendientes_{Y-m-d}.xlsx`. La clase legada `PersonalRequisitionFichaEntryExport` (listado de 10 columnas) fue retirada.

## Importación masiva SJ

- Plantilla: `EmployeeFichaImportTemplateExport` / ruta `import-template`.
- Export datos actuales: `EmployeeFichaImportTemplateExport::downloadWithData()` + `EmployeeFichaImportRowMapper` / ruta `export-import-template`.
- Servicio: `EmployeeFichaImportService`; comando `php artisan employee-ficha:import {path}`.
- Columnas de nombre en `import_columns`: orden tipo nompr07 (`cedula`, `nombre`, `primer_apellido`…); claves SJ sin renombrar. Campos nuevos opcionales (`edad`, `tipo_cotizante`, `escala`, vacaciones) en `payroll_extra`. Después del extracto: `codigo_ciudad_trabajo`, `ciudad_trabajo`, `codigo_requisicion`. A continuación, columnas opcionales del formulario que el extracto no trae (`lugar_nacimiento`, `telefono_2`, códigos de centro de trabajo / caja / ARP, fechas EPS y AFP, jornada, retención, tipo de gasto, sucursal, destino, zona, cesantías, fecha base de vacaciones, libreta militar, excluir auxilio de transporte). Celda vacía en esas columnas **no borra** el valor ya guardado. Código o nombre de catálogo se normaliza al código; el texto libre se guarda en mayúsculas.
- Normalización al importar (`EmployeeFichaImportValueNormalizer`): `CEDULA`→`C`, `Masculino`→`M`, `Ahorro`→`1`, riesgo/contrato/salario/forma pago vía catálogo a código corto. **Sexo:** `NO APLICA` / N/A no se persiste (en update no pisa el valor existente). Errores SQL de fila se humanizan (`Campo «sexo»…`) y el reporte Excel incluye columna **Campo**. La export nómina (`PlantillaMasivosMapper`) reaplica normalización al escribir celdas (archivo binario sin cambio).
- **Catálogos (alta sin actualización):** el import solo **crea** pares de catálogo cuyo código aún no existe (`PayrollCatalogItem::createIfMissing`). Si el código ya existe **no** se toca su nombre, orden ni estado; los cambios de nombre se administran en la pestaña **Catálogos**. Cubre tipo documento, ciudad, cargo, centro de costo, EPS, AFP, banco, forma de pago, tipo contrato, tipo salario, riesgo, vinculación y actividad económica (pares de la fila) más centro de trabajo, caja, ARP, jornada, retención, tipo gasto, sucursal, destino, zona y administradora de cesantías (`payroll_extra`). **Tipo de cuenta** (`account_type`) ni siquiera se crea: el import solo actualiza el valor del perfil.
- Si vienen partes de nombre, se usan tal cual y se compone `full_name`; si solo viene `nombre`, se parte con `EmployeeFichaNameParser` (compatibilidad plantillas antiguas).
- **Encoding de nombres:** el import normaliza charset (Windows-1252→UTF-8) y repara `?` donde iba `Ñ`/`Ó` (p. ej. `MU?OZ`→`MUÑOZ`, `LE?N`→`LEÓN`). Backfill de datos ya corruptos: `php artisan ficha:fix-name-encoding`.
- **Actualización:** al reimportar una cédula ya en ficha, el servicio sincroniza también la entrada (`hired_full_name` + partes de nombre) con el perfil, para que listado y título coincidan con el formulario.
- `fecha_retiro` → `termination_date` + `employment_status` (`activo`/`desvinculado`). Si queda `activo`, el import **abre periodo** si faltaba (`ensureOpenPeriodIfProfileActive`). No cierra periodo ni crea seguimiento de Desvinculaciones; para desvincular con causal/cartas use el tablero Desvinculaciones.
- Plantilla vacía y **Exportar datos para actualizar** comparten las mismas claves (`import_columns` + `EmployeeFichaImportRowMapper`).
- Fuera de alcance del import SJ: flags **Requiere cursos / acreditación / psicofísicos** y Archivo (`archive_shelf` / `archive_box`). La nómina avanzada del formulario sí entra por las columnas opcionales del final de la plantilla.
- Seed catálogos: `php artisan employee-ficha:seed-catalogs --from=docs/Contratacion`.
- Mapeo técnico: [`docs/Contratacion/MAPEO-PLANTILLA-MASIVOS.md`](../Contratacion/MAPEO-PLANTILLA-MASIVOS.md).
- Columna `linkage_type` (`tipo_vinculacion` en import): `VARCHAR(100)` — valores de nómina como `Contrato Laboral(Dependiente Asociado)` superaban el limite anterior de 30 caracteres.
- **Archivo (2026-08-06):** campos `archive_shelf` / `archive_box` en perfil; ver [`docs/modules/archivo.md`](archivo.md). No forman parte del import masivo.

## Export listado simple (retirado)

- `App\Exports\PersonalRequisitionFichaEntryExport` (código RQ, cédula, nombre, cargo, cliente, ciudad, fechas, tipo, estado) se **eliminó**: el export de Pendientes ahora entrega la plantilla **nompr07** con los datos ya ingresados en contrato/perfil (ver "Export Excel — Pendientes").

## Navegacion

- `App\Services\Navigation\NavigationResolver`: rama `ficha_empleados` (patron identico a `gestion_clientes`) — visible en sidebar de `gestion_humana` solo con `canViewFichaEmpleadosBoard()`; URL resuelta por `User::defaultFichaEmpleadosBoardUrl()`.
- `App\Traits\HasFichaEmpleadosTabs` (patron `HasGestionClientesTabs`): resuelve subnav de pestañas visibles segun `FichaEmpleadosAccessService::visibleTabsFor()`; pestañas `empleados` y `catalogos` (esta ultima solo manage).
- `App\Models\User::fichaEmpleadosBoardTabsFor()` / `defaultFichaEmpleadosBoardUrl()`.

## Vistas

- `resources/views/areas/gestion_humana/ficha-empleados/employees/index.blade.php` — filtros, **Nuevo empleado**, export/import masivos, filas clicables a ficha; columnas: cédula, nombre, cargo, cliente, ciudad, fecha ingreso, fecha retiro, estado (+ agregado por / acciones); en pill **Pendientes**, filtros (búsqueda, cargo, cliente, ciudad, ingreso) en **una fila**, con Filtrar y limpiar entre «Ingreso hasta» y el icono de volver a empleados en ficha; iconos **Gestionar Empleado** y **Carta de contratación** por fila.
- `resources/views/areas/gestion_humana/ficha-empleados/employees/carta-contratacion.blade.php` — formulario corto carta rápida (Pendientes).
- `resources/views/areas/gestion_humana/ficha-empleados/employees/create-ficha.blade.php` — formulario unico (alta manual / Gestionar empleado / reingreso); toolbar icon-only; seccion requisitos en alta.
- `resources/views/areas/gestion_humana/ficha-empleados/partials/ficha-form-fields.blade.php` — formulario completo FEAT-028 (requisitos + 7 secciones; opcional bloque Documento en create).
- `resources/views/areas/gestion_humana/ficha-empleados/partials/ficha-catalog-select.blade.php` — selector catalogo reutilizable.
- `resources/views/areas/gestion_humana/ficha-empleados/partials/ficha-requisition-reference.blade.php` — referencia readonly requisicion.
- `resources/views/areas/gestion_humana/ficha-empleados/employees/edit-ficha.blade.php` — formulario perfil empleado.
- `resources/views/areas/gestion_humana/ficha-empleados/partials/employee-psicofisicos-modal.blade.php` — modal consulta MT-ST-04 (psicofísico + vial) por cédula.
- `resources/views/areas/gestion_humana/ficha-empleados/catalogs/index.blade.php` — admin catalogos nómina (EPS, AFP, cargo, etc.) + panel **Política de ficha** (`ficha_empleados.policy`).
- `resources/views/areas/gestion_humana/partials/ficha-empleados-subnav.blade.php` — subnav `.module-tab`.

## Tests

`tests/Feature/FichaEmpleadosTest.php` + `tests/Feature/EmployeeFichaPlantillasTest.php` + suite FEAT-028 + `tests/Feature/GestionHumana/ContratacionQuickLetterTest.php`:

- `tests/Feature/GestionHumana/EmployeeFichaCatalogFe028Test.php`
- `tests/Feature/GestionHumana/EmployeeFichaCatalogSyncFe028Test.php`
- `tests/Feature/GestionHumana/EmployeeFichaFormFe028Test.php`
- `tests/Feature/GestionHumana/EmployeeFichaPrefillFe028Test.php`
- `tests/Feature/GestionHumana/EmployeeFichaMasivosExportFe028Test.php`
- `tests/Feature/GestionHumana/EmployeeFichaSalaryTest.php`
- `tests/Feature/GestionHumana/EmployeeFichaQueuePolicyTest.php` (apertura de colas y permisos del interruptor)
- `tests/Feature/GestionHumana/EmployeeFichaContractPolicyTest.php` (ficha completa para carta y salida de Pendientes al generar)
- `tests/Unit/Support/EmployeeFichaMandatoryFieldsTest.php`

Cobertura FEAT-028: catalogos, sync codigo→nombre, obligatorios, formulario UI, prefill honesto, export sin fallbacks, NIT vacio, round-trip guardar→export.

Cobertura 2026-10-28 (en `EmployeeFichaFormFe028Test`): formularios con `novalidate` + validador visible, los tres flags de requisitos editables y persistidos solo con `ficha_empleados.manage`, identidad editable en reingreso con cédula en `readonly`, bloque de referencia de requisición sin `<input>`, y `store()` mostrando la `ValidationException` real (`employment_period`) en lugar del mensaje genérico.

Cobertura general:
- Columnas de migracion (`personal_requisitions.hired_*`, `personal_requisition_ficha_entries.*`).
- Relaciones/accessors del modelo `PersonalRequisitionFichaEntry`; scopes `pending`/`inFicha`.
- `FichaEmpleadosAccessService`: bypass admin, sin permisos, solo view, manage implica view, board sin tab, independencia de `requisitions.tab.gestion`.
- Controlador: 403 sin `ficha_empleados.view`; listado pendientes por defecto; filtro `en_ficha`; export responde `xlsx` respetando el filtro activo y exige `ficha_empleados.view`.
- Export Pendientes (2026-11-17): el xlsx sale con la **plantilla de actualización** (mismas columnas de `import_columns`, reimportable); incluye los datos guardados por la carta rápida (dirección, teléfono, correo, salario del perfil con prioridad sobre la requisición) y completa fecha de nacimiento / ingreso / cargo / salario / sexo desde la requisición cuando el perfil aún no los tiene. Tests `test_ficha_empleados_export_pendientes_includes_data_saved_from_quick_letter` y `test_ficha_empleados_export_pendientes_completes_from_requisition_when_profile_is_empty`.
- **FEAT-022 (modo `desde`):** `create()` precarga desde un pendiente sin persistir perfil; reutiliza el perfil existente si ya habia uno; 404 si el `id` no existe o ya esta en ficha; `store()` con `ficha_entry_id` actualiza la fila existente (no duplica), mueve a ficha, no propaga a la requisicion, respeta cedula duplicada (`unique->ignore`) y revalida `pending()` ante doble envio; vista de pendientes muestra el enlace **Gestionar Empleado** correcto; regresion de alta manual sin `desde` sigue en verde. Tests de `promote` eliminados (ruta retirada).
- Navegacion: tablero visible/oculto segun `view.board.gestion_humana.ficha_empleados`.

Tests de regresion en `tests/Feature/RequisitionModuleTest.php` (marcar Contratado): validacion condicional de `hired_document`/`hired_full_name`, alta/reuso de entrada, duplicado (422 sin confirmar / reasignacion al confirmar), reversion de estado (elimina si pendiente, conserva si ya en ficha).

Reingreso en `EmployeeFichaEmploymentPeriodTest`: No explícito bloquea incluso con confirm; desvinculado sin Seguimientos pide `REHIRE_UNTRACKED` y, al confirmar, `PersonalRequisitionFichaSync` lo devuelve a Pendientes; Sí con seguimiento pasa sin modal.

Pendientes / reingreso (2026-11-19): `hireDate()` y el filtro `hireDateBetween` usan `personal_requisitions.hiring_date` mientras `moved_to_ficha_at` es null. `EmployeeFichaOnHiredBootstrap` pisa `profile.hire_date` con esa fecha. El listado muestra esa fecha (`test_pendientes_datatable_shows_requisition_hiring_date_on_rehire`). En Gestión/editar, `HiredPersonLookupService` precarga nombres/nacimiento/género de un desvinculado (sin fecha de ingreso).

## Referencias

- Guia de usuario: [`docs/user/ficha-empleados.md`](../user/ficha-empleados.md)
- Desvinculaciones (Masivos / Seguimientos): [`docs/modules/desvinculaciones.md`](desvinculaciones.md)
- Plantillas Word (admin tablero): [`docs/modules/plantillas-word.md`](plantillas-word.md)
- Modulo relacionado: [`docs/modules/requisitions.md`](requisitions.md) (captura de `hired_document`/`hired_full_name` al marcar Contratado)
- Guia documentacion: [`docs/DOCUMENTATION.md`](../DOCUMENTATION.md)
