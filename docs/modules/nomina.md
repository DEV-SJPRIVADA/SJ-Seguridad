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
- `salario_quincena = salario * dias_base_quincena / divisor_dias` (15/30).
- Auxilio de transporte: `auxilio * (dias_base_quincena - dias_novedad) / divisor_dias`; solo si `salario <= 2 * SMMLV`.
- `T-DEV = salario_quincena + recargos + extras + TVF constitutivo`.
- `IBC = T-DEV` acotado entre piso y tope proporcionales a la quincena; salud y pensión se calculan sobre el IBC.
- Deducciones fijas: en modo exacto aplican en las dos quincenas; en modo compatible solo en Q1 (igual que el Excel).
- `neto = T-DEV + TVF no constitutivo + auxilio - salud - pensión - deducciones fijas`.

### Modos

- **Exacto:** minutos enteros y bcmath escala 12; redondeo final a peso (half-up).
- **Compatible:** convierte a décimas de hora con redondeo half-even antes de valorar, replicando el Excel. Sirve para conciliar contra el archivo original.

### TVF

Se captura por quincena. Si `tvf_constitutivo_salario` está activo entra al T-DEV (y por tanto al IBC); si no, se suma al neto sin afectar seguridad social.

## Persistencia

`LiquidadorNomina::calcular()` carga empleado, salario vigente, parámetros del periodo, festivos, turnos y novedades; ejecuta `CalculadoraMes` y, si `guardar = true`, hace `updateOrCreate` de una fila por quincena (dos filas por mes). Guarda minutos en `horas_*`, pesos en `valor_*` y el detalle completo en `detalle_json`.

## Importación y exportación

- **Plantilla de turnos:** `NominaTurnosImportTemplateExport` (fila 1 encabezados, fila 2 ejemplo). Columnas: `FECHA`, `CEDULA`, `ENTRADA1`, `SALIDA1`, `ENTRADA2`, `SALIDA2`.
- **Importador:** `ImportadorTurnosNomina`. Acepta `.xlsx`, `.xls`, `.csv`; valida formato de hora, turnos iguales, solapes y cédula registrada/activa; reemplaza los turnos del día por empleado dentro de una transacción; devuelve estadísticas y filas con error.
- **Export:** `NominaLiquidacionesExport` con tres hojas («Liquidaciones», «Detalle días», «Segmentos»), construido sobre `BaseExport`. Botón con `<x-export-excel>` y permiso `nomina.exportar`.

## Listado server-side

`NominaDatatableService` responde el histórico con búsqueda por empleado/cédula/área, filtros por empleado, año y mes, y orden por columna. La vista usa DataTables `serverSide: true`.

## Auditoría

`NominaAuditService` envuelve `SystemAuditService` con `module = nomina` y un `event_type` por familia:

| Evento | Acciones |
| --- | --- |
| `nomina` | `calcular` (incluye modo, quincenas guardadas y neto total) |
| `nomina_turnos` | `guardar`, `eliminar`, `importar` |
| `nomina_novedades` | `crear`, `eliminar` |
| `nomina_empleados` | `crear`, `activar`, `inactivar` |
| `nomina_parametros` | `crear`, `festivo_crear`, `festivo_eliminar` |

El módulo está registrado en `config/audit.php` con `area = null` porque es transversal.

## Parámetros 2026 y seeders

- `NominaParametrosSeeder`: vigencia 2026 con SMMLV `1.750.905` y auxilio `249.095` (valores usados por la empresa en sus requisiciones), divisor 220, recargos 35/80/115 y extras 125/175/205/255, salud y pensión 4 %.
- `NominaFestivosSeeder`: festivos 2025–2027 generados con `ColombiaHolidays`.
- `NominaTiposNovedadSeeder`: tipos base con `descuenta_auxilio` configurable.
- `NominaEmpleadoPruebaSeeder`: cédula `1089000028-PRUEBA` para validar el motor sin tocar fichas reales.

Los cuatro se ejecutan desde `DatabaseSeeder`.

## Pruebas

- `tests/Unit/Nomina`: motor puro (`CalculadoraNominaTest`), validaciones (`ValidadorTurnosTest`) y aritmética (`DecimalNominaTest`).
- `tests/Feature/Nomina`: acceso por permisos, cálculo y guardado de dos quincenas, turno de año nuevo (RN/RFD/RFN), importación CSV, plantilla, DataTable y export.

## Decisiones abiertas

1. ¿Las novedades afectan solo el auxilio o también salario/base de horas?
2. ¿Qué tipos de novedad no descuentan auxilio (además de comisión y capacitación) y quién puede cambiarlo?
3. ¿El IBC incluye TVF y recargos/extras en todos los casos? El motor hoy los incluye cuando el TVF es constitutivo.
4. ¿El validador guarda histórico o solo calcula/exporta? Hoy guarda por defecto y el usuario puede desmarcarlo.
5. Visibilidad entre áreas y acceso al salario base para validadores.
6. Cambios de parámetro o salario a mitad de quincena (hoy se toma el vigente al inicio del periodo).

## Control de cambios

| Fecha | Cambio |
| --- | --- |
| 2026-12-10 | Primera entrega: esquema, motor puro, calculadora, turnos (manual + importación), novedades, empleados, parámetros, histórico con export, permisos/navegación, auditoría y pruebas. |
| 2026-12-10 | Se amplía la auditoría a turnos, novedades, empleados y festivos (antes solo cálculo e importación de turnos). |
| 2026-12-10 | Corregido el bucle de memoria del gate `nomina.exportar` (reentraba en sí mismo con usuarios sin permiso) y la validación de festivos duplicados en SQLite. |
