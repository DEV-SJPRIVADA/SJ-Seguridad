# Módulo Nómina (validación de costos)

## Objetivo

Reproducir en Laravel la calculadora de nómina que hoy vive en Excel/VBA: turnos diurnos, nocturnos, festivos, horas extras, turnos partidos, novedades y TVF por quincena, con parámetros configurables y resultados auditables.

La primera entrega es un **módulo transversal de validación** para Programación, Planeación y Comercial: calcula y guarda una versión "de validación" (`tipo_uso = validacion`) que permite contrastar el costo antes de la liquidación oficial. La liquidación oficial de Administración y Finanzas se implementará después reutilizando el mismo motor, con `tipo_uso = oficial` y el permiso reservado `nomina.liquidar`.

## Alcance

Incluye:

- Catálogo propio de empleados de nómina con salario e deducciones fijas por vigencia.
- Turnos por día (uno o dos por día, con cruce de medianoche).
- Novedades por rango de días y tipos configurables.
- Parámetros legales por vigencia (SMMLV, auxilio, porcentajes, divisores, festivos).
- Cálculo de dos quincenas por mes, en modo exacto y modo compatible con el Excel.
- Histórico de liquidaciones con detalle por día y por segmento, DataTables server-side y export a Excel.
- Importación de turnos desde Excel/CSV con reporte de filas con error.
- Auditoría de cálculos, importaciones y cambios de parámetros.

Fuera de alcance (no bloquea su incorporación futura): promedios para prima, cesantías y vacaciones; cierre de periodo; flujo de aprobación; liquidación oficial.

## Arquitectura

Módulo compartido, no un tablero de área:

| Capa | Ubicación |
| --- | --- |
| Rutas | `routes/modules/nomina.php` (registrado en `routes/web.php` dentro de `auth`, `active`, `password.changed`) |
| Controladores | `App\Http\Controllers\Nomina` |
| FormRequests | `App\Http\Requests\Nomina` |
| Vistas | `resources/views/modules/nomina` |
| Modelos | `App\Models\Nomina` |
| Enums | `App\Enums\Nomina` |
| Servicios de cálculo | `App\Services\Nomina` |
| DTO del motor | `App\Services\Nomina\Dto` |
| Aritmética exacta | `App\Support\Nomina` (`Decimal`, `Horas`) |
| Acceso | `App\Services\Access\NominaAccessService` |

Regla de oro: **el motor no conoce HTTP ni la base de datos**. `CalculadoraNomina`, `ValoradorHoras` y `CalculadoraMes` reciben DTO y devuelven DTO. `LiquidadorNomina` es el único puente con Eloquent.

## Tablas

| Tabla | Uso |
| --- | --- |
| `nomina_parametros` | Vigencia de parámetros legales y porcentajes |
| `nomina_festivos` | Festivos nacionales editables |
| `nomina_empleados` | Catálogo del módulo (cédula, nombre, activo, `area_key`) |
| `nomina_empleado_salarios` | Salario y deducción fija por vigencia |
| `nomina_tipos_novedad` | Tipos de novedad y si descuentan auxilio |
| `nomina_turnos` | Turnos por empleado, fecha y orden |
| `nomina_turnos_programacion` | Empleados incluidos en la programación de un mes (`empleado_id`, `anio`, `mes`, `programacion_id`, `orden`) |
| `nomina_programaciones` | Programaciones **con nombre** por periodo (`nombre`, `anio`, `mes`, `notas`, `area_key`; unique `area_key+anio+mes+nombre`) |
| `nomina_series_turnos` | Series reutilizables de turnos (nombre único, descripción, auditoría) |
| `nomina_series_turnos_dias` | Días del ciclo de una serie (`orden`, `descanso`, hasta dos turnos y notas) |
| `nomina_novedades` | Una fila por empleado y día |
| `nomina_tvf_quincena` | TVF por empleado, año, mes y quincena |
| `nomina_liquidaciones` | Resultado por quincena, con `tipo_uso`, snapshot de parámetros y `detalle_json` |

Todas las migraciones son aditivas y multi-driver (SQLite en pruebas, MySQL en desarrollo y producción).

## Permisos

Definidos en `config/access.system_permissions`:

| Permiso | Capacidad |
| --- | --- |
| `nomina.view` | Entrar al módulo, consultar empleados, turnos, novedades, parámetros e histórico |
| `nomina.validar` | Calcular y guardar validaciones, registrar turnos y novedades, importar turnos |
| `nomina.parametros.edit` | Administrar parámetros, festivos y empleados de nómina |
| `nomina.exportar` | Descargar el Excel de liquidaciones |
| `nomina.liquidar` | Reservado para la liquidación oficial futura (Admin y Financiero) |

Asignación desde UI: el formulario **Administración → Usuarios** los muestra en el grupo **Simulador Nómina** de *Funcionalidades transversales* (`config/access.php` → `admin_ui.global_groups.nomina`). Cada permiso tiene su explicación en `permission_help`. El módulo no usa tableros (`view.board.*`) ni subgrupos por área: el alcance de datos lo define `users.area_key` (`NominaVisibility`).

Los gates `nomina.access`, `nomina.calcular`, `nomina.parametros` y `nomina.exportar` se definen en `AppServiceProvider` y delegan en `NominaAccessService`. `super-admin` pasa todos por `Gate::before`. `nomina.exportar` es el único gate que se llama igual que el permiso: dentro de `canExport()` se consulta `hasPermissionTo()` para no reentrar en el gate (bucle de memoria).

## Aislamiento por área

El módulo es **multiárea**: cada usuario opera solo los datos de su área (`users.area_key`). La regla vive en un único punto, `App\Services\Nomina\NominaVisibility`.

| Concepto | Regla |
| --- | --- |
| Alcance | `NominaVisibility::forUser($user)` resuelve área propia o «sin restricción» |
| Administrador | Un usuario con `manage.users` no recibe filtro: ve y edita todas las áreas |
| Usuario sin área | No ve registros y no puede crear (falla cerrado); las pantallas muestran un aviso |
| Empleados | `nomina_empleados.area_key` se hereda del usuario que lo crea. La cédula sigue siendo única **global** porque identifica a la misma persona en la empresa |
| Turnos, novedades, programados | Se filtran de forma transitiva por `empleado_id` (`porEmpleado()`) |
| Programaciones | `nomina_programaciones.area_key`; la unicidad de nombre pasa a `area_key+anio+mes+nombre` para que cada área tenga su propia `GENERAL` del mes |
| Liquidaciones | Se filtran por su propia columna `area_key` |
| Catálogos legales | Parámetros, festivos y tipos de novedad siguen **globales**: son valores de empresa, no de área |

En escritura, los controladores validan el alcance antes de mutar (`puedeOperarEmpleado()` / `asegurarEmpleadoEnAlcance()`), así que un enlace manipulado no permite operar sobre otra área. La importación de turnos también resuelve cédulas solo dentro del área y reporta las demás como no registradas.

### Conflicto entre áreas al guardar

`LiquidadorNomina::guardarQuincena()` compara el `area_key` del registro existente con el del cálculo. Si la liquidación del periodo ya la registró **otra área**, lanza `RuntimeException` con el área y el autor y no sobrescribe; la calculadora muestra el mensaje como error de cálculo. Dentro de la misma área el registro se actualiza con `updateOrCreate` como antes.

## Navegación

Entrada estática en `config/access.navigation` con el grupo **Nómina** y seis pestañas: Calculadora, Turnos, Novedades, Empleados, Parámetros e Histórico (cada una con su permiso). No usa `boards` ni `view.board.*`.

## Modelo de cálculo

### Calendario y base

- Q1 agrupa los bloques **A** (días 1–7) y **B** (días 8–14); Q2 agrupa **C** (16–22) y **D** (23–29). El día 15, 30 y 31 son bloques sueltos con base propia cuando existen.
- Las bases semanales salen de `horas_base_semana_1..4` y `horas_base_dia_suelto`.
- **Cada bloque liquida su propio presupuesto de base.** La semana 1 usa `horas_base_semana_1` y la semana 2 `horas_base_semana_2`; la base se llena cronológicamente dentro del bloque y lo que excede su presupuesto es hora extra. Una semana **no** arrastra horas ni sobrantes a la siguiente (`CalculadoraNomina::presupuestosPorBloque()`).
- Un turno que cruza medianoche pertenece al bloque de su fecha de inicio, pero cada minuto se clasifica con su fecha calendario real (festivo/domingo correcto).
- Los descansos y festivos se detectan con `CalendarioQuincena` y `nomina_festivos`. Un día se marca como **descanso** cuando no tiene turnos registrados ni novedad; no se exige que sea festivo.

### Clasificación

Cada minuto se clasifica en: `RN` (recargo nocturno), `RFD` (recargo festivo diurno), `RFN` (recargo festivo nocturno), `HED`, `HEN`, `HEFD`, `HEFN` (horas extras). La base ordinaria se llena cronológicamente dentro del bloque; lo que excede la base del bloque pasa a extra.

### Valoración

- `valor_hora = salario / divisor_horas` (210 con la jornada de 42 h vigente desde diciembre de 2026; 220 antes).
- Recargos: se pagan **solo el porcentaje adicional** (la base ya está en el salario).
- Extras: se pagan **completas** con su porcentaje.
- `salario_quincena = salario * dias_base_quincena / divisor_dias` (15/30); los días con novedad que **afecta salario** reducen `dias_base_quincena` antes de dividir.
- Auxilio de transporte: `auxilio * (dias_base_quincena - dias_novedad) / divisor_dias`; solo si `salario <= 2 * SMMLV`.
- `T-DEV = salario_quincena + recargos + extras + TVF constitutivo`.
- `IBC = salario_quincena + recargos + extras` (sin TVF), acotado entre piso y tope proporcionales a la quincena; salud y pensión se calculan sobre el IBC. `ibc_piso_smmlv` e `ibc_tope_smmlv` son **múltiplos del SMMLV** (1 y 25), no porcentajes: `piso = SMMLV * ibc_piso_smmlv * dias_base_quincena / divisor_dias`.
- Deducciones fijas: en modo exacto aplican en las dos quincenas; en modo compatible solo en Q1 (igual que el Excel).
- `neto = T-DEV + TVF no constitutivo + auxilio - salud - pensión - deducciones fijas`.

### Salario con vigencia parcial

`LiquidadorNomina::salarioDelPeriodo()` busca el salario que **solape** el mes, no solo el vigente el día 1. Así, quien ingresó a mitad de mes (o cambió de salario) liquida sin rechazo.

`fechasSinSalario()` calcula los días del periodo anteriores a `vigente_desde`; `CalculadoraMes` los reparte por quincena con `Quincena::contieneDia()` y `CalculadoraNomina` los suma a `diasNovedadSalario`, por lo que reducen el salario base y el auxilio de esa quincena. También agrega una advertencia visible en el resultado:

> El salario no estaba vigente los primeros N días del periodo (fecha): no se paga salario base en esos días.

Solo se rechaza al empleado cuando **no tiene ningún** salario que cubra el periodo.

### Novedades y su efecto en el cálculo

Cada tipo de novedad (`nomina_tipos_novedad`) trae tres banderas y la novedad guarda una **copia** al registrarse (`afecta_salario`, `afecta_base_horas`, `descuenta_auxilio`), para que un cambio posterior en el catálogo no altere el histórico.

`CalculadoraNomina::efectosNovedad()` resume las novedades por fecha antes de procesar turnos:

| Bandera | Efecto |
| --- | --- |
| `descuenta_auxilio` | El día entra en `diasNovedad` y reduce el auxilio de transporte. |
| `afecta_base_horas` | El día se marca como **excluido**: sus turnos no se procesan (`minutosTrabajados = 0`, sin recargos ni extras) y su parte de la base se resta del presupuesto del **bloque al que pertenece la fecha**, para que ese tiempo no se convierta en hora extra ni afecte a la otra semana. |
| `afecta_salario` | El día entra en `diasNovedadSalario` y reduce `dias_base_quincena` del `salario_quincena`. |

La base diaria que libera una novedad de `afecta_base_horas` se calcula con `baseDiariaMinutos()`: `horas_base_semana` repartidas entre los días del bloque en semanas, y `horas_base_dia_suelto` en los días 15, 30 y 31. El descuento se aplica al presupuesto de ese bloque en `presupuestosPorBloque()`.

Los tipos se administran en **Parámetros → Tipos de novedad** con el permiso `nomina.parametros.edit`. La tabla permite editar `codigo`, `nombre`, las tres banderas, `activo` y `orden` en línea (`PUT nomina/parametros/tipos/{tipo}`) y crear tipos nuevos (`POST nomina/parametros/tipos`). Código y nombre se guardan en mayúsculas; el código solo admite letras, números y guion bajo y es único. Cada mutación se audita como `nomina_parametros / tipo_crear` o `tipo_actualizar` con el antes/después de las banderas.

### Captura y consulta

La captura vive en **Turnos** (`nomina.turnos.index`) y el listado en **Novedades** (`nomina.novedades.index`), que es solo de consulta:

- **Por día:** el modal `nomina-turno-dia` incluye la sección **Novedad del día** (tipo, fecha `hasta` y notas). Los campos y el botón se asocian con `form="nomina-turno-novedad"` a un formulario externo al del turno, porque HTML no permite anidar formularios; cada novedad listada en el día tiene su propio formulario de eliminación referenciado por `x-bind:form`. La sección solo se renderiza con `nomina.calcular`.
- **Por rango:** el botón de la barra (icono `calendar-plus`) abre el modal `nomina-novedad-rango` con empleado, tipo, `desde`, `hasta` y notas. El selector lista los empleados **activos del área** (`$empleadosNovedad`), no solo los programados en el mes. Las dos fechas son campos libres (sin `min`/`max` cruzados, que bloqueaban escribir una fecha posterior): `normalizarRangoNovedad()` acomoda el otro extremo cuando el usuario las deja invertidas. El resumen calcula los días del rango en cliente y el servidor los valida igual (máximo 62 días en `StoreNovedadNominaRequest`). El rango no se limita al mes visible de la grilla.
- Ambas rutas hacen `POST nomina/novedades` (`StoreNovedadNominaRequest`, que aplica `UppercasesValidatedText` a las notas) y el controlador redirige a `nomina.turnos.index` del mes de `fecha_desde`.
- `NovedadNominaController@store` sigue expandiendo el rango a una fila por día con `updateOrCreate` sobre `empleado + fecha + tipo` y copia las banderas del tipo; `destroy` conserva el filtro previo con `redirect()->back()` y audita `nomina_novedades / eliminar`.

La grilla pinta cada novedad como chip ámbar (`nomina-turnos-page__novedad`) en la celda del día —usando `codigo` del tipo y `title` con el nombre completo— y la celda recibe `nomina-turnos-page__celda--con-novedad` cuando tiene novedad y ningún turno. El payload de Alpine (`novedades`, `tiposNovedad`, `empleadosNovedad`, `novedadDeleteUrl`) alimenta el modal y el resumen del periodo.

### Modos

- **Exacto:** minutos enteros y bcmath escala 12; redondeo final a peso (half-up).
- **Compatible:** convierte a décimas de hora con redondeo half-even antes de valorar, replicando el Excel. Sirve para conciliar contra el archivo original. Usa los mismos presupuestos por bloque que el modo exacto; no fija 88 h.

### TVF

Se captura por quincena. Si `tvf_constitutivo_salario` está activo entra al T-DEV (y por tanto suma al neto); si no, se suma al neto como no constitutivo. En ningún caso entra al IBC ni a seguridad social.

## Persistencia

`LiquidadorNomina::calcular()` carga empleado, salario vigente, parámetros del periodo, festivos, turnos y novedades; ejecuta `CalculadoraMes` y, si `guardar = true`, hace `updateOrCreate` de una fila por quincena (dos filas por mes). Guarda minutos en `horas_*`, pesos en `valor_*` y el detalle completo en `detalle_json`.

## Importación y exportación

- **Plantilla de turnos:** `NominaTurnosImportTemplateExport` (fila 1 encabezados, fila 2 ejemplo). Columnas: `FECHA`, `CEDULA`, `ENTRADA1`, `SALIDA1`, `ENTRADA2`, `SALIDA2`.
- **Importador:** `ImportadorTurnosNomina`. Acepta `.xlsx`, `.xls`, `.csv`; valida formato de hora, turnos iguales, solapes y cédula registrada/activa; reemplaza los turnos del día por empleado dentro de una transacción; devuelve estadísticas y filas con error.
- **Export:** `NominaLiquidacionesExport` con tres hojas («Liquidaciones», «Detalle días», «Segmentos»), construido sobre `BaseExport`. Botón con `<x-export-excel>` y permiso `nomina.exportar`.

## Listado server-side

`NominaDatatableService` responde el histórico con búsqueda por empleado/cédula/área, filtros por empleado, año y mes, y orden por columna. La vista usa DataTables `serverSide: true`. Cada fila trae en `acciones` un botón `js-nomina-liquidacion-detalle` con `data-detalle-url`; el clic se atiende por delegación (`$table.on('click', …)`) porque DataTables inyecta el HTML de la fila.

La celda **Acciones** se arma en `NominaDatatableService::acciones()`: el detalle siempre, y el botón de eliminar solo con `nomina.calcular` (`nomina.validar`). Los dos botones van dentro de `.nomina-page__row-actions` (flex) y el de borrar es un formulario `DELETE` con el modal corporativo `.js-confirm-delete` (mismo patrón de Novedades y Turnos).

### Eliminar una liquidación del histórico (`DELETE nomina/liquidaciones/{liquidacion}`)

`LiquidacionNominaController@destroy` corrige una validación mal guardada; el cálculo se puede volver a generar desde la calculadora.

- **Permiso:** `nomina.validar` (gate `nomina.calcular`); sin él responde **403**.
- **Aislamiento:** reutiliza `autorizado()`, así que una liquidación de otra área responde **404** y no se elimina.
- **Alcance:** aplica a cualquier `tipo_uso` (validación u oficial); no hay borrado masivo ni por filtro.
- **Auditoría:** registra `nomina / nomina_liquidaciones / eliminar` con `liquidacion_id`, empleado, cédula, periodo, quincena, `tipo_uso`, `area_key`, programación y neto, porque el `detalle_json` deja de existir.
- **Retorno:** `redirect()->back()` con mensaje de confirmación, conservando los filtros del histórico.

### Detalle de una liquidación (`GET nomina/liquidaciones/{liquidacion}`)

Devuelve JSON con los metadatos del registro (empleado, periodo, quincena, modo, área, autor, `calculado_at`) y el campo `html`: el cuerpo de la quincena ya renderizado con `calculadora.partials.quincena-cuerpo`. Así el modal del histórico y la tarjeta de la calculadora comparten una sola plantilla.

- **Normalización:** `App\Support\Nomina\QuincenaDetallePresenter::desdeArray()` convierte el `detalle_json` guardado (o `desdeResultado()` del DTO en vivo) en la forma que consume el partial, tolerando bloques ausentes.
- **Registros previos sin `detalle_json`:** se arma un detalle mínimo con las columnas de la fila, se responde `sin_detalle: true` y el modal avisa que solo hay totales.
- **Aislamiento:** `autorizado()` filtra con `NominaVisibility::liquidaciones()` (por `area_key`) y responde **404** si la liquidación es de otra área, para no revelar su existencia.
- **Export de una quincena** (`GET nomina/liquidaciones/{liquidacion}/exportar`, `nomina.exportar`): reutiliza `NominaLiquidacionesExport` acotado con `whereKey()`; conserva las tres hojas (*Liquidaciones*, *Detalle días*, *Segmentos*).
- Front: `nominaLiquidacionDetalle` (`resources/js/components/nomina-liquidacion-detalle.js`) maneja carga, error con reintento y timeout de 15 s; estilo en `129-nomina-liquidacion-detalle.css`.

`NovedadNominaDatatableService` hace lo propio con el listado de novedades (`GET nomina/novedades/datatable`): filtros por empleado, tipo de novedad y rango `desde`/`hasta`, búsqueda por cédula/nombre/tipo/notas y orden por columna, siempre acotado por `NominaVisibility::porEmpleado()`. La columna **Acciones** solo se emite con `nomina.validar` (`nomina.calcular`) y elimina la fila con el patrón `.js-confirm-delete`. El tope duro de filas es 100 por página (500 si se pide `length = -1`).

### Export del cálculo en vivo (`GET nomina/calculadora/exportar`)

`CalculadoraController@exportar` recalcula con los mismos parámetros del formulario (el resultado no se persiste entre peticiones) y **no guarda** en el histórico. Acepta `tipo_liquidacion`, `empleado_id` o `programacion_id`, `anio`, `mes` y `modo`.

- `NominaCalculoExport` genera las mismas tres hojas que el export del histórico y acepta **uno o varios** `ResultadoMes`, así sirve para una persona y para una programación completa.
- Requiere `nomina.exportar`; el botón solo se renderiza con ese permiso y su script se emite dentro de `@if ($puedeExportar)`.
- El botón arma la URL con `FormData` del propio formulario (los `<x-searchable-select>` guardan el valor en un input oculto), enviando solo el identificador del modo activo.
- Audita `nomina / exportar_calculo` con tipo, periodo, modo y número de empleados.

## Interfaz de las pantallas operativas

Las cinco pantallas de trabajo —**Calculadora**, **Empleados**, **Parámetros**, **Histórico** y **Novedades**— comparten la familia visual de Turnos y se apoyan en `resources/css/modules/nomina/127-nomina-pages.css` (capa 127) y `128-nomina-novedades.css` (capa 128). Todo el estilo vive bajo el prefijo `.nomina-page` y no reescribe chrome compartido; `.nomina-page .panel` libera el alto máximo del shell de listados para que estas pantallas crezcan con su contenido.

- **Chrome:** cabecera con título, texto guía y acciones; filtros dentro de `<details class="req-manage-filters__panel">`; toolbar con icon-buttons canónicos (`req-manage-filters__icon-btn` en chrome y filtros, `cursos-catalogo-page__icon-btn` en acciones de fila); tablas `.data-table` dentro de `.data-table-wrap`.
- **Controles:** todos los selectores usan `<x-searchable-select>` (sin `<select>` nativo ni Select2); las fechas de tabla usan `<x-date-table>` (`d/m/y`); la exportación usa `<x-export-excel>`.
- **Calculadora:** formulario en **dos tarjetas lado a lado** («Empleado y periodo» a la izquierda, «Validación y conceptos adicionales» a la derecha con `grid-template-columns: 1.45fr 1fr`, apiladas por debajo de 1280 px), cuatro tarjetas KPI del resultado (neto del mes, T-DEV, recargos + extras, deducciones) y una tarjeta por quincena con los grupos **Devengos** y **Deducciones y bases**, más un desplegable con el detalle por día (festivo/descanso marcados con badge).
- **Empleados:** filtro local por texto y estado (sin recargar la página) con contador de visibles; tabla con badges Activo/Inactivo y acciones de fila para editar, activar/inactivar y eliminar; el formulario de registro se abre con el botón `+` de la barra (arranca abierto si no hay empleados o si hay errores de validación del alta).
- **Parámetros:** pestañas Alpine (Vigencias / Festivos / Tipos de novedad) con contadores; las vigencias muestran KPIs del parámetro actual y una columna **Acciones** con editar y eliminar por fila; la tabla de tipos conserva la edición en línea con `form="tipo-novedad-{id}"` y el botón de guardar por fila, patrón que valida `TiposNovedadConfigTest`.
- **Histórico:** filtros plegables con empleado y mes por buscador y año numérico, resumen del periodo activo, DataTable server-side intacto (`data-dt-url`) y exportación en la barra de herramientas. Con `nomina.validar` cada fila trae también el botón de papelera para eliminar esa quincena del histórico.
- **Novedades:** listado de solo consulta (sin formulario de alta) con filtros plegables de empleado, tipo de novedad y rango `desde`/`hasta` (por defecto el mes en curso), contador del filtro alimentado por `recordsFiltered`, DataTable server-side y pills de efectos (`nomina-novedades-page__efecto--salario` / `--horas`). Su capa de estilos es `resources/css/modules/nomina/128-nomina-novedades.css` (capa 128).

## Edición y eliminación de vigencias de parámetros

La pestaña **Vigencias** permite corregir una fila mal registrada o borrarla. El alta sigue igual: una nueva vigencia cierra la anterior el día previo.

- **Editar** (`PUT nomina/parametros/{parametro}`): abre un modal compartido (`nomina-parametro-editar`) con todos los campos de la vigencia. El botón de lápiz de la fila carga la copia enviada desde Blade en el componente Alpine `nominaParametros` (`resources/js/components/nomina-parametros.js`), que arma la URL del `PUT` con el id elegido. `UpdateParametroNominaRequest` hereda las reglas de `StoreParametroNominaRequest`; la validación de fecha duplicada se hace con `whereDate` e ignora la propia fila, porque en SQLite la columna `date` se guarda como texto con hora.
- **Eliminar** (`DELETE nomina/parametros/{parametro}`): usa el modal corporativo `.js-confirm-delete` con título y mensaje propios. Borra la fila y deja auditoría `nomina_parametros / eliminar` con la fecha y los valores principales.
- **Histórico intacto:** `nomina_liquidaciones.parametros_snapshot` guarda la copia de los parámetros usados en cada cálculo, de modo que editar o eliminar una vigencia no altera liquidaciones ya guardadas.
- **Errores de validación:** el formulario envía `formulario=editar` y `parametro_id`; `ParametroNominaController::index()` reconstruye la edición con `edicionDesdeOld()` y la vista reabre el modal con lo digitado.
- **Permisos:** ambas acciones exigen `nomina.parametros.edit` (gate `nomina.parametros`). Sin él la columna **Acciones** no se renderiza.

## Edición y eliminación de empleados del catálogo

Además del alta (`POST nomina/empleados`) y del cambio de estado (`POST nomina/empleados/{empleado}/estado`), el catálogo admite corregir y borrar registros.

- **Editar** (`PUT nomina/empleados/{empleado}` → `EmpleadoNominaController@update`): el lápiz de la fila abre el modal `nomina-empleado-editar` y carga los datos de la fila desde atributos `data-empleado-*` (la vista no renderiza un formulario por empleado). `UpdateEmpleadoNominaRequest` valida nombre, notas, área, salario, deducción fija y fecha de vigencia; **la cédula no se edita** porque identifica a la persona en toda la empresa. Los textos se guardan en mayúsculas (`UppercasesValidatedText`) y el área solo la puede mover un administrador (`NominaVisibility::sinRestriccion()`).
- **Salario con historial:** `guardarSalario()` compara contra la vigencia más reciente. Si salario/deducción no cambian, la vigencia queda intacta (editar el nombre no mueve fechas). Si cambian y la fecha es **posterior** al inicio actual, cierra la vigencia anterior con `vigente_hasta = fecha - 1 día` y crea una nueva, de modo que los periodos ya liquidados conservan su salario. Si cambian con la misma fecha o una anterior, corrige la vigencia en el mismo registro (es un ajuste del tramo).
- **Eliminar** (`DELETE nomina/empleados/{empleado}` → `EmpleadoNominaController@destroy`): usa el modal corporativo `.js-confirm-delete`. Se **rechaza con `session('error')`** cuando el empleado tiene liquidaciones (`nomina_liquidaciones.empleado_id` es `restrictOnDelete`); en ese caso la fila muestra la papelera deshabilitada y el mensaje sugiere inactivarlo. Sin histórico, el borrado arrastra salarios, turnos, novedades, TVF y programación por `cascadeOnDelete`.
- **Alcance:** ambas acciones respetan el área (`NominaVisibility::puedeOperarEmpleado()`; 403 si el empleado es de otra área) y exigen `nomina.parametros.edit`.
- **Errores de validación:** el formulario envía `empleado_edit_id`; la vista reabre el modal con lo digitado y deja cerrado el panel de alta.
- **Auditoría:** `nomina_empleados / editar` (antes/después, salario, `nueva_vigencia`) y `nomina_empleados / eliminar` (conteos de registros dependientes y datos del empleado, porque ya no se podrá consultar).

## Programación mensual de turnos (grilla)

`TurnoNominaController@index` renderiza el mes completo en una grilla: una fila por **empleado programado** en el mes y una columna por día (`1..31`), más la columna fija `HRS` con el total.

La lista de filas es curada y vive en `nomina_turnos_programacion` (empleado + año + mes + orden). No se crean empleados desde esta vista: se agregan personas que ya existen en el catálogo del módulo.

- **Datos de la fila:** cédula, nombre, cargo y teléfono del perfil de Ficha cuando existe (`fichaProfile`), y los turnos agrupados por fecha.
- **Celdas:** muestran la hora de entrada y salida en formato compacto (`6–14`) y usan variante visual para turnos nocturnos (cruzan medianoche o inician desde las 19:00). Domingos y festivos (`nomina_festivos`) se resaltan como en el Excel original, con corte de semana tras el domingo.
- **Totales:** el controlador suma minutos con `Dto\TurnoNomina::duracionMinutos()` (misma regla del motor: salida ≤ entrada termina al día siguiente) y muestra horas con dos decimales por empleado y el acumulado del mes en el pie.
- **Captura:** doble clic (o Enter con foco) en una celda abre el modal `nomina-turno-dia`, que precarga los turnos del día, calcula la duración en vivo y guarda con el mismo `StoreTurnoNominaRequest` (reemplaza los turnos del día). Si la validación falla, el modal se reabre con lo enviado vía `old input`. Guardar un turno también asegura la fila en `nomina_turnos_programacion` (`asegurarProgramacion()`).
- **Hora militar en selectores:** cada turno se captura con dos `<x-searchable-select>` (hora `00–23` y minuto `00–59`), sin texto libre; un input oculto por turno (`entrada1`, `salida1`, `entrada2`, `salida2`) envía el `HH:MM` resultante. El controlador entrega `horasOpciones` (24) y `minutosOpciones` (60). Además hay chips de jornadas frecuentes (D 06–14, T 14–22, N 18–06, N 22–06, L 06–18) y un botón para quitar el segundo turno. Al abrir un día ya programado, `sincronizarSelectores()` empuja las partes al componente. El backend normaliza `6`, `6:00` y `06:00:00` a `HH:MM` en `prepareForValidation()` y rechaza AM/PM.
- **Vaciar día:** `POST nomina/turnos/dia/vaciar` elimina los turnos del empleado en esa fecha y audita `nomina_turnos / vaciar_dia`.
- **Modo eliminación:** el ícono de papelera de la barra activa un modo en el que cada celda con turnos representa el **día completo del empleado** (todos sus turnos de esa fecha). Se seleccionan varios días con clic, con clic sostenido y arrastre (selección rectangular sobre las celdas con turnos), con «Seleccionar todo el mes» o se limpia la selección, y un único botón «Borrar seleccionados (n)» envía `POST nomina/turnos/eliminar` con `dias[]` en formato `empleado_id|YYYY-MM-DD`. El arrastre funciona con ratón y con pantalla táctil, se apoya en `elementFromPoint` para no depender del `mouseenter` de cada celda y desplaza la grilla automáticamente al acercar el puntero a los bordes para alcanzar días fuera de la vista. Guarda una copia de la selección previa: si empieza en un día marcado desmarca, si empieza en uno libre marca, y encoger el rectángulo restaura lo anterior. El formulario usa el modal corporativo `.js-confirm-delete` (confirmación única) y audita `nomina_turnos / eliminar_seleccion` con empleados, fechas, días y turnos borrados.
- **Programar empleados:** `POST nomina/turnos/programar` (`empleado_ids[]`, `anio`, `mes`) incorpora al periodo empleados **existentes**; usa `firstOrCreate`, así que repetir la acción no duplica filas. El modal `nomina-turno-empleado` lista solo a los activos que aún no están programados, con búsqueda local por cédula/nombre, casillas, «Marcar todos» y «Limpiar». El payload llega en la clave `disponibles`.
- **Quitar de la programación:** cada fila trae un botón (`.js-confirm-delete` con `data-confirm-title/message`) que hace `POST nomina/turnos/quitar/{empleado}`. Solo elimina la fila del mes: **los turnos guardados se conservan** y la persona vuelve a aparecer como disponible.
- **Importación:** el ícono de subida envía el archivo al importador existente manteniendo año y mes del periodo visible.

La migración `2026_12_10_101000_create_nomina_turnos_programacion_table` crea la tabla y hace **backfill** en PHP: incorpora a la programación a todo empleado que ya tenía turnos, para que los meses previos no aparezcan vacíos.

Front: `resources/js/components/nomina-turnos-grid.js` (Alpine `nominaTurnosGrid`) y `resources/css/modules/nomina/126-nomina-turnos.css` (capa 126 en `app.css`). La columna de identificación y la de horas son `sticky` para conservar el contexto al recorrer los 31 días.

## Programaciones con nombre y liquidación en bloque

Un periodo puede tener **varias programaciones con nombre** (por ejemplo «GRUPO NORTE» y «GRUPO SUR»), cada una con su propia lista de empleados.

### Modelo

- `nomina_programaciones`: `nombre` (80), `anio`, `mes`, `notas`. Unique `anio + mes + nombre`, así que el nombre es único dentro del mes.
- `nomina_turnos_programacion.programacion_id` referencia la programación del empleado. La unicidad `empleado + anio + mes` se mantiene: **un empleado solo pertenece a una programación por mes**; si se agrega a otra, se mueve.
- `Nomina\ProgramacionTurno` expone la relación `empleados()` ordenada por `orden`/`id`.
- La migración `2026_12_14_090000_...` crea la tabla y hace backfill: cada periodo con empleados ya programados recibe una programación **GENERAL**.

### Administración desde Turnos

- El filtro **Programación** de la barra limita la grilla a una programación o muestra todas (`''`).
- La barra trae crear, renombrar/editar notas y eliminar la programación activa.
- `POST nomina/programaciones` (store), `PUT nomina/programaciones/{programacion}` (update) y `DELETE` (destroy), todos con `nomina.calcular` y auditoría `programaciones` (`crear`, `actualizar`, `eliminar`).
- `ProgramacionTurnoService` centraliza el CRUD: `listar()`, `crear()`, `actualizar()`, `eliminar()`, `asegurarGeneral()` e `incluirEmpleado()` (devuelve `creado`, `movido` o `sin_cambios`).
- Eliminar una programación borra **sus** turnos del mes y sus filas de programación; no toca otros meses ni otras programaciones.

### Liquidación en bloque (Calculadora)

El selector **Liquidar** acepta `empleado` (una persona) o `programacion` (todos los empleados de una programación).

- `CalcularNominaRequest` exige `programacion_id` cuando `tipo_liquidacion = programacion` y valida que exista.
- `CalculadoraController::calcularProgramacion()` verifica que la programación pertenezca al año/mes elegido, recorre sus empleados en orden y llama a `LiquidadorNomina` con `programacionId` / `programacionNombre`.
- Los empleados **inactivos** o sin salario vigente / parámetros se **omiten**: se listan con su motivo en un aviso y el resto se liquida. Un fallo individual no cancela el lote.
- El resultado usa el partial `calculadora/partials/programacion.blade.php`: KPIs del grupo (neto, empleados liquidados, T-DEV, deducciones), aviso de omitidos y un desplegable por empleado con sus dos quincenas.
- Con «Guardar resultado en el histórico» se persiste una fila por empleado y quincena con `programacion_id` y `programacion_nombre` (snapshot del nombre, para que renombrar o borrar la programación no altere el histórico). El Histórico permite filtrar por ese nombre.
- Al elegir una programación, el formulario ajusta automáticamente **año y mes** a los del periodo de la programación (`periodosProgramaciones`), evitando el error de «no pertenece al periodo seleccionado».

### Validación del formulario

- `lang/es/validation.php` traduce las reglas al español (antes, con `APP_LOCALE=es` sin diccionario, se mostraba la clave cruda tipo `validation.required`) y define `attributes` legibles por campo.
- Cada campo con error muestra el mensaje debajo (`.nomina-page__field-error`), además del resumen superior «Revise los datos del formulario».
- `CalculadoraController::entradaDesdeRequest()` reconstruye el formulario con `old()`: conserva `tipo_liquidacion`, así tras un error el campo visible es el que falló y no se vuelve silenciosamente a «Un empleado».
- Regresión cubierta por `tests/Feature/Nomina/CalculadoraFormularioTest.php`.

## Series de turnos reutilizables

Una **serie** es un ciclo con nombre que se repite desde un día concreto sobre un empleado. Se administra y se aplica desde el botón de capas de la barra de Turnos, sin salir de la vista.

### Modelo y administración

- `nomina_series_turnos`: `nombre` único (máximo 80), `descripcion`, `created_by` / `updated_by` y timestamps.
- `nomina_series_turnos_dias`: `serie_id`, `orden` único por serie, `descanso`, `entrada1/salida1`, `entrada2/salida2` (nullable) y `notas`.
- Cada día del ciclo puede ser de **descanso** o tener **hasta dos turnos**, con las mismas reglas de hora militar y solapes que un turno real. Se exige al menos un día con turnos y un máximo de **60 días** por serie.
- El editor es un modal con dos vistas: lista (búsqueda, usar, editar, eliminar con confirmación en línea) y editor (nombre, descripción y días). Los días se agregan, editan, quitan y reordenan con flechas.
- Nombre, descripción y notas se guardan en MAYÚSCULAS. Editar o eliminar una serie **no altera** los turnos ya aplicados.

`SerieTurnoService` concentra el CRUD y la serialización; `SerieTurnoRequest` normaliza horas (`6` → `06:00`) y reutiliza `ValidadorTurnos` para solapes y turnos iguales.

### Aplicación

`AplicadorSerieTurnos` construye el plan y lo aplica:

1. Se elige una serie (modo serie activo) y se hace clic en un día del empleado.
2. El modal pregunta el alcance: **Mes** (hasta el último día visible) o **Año** (hasta el 31 de diciembre).
3. Se muestra un resumen (`POST nomina/series/{serie}/preview`): días del rango, días con turnos, descansos, turnos a registrar, meses de programación y días/turnos existentes que se reemplazan.
4. Al confirmar (`POST nomina/series/{serie}/aplicar`) se eliminan todos los turnos del empleado en el rango y se insertan los generados en bloques de 100. Un día de descanso de la serie deja ese día **sin turnos**.
5. Se garantiza la fila en `nomina_turnos_programacion` para **cada mes alcanzado**, de modo que el empleado aparece en la grilla de esos meses.

El ciclo se repite sobre **todos los días calendario**, incluidos domingos y festivos, y siempre comienza por el primer día de la serie.

### Rutas y permisos

| Ruta | Método | Permiso |
| --- | --- | --- |
| `nomina/parametros` | POST | `nomina.parametros.edit` |
| `nomina/parametros/{parametro}` | PUT | `nomina.parametros.edit` |
| `nomina/parametros/{parametro}` | DELETE | `nomina.parametros.edit` |
| `nomina/series` | POST | `nomina.parametros.edit` |
| `nomina/series/{serie}` | PUT | `nomina.parametros.edit` |
| `nomina/series/{serie}` | DELETE | `nomina.parametros.edit` |
| `nomina/series/{serie}/preview` | POST | `nomina.validar` |
| `nomina/series/{serie}/aplicar` | POST | `nomina.validar` |

Las respuestas de CRUD y preview son JSON; la aplicación redirige a la grilla del mes de inicio con un mensaje de resultado.

Front: la lógica Alpine vive en `resources/js/components/nomina-series-turnos.js` y se mezcla con `nominaTurnosGrid` conservando getters reactivos (`Object.defineProperties`).

## Auditoría

`NominaAuditService` envuelve `SystemAuditService` con `module = nomina` y un `event_type` por familia:

| Evento | Acciones |
| --- | --- |
| `nomina` | `calcular` (incluye modo, quincenas guardadas y neto total) |
| `nomina_turnos` | `guardar`, `eliminar`, `vaciar_dia`, `eliminar_seleccion`, `importar`, `programar`, `quitar_empleado`, `aplicar_serie` |
| `nomina_programaciones` | `crear`, `actualizar`, `eliminar` |
| `nomina_novedades` | `crear`, `eliminar` |
| `nomina_empleados` | `crear`, `editar`, `activar`, `inactivar`, `eliminar` |
| `nomina_parametros` | `crear`, `actualizar`, `eliminar`, `festivo_crear`, `festivo_eliminar`, `tipo_crear`, `tipo_actualizar`, `serie_crear`, `serie_actualizar`, `serie_eliminar` |

El módulo está registrado en `config/audit.php` con `area = null` porque es transversal.

## Parámetros 2026 y seeders

- `NominaParametrosSeeder`: vigencia 2026 con SMMLV `1.750.905` y auxilio `249.095` (valores usados por la empresa en sus requisiciones), divisor 220, recargos 35/80/115 y extras 125/175/205/255, salud y pensión 4 %.
- `NominaFestivosSeeder`: festivos 2025–2027 generados con `ColombiaHolidays`.
- `NominaTiposNovedadSeeder`: tipos base con `descuenta_auxilio` configurable; `afecta_salario` y `afecta_base_horas` inician en `false` y se activan desde la UI.
- `NominaEmpleadoPruebaSeeder`: cédula `1089000028-PRUEBA` para validar el motor sin tocar fichas reales.

Los cuatro se ejecutan desde `DatabaseSeeder`.

## Pruebas

- `tests/Unit/Nomina`: motor puro (`CalculadoraNominaTest`, incluye efectos de novedad en base/salario y exclusión del TVF del IBC), validaciones (`ValidadorTurnosTest`) y aritmética (`DecimalNominaTest`).
- `tests/Feature/Nomina`: acceso por permisos, cálculo y guardado de dos quincenas, turno de año nuevo (RN/RFD/RFN), importación CSV, plantilla, DataTable, export, grilla mensual de turnos con borrado múltiple (`TurnosGridTest`), series de turnos (`SeriesTurnosTest`: CRUD, validación, previsualización y aplicación mes/año), copia de banderas de novedad (`NovedadAfectaFlagsTest`), configuración de tipos de novedad (`TiposNovedadConfigTest`), listado de novedades y su captura desde Turnos (`NovedadesListadoTest`) y aislamiento por área (`NominaAislamientoTest`: visibilidad, escritura cruzada, conflicto de liquidación, usuario sin área y bypass de administrador). La edición y el borrado del catálogo los cubre `EmpleadoNominaEdicionTest` (vigencia salarial nueva, corrección sin duplicar, bloqueo con histórico, alcance por área y auditoría).

## Decisiones abiertas

1. ~~¿Las novedades afectan solo el auxilio o también salario/base de horas?~~ Resuelto: las tres banderas son configurables por tipo desde **Parámetros → Tipos de novedad** y el motor las aplica. Falta definir con negocio qué tipos activan cada bandera; el seeder los deja en `false`.
2. ~~¿Quién puede cambiar los tipos de novedad?~~ Resuelto: `nomina.parametros.edit` (tipos, parámetros, festivos y empleados).
3. ~~¿El IBC incluye TVF y recargos/extras en todos los casos?~~ Resuelto: incluye salario, recargos y extras; excluye siempre el TVF.
4. ¿El validador guarda histórico o solo calcula/exporta? Hoy guarda por defecto y el usuario puede desmarcarlo.
5. ~~Visibilidad entre áreas y acceso al salario base para validadores.~~ Resuelto: aislamiento por área con `NominaVisibility`; los catálogos legales siguen globales y el conflicto entre áreas no sobrescribe. Falta decidir si un validador debe ver el salario base de su propia área.
6. Cambios de parámetro o salario a mitad de quincena (hoy se toma el vigente al inicio del periodo).

## Control de cambios

| Fecha | Cambio |
| --- | --- |
| 2026-12-10 | Primera entrega: esquema, motor puro, calculadora, turnos (manual + importación), novedades, empleados, parámetros, histórico con export, permisos/navegación, auditoría y pruebas. |
| 2026-12-10 | Se amplía la auditoría a turnos, novedades, empleados y festivos (antes solo cálculo e importación de turnos). |
| 2026-12-10 | Corregido el bucle de memoria del gate `nomina.exportar` (reentraba en sí mismo con usuarios sin permiso) y la validación de festivos duplicados en SQLite. |
| 2026-12-10 | Turnos pasa a grilla mensual (cédula, nombre, mes completo y total de horas) con modal por día, vaciar día y agregar empleados. |
| 2026-12-10 | `efectosNovedad()`: las novedades ahora impactan auxilio, base de horas (excluye el día y libera su base) y salario (`diasNovedadSalario`). Bandera copiada del tipo al registrar la novedad. |
| 2026-12-10 | Programación de turnos pasa a lista curada por mes (`nomina_turnos_programacion`): se agregan empleados existentes (no se crean) y cada fila se puede quitar sin borrar sus turnos. Horas capturadas con selectores de hora/minuto en formato militar. |
| 2026-12-11 | Tipos de novedad editables desde Parámetros (código, nombre, `descuenta_auxilio`, `afecta_salario`, `afecta_base_horas`, activo y orden) con alta de tipos nuevos y auditoría `tipo_crear` / `tipo_actualizar`. |
| 2026-12-11 | Modo eliminación en la grilla de turnos: selección por día completo del empleado con clic o arrastre (ratón y táctil, con autodesplazamiento de la grilla), «Seleccionar todo el mes», un único botón con confirmación corporativa y auditoría `eliminar_seleccion`. |
| 2026-12-11 | El IBC excluye siempre el TVF (aun constitutivo): toma solo salario de la quincena, recargos y extras. Se ajustó la etiqueta del parámetro y se agregó prueba unitaria. |
| 2026-12-11 | Series de turnos reutilizables: CRUD con nombre único y ciclo de hasta 60 días (turnos o descanso), previsualización y aplicación desde un día hasta fin de mes o de año con reemplazo del rango, programación de todos los meses alcanzados y auditoría `serie_*` / `aplicar_serie`. |
| 2026-12-11 | Rediseño de las cuatro pantallas operativas (Calculadora, Empleados, Parámetros e Histórico) con la familia visual de Turnos: filtros plegables, icon-buttons canónicos, tarjetas KPI, pestañas internas, tablas corporativas y buscadores `<x-searchable-select>`; nueva capa `127-nomina-pages.css`. Sin cambios de rutas, permisos ni contrato de datos. |
| 2026-12-14 | Aislamiento por área del simulador: `nomina_empleados.area_key` y `nomina_programaciones.area_key` (migración aditiva), regla central en `NominaVisibility`, filtros en calculadora, turnos, novedades, empleados, programaciones e histórico, validación de alcance en cada escritura, importación acotada al área y bloqueo de sobrescritura de liquidaciones entre áreas. Catálogos legales (parámetros, festivos, tipos de novedad) siguen globales. |
| 2026-12-15 | Novedades pasa a **listado de solo consulta** con DataTable server-side (`NovedadNominaDatatableService`, `GET nomina/novedades/datatable`) y filtros por empleado, tipo y rango `desde`/`hasta`; nueva capa `128-nomina-novedades.css`. La captura se traslada a **Turnos**: sección «Novedad del día» en el modal de la celda y modal «Registrar novedad por rango» en la barra, con chip ámbar por día en la grilla. `StoreNovedadNominaRequest` aplica `UppercasesValidatedText` a las notas. |
| 2026-12-15 | Histórico con **detalle de liquidación**: `GET nomina/liquidaciones/{liquidacion}` devuelve los metadatos y el cuerpo de la quincena renderizado con `calculadora.partials.quincena-cuerpo` (misma plantilla que la calculadora, vía `QuincenaDetallePresenter`); `GET .../{liquidacion}/exportar` reutiliza `NominaLiquidacionesExport` acotado a una fila. El modal `nomina-liquidacion-detalle` (capa 129) muestra advertencias, devengos, deducciones y detalle por día, con aviso cuando el registro no tiene `detalle_json`. |
| 2026-12-15 | **Export de la calculadora** (`GET nomina/calculadora/exportar`, `nomina.exportar`): `NominaCalculoExport` recalcula con los parámetros del formulario sin guardar en el histórico y genera las tres hojas del export general; acepta un empleado o una programación completa. Audita `exportar_calculo`. |
| 2026-12-15 | Rediseño del formulario de la Calculadora: las tarjetas «Empleado y periodo» y «Validación y conceptos adicionales» pasan a dos columnas (`.nomina-page__form-layout`, proporción 1.45/1, apiladas bajo 1280 px) y los campos se redistribuyen (Liquidar 5/12, Empleado o Programación 7/12, TVF 6/12, check a todo el ancho) para reducir el alto y el ancho desperdiciado. Ambas tarjetas se estiran al mismo alto de fila (`align-items: stretch`, contenedor flex interno) y la lateral reparte sus filas con `space-between` para alinear los bordes inferiores. Sin cambios de contrato ni de nombres de campo. |
| 2026-12-17 | **Eliminar del histórico de liquidaciones**: `DELETE nomina/liquidaciones/{liquidacion}` (`nomina.validar`, gate `nomina.calcular`) con aislamiento por área (404 si es de otra), confirmación corporativa `.js-confirm-delete` en la columna Acciones y auditoría `nomina_liquidaciones / eliminar` con el resumen del registro. Aplica a validaciones y oficiales; sin borrado masivo. |
| 2026-12-17 | **Editar y eliminar vigencias de parámetros**: `PUT`/`DELETE nomina/parametros/{parametro}` (`nomina.parametros.edit`) con columna Acciones (lápiz y papelera) en la pestaña Vigencias, modal compartido `nomina-parametro-editar` y componente Alpine `nominaParametros`. La unicidad de `vigente_desde` pasa a validación con `whereDate` que ignora la propia fila (SQLite guarda `date` como texto con hora). Auditoría `nomina_parametros / actualizar` y `/ eliminar`. Las liquidaciones guardadas conservan su `parametros_snapshot`. |
| 2026-12-17 | **Editar y eliminar empleados del catálogo**: `PUT`/`DELETE nomina/empleados/{empleado}` (`nomina.parametros.edit`) con acciones de fila lápiz/papelera. La edición no toca la cédula y, si el salario o la deducción cambian con una fecha posterior, cierra la vigencia anterior (`vigente_hasta` = día previo) y crea una nueva (`guardarSalario()`); sin cambio de valores la vigencia queda intacta. El borrado se rechaza con `session('error')` cuando hay liquidaciones (FK `restrictOnDelete`) y la papelera se muestra deshabilitada; sin histórico, turnos, novedades, TVF, programación y salarios se van en cascada. `UpdateEmpleadoNominaRequest` aplica `UppercasesValidatedText` y el área solo la mueve un administrador. Auditoría `nomina_empleados / editar` y `/ eliminar`. Pruebas: `EmpleadoNominaEdicionTest`. |
