# Selección — Guia de usuario

> Documentacion operativa para usuarios finales. Ubicacion: `docs/user/seleccion.md`.

## Objetivo

Apoyar a Gestión Humana en el seguimiento operativo de candidatos y trámites de **ingreso** y **examen ocupacional**, con un panel de indicadores, listados para registrar y consultar casos, y catálogos de apoyo (ciudad, cargo, EPS, etc.).

## Alcance

Aplica al tablero **Selección** en **Gestión Humana**, con pestañas:

- **Dashboard** — totales, ingresos del mes, exámenes en proceso, gráficos por estado de solicitud y tendencias; al cambiar filtros (fechas, cliente, responsable) se actualizan solos. Incluye **rangos rápidos** de fecha y tarjetas de indicadores que abren el listado con los mismos filtros.
- **Ingreso** — listado paginado, filtros (por fechas de ingreso/asistencia, estado, cliente, responsable, etc.), alta/edición/eliminación, **carga masiva por Excel** y exportar a Excel. Registra datos de ingreso (cédula, contacto, ciudad, cargo, cliente, tallas, tipo de dotación, RH, responsable, **fecha de asistencia**, **estado**, **jefe operativo**, **observaciones**, etc.).
- **Examen ocupacional** — mismo tipo de listado para el trámite de examen (EPS, pensión, estado civil, fecha ARL, estado de solicitud, etc.).
- **Catálogos** — solo con permiso de edición: administrar listas usadas en los formularios (ciudad, cargo, EPS, AFP, RH, estado civil, estado de solicitud, **estado de ingreso**, **jefe operativo**).

**En esta versión:**

- Los flujos de Ingreso y Examen son **independientes** (no se copian solos a la ficha del empleado ni a requisiciones).
- Se pueden tener **varios registros con la misma cédula** en el mismo listado; el sistema avisa y pide confirmación antes de guardar el duplicado.
- Al eliminar un registro, se borra de forma definitiva (no queda en papelera).
- La **carga masiva por Excel** de Ingreso **solo agrega** registros: nunca borra ni actualiza los que ya existen. Una cédula repetida se inserta igual (la tabla admite varios registros por cédula). Las filas con error se rechazan una por una sin frenar el resto y quedan en un reporte descargable.
- No se administran clientes comerciales ni tipos de uniforme desde aquí (se eligen de listas ya existentes). En la carga masiva, el **cliente** y el **tipo de dotación** deben existir previamente; la ciudad, el cargo, el estado, el RH y el jefe operativo se crean en el catálogo si el archivo trae valores nuevos.
- El responsable del caso debe estar marcado como encargado de selección en Parámetros de Requisiciones (Gestión humana).

## Definiciones

| Término | Significado |
| --- | --- |
| Ingreso | Registro operativo de una persona en proceso de ingreso (datos de contacto, cliente, cargo, tallas, fecha de ingreso, estado del proceso, jefe operativo, etc.). |
| Carga masiva | Importación de ingresos desde un archivo Excel. Solo agrega registros nuevos; no borra ni actualiza los existentes. |
| Examen ocupacional | Registro del trámite de examen (ARL, EPS/AFP, estado de la solicitud, etc.). |
| SOLICITUD | Estado del trámite de examen (por ejemplo CONTRATADO, EN PROCESO, DXEMO). |
| ESTADO (Examen) | Avance del examen: SOLICITADO, AGENDADO, APROBADO, NO APROBADO o CANCELADO. Lista fija (no es catálogo). |
| EN PROCESO | Estado de solicitud usado en el Dashboard para el indicador de exámenes en curso. |
| RH | Grupo sanguíneo (O+, A-, etc.). |
| Responsable | Usuario de reclutamiento/selección asignado al caso. |
| Duplicado de cédula | Ya existe al menos un registro con esa cédula **en el mismo listado** (Ingreso o Examen). El aviso no cruza entre Ingreso y Examen. |
| Catálogos | Listas desplegables administrables (ciudad, cargo, EPS, AFP, RH, estado civil, estado de solicitud). |

## Responsabilidades

| Perfil | Puede |
| --- | --- |
| Consulta (ver tablero + permiso de consulta) | Ver Dashboard, Ingreso y Examen; filtrar; exportar a Excel. No crea, edita, elimina ni carga archivos; no ve Catálogos. |
| Operativo (permiso de edición) | Todo lo anterior + crear/editar/eliminar registros de Ingreso y Examen, **carga masiva por Excel**, confirmar duplicados de cédula, y administrar Catálogos. |
| Administración de usuarios | Asignar el tablero y los permisos de Selección a quienes correspondan (no vienen por defecto al rol usuario/administrador). |

## Desarrollo

### Entrar al tablero

1. En el menú de **Gestión Humana**, abra **Selección**.
2. Por defecto entra al **Dashboard**.
3. Use las pestañas superiores para cambiar entre Dashboard, Ingreso, Examen ocupacional y (si aplica) Catálogos.

### Usar el Dashboard

1. El tablero abre con el rango **Mes actual** ya aplicado. Ajuste las fechas, el cliente y/o el responsable. También puede usar los **rangos rápidos**: **Mes actual**, **Últimos 30 días**, **Año actual** o **Todo el histórico** (un solo clic ajusta las dos fechas).
2. Revise los totales de ingresos y exámenes, los ingresos del mes actual y los exámenes en proceso. Cada tarjeta indica el contexto del dato («En el rango filtrado», «Mes en curso», «Solicitud EN PROCESO»).
3. Pulse una tarjeta para abrir el listado correspondiente (**Ingreso** o **Examen ocupacional**) con los mismos filtros aplicados: *Total ingresos* e *Ingresos del mes* llevan a Ingreso; *Total exámenes* y *Exámenes en proceso* llevan a Examen (este último filtrando la solicitud **EN PROCESO**).
4. Consulte los gráficos: **Estado de la solicitud** (dona con el total al centro), **Top clientes** y **Top responsables** (ocho primeros por número de registros) y **Tendencia mensual de ingresos**.
5. Los datos se recalculan al cambiar un filtro (no hace falta un botón de “buscar”); el sello **Actualizado hh:mm** indica la última actualización. El botón ✕ limpia todos los filtros.

### Registrar o editar un Ingreso

1. Vaya a la pestaña **Ingreso**.
2. Pulse el botón para agregar (o editar una fila existente).
3. Complete los campos obligatorios: cédula, nombre, teléfono, ciudad, cargo, **estado** del proceso y responsable. **Correo**, **Jefe ope asignado** y **Reemplaza a** son opcionales. **Cliente, tipo de dotación, tallas, RH y fecha de ingreso** solo son obligatorios cuando el estado es **Contratado**; mientras tanto aparecen como «(opcional)». Además puede registrar la **fecha de asistencia**, el **referido** y **observaciones** (opcionales). Si al guardar falta algo, el modal muestra la lista de campos a corregir y los resalta en rojo.
4. Elija el **Estado** y, si aplica, el **Jefe operativo** desde los catálogos. Si el listado de jefes operativos está vacío puede guardar el ingreso sin jefe y agregarlos después en la pestaña **Catálogos**.
5. El formulario está dividido en tres bloques: **Datos del aspirante**, **Cliente y dotación** y **Proceso de selección**. Los campos opcionales dicen «(opcional)».
6. En **Cédula reemplazo** (opcional) escriba la cédula de la persona a la que reemplaza y salga del campo (o pulse Enter): si el sistema la encuentra en Ficha empleados, llena **Reemplaza a** con su nombre. Si no la encuentra, muestra un aviso y usted escribe el nombre a mano. Ambos campos se pueden corregir siempre y **pueden quedar vacíos**.
7. Si la cédula ya existe en Ingreso, el sistema muestra un aviso con los casos encontrados (debajo de los datos del aspirante): confirme que desea continuar antes de guardar.
8. Pulse **Guardar ingreso** (o **Actualizar ingreso** al editar) en la parte inferior del modal; **Cancelar** cierra sin guardar. El listado se actualizará.

### Registrar o editar un Examen ocupacional

1. Vaya a **Examen ocupacional**.
2. Agregue o edite un registro completando todos los campos. El formulario tiene tres bloques: **Datos del aspirante** (cédula, nombres, fecha de nacimiento, estado civil, celular, correo, ciudad, dirección), **Cargo y afiliaciones** (cliente, cargo, servicio/sector, EPS, pensión) y **Proceso del examen** (fecha ARL, **estado**, solicitud y responsable).
3. **Desde Ingreso:** en la columna **Acciones** de un ingreso, pulse el icono **Pasar a examen ocupacional** (estetoscopio): se abre Examen ocupacional con el formulario Nuevo ya lleno con cédula, nombre, correo, celular, ciudad, cargo, cliente y responsable. Complete el resto y guarde.
   **Por cédula:** en Nuevo examen, al escribir la cédula y salir del campo, si el aspirante tiene un ingreso registrado el sistema llena esos mismos datos (puede corregirlos). Si no tiene ingreso, avisa y usted completa todo a mano.
4. El **correo** debe tener un formato válido (por ejemplo nombre@dominio.com); si no, el sistema no deja guardar. En Examen el correo **sí es obligatorio**: si el ingreso venía sin correo, escríbalo en este formulario.
5. El **estado** del examen puede ser SOLICITADO, AGENDADO, APROBADO, NO APROBADO o CANCELADO. Los exámenes nuevos inician en **SOLICITADO**; cámbielo al editar a medida que avance el trámite.
6. Si la cédula ya existe **en Examen**, confirme el duplicado antes de guardar (el aviso no mira los ingresos).
7. Pulse el icono de guardar; el icono ✕ cierra sin guardar.
8. En el listado se ven todos los campos del formulario; el estado aparece como una etiqueta de color. En los filtros puede elegir un estado con los botones de **Estado** (como en Requisiciones).

### Consultar el historial de cambios del Examen (solo edición)

1. Para ver todo lo que se ha hecho en Examen ocupacional, pulse el icono de **historial** (reloj) junto a Exportar.
2. Filtre por **usuario**, acción (alta, actualización, eliminación), cédula y rango de fechas.
3. Para ver solo un registro, pulse el icono de historial en la columna **Acciones** de esa fila.
4. Cada evento muestra fecha, usuario y los campos cambiados (valor anterior → valor nuevo).

### Filtrar, exportar y eliminar

1. Use los filtros del listado (fechas de ingreso y de asistencia —desde/hasta—, estado, cliente, responsable, ciudad, cargo y búsqueda).
2. Para Excel, use el botón de exportar: se descarga según los filtros actuales.
3. Para eliminar, confirme en el aviso: el registro desaparece de forma permanente.

### Cargar ingresos de forma masiva (solo edición)

1. En la toolbar del listado de **Ingreso** (junto a Exportar y Nuevo ingreso), pulse el icono de **carga masiva** (flecha hacia arriba).
2. Descargue la **plantilla vacía** con el icono de Excel. La fila 1 trae los nombres de columna que el sistema reconoce.
3. Llene una fila por aspirante. Son obligatorias: **cédula, apellidos y nombre, teléfono, ciudad, cargo, estado y responsable**. Si el estado es **Contratado**, además se exigen **cliente, tipo de dotación, tallas (camisa, pantalón, zapatos), RH y fecha de ingreso**.
   - Las fechas se aceptan como fecha de Excel, `AAAA-MM-DD` o `DD/MM/AAAA`.
   - **Ciudad, cargo, estado, RH y jefe operativo** se crean en el catálogo si el archivo trae un valor que no existe (después puede editarlos en **Catálogos**).
   - **Cliente** y **tipo de dotación** deben estar creados antes (se administran en Comercial y en Requisiciones).
   - **Responsable** debe coincidir con el nombre o el correo de un usuario activo de Gestión Humana marcado como encargado de selección.
4. Elija el archivo (.xlsx, .xls o .csv, hasta 50 MB), marque la confirmación y pulse el icono de importar. No cierre la ventana mientras se procesa.
5. Al terminar verá el resumen: cuántos ingresos se **agregaron**, cuántas filas quedaron vacías y cuántas tuvieron error. El botón de descarga del resumen trae el detalle de las filas con error (fila, cédula y motivo) para corregirlas y volver a cargar solo esas.
6. Los registros que ya existían **no se modifican ni se borran**: la carga solo suma.

### Administrar Catálogos (solo edición)

1. Abra la pestaña **Catálogos** y elija la tarjeta del tipo (ciudad, cargo, EPS, AFP, RH, estado civil, estado de solicitud, **estado de ingreso** o **jefe operativo**).
2. Cree o edite ítems. En **ciudad, cargo, EPS y AFP** se indica código, nombre, orden y si está activo. En **RH, estado civil, estado de solicitud, estado de ingreso y jefe operativo** solo se escribe el **nombre** y si está activo: el sistema asigna el código y el orden (los nuevos quedan al final). No se permiten dos ítems con el mismo nombre en esos catálogos. Los estados de ingreso iniciales ya vienen cargados (Contratado, En proceso, En reserva, Desiste del proceso, No contratado).
3. Si un ítem está en uso en registros de Selección, el sistema **no permite borrarlo**; puede desactivarlo para que deje de aparecer en formularios nuevos.
4. Ciudad, cargo, EPS y AFP también se pueden editar desde Ficha empleados: los cambios se ven en ambos lados.

## Control de cambios

| Version | Fecha | Autor | Descripcion del cambio |
| --- | --- | --- | --- |
| 1.13 | 2026-11-30 | Desarrollo | Ingreso: **carga masiva por Excel** (icono de importar junto a Exportar y Nuevo ingreso). Plantilla descargable con las 21 columnas del listado; solo **agrega** registros (no borra ni actualiza), valida fila por fila, crea automáticamente los valores nuevos de ciudad, cargo, estado, RH y jefe operativo, exige que cliente y tipo de dotación ya existan, y muestra un resumen con el detalle descargable de las filas con error. |
| 1.12 | 2026-11-30 | Desarrollo | Ingresos: el listado abre con los **registros creados más recientemente primero** (antes se ordenaba por Fecha ingreso, por lo que un ingreso nuevo sin esa fecha quedaba al final). Puede seguir ordenando por cualquier columna haciendo clic en su encabezado; Fecha ingreso continúa disponible como orden manual. |
| 1.11 | 2026-11-09 | Desarrollo | Dashboard de Selección renovado: título de página, **abre por defecto con el rango Mes actual**, rangos rápidos de fecha (Mes actual, Últimos 30 días, Año actual, Todo el histórico), tarjetas de indicadores clicables que abren el listado con los filtros aplicados, sello de última actualización y gráficos rediseñados (dona de estado con total al centro, top 8 de clientes y responsables, tendencia mensual). |
| 1.10 | 2026-11-03 | Desarrollo | Ingreso: **Correo**, **Jefe ope asignado** y **Reemplaza a** ya no son obligatorios (se marcan «(opcional)» y pueden guardarse vacíos). Ya no es necesario tener jefes operativos en el catálogo para guardar un ingreso. El correo sigue siendo obligatorio en Examen ocupacional. |
| 1.0 | 2026-09-22 | Documentador | Version inicial FEAT-035: tablero Selección (Dashboard, Ingreso, Examen ocupacional, Catálogos). |
| 1.1 | 2026-09-23 | Desarrollo | Ingresos: campo obligatorio REFERIDO (formulario, listado y Excel) después de RESPONSABLE. |
| 1.9 | 2026-10-23 | Desarrollo | Ingreso: cliente, tipo de dotación, tallas, RH y fecha de ingreso son opcionales mientras el estado no sea **Contratado**. Al guardar, si falta algo, el modal muestra la lista de campos a corregir. |
| 1.8 | 2026-10-20 | Desarrollo | Ingreso → Examen: icono **Pasar a examen ocupacional** en Acciones de Ingreso (abre Nuevo examen prellenado) y autollenado al digitar la cédula en Nuevo examen. |
| 1.7 | 2026-10-20 | Desarrollo | Ingreso: campo **Cédula reemplazo** antes de «Reemplaza a»; al ingresarla busca el perfil en Ficha y trae el nombre (editable; si no existe, se escribe a mano). Export incluye la cédula de reemplazo. |
| 1.6 | 2026-10-20 | Desarrollo | Examen ocupacional: nuevo **estado** (SOLICITADO, AGENDADO, APROBADO, NO APROBADO, CANCELADO), todas las columnas del formulario en la tabla (estado y correo tras fecha ARL), validación de formato de correo, historial de cambios por usuario y por registro, y modal Nuevo/Editar rediseñado por bloques. |
| 1.5 | 2026-10-20 | Desarrollo | Ingreso: filtros en dos filas (búsqueda y fechas arriba con los íconos de filtrar/limpiar a la derecha; selectores abajo). El ícono Exportar Excel queda junto a Nuevo ingreso y exporta con los filtros aplicados. |
| 1.4 | 2026-10-20 | Desarrollo | Catálogos con tabla más compacta; modal de Ingreso con botones en icono (cerrar / guardar) y sin saltos al abrir los selectores. |
| 1.3 | 2026-10-20 | Desarrollo | Catálogos RH, estado civil, estado de solicitud, estado de ingreso y jefe operativo: sin campos Código ni Orden (asignación automática; nombre único). |
| 1.6 | 2026-10-20 | Desarrollo | Ingreso: al guardar, editar o eliminar ya no aparece el aviso verde encima de los filtros; la confirmación se ve solo en el mensaje flotante. |
| 1.5 | 2026-10-20 | Desarrollo | Ingreso: el campo **Referido** ya no es obligatorio (al crear ni al editar). |
| 1.4 | 2026-10-20 | Desarrollo | Ingreso: modal Nuevo/Editar con tres bloques (aspirante, cliente y dotación, proceso), botones **Cancelar** y **Guardar ingreso**; se corrige el error que impedía validar el duplicado de cédula al guardar (también en Examen). |
| 1.2 | 2026-10-20 | Desarrollo | Ingresos: nuevas columnas FECHA ASISTENCIA, ESTADO (con catálogo **Estado ingreso**), JEFE OPERATIVO (con catálogo **Jefe operativo**) y OBSERVACIONES; filtros de asistencia (rango) y estado; export ampliado; modal Nuevo/Editar rediseñado y botón Guardar/Actualizar en icono; los desplegables ya no se recortan dentro de los modales. |
