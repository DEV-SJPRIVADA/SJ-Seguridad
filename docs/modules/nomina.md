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
| `nomina_empleados` | Catálogo del módulo (cédula, nombre, activo) |
| `nomina_empleado_salarios` | Salario y deducción fija por vigencia |
| `nomina_tipos_novedad` | Tipos de novedad y si descuentan auxilio |
| `nomina_turnos` | Turnos por empleado, fecha y orden |
| `nomina_turnos_programacion` | Empleados incluidos en la programación de un mes (`empleado_id`, `anio`, `mes`, `orden`) |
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

Los gates `nomina.access`, `nomina.calcular`, `nomina.parametros` y `nomina.exportar` se definen en `AppServiceProvider` y delegan en `NominaAccessService`. `super-admin` pasa todos por `Gate::before`. `nomina.exportar` es el único gate que se llama igual que el permiso: dentro de `canExport()` se consulta `hasPermissionTo()` para no reentrar en el gate (bucle de memoria).

## Navegación

Entrada estática en `config/access.navigation` con el grupo **Nómina** y seis pestañas: Calculadora, Turnos, Novedades, Empleados, Parámetros e Histórico (cada una con su permiso). No usa `boards` ni `view.board.*`.

## Modelo de cálculo

### Calendario y base

- Q1 agrupa los bloques **A** (días 1–8) y **B** (días 9–15); Q2 agrupa **C** (16–23) y **D** (24–30). El día 15, 30 y 31 tienen base propia cuando existen.
- Las bases semanales salen de `horas_base_semana_1..4` y `horas_base_dia_suelto`.
- Un turno que cruza medianoche pertenece al bloque de su fecha de inicio, pero cada minuto se clasifica con su fecha calendario real (festivo/domingo correcto).
- Los descansos y festivos se detectan con `CalendarioQuincena` y `nomina_festivos`.

### Clasificación

Cada minuto se clasifica en: `RN` (recargo nocturno), `RFD` (recargo festivo diurno), `RFN` (recargo festivo nocturno), `HED`, `HEN`, `HEFD`, `HEFN` (horas extras). La base ordinaria se llena cronológicamente dentro del bloque; lo que excede la base del bloque pasa a extra.

### Valoración

- `valor_hora = salario / divisor_horas` (220 por defecto).
- Recargos: se pagan **solo el porcentaje adicional** (la base ya está en el salario).
- Extras: se pagan **completas** con su porcentaje.
- `salario_quincena = salario * dias_base_quincena / divisor_dias` (15/30); los días con novedad que **afecta salario** reducen `dias_base_quincena` antes de dividir.
- Auxilio de transporte: `auxilio * (dias_base_quincena - dias_novedad) / divisor_dias`; solo si `salario <= 2 * SMMLV`.
- `T-DEV = salario_quincena + recargos + extras + TVF constitutivo`.
- `IBC = salario_quincena + recargos + extras` (sin TVF), acotado entre piso y tope proporcionales a la quincena; salud y pensión se calculan sobre el IBC.
- Deducciones fijas: en modo exacto aplican en las dos quincenas; en modo compatible solo en Q1 (igual que el Excel).
- `neto = T-DEV + TVF no constitutivo + auxilio - salud - pensión - deducciones fijas`.

### Novedades y su efecto en el cálculo

Cada tipo de novedad (`nomina_tipos_novedad`) trae tres banderas y la novedad guarda una **copia** al registrarse (`afecta_salario`, `afecta_base_horas`, `descuenta_auxilio`), para que un cambio posterior en el catálogo no altere el histórico.

`CalculadoraNomina::efectosNovedad()` resume las novedades por fecha antes de procesar turnos:

| Bandera | Efecto |
| --- | --- |
| `descuenta_auxilio` | El día entra en `diasNovedad` y reduce el auxilio de transporte. |
| `afecta_base_horas` | El día se marca como **excluido**: sus turnos no se procesan (`minutosTrabajados = 0`, sin recargos ni extras) y su parte de la base se resta del objetivo semanal, para que ese tiempo no se convierta en hora extra. |
| `afecta_salario` | El día entra en `diasNovedadSalario` y reduce `dias_base_quincena` del `salario_quincena`. |

La base diaria que libera una novedad de `afecta_base_horas` se calcula con `baseDiariaMinutos()`: `horas_base_semana` repartidas entre los días del bloque en semanas, y `horas_base_dia_suelto` en los días 15, 30 y 31.

Los tipos se administran en **Parámetros → Tipos de novedad** con el permiso `nomina.parametros.edit`. La tabla permite editar `codigo`, `nombre`, las tres banderas, `activo` y `orden` en línea (`PUT nomina/parametros/tipos/{tipo}`) y crear tipos nuevos (`POST nomina/parametros/tipos`). Código y nombre se guardan en mayúsculas; el código solo admite letras, números y guion bajo y es único. Cada mutación se audita como `nomina_parametros / tipo_crear` o `tipo_actualizar` con el antes/después de las banderas.

### Modos

- **Exacto:** minutos enteros y bcmath escala 12; redondeo final a peso (half-up).
- **Compatible:** convierte a décimas de hora con redondeo half-even antes de valorar, replicando el Excel. Sirve para conciliar contra el archivo original.

### TVF

Se captura por quincena. Si `tvf_constitutivo_salario` está activo entra al T-DEV (y por tanto suma al neto); si no, se suma al neto como no constitutivo. En ningún caso entra al IBC ni a seguridad social.

## Persistencia

`LiquidadorNomina::calcular()` carga empleado, salario vigente, parámetros del periodo, festivos, turnos y novedades; ejecuta `CalculadoraMes` y, si `guardar = true`, hace `updateOrCreate` de una fila por quincena (dos filas por mes). Guarda minutos en `horas_*`, pesos en `valor_*` y el detalle completo en `detalle_json`.

## Importación y exportación

- **Plantilla de turnos:** `NominaTurnosImportTemplateExport` (fila 1 encabezados, fila 2 ejemplo). Columnas: `FECHA`, `CEDULA`, `ENTRADA1`, `SALIDA1`, `ENTRADA2`, `SALIDA2`.
- **Importador:** `ImportadorTurnosNomina`. Acepta `.xlsx`, `.xls`, `.csv`; valida formato de hora, turnos iguales, solapes y cédula registrada/activa; reemplaza los turnos del día por empleado dentro de una transacción; devuelve estadísticas y filas con error.
- **Export:** `NominaLiquidacionesExport` con tres hojas («Liquidaciones», «Detalle días», «Segmentos»), construido sobre `BaseExport`. Botón con `<x-export-excel>` y permiso `nomina.exportar`.

## Listado server-side

`NominaDatatableService` responde el histórico con búsqueda por empleado/cédula/área, filtros por empleado, año y mes, y orden por columna. La vista usa DataTables `serverSide: true`.

## Programación mensual de turnos (grilla)

`TurnoNominaController@index` renderiza el mes completo en una grilla: una fila por **empleado programado** en el mes y una columna por día (`1..31`), más la columna fija `HRS` con el total.

La lista de filas es curada y vive en `nomina_turnos_programacion` (empleado + año + mes + orden). No se crean empleados desde esta vista: se agregan personas que ya existen en el catálogo del módulo.

- **Datos de la fila:** cédula, nombre, cargo y teléfono del perfil de Ficha cuando existe (`fichaProfile`), y los turnos agrupados por fecha.
- **Celdas:** muestran la hora de entrada y salida en formato compacto (`6–14`) y usan variante visual para turnos nocturnos (cruzan medianoche o inician desde las 19:00). Domingos y festivos (`nomina_festivos`) se resaltan como en el Excel original, con corte de semana tras el domingo.
- **Totales:** el controlador suma minutos con `Dto\TurnoNomina::duracionMinutos()` (misma regla del motor: salida ≤ entrada termina al día siguiente) y muestra horas con dos decimales por empleado y el acumulado del mes en el pie.
- **Captura:** doble clic (o Enter con foco) en una celda abre el modal `nomina-turno-dia`, que precarga los turnos del día, calcula la duración en vivo y guarda con el mismo `StoreTurnoNominaRequest` (reemplaza los turnos del día). Si la validación falla, el modal se reabre con lo enviado vía `old input`. Guardar un turno también asegura la fila en `nomina_turnos_programacion` (`asegurarProgramacion()`).
- **Hora militar en selectores:** cada turno se captura con dos `<x-searchable-select>` (hora `00–23` y minuto `00–59`), sin texto libre; un input oculto por turno (`entrada1`, `salida1`, `entrada2`, `salida2`) envía el `HH:MM` resultante. El controlador entrega `horasOpciones` (24) y `minutosOpciones` (60). Además hay chips de jornadas frecuentes (D 06–14, T 14–22, N 18–06, N 22–06, L 06–18) y un botón para quitar el segundo turno. Al abrir un día ya programado, `sincronizarSelectores()` empuja las partes al componente. El backend normaliza `6`, `6:00` y `06:00:00` a `HH:MM` en `prepareForValidation()` y rechaza AM/PM.
- **Vaciar día:** `POST nomina/turnos/dia/vaciar` elimina los turnos del empleado en esa fecha y audita `nomina_turnos / vaciar_dia`.
- **Modo eliminación:** el ícono de papelera de la barra activa un modo en el que cada celda con turnos representa el **día completo del empleado** (todos sus turnos de esa fecha). Se seleccionan varios días con clic, «Seleccionar todo el mes» o se limpia la selección, y un único botón «Borrar seleccionados (n)» envía `POST nomina/turnos/eliminar` con `dias[]` en formato `empleado_id|YYYY-MM-DD`. El formulario usa el modal corporativo `.js-confirm-delete` (confirmación única) y audita `nomina_turnos / eliminar_seleccion` con empleados, fechas, días y turnos borrados.
- **Programar empleados:** `POST nomina/turnos/programar` (`empleado_ids[]`, `anio`, `mes`) incorpora al periodo empleados **existentes**; usa `firstOrCreate`, así que repetir la acción no duplica filas. El modal `nomina-turno-empleado` lista solo a los activos que aún no están programados, con búsqueda local por cédula/nombre, casillas, «Marcar todos» y «Limpiar». El payload llega en la clave `disponibles`.
- **Quitar de la programación:** cada fila trae un botón (`.js-confirm-delete` con `data-confirm-title/message`) que hace `POST nomina/turnos/quitar/{empleado}`. Solo elimina la fila del mes: **los turnos guardados se conservan** y la persona vuelve a aparecer como disponible.
- **Importación:** el ícono de subida envía el archivo al importador existente manteniendo año y mes del periodo visible.

La migración `2026_12_10_101000_create_nomina_turnos_programacion_table` crea la tabla y hace **backfill** en PHP: incorpora a la programación a todo empleado que ya tenía turnos, para que los meses previos no aparezcan vacíos.

Front: `resources/js/components/nomina-turnos-grid.js` (Alpine `nominaTurnosGrid`) y `resources/css/modules/nomina/126-nomina-turnos.css` (capa 126 en `app.css`). La columna de identificación y la de horas son `sticky` para conservar el contexto al recorrer los 31 días.

## Auditoría

`NominaAuditService` envuelve `SystemAuditService` con `module = nomina` y un `event_type` por familia:

| Evento | Acciones |
| --- | --- |
| `nomina` | `calcular` (incluye modo, quincenas guardadas y neto total) |
| `nomina_turnos` | `guardar`, `eliminar`, `vaciar_dia`, `eliminar_seleccion`, `importar`, `programar`, `quitar_empleado` |
| `nomina_novedades` | `crear`, `eliminar` |
| `nomina_empleados` | `crear`, `activar`, `inactivar` |
| `nomina_parametros` | `crear`, `festivo_crear`, `festivo_eliminar`, `tipo_crear`, `tipo_actualizar` |

El módulo está registrado en `config/audit.php` con `area = null` porque es transversal.

## Parámetros 2026 y seeders

- `NominaParametrosSeeder`: vigencia 2026 con SMMLV `1.750.905` y auxilio `249.095` (valores usados por la empresa en sus requisiciones), divisor 220, recargos 35/80/115 y extras 125/175/205/255, salud y pensión 4 %.
- `NominaFestivosSeeder`: festivos 2025–2027 generados con `ColombiaHolidays`.
- `NominaTiposNovedadSeeder`: tipos base con `descuenta_auxilio` configurable; `afecta_salario` y `afecta_base_horas` inician en `false` y se activan desde la UI.
- `NominaEmpleadoPruebaSeeder`: cédula `1089000028-PRUEBA` para validar el motor sin tocar fichas reales.

Los cuatro se ejecutan desde `DatabaseSeeder`.

## Pruebas

- `tests/Unit/Nomina`: motor puro (`CalculadoraNominaTest`, incluye efectos de novedad en base/salario y exclusión del TVF del IBC), validaciones (`ValidadorTurnosTest`) y aritmética (`DecimalNominaTest`).
- `tests/Feature/Nomina`: acceso por permisos, cálculo y guardado de dos quincenas, turno de año nuevo (RN/RFD/RFN), importación CSV, plantilla, DataTable, export, grilla mensual de turnos con borrado múltiple (`TurnosGridTest`), copia de banderas de novedad (`NovedadAfectaFlagsTest`) y configuración de tipos de novedad (`TiposNovedadConfigTest`).

## Decisiones abiertas

1. ~~¿Las novedades afectan solo el auxilio o también salario/base de horas?~~ Resuelto: las tres banderas son configurables por tipo desde **Parámetros → Tipos de novedad** y el motor las aplica. Falta definir con negocio qué tipos activan cada bandera; el seeder los deja en `false`.
2. ~~¿Quién puede cambiar los tipos de novedad?~~ Resuelto: `nomina.parametros.edit` (tipos, parámetros, festivos y empleados).
3. ~~¿El IBC incluye TVF y recargos/extras en todos los casos?~~ Resuelto: incluye salario, recargos y extras; excluye siempre el TVF.
4. ¿El validador guarda histórico o solo calcula/exporta? Hoy guarda por defecto y el usuario puede desmarcarlo.
5. Visibilidad entre áreas y acceso al salario base para validadores.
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
| 2026-12-11 | Modo eliminación en la grilla de turnos: selección por día completo del empleado, «Seleccionar todo el mes», un único botón con confirmación corporativa y auditoría `eliminar_seleccion`. |
| 2026-12-11 | El IBC excluye siempre el TVF (aun constitutivo): toma solo salario de la quincena, recargos y extras. Se ajustó la etiqueta del parámetro y se agregó prueba unitaria. |
