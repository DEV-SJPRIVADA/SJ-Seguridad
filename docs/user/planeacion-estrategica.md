# Planeación estratégica — Guía de usuario

> Documentación operativa para usuarios finales. Ubicación: `docs/user/planeacion-estrategica.md`.

## Objetivo

Construir indicadores de gestión (qué se mide y cómo se calcula), publicarlos, compartirlos a las personas que deben diligenciarlos y consultar el resultado del mes y del año. Cada usuario trabaja **sus** indicadores; Calidad ve todos. El DOFA institucional lo crea Calidad (nombre, misión y visión) y cada director lo diligencia en la misma ficha.

## Alcance

Tablero **Planeación estratégica** en el área **Calidad**, con tres pestañas:

- **Dashboard** — resumen del mes: cuántos indicadores hay, cuántas capturas faltan y cuáles cumplen o no la meta.
- **Indicadores** — crear, editar, publicar, archivar, compartir y abrir la ficha (historial enero–diciembre).
- **Mis indicadores** — diligenciar el mes de los indicadores que le asignaron, con el estado del año.

**En esta versión:**

- Calidad define los **campos** del formulario (por ejemplo cantidades o porcentajes) y después la **fórmula**, por ejemplo `((campo_1 / campo_2) + campo_3) * 100`.
- El **código** del indicador lo escribe Calidad a mano; no puede repetirse.
- El periodo es **año y mes de calendario**. La **frecuencia** de medición se elige en la ficha: Mensual, Bimestral, Trimestral, Semestral o Anual; aparece en la ficha y en el export. Por ahora la captura sigue siendo mes a mes.
- Varias personas pueden capturar el **mismo** indicador en el **mismo** mes: cada una tiene su fila.
- El consolidado **suma los campos** de todas las capturas del mes y **vuelve a calcular** la fórmula. No promedia los porcentajes individuales.
- Si Calidad publica una versión nueva a mitad de un mes (por ejemplo el 15 de marzo), **ese mes queda cerrado**: no se carga ni se reemplaza. El mes siguiente usa la versión nueva.
- No incluye enlace de estrategias a indicadores todavía. La ficha de indicadores se puede exportar a Excel y PDF (incluye una imagen del gráfico).

## Definiciones

| Término | Significado |
| --- | --- |
| Indicador | Medición que cada usuario con permiso construye (nombre, meta, campos y fórmula). |
| Campo | Dato numérico que se pide en la captura (clave técnica + etiqueta visible). |
| Fórmula | Cálculo permitido con `+ - * / ( )`, números y los campos. No admite funciones tipo SI o MIN. |
| Versión | Copia congelada de la ficha al publicar. Editar un indicador ya publicado abre un borrador nuevo. |
| Mes cerrado | Mes en el que se publicó una versión 2 o posterior: no admite captura ni reemplazo. |
| Capturador | Persona asignada para diligenciar su fila cada mes. |
| Calidad | Usuario con permiso **Ver todo**: ve todos los indicadores y el consolidado del DOFA. |
| Consolidado Todos | Suma de cada campo de todas las personas del mes y recálculo de la fórmula. |
| Cumple | El resultado del mes alcanza la meta según el operador (≥, ≤, >, < o =). |
| Crítico | Cuando no se cumple y el resultado cruza el valor crítico definido en la ficha. |
| Plan de mejora | Texto obligatorio si el mes no cumple la meta. |

## Responsabilidades

| Quién | Qué hace |
| --- | --- |
| Quien edita indicadores | Crea, corrige, publica, archiva, restablece y comparte **los indicadores que él creó**. Ve solo esos en listado, ficha y dashboard. |
| Calidad (ver todo) | Lo anterior **y** ve, edita y archiva los indicadores y el DOFA de los demás. Crea la cabecera del DOFA y la comparte. |
| Directores (estrategia) | No crean otro DOFA. Diligencian líneas, objetivos y estrategias del DOFA que Calidad compartió. Cada uno ve solo su aporte. |
| Mis indicadores | Solo ve la pestaña **Mis indicadores** con **sus** indicadores asignados. Diligencia o reemplaza su mes. |
| Administrador de usuarios | Puede asignar el tablero y las funciones a mano. El rol administrador incluye **Ver todo**. Al **compartir** un indicador, el sistema abre el acceso mínimo de captura. |

## Desarrollo

### Entrar al tablero

1. Entre a **Calidad → Planeación estratégica**.
2. Verá las pestañas que le correspondan (Dashboard, Indicadores, Mis indicadores y/o Estrategia).

### Crear y publicar un indicador

1. En **Indicadores**, cree uno nuevo. Solo verá los que usted haya creado, salvo que tenga el permiso de Calidad para ver todo.
2. Escriba el **código** (único) y el **nombre**. Complete objetivo, **insumos para la medición**, **medición**, proceso, unidad, meta, operador y, si aplica, valor crítico. Esos dos textos salen en la ficha.
3. Defina entre 2 y 12 **campos**: clave en minúsculas (ejemplo `campo_1`), etiqueta y si es obligatorio.
4. Escriba la **fórmula** usando esas claves. Use **Probar** con valores de ejemplo. Si hay división entre cero, el sistema no deja guardar.
5. Guarde el **borrador**. Revise y pulse **Publicar** para congelar la versión. Hasta que no esté publicado, nadie puede capturarlo.
6. Si más adelante corrige un indicador ya publicado, el sistema abre una **versión nueva**. Publíquela cuando esté lista. Recuerde: el mes en que publique esa versión nueva queda cerrado.

### Estrategia (DOFA, objetivos y estrategias)

1. Abra la pestaña **Estrategia** del tablero Planeación estratégica.
2. Solo **Calidad** crea el DOFA (ícono **+**): título, **periodo libre**, estado, fechas, **misión**, **visión** y **resumen**. Esos datos quedan fijos para todos. Luego pulse **Compartir DOFA** y asigne a los directores.
3. Cada director abre **ese mismo** DOFA y diligencia sus líneas, objetivos y estrategias. No se crea un segundo registro.
4. Calidad ve el consolidado en la misma ficha. Puede filtrar por **Todos** o por un director. Cada línea muestra quién la escribió.
5. En la subpestaña **DOFA** cada cuadrante tiene su propio botón **+**: se abre un área de escritura amplia donde puede usar **Enter** para separar varias ideas; confirme con el check. Cada línea registrada muestra el ícono de **eliminar** a la derecha y conserva los saltos de línea.
6. Para cambiar título, periodo, estado, **misión**, **visión** o **resumen**, Calidad usa **Datos del DOFA**. Ese formulario no toca las líneas ya registradas. La misión y la visión se muestran bajo la cabecera.
7. La cabecera muestra el estado, el periodo y cuatro cifras: líneas DOFA, objetivos, estrategias y avance promedio (según el filtro de aporte).
8. Trabaje por **subpestañas**:
   - **DOFA** — la matriz 2×2 de fortalezas, oportunidades, debilidades y amenazas.
   - **Objetivos** — los objetivos del DOFA con sus fechas y el avance que le aportan sus estrategias. Use **Nuevo objetivo** para agregar.
   - **Estrategias** — cada objetivo con sus estrategias, responsable, fechas y avance. El botón **+** del objetivo agrega una estrategia.
9. Con **Vigente**, Calidad marca el DOFA activo; con **Archivar** lo saca del listado (los aportes se conservan y se ven en el filtro **Archivados**).
10. El director no puede cambiar título, misión ni visión. Quien solo consulta no ve botones de alta, edición ni archivo.

### Archivar y restablecer

1. En el listado o en la ficha, pulse el ícono de **archivar**. El sistema pide confirmación.
2. Un indicador archivado no se captura ni aparece en el dashboard. El historial no se borra.
3. Para recuperarlo, filtre por **Archivado** (o ábralo desde **Todos**), pulse el ícono de **restablecer** (flechas en círculo) o ábralo y restablézcalo desde la ficha.

### Compartir

1. En la ficha del indicador (o al editarlo), pulse el ícono de **personas** (Compartir indicador).
2. En el modal, asigne **usuarios activos** o **áreas completas** y pulse **Guardar asignaciones**.
3. Toda persona asignada (directa o por área) puede **capturar** su mes.
4. Al guardar, esas personas reciben el acceso mínimo de captura. Si las quita de todos los indicadores, el sistema les retira ese acceso mínimo. Quien edita indicadores o tiene **Ver todo** no pierde sus funciones.
5. Las áreas usan el área configurada en el usuario (`area_key`).
6. Las **suplencias** se registran en el mismo modal: titular, suplente y rango de fechas. El suplente captura y reemplaza a nombre del titular solo dentro del rango; no ve el consolidado del equipo.

### Capturar el mes

1. Abra **Mis indicadores** y elija el **año** que quiere revisar (arriba a la derecha).
2. La tabla muestra sus indicadores con cuántos meses lleva capturados del año, en qué meses queda pendiente y el resultado del último mes registrado.
3. Pulse el ícono **Capturar** del indicador.
4. Seleccione año y mes. Complete los campos, el análisis y, si no cumple la meta, el **plan de mejora**.
5. Guarde. Si ya había capturado ese mes, el sistema pide confirmación antes de **reemplazar**.
6. Si el mes está cerrado por una versión nueva, no podrá guardar.
7. En la misma pantalla puede descargar **Excel** o **PDF** de su ficha.

### Consultar la ficha

1. Desde **Indicadores**, abra el indicador.
2. Elija el año y, si tiene consulta o es Calidad, **Todos los capturadores** o una persona.
3. Si el indicador ya tiene más de una versión, use el filtro **Versión** o el panel **Historial de versiones** para ver una versión anterior y qué cambió (nombre, fórmula, meta, campos). **Vigente (según el mes)** muestra la versión que rige cada mes.
4. La hoja muestra nombre, objetivo, proceso, meta, crítico, fórmula, una fila por campo de enero a diciembre, el gráfico y el análisis del mes filtrado. Cada mes aparece en su columna (noviembre no se dibuja en diciembre).
5. En **Todos**, los números de cada campo son la **suma** de las personas y el resultado se **recalcula**. No es el promedio de los porcentajes de cada uno.
6. Para descargar, pulse el ícono de **Excel** o de **PDF** en la barra de la ficha (consulta o captura). Llevan el año, el capturador y la versión que esté filtrando. El archivo incluye el gráfico y el análisis a todo el ancho; el PDF sale en una sola hoja.

### Dashboard

1. Elija año y mes.
2. Revise cuántos indicadores hay, qué porcentaje de capturas está hecho y cuáles cumplen, no cumplen o siguen pendientes.
3. Pulse un indicador de la tabla para abrir su ficha.

## Control de cambios

| Versión | Fecha | Autor | Descripción del cambio |
| --- | --- | --- | --- |
| 2.1 | 2026-11-18 | Documentador | Pestaña **Mis indicadores**: estado anual, filtro por año; atajo **Capturar** en Indicadores. |
| 2.2 | 2026-12-01 | Agente | Frecuencia del indicador ya no queda fija en mensual: se elige entre Mensual, Bimestral, Trimestral, Semestral y Anual. |
| 1.9 | 2026-11-11 | Documentador | Suplencias temporales: el suplente captura a nombre del titular dentro del rango. |
| 1.8 | 2026-11-11 | Documentador | Compartir por área además de usuarios sueltos; suplencias quedan como pendiente definido. |
| 1.7 | 2026-11-11 | Documentador | Análisis visible en consolidado; Excel/PDF también desde captura; etiquetas del gráfico valor arriba y % dentro. |
| 1.6 | 2026-11-11 | Documentador | Excel y PDF incluyen imagen del gráfico; PDF en una hoja; análisis a todo el ancho. |
| 1.5 | 2026-11-11 | Documentador | Exportar la ficha a Excel y PDF desde la consulta. |
| 1.4 | 2026-11-11 | Documentador | Archivar pide confirmación y se puede restablecer desde el listado o la ficha. |
| 1.3 | 2026-11-10 | Documentador | Compartir indicador pasa a un botón de ícono que abre un modal (ficha y edición). |
| 1.2 | 2026-11-10 | Documentador | Insumos para la medición y Medición se escriben en Identidad y se muestran en la ficha. |
| 1.1 | 2026-11-10 | Documentador | Consulta de versiones anteriores, historial de cambios, bordes de ficha/campos y gráfico por mes. |
| 1.0 | 2026-11-10 | Documentador | Versión inicial del tablero (FEAT-050): indicadores construibles, compartir, captura mensual, ficha consolidada y dashboard. |
