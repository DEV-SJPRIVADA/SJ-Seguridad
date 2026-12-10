# Nómina — Guía de usuario

> Documentación operativa para usuarios finales. Ubicación: `docs/user/nomina.md`.

## Objetivo

Validar el costo de nómina por quincena (turnos, recargos, horas extras, novedades y TVF) antes de la liquidación oficial, con el mismo resultado que la calculadora de Excel y un histórico consultable y exportable.

## Alcance

Aplica al módulo **Nómina** del menú lateral. Es transversal: un usuario de Programación, Planeación o Comercial puede recibirlo con permisos, sin pertenecer a una sola área. La liquidación oficial de Administración y Financieros será un permiso y una pantalla aparte.

Pestañas disponibles según permisos:

- **Calculadora** — elige empleado, año, mes y modo de cálculo; opcionalmente registra el área que valida y el TVF de cada quincena; calcula y guarda.
- **Turnos** — registra uno o dos turnos por día, importa turnos desde Excel/CSV y descarga la plantilla.
- **Novedades** — registra novedades por rango de días.
- **Empleados** — catálogo del módulo con cédula, nombre, salario y deducción fija.
- **Parámetros** — vigencias de SMMLV, auxilio, porcentajes, divisores y festivos.
- **Histórico** — liquidaciones guardadas, con filtros, búsqueda y export a Excel.

## Definiciones

| Término | Significado |
| --- | --- |
| Quincena 1 (Q1) | Días 1 a 15 del mes. |
| Quincena 2 (Q2) | Días 16 al último día del mes. |
| RN / RFD / RFN | Recargo nocturno, festivo diurno y festivo nocturno. |
| HED / HEN / HEFD / HEFN | Horas extras diurnas, nocturnas, festivas diurnas y festivas nocturnas. |
| T-DEV | Total devengado de la quincena (salario, recargos, extras y TVF constitutivo). |
| TVF | Variable adicional por quincena; puede o no constituir salario. |
| IBC | Base sobre la que se calculan salud y pensión. |
| Modo exacto | Cálculo en minutos con precisión decimal. |
| Modo compatible | Replica el redondeo del Excel (décimas de hora). |

## Responsabilidades

| Perfil | Puede |
| --- | --- |
| Consulta (`nomina.view`) | Ver la calculadora, turnos, novedades, empleados, parámetros e histórico. |
| Validación (`nomina.validar`) | Todo lo anterior + registrar turnos y novedades, importar turnos, calcular y guardar validaciones. |
| Parámetros (`nomina.parametros.edit`) | Administrar empleados, parámetros legales y festivos. |
| Exportación (`nomina.exportar`) | Descargar el Excel de liquidaciones. |
| Liquidación oficial (`nomina.liquidar`) | Reservado para la liquidación oficial futura. |

## Desarrollo

### 1. Registrar empleados

En **Empleados**, registre cédula, nombre, salario mensual, deducción fija por quincena y fecha de vigencia. El módulo es independiente de la ficha de Gestión Humana: puede validar sin esperar a que la ficha esté completa.

### 2. Cargar turnos

En **Turnos**:

- Manual: elija fecha, entrada y salida del primer turno y, si aplica, del segundo. Si la salida es menor o igual a la entrada, el turno termina al día siguiente. Si el día ya tenía turnos, se reemplazan por los registrados.
- Masivo: descargue la **plantilla**, llene `FECHA`, `CEDULA`, `ENTRADA1`, `SALIDA1` y, cuando aplique, `ENTRADA2` y `SALIDA2`, y suba el archivo. Cada fila reemplaza los turnos de ese día para ese empleado. El sistema muestra cuántos días y turnos cargó y qué filas tuvieron error.

### 3. Registrar novedades

En **Novedades**, elija el tipo, el rango de días y una nota. Cada novedad se expande a una fila por día. Solo los tipos marcados como **descuenta auxilio** reducen el auxilio de transporte.

### 4. Calcular

En **Calculadora**:

1. Elija empleado, año, mes y modo de cálculo (exacto para operación, compatible para conciliar con el Excel).
2. Opcionalmente registre el área que valida y el TVF de cada quincena.
3. Deje marcado **Guardar resultado en el histórico** si quiere conservar la validación.
4. Pulse **Calcular quincenas**.

El resultado muestra el neto del mes, recargos + extras, deducciones y, para cada quincena, salario, valor hora, recargos, extras, auxilio, TVF, IBC, salud + pensión, otras deducciones, T-DEV y el detalle por día (básica, recargos, extras y total trabajado).

### 5. Consultar y exportar

En **Histórico** filtre por empleado, año y mes; busque por nombre o cédula desde el buscador de la tabla y descargue el Excel con las hojas **Liquidaciones**, **Detalle días** y **Segmentos**.

### 6. Administrar parámetros

En **Parámetros** registre una nueva vigencia cuando cambie el SMMLV, el auxilio, los porcentajes o los divisores. No se edita el pasado: cada periodo usa la vigencia que corresponde a sus fechas. También puede agregar o eliminar festivos.

## Control de cambios

| Fecha | Cambio |
| --- | --- |
| 2026-12-10 | Primera entrega del módulo: calculadora, turnos (manual e importación), novedades, empleados, parámetros, histórico con export y auditoría. |
