# Documentos de Calidad — Guia de usuario

## Objetivo

Consultar documentos del sistema de gestion de calidad, recibir documentos asignados personalmente y — para el equipo de Calidad — publicar y administrar la biblioteca documental.

## Alcance

El tablero **Documentos** aparece al final de los tableros de **su area asignada** para todos los usuarios con area base. Quien administra documentos tambien lo ve en **Calidad**. Dentro del tablero:

- **Biblioteca:** consultar documentos activos asignados a su area (sin permiso adicional).
- **Mis documentos:** visible cuando tiene documentos activos asignados directamente a su usuario.
- **Administrar:** crear, editar, activar/inactivar documentos (solo Calidad; requiere permiso `manage.quality.documents` asignado en Admin usuarios).

Tipos de recurso: archivo (Word/Excel) o enlace externo.

## Definiciones

| Termino | Significado |
| --- | --- |
| Biblioteca | Listado de documentos visibles para su area actual. |
| Mis documentos | Documentos asignados a usted como persona, no a toda un area. |
| Codigo documental | Identificador del documento en el sistema de calidad. |
| Proceso | Clasificacion del documento segun proceso de calidad (SST, gestion documental, etc.). |
| Tipo | Clasificacion documental: procedimiento, formato, matriz, manual, plan, etc. |
| Estado del documento | Elaboracion, revision o aprobado (ciclo documental). |
| Activo / inactivo | Si el documento es visible para consulta en biblioteca. |
| Tipo de almacenamiento | Digital, impreso o ambos (metadata, no el tipo de archivo). |

## Responsabilidades

| Rol / perfil | Responsabilidad |
| --- | --- |
| Usuario de cualquier area | Consultar biblioteca de su area; abrir mis documentos si aplica. |
| Directora / equipo Calidad con gestion documental | Publicar documentos, asignar areas y usuarios, mantener metadata. |
| Administrador del sistema | Otorgar permiso de gestion documental en Admin usuarios. |

## Desarrollo

### Consultar la biblioteca de mi area

1. Seleccione su area en el menu principal si aplica.
2. Abra el tablero **Documentos**.
3. Entre a **Biblioteca**.
4. Use el panel **Filtros**: en la primera franja están búsqueda libre, proceso, tipo, recurso, origen y el rango de fechas de última actualización.
5. En la segunda franja, **Estado documento** y **Estado actividad** son botones: al pulsar uno el filtro se aplica de inmediato (el botón queda resaltado).
6. Pulse la lupa para aplicar los campos de la primera franja y la equis para limpiar todo.
6. Busque el documento y use **Descargar** o **Abrir enlace** segun el tipo.

El boton de **Exportar Excel** de la biblioteca descarga exactamente lo que quedo filtrado.

### Ver mis documentos asignados

1. En el tablero Documentos, abra **Mis documentos** (visible si tiene asignaciones directas).
2. Descargue o abra el recurso.

### Administrar documentos (Calidad)

1. Entre al area **Calidad** y abra Documentos → **Administrar**.
2. Use el panel **Filtros** para acotar por busqueda, area con acceso, proceso, tipo, recurso, origen, rango de fechas, estado documental, estado de actividad y publicacion (activo/inactivo). Los botones de estado se aplican al pulsarlos.
3. Pulse el ícono **+** de la barra superior de la tabla (a la derecha del export Excel) para crear un documento.
4. Complete codigo, nombre, proceso, tipo, origen, estados y version.
5. Suba archivo o indique URL externa.
6. Marque las **areas** y/o **usuarios** que pueden verlo.
7. Guarde. El documento activo aparecera en las bibliotecas correspondientes.

El boton de **Exportar Excel** descarga exactamente los documentos que quedaron filtrados.

### Editar o inactivar

1. En Administrar, localice el documento y use los íconos de la columna **Acciones**: lápiz (editar), encendido/apagado (activar o inactivar) y papelera (eliminar).
2. Edite metadata o reemplace archivo/enlace.
3. Use el ícono de apagado para ocultarlo sin borrar el registro.

## Control de cambios

| Version | Fecha | Autor | Descripcion del cambio |
| --- | --- | --- | --- |
| 1.0 | 2026-07-22 | Alineacion documental | Version inicial guia de usuario |
| 1.1 | 2026-08-03 | Navegacion canonica | Documentos en area asignada y Calidad (no repetido en todas las areas) |
| 1.2 | 2026-11-30 | Biblioteca con filtros | Panel de filtros (proceso, tipo, recurso, origen, estados, fechas) y export filtrado |
| 1.3 | 2026-12-16 | Acciones icon-only | Alta con ícono + junto al export; editar, activar/inactivar y eliminar como íconos en la tabla |
| 1.4 | 2026-12-16 | Formulario más compacto | La sección Identificación muestra 3 campos por fila en portátil y pantallas mayores |
| 1.5 | 2026-12-16 | Catálogo de tipos | Se agrega **Matriz** a las opciones del campo Tipo |
