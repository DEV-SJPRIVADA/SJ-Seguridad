# Matrices dinámicas — Guía de usuario

## Objetivo

Crear formularios propios (matrices) para registrar información repetitiva —inspecciones, checklists, seguimientos—, compartirlos con personas o áreas y consultar lo registrado en un listado filtrable con exportación a Excel.

## Alcance

- Crear y publicar matrices con campos de texto, números, fechas, listas, adjuntos, firmas y tablas de filas repetibles.
- Autollenar datos del empleado consultando la cédula en la Ficha.
- Compartir por área o por persona, con permisos de ver, registrar y editar.
- Consultar, filtrar y exportar los registros.

## Definiciones

- **Matriz**: el formulario que defines. Tiene versiones; publicar congela lo que ven los usuarios.
- **Campo llave**: el campo donde se escribe la cédula y que dispara la consulta a la Ficha.
- **Campo de Ficha**: campo que se llena solo con un dato de la Ficha (nombre, cargo, cliente…).
- **Condición**: regla que oculta un campo hasta que otro tenga cierto valor.
- **Tabla**: campo con varias filas repetibles (por ejemplo, varios equipos inspeccionados).

## Responsabilidades

- **Administradores de matrices**: definen y publican, comparten, archivan.
- **Quien diligencia**: registra y consulta según lo que le compartieron.
- **Quien solo consulta**: ve el listado y exporta, sin registrar.

## Desarrollo

### Crear una matriz

1. Entra al tablero **Matrices** y pulsa **Nueva matriz**.
2. Completa nombre, descripción y área dueña.
3. Agrega campos con las tarjetas de tipo. Puedes usar **Tabla** para filas repetibles.
4. En cada campo ajusta:
   - **Nombre**: no puede repetirse en la misma matriz.
   - **Sección**: agrupa campos afines. Las secciones ya usadas aparecen como sugerencia.
   - **Valor inicial**: texto fijo o `today` (fecha de hoy) / `current_user_name` (nombre de quien registra).
   - **Reglas**: obligatorio, columna del listado (hasta 20), filtrable, valor único, mínimos y máximos, tipos de archivo permitidos.
   - **Mostrar solo si**: oculta el campo hasta que otro tenga cierto valor. Si no se cumple, el campo no exige respuesta ni guarda nada.
5. Pulsa **Guardar borrador**.
6. Usa **Vista previa** para ver el formulario tal como lo verá quien lo diligencie.
7. Pulsa **Publicar** y luego comparte.

### Consultar la Ficha por cédula

1. En el campo de la cédula marca el origen **Llave (cédula)**. Solo puede haber uno por matriz.
2. En los campos que quieras autollenar marca **Desde Ficha** y elige el dato: nombre, cargo, centro de trabajo, cliente, fecha de ingreso o correo.
3. Al diligenciar, escribe la cédula y sal del campo: los datos se completan solos y puedes corregirlos.
4. Los datos quedan copiados en el registro. Si la Ficha cambia después, el registro conserva lo que se guardó.

Los datos sensibles de la ficha (salario, banco, cuenta, EPS, AFP) no están disponibles para las matrices.

### Campo tabla

Cada columna de la tabla es un encabezado de las filas. Al diligenciar se agregan o quitan filas con los botones de la tabla. En el listado se ve el número de filas; en Excel, una hoja aparte con todas las filas.

### Compartir

- **Por área**: no envía correos. Los usuarios del área verán la matriz en su menú.
- **Por usuario**: la primera vez que compartes, la persona recibe un correo con el enlace. Si después cambias sus permisos, no se reenvía.

### Consultar y filtrar

- Busca por folio, por quien registró o por el texto escrito en los campos.
- Filtra por estado, fechas y por los campos marcados como filtrables (listas, texto, números y fechas).
- Exporta con **Excel**; respeta los filtros aplicados.

## Control de cambios

| Fecha | Cambio |
| --- | --- |
| 2026-11-20 | Versión inicial del módulo. |
| 2026-12-03 | Consulta a la Ficha por cédula, reglas avanzadas, 20 columnas en el listado, campo tabla, condicionales, vista previa y correo al compartir con usuario. |
