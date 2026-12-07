# Ficha empleados — Guia de usuario

## Objetivo

Permitir a Gestion Humana revisar la lista de espera de personas contratadas (capturadas al marcar una requisicion como **Contratado**) y moverlas a una ficha informativa de empleados, sin depender de quien gestiona la requisicion en el tablero **Requisiciones**.

## Alcance

Aplica al tablero **Ficha empleados**, visible unicamente en el area **Gestion Humana**, pestaña **Empleados**. Segun su perfil, el usuario puede:

- Ver la lista de espera (**Pendientes**) y los registros ya movidos (**En ficha**), con busqueda por cedula, nombre o codigo de requisicion.
- Exportar a Excel el listado con el filtro activo (pendientes en formato nompr07 con los datos ya guardados en contrato/perfil).
- Ejecutar **Gestionar Empleado** (solo con permiso de edicion): abre el formulario de ficha precargado con los datos de la requisicion, permite revisar/corregir antes de guardar. Por defecto, al guardar el registro pasa a **En ficha**. Si la política «Exigir ficha completa para generar la carta» está activa, al guardar **sigue en Pendientes** y debe generar la carta para salir de la cola.
- Generar **Carta de contratación** desde Pendientes (mismo permiso de edición): formulario corto solo con los datos de la carta. Por defecto el empleado **sigue en Pendientes**. Si la política de carta está activa, el icono se habilita solo con ficha completa y al generar pasa a **En ficha**.

**Fuera de alcance en esta version:** no existe modulo de alta de usuarios/nomina/expediente; "En ficha" es solo un marcador informativo, no crea cuentas ni registros en otros modulos. No hay edicion ni eliminacion de registros desde esta pantalla — las correcciones de cedula/nombre se hacen reabriendo la requisicion en **Requisiciones → Gestion**.

## Definiciones

| Termino | Significado |
| --- | --- |
| Lista de espera | Conjunto de personas contratadas que aun no han sido movidas a la ficha (pill **Pendientes**). |
| Ficha empleados | Registro informativo de personas ya revisadas/movidas por Gestion Humana (pill **En ficha**). |
| Cedula / Nombre del contratado | Datos capturados en la requisicion al marcar el estado **Contratado**; distintos de "Cedula/Nombre a quien reemplaza" del motivo Reemplazo. |
| Gestionar Empleado | Boton de la fila (en **Pendientes**) que abre el formulario de ficha precargado con los datos de la requisicion. Por defecto, al guardar pasa a **En ficha**. Con la política de carta activa, guarda la ficha y deja el registro en Pendientes hasta generar la carta. |
| Carta de contratación (rápida) | Icono de documento en la fila de **Pendientes** (contrataciones nuevas y **reingresos**). Por defecto descarga el Word y **no** mueve a En ficha (el icono pasa a verde). Con la política de carta activa, el icono permanece apagado hasta completar Gestionar empleado y, al generar, el registro **sale de Pendientes**. El import masivo no exige carta. |
| Cedula duplicada | Situacion en la que la misma cedula ya esta registrada en otra requisicion; requiere confirmacion antes de reasignar el registro. Si ocurre al guardar el formulario de **Gestionar Empleado**, en cambio, bloquea el guardado con un error de validacion (no se permite duplicado ahi). |

## Responsabilidades

| Rol / perfil | Responsabilidad |
| --- | --- |
| Gestion Humana (gestiona requisiciones) | Marcar **Contratado** en la requisicion con cedula y nombre completo del contratado; resolver alertas de cedula duplicada. |
| Gestion Humana (Ficha empleados, lectura) | Consultar la lista de espera y la ficha (abrir detalle en solo lectura), exportar a Excel. |
| Gestion Humana (Ficha empleados, edicion) | Todo lo anterior, mas ejecutar **Gestionar Empleado** / **Gestionar reingreso**, **Carta de contratación** desde Pendientes, alta manual y **editar/guardar** la ficha. |
| Gestion Humana (desvinculacion) | Usuarios con permiso **Desvincular** registran cierre formal de vinculo (causal, fechas, recontratable) y pueden **Generar** / **Descargar** cartas. Al desvincular se crea el seguimiento en **Desvinculaciones**; al generar carta se marca «tiene carta». |
| Gestion Humana (tablero Desvinculaciones) | Operadores con el paquete de permisos del tablero ejecutan Masivos y completan Seguimientos (ver [`desvinculaciones.md`](desvinculaciones.md)). |
| Administrador de Plantillas Word | Sube y mantiene plantillas en el tablero **Plantillas Word** (permiso distinto al de desvinculacion). |
| Administrador | Asignar los permisos de Ficha empleados (lectura/edicion/desvinculacion) y, si aplica, los de Plantillas Word; puede coincidir o no con quien gestiona requisiciones. |

## Desarrollo

### Capturar la cedula y el nombre al marcar Contratado (Requisiciones → Gestion)

1. Abra **Requisiciones → Gestion humana → Gestion** y edite la requisicion.
2. En la seccion **Cierre**, cambie el **Estado** a **Contratado**.
3. Complete **Cedula persona contratada** y **Nombre completo persona contratada** (obligatorios solo con este estado); no los confunda con **Cedula/Nombre a quien reemplaza** (seccion Motivo).
4. Guarde. Si la cedula ya esta registrada en otra requisicion, aparecera una alerta de confirmacion indicando el codigo de esa requisicion; confirme solo si esta seguro de que es la misma persona (el registro existente se reasigna a la requisicion actual).
5. La persona queda automaticamente en la lista de espera de **Ficha empleados** (pill **Pendientes**). Además se crea un **perfil mínimo** (aún no En ficha). Si la política de colas esta activada (recomendado), esa persona **no** aparece todavia en Cursos, Acreditaciones ni Validaciones de psicofisicos hasta que pase a **En ficha**; si esta desactivada, aparece desde ya. Pasar a En ficha (Gestionar empleado o, si aplica, generar la carta) es lo que lo incluye en Plantilla masivos.

### Consultar la lista de espera (Pendientes)

1. Entre al tablero **Ficha empleados** (visible solo si tiene el permiso correspondiente).
2. Abra la pestaña **Empleados**; por defecto se muestra la pill **Pendientes**.
3. Use el buscador (cédula, nombre o código de requisición) para filtrar.
4. En la misma fila puede filtrar por **cargo**, **cliente**, **ciudad** y un **rango de fecha de ingreso** (desde/hasta). Los iconos **Filtrar** y **Limpiar filtros** están entre «Ingreso hasta» y el icono de volver a empleados en ficha. Filtrar aplica la búsqueda y los filtros; limpiar deja solo la vista Pendientes.
5. Revise las columnas: cédula, nombre, cargo, cliente, ciudad y fecha de ingreso. En **reingreso**, la fecha de ingreso es la de la requisición que acaba de marcar Contratado, no la del vínculo anterior.
6. Para descargar el listado a Excel, use el icono de Excel en la barra de acciones (respeta búsqueda y filtros activos). El archivo sale con la **plantilla de actualización** (las mismas columnas de "Exportar datos para actualizar", reimportable) y trae lo ya diligenciado en la **carta de contratación** o en **Gestionar Empleado** (dirección, teléfono, correo, salario, cargo, etc.); lo que aún no tenga dato se completa con la requisición (fecha de nacimiento, fecha de ingreso, cargo, salario y sexo) y el resto queda vacío.

### Gestionar Empleado (mover un pendiente a ficha)

1. En la pestaña **Empleados**, pill **Pendientes**, ubique el registro a mover.
2. Pulse el icono **Gestionar Empleado** (visible solo con permiso de edición; al pasar el mouse muestra el nombre de la acción). Se abre el formulario de ficha; no se ejecuta ningún cambio todavía.
3. Revise el encabezado **"Gestionar empleado — {nombre}"** y el bloque **Referencia de requisición** (solo lectura): código, cliente, cargo, salario/fecha sugeridos, texto de centro de costo y ciudad de la requisición. Esos datos de referencia **no** se exportan automáticamente a nómina.
4. Complete el formulario de ficha: primero indique si **requiere cursos** y/o **requiere acreditación** (por defecto ambos activos); luego cédula, **lugar de nacimiento** (obligatorio), y los **catálogos obligatorios**: sexo, fecha ingreso, cargo, salario, centro de costo (catálogo nómina), EPS, AFP, caja de compensación, forma de pago, banco, tipo y número de cuenta. Elija un valor por campo de catálogo (formato `código — nombre`); el sistema guarda código y nombre homólogo.
   - Si corrige cédula o nombre aqui, el cambio queda **solo** en la ficha del empleado; **no** se refleja en la requisicion original.
5. Para descartar los cambios y dejar el registro intacto en **Pendientes**, use el icono **Volver** (flecha) en la barra superior (regresa a la pill Pendientes sin guardar nada).
6. Para confirmar, use el icono **Guardar** (disquete) en la barra superior. Si falta un campo obligatorio, la cédula ya existe u otro dato es inválido, verá un aviso rojo arriba del formulario con la lista de motivos y, cuando aplique, el mensaje bajo el campo; la página se desplaza hacia el primer error. Corrija e intente de nuevo.
   - Si el sistema muestra el motivo en texto (por ejemplo, «El empleado ya tiene un vinculo laboral activo») y usted **no** lo esperaba, repórtelo a soporte con la cédula: ese caso ya no debería aparecer al mover un pendiente a ficha (corregido 2026-10-28).
   - Si aparece **«Código de incidente: FICHA-…»**, el fallo es técnico: anote ese código, la cédula del empleado y la hora del intento, y envíelos a soporte. Con ese código se localiza el detalle exacto en los logs del servidor.
7. Al guardar con exito, por defecto el registro desaparece de **Pendientes** y pasa a **En ficha**. Si está activa la política «Exigir ficha completa para generar la carta», el registro **sigue en Pendientes** y el sistema le pide generar la carta de contratación para pasarlo a En ficha.

**Nota:** si intenta abrir **Gestionar Empleado** de un registro que ya fue movido a ficha (por ejemplo, si otra persona lo gestionó primero), el sistema lo regresa al listado de Pendientes con un mensaje explicando que el registro ya no está disponible.

### Carta de contratación desde Pendientes (antes de En ficha)

1. En la pill **Pendientes**, pulse el icono de **Carta de contratación** (documento) de la fila. También aparece en filas con badge **Reingreso**. Si la política de carta está activa y aún no guardó Gestionar empleado, el icono se ve apagado: complete primero la ficha.
2. Complete solo los datos de la carta: nombre, documento, lugar y fecha de nacimiento, dirección, ciudad de residencia, teléfono, correo, salario, fecha de ingreso y cargo. La ciudad de la requisición se muestra solo lectura.
3. Elija plantilla(s) de contratación y firmante; pulse el icono de generar (documento) en la barra superior.
4. Se descarga el Word/ZIP. **Por defecto** el empleado sigue en Pendientes y el icono pasa a verde. **Si la política de carta está activa**, el registro sale de Pendientes y queda En ficha.
5. Si ya está **En ficha**, genere la carta desde la barra de acciones de la ficha (flujo anterior).

**Nota sobre reintegro:** un empleado solo **desvinculado** en En ficha no tiene botón de reintegro ahí. El reingreso nace cuando una nueva requisición queda en estado **Contratado** con esa cédula: si es **recontratable** pasa solo; si está desvinculado y **no aparece en Seguimientos**, el sistema pide confirmación y, al aceptar, también vuelve a **Pendientes** con badge Reingreso. Si es **no recontratable**, se bloquea. Ahí sí puede generar la carta rápida y luego Gestionar reingreso.

### Consultar registros ya movidos (En ficha)

1. En la pestaña **Empleados**, cambie a la pill **En ficha**.
2. Haga clic en una fila para abrir el detalle de la ficha.
3. Con permiso solo de **ver**, la ficha se muestra en **solo lectura** (sin «Habilitar edición» ni Guardar). Con permiso de **edición**, use **Habilitar edición** (barra sobre el formulario) y guarde. Use el icono **Generar Cartas** (documento) en la barra superior: se abre el mismo modal con **tipo de documento** (todos los tipos activos de Plantillas Word), lista compacta de plantillas según el tipo y firmante. En ficha de desvinculado el icono abre el mismo modal preseleccionando desvinculación; en activo, contratación. **Contratación** y **desvinculación** mantienen sus reglas; el resto de tipos del catálogo (por ejemplo Cliente interno) se pueden generar con vínculo activo o cerrado, usando los mismos permisos de ficha. Tipos no aplicables aparecen deshabilitados con mensaje. Al generar se llama al endpoint del tipo elegido. Con permiso de ver ficha también puede abrir **Consultar cursos** (gorro) y **Consultar acreditación** (insignia) para ver el historial por cédula sin salir de la ficha. Si el empleado **requiere psicofísicos**, aparece además el icono **Consultar psicofísicos** (pulso) con el estado MT-ST-04 (arma, apto, vigencia psicofísico y vial).
4. En el filtro **Desvinculado** aparece la columna **Recontratable** (Si/No) según lo registrado al desvincular.

### Completar ficha de empleado

1. En **Pendientes**, **En ficha** o **Nuevo empleado**, abra el formulario de ficha (permiso de edición).
2. En **Nuevo empleado** / **Gestionar empleado**, la primera sección es **Requisitos de validación**: marque o desmarque si la persona requiere cursos, acreditación y/o psicofísicos (MT-ST-04) (por defecto activos). Si desactiva un requisito, no aparecerá en las validaciones de ese módulo. **Con el permiso de edición de ficha basta** para cambiar los tres; no hace falta permiso de Cursos, Acreditaciones ni MT-ST-04.
3. Diligencie los datos de identificación (nombre, apellidos, lugar de nacimiento, sexo, fecha de nacimiento, etc.) y las secciones: identificación, contacto, contrato/nómina, centros, seguridad social, pagos y nómina avanzada.
4. Los campos marcados con **\*** son obligatorios para guardar. Si falta alguno, al pulsar **Guardar** aparece una **alerta con la lista de campos** y se resalta el primero; la página se desplaza hasta él.
5. La **cédula** solo se muestra (no se edita) cuando la persona ya existe: es la llave que une ficha, cursos, acreditaciones y psicofísicos.
6. Use los selectores de catálogo (EPS, AFP, centro de costo, banco, etc.) — no escriba manualmente el nombre homólogo.
7. En **Contrato y nómina** verá **Fecha desvinculación** (si el empleado se retiró por importación o desvinculación formal). Puede corregirla al editar; si tiene fecha ≤ hoy el estado pasa a desvinculado. La desvinculación **formal** (causal, cartas, seguimiento) se registra con **Registrar desvinculación**.
8. En alta, use los iconos de la barra superior: **Volver** y **Guardar**.
9. El bloque **Referencia de requisición** es un panel de solo consulta (no son campos): muestra código de requisición, cliente, cargo, tipo de contrato, salario y fecha sugeridos, centro de costo y ciudad, con salario y fecha ya formateados. Si necesita cambiar esos datos, hágalo en **Requisiciones** o seleccione el valor correcto en los catálogos del formulario.

### Registrar desvinculacion

1. Abra la ficha del empleado **activo**.
2. Pulse **Registrar desvinculacion** (solo usuarios con permiso de desvincular).
3. Complete causal, si es recontratable, ultimo dia de trabajo y fecha de desvinculacion.
4. Si la persona tiene **vacaciones, incapacidad o permiso** en **MT-GH-04 Novedades** cuyas fechas se cruzan con el retiro, el sistema **notifica el cruce y pide su aprobación**: marque «Apruebo la desvinculación con novedades vigentes» y escriba el **motivo**. La desvinculación **sí se registra**, y queda en auditoría **quién la aprobó**, el motivo y las novedades detectadas.
5. Al confirmar, el vinculo activo se cierra y el empleado queda **desvinculado** (no sale en export masivos sin rango de fechas).
6. Automaticamente se crea (si no existia) una fila en el tablero **Desvinculaciones → Seguimientos** para el checklist post-retiro. Guia: [`desvinculaciones.md`](desvinculaciones.md).

### Generar y descargar cartas de desvinculacion

Disponible cuando el vinculo esta **cerrado** (empleado desvinculado), con **cualquier** causal, y usted tiene permiso de desvinculacion.

1. Abra la ficha del empleado desvinculado (o el **Historial de vínculos**).
2. En la barra superior, junto al icono de **Historial de vínculos**, pulse el icono de **Generar Cartas** (documento). También puede usarlo en cada vínculo cerrado del modal de historial. Se abre el mismo modal que en activos, con tipo **Desvinculación** preseleccionado y las plantillas de ese tipo.
3. Marque **una o varias** plantillas (al menos una) y confirme.
   - Si elige **una**, descarga un archivo Word (`.docx`).
   - Si elige **varias**, descarga un **ZIP** con esos Word.
4. El archivo queda guardado en ese vinculo. Si vuelve a generar, **reemplaza** el archivo anterior. Ademas, el seguimiento en **Desvinculaciones** pasa a indicar que **tiene carta generada**.
5. Use el icono **Descargar cartas** (flecha hacia abajo) para volver a bajar el último archivo generado (no vuelve a armarlo desde cero). No existe un botón separado de “Regenerar”: para generar de nuevo, use otra vez **Generar cartas**.
6. Si un lote de **Desvinculaciones → Masivos** dejó al empleado sin carta, use este mismo flujo de Ficha (hace falta el permiso de desvincular en Ficha) para generar la carta y actualizar el seguimiento.

Si el listado del modal esta vacio, un administrador debe subir plantillas en el tablero **Plantillas Word** (tipo Desvinculacion). Las plantillas antiguas de Renuncia **no** se migraron solas: hay que re-subirlas. Guia: [`plantillas-word.md`](plantillas-word.md).

### Reingreso por requisicion

1. Cree una requisicion **Contratado** con la misma cedula de un empleado desvinculado **recontratable** (o desvinculado **sin seguimiento**, confirmando la alerta).
2. El registro vuelve a **Pendientes** con badge **Reingreso**. Si es **no recontratable**, el sistema no deja guardar.
3. Pulse **Gestionar reingreso**, revise las condiciones laborales nuevas y confirme. Puede corregir los datos de identificación (nombre, apellidos, lugar y fecha de nacimiento, sexo); la **cédula** se muestra de solo lectura porque une el historial de cursos, acreditaciones y psicofísicos.
4. Se abre un nuevo vinculo; el historial de vinculos anteriores queda visible en la ficha. La fecha de ingreso del reingreso debe ser **posterior** a la fecha de desvinculación del vínculo anterior; si no lo es, el sistema no deja guardar y muestra el motivo.

### Historial de vínculos (sin duplicados)

1. Abra la ficha del empleado y pulse el icono **Historial de vínculos**.
2. Cada fila es un contrato. El sistema **no crea un vínculo nuevo** si coincide la **requisición** o la **fecha de ingreso** con uno existente: en ese caso actualiza el mismo vínculo (por ejemplo, si corrige el cargo de GUARDA a GUARDA DE SEGURIDAD).
3. Un **vínculo nuevo** solo aparece cuando hay una desvinculación registrada antes y la nueva fecha de ingreso es posterior a ese retiro.
4. Guardar la ficha de un empleado **desvinculado** (corregir teléfono, dirección, cargo, etc.) **no** vuelve a abrir un vínculo: el historial se mantiene con un solo cierre y la cabecera sigue mostrando **Desvinculado**.
5. Para reactivar a un desvinculado use **Revertir** en Desvinculaciones → Seguimientos o registre un **reingreso** con fecha posterior. Si el historial quedó inconsistente, soporte puede ejecutar `php artisan ficha:audit-employment-periods` para detectar los casos (solo lectura) y `--fix` para repararlos: elimina el vínculo activo duplicado sin seguimiento o cierra el vínculo activo suelto de un desvinculado.

### Exportar plantilla masivos (nómina)

1. Cambie a la pill **En ficha**.
2. Opcional: indique **fecha desde** y **fecha hasta** para filtrar por ingreso.
3. Pulse **Exportar plantilla masivos**.
4. Sin rango de fechas solo se exportan empleados **activos** (no desvinculados).
5. El archivo refleja **únicamente lo guardado** en la ficha (perfil + datos avanzados). No incluye valores inferidos de la requisición. La columna NIT de centro de trabajo **no** se exporta. La **ciudad de trabajo** tampoco va en esta plantilla de nómina.
6. El archivo conserva el formato legacy de nómina (filas 1–2 de encabezado).

### Importar empleados masivamente

1. Pulse **Descargar plantilla vacia** (formato vacío) o **Exportar datos para actualizar** (mismo formato con datos actuales de empleados en ficha).
2. Edite filas desde la fila 3; `cedula` es obligatoria. Use `primer_apellido`, `segundo_apellido`, `primer_nombre` y `segundo_nombre` (como en la ficha). `nombre` completo es opcional (plantillas antiguas). El orden sigue el extracto tipo nompr07; después van `codigo_ciudad_trabajo`, `ciudad_trabajo` y `codigo_requisicion`. Al final hay columnas opcionales del formulario que el extracto no trae (lugar de nacimiento, teléfono 2, códigos de centro de trabajo, caja y ARP, fechas de ingreso a EPS/AFP, jornada, retención, tipo de gasto, sucursal, destino, zona, administradora de cesantías, fecha base de vacaciones, libreta militar y excluir auxilio de transporte). Puede dejarlas vacías: **no borran** lo que ya está en la ficha. En catálogos puede pegar el código o el nombre. Puede pegar valores legibles (`CEDULA`, `Masculino`, `Ahorro`); el sistema los guarda como códigos (`C`, `M`, `1`) para la plantilla de nómina. En los catálogos el import **solo agrega códigos nuevos**: si el código ya existe **no** cambia su nombre ni su estado; para renombrar use la pestaña **Catálogos**. El **tipo de cuenta** del empleado sí se actualiza desde el Excel, pero el catálogo de tipos de cuenta no se crea ni se modifica con el import. En **sexo**, use `M`/`F` (o Masculino/Femenino); si el extracto trae **NO APLICA**, el import lo ignora y **no borra** el sexo ya guardado. En **excluir auxilio de transporte** use `Sí`/`No` o `1`/`0`.
3. Suba el archivo con **Importar**; verá un indicador de carga mientras se procesa el archivo.
4. Al terminar, el resumen aparece arriba del listado. Si hubo filas con error, se muestra el **detalle de errores** en pantalla (hasta 100 líneas) y puede descargar el **reporte Excel** (columnas Fila, Identificador, Tipo, **Campo**, Motivo + datos de la fila).
5. Si la cédula ya existe, el import **actualiza** el perfil (no duplica) y también sincroniza el nombre del listado (`hired_full_name`) con los apellidos/nombres del Excel.
6. Si el Excel trae nombres con `?` por encoding roto (p. ej. `MU?OZ`), el import los corrige a `Ñ`/`Ó` al guardar.

**Exportar datos para actualizar:** sin rango de fechas exporta solo **activos**; con fechas filtra por **fecha de ingreso**. Respeta la búsqueda activa del listado (`q`).

### Ciudad de trabajo

Al gestionar un empleado desde una requisicion, la **ciudad de trabajo** se precarga con la ciudad de la requisicion (y se sincroniza al catalogo Ciudad si hace falta). Puede editarla en el formulario. Va en la plantilla de importacion/actualizacion; **no** en la exportacion de plantilla masivos (nomina).

### Administrar catalogos (selectores de ficha)

1. Vaya a la pestaña **Catalogos** (usuarios con permiso de edicion de ficha o del interruptor de apertura de colas).
2. Elija el catalogo (EPS, AFP, Ciudad, Cargo, Centro de costo, Centro de trabajo, Caja compensacion, Banco, Forma de pago, Tipo cuenta, Jornada, etc.).
3. Agregue registros con **codigo**, **nombre**, orden y estado activo.
4. Edite o elimine entradas existentes; los inactivos no aparecen en los selectores de crear/editar empleado.

Alternativa masiva: `php artisan employee-ficha:seed-catalogs --from=docs/Contratacion` o importacion masiva de empleados (alta de pares codigo/nombre; no renombra los existentes).

### Política de ficha (colas y carta)

En **Catalogos**, arriba de los catalogos, aparece el panel **Política de ficha**. Solo lo ven y lo pueden cambiar los usuarios autorizados (administracion o el permiso especifico); quien solo agrega empleados a la ficha no lo ve.

Cada parámetro es una tarjeta con su interruptor: la etiqueta **Activado** / **Desactivado** y la descripción cambian en pantalla al mover el interruptor, pero el cambio solo se aplica al pulsar **Guardar** (guarda los dos parámetros a la vez).

**Exigir que la persona esté en ficha para abrir las colas**

- **Activado (recomendado):** las colas de Cursos, Acreditaciones y Validaciones de psicofisicos muestran a la persona solo cuando ya esta **En ficha**.
- **Desactivado:** las colas se abren al marcar **Contratado**, aunque la persona siga en **Pendientes**.

**Exigir ficha completa para generar la carta de contratación**

- **Desactivado (por defecto):** Gestionar empleado pasa a En ficha de inmediato y la carta de Pendientes se puede generar sin ficha completa (el registro sigue en Pendientes).
- **Activado:** la carta de Pendientes queda inactiva hasta guardar Gestionar empleado. El registro sale de Pendientes al generar la carta. El import masivo **no** exige carta.

Cambiar los interruptores no borra colas ni cierra vinculos: al activarlos o desactivarlos la lista se actualiza sola.

## Control de cambios

| Version | Fecha | Autor | Descripcion del cambio |
| --- | --- | --- | --- |
| 1.58 | 2026-12-07 | Agent | Import masivo: los catálogos de ficha son **solo alta**. Un código nuevo se agrega al catálogo; un código ya existente conserva su nombre, orden y estado (antes el import podía renombrarlo o reactivarlo). Los cambios de nombre se hacen en **Catálogos**. |
| 1.57 | 2026-12-07 | Agent | Import masivo: el **tipo de cuenta del empleado** se sigue actualizando desde el Excel, pero el import ya **no crea ni modifica el catálogo** Tipo de cuenta (antes podía renombrar sus ítems con el código). |
| 1.56 | 2026-12-04 | Agent | Catálogo **Centro de trabajo**: nueva columna y selector **Grupo** (Grupo / Externo) en el alta y en la edición. El grupo se administra en Gestión Humana → Ficha empleados → Catálogos → Centro de trabajo y es el que aparece en la columna Grupo de Incapacidades (MT-GH-04). Los demás catálogos no cambian. |
| 1.55 | 2026-12-03 | Agent | Historial de vínculos sin duplicados: misma requisición o misma fecha de ingreso actualiza el vínculo existente en vez de crear otro; un vínculo nuevo exige desvinculación previa y fecha de ingreso posterior; guardar la ficha de un desvinculado ya no abre un vínculo activo fantasma. Nuevo comando de auditoría/reparación `ficha:audit-employment-periods`. |
| 1.54 | 2026-12-02 | Agent | Rediseño del panel **Política de ficha** en Catalogos: cabecera con icono y alcance, un parámetro por tarjeta (Apertura de colas / Carta de contratación) con switch visual, badge y descripción sincronizados en vivo, y pie con un único botón Guardar. Sin cambios de reglas ni de permisos. |
| 1.53 | 2026-12-02 | Agent | Segundo interruptor en Catalogos: **Exigir ficha completa para generar la carta**. Activado, la carta de Pendientes se habilita al guardar Gestionar empleado y el registro sale de cola al generar la carta. El import masivo no exige carta. Desactivado deja el flujo actual. |
| 1.52 | 2026-12-02 | Agent | Interruptor **Apertura de colas** en Catalogos: activado (default) las colas de Cursos, Acreditaciones y psicofisicos se abren al pasar a ficha y la carta rapida no abre vinculo; desactivado deja el comportamiento anterior (desde Contratado). Solo lo cambian usuarios autorizados y queda en auditoría. |
| 1.51 | 2026-11-19 | Agent | En Pendientes, la fecha de ingreso es la de la requisición Contratado (reingreso), no la del vínculo anterior. |
| 1.50 | 2026-11-19 | Agent | Al marcar Contratado: desvinculado no recontratable se bloquea; desvinculado sin Seguimientos pide confirmación y, si acepta, vuelve a Pendientes como reingreso. |
| 1.49 | 2026-11-19 | Agent | Desvinculación con cruce en MT-GH-04 ya **no se bloquea**: muestra las novedades, exige aprobación con motivo y registra en auditoría quién aprobó (antes solo super-admin podía forzar). Masivos conserva el bloqueo por fila. |
| 1.48 | 2026-11-17 | Agent | Export Pendientes: el Excel ahora sale con la **plantilla de actualización** (reimportable) y trae los datos ya ingresados en la carta de contratación / Gestionar Empleado; completa desde la requisición solo lo faltante (nacimiento, ingreso, cargo, salario, sexo). |
| 1.47 | 2026-11-09 | Agent | Carga masiva: columnas opcionales al final de la plantilla para los datos del formulario que el extracto nompr07 no trae (lugar de nacimiento, teléfono 2, códigos de caja, ARP y centro de trabajo, nómina avanzada). Una celda vacía no borra el valor ya guardado. |
| 1.46 | 2026-11-06 | Agent | Pendientes: búsqueda, cargo, cliente, ciudad e ingreso en una sola fila. Filtrar y limpiar quedan entre «Ingreso hasta» y el icono de volver a empleados en ficha. |
| 1.45 | 2026-10-28 | Agent | Gestionar empleado: si antes se generó la carta rápida de contratación (que abre el vínculo), al guardar la ficha se reutiliza ese vínculo y el registro pasa a **En ficha** sin el error «vínculo laboral activo». |
| 1.44 | 2026-10-28 | Agent | Guardar ficha: los errores de negocio (p. ej. vínculo laboral ya activo) se muestran con su motivo real; los fallos técnicos generan un **código de incidente** para reportar a soporte. |
| 1.43 | 2026-10-28 | Agent | Ficha (alta/edición): el guardado ya no se bloquea sin explicación; si faltan obligatorios se muestra la lista de campos y se resalta el primero. Los checks de requisitos (cursos, acreditación, psicofísicos) se editan solo con permiso de ficha; identificación editable (cédula queda de solo lectura) y la referencia de requisición pasa a ser solo informativa. |
| 1.42 | 2026-10-15 | Agent | Alta / Gestionar empleado: sección Archivo al final (estante opcional, caja obligatoria) que alimenta Historias laborales. |
| 1.41 | 2026-10-15 | Agent | Fecha de nacimiento capturada al marcar Contratado en la RQ se precarga en ficha / carta de contratación. |
| 1.40 | 2026-10-15 | Agent | Al guardar alta manual (`empleados/nuevo`) y carta de contratación, los textos se persisten en mayúsculas (excepto correo y códigos de catálogo). |
| 1.39 | 2026-10-15 | Agent | Import masivo: `sexo` NO APLICA no falla ni pisa el valor; reporte de errores con columna Campo y motivo legible. |
| 1.38 | 2026-10-14 | Agent | Al marcar **Contratado** se crea perfil mínimo y se habilitan colas Cursos/Acreditación/psicofísicos sin pasar aún a En ficha ni a Plantilla masivos. |
| 1.37 | 2026-10-13 | Agent | Ficha: icono **Consultar psicofísicos** (modal MT-ST-04 por cédula) junto a cursos/acreditación; visible solo si `requires_psicofisicos`. |
| 1.36 | 2026-10-06 | Agent | Selectores searchable: al pasar el mouse sobre un valor truncado se muestra el texto completo (`title`). |
| 1.35 | 2026-10-06 | Agent | Catálogos: modal de edición rediseñado (cabecera con icono, orden/activo en fila, pie con iconos cancelar/guardar). |
| 1.34 | 2026-10-05 | Agent | Temp Word: mantiene `sys_get_temp_dir` como primera opción (como antes); storage solo si el temp del sistema no es usable. |
| 1.34 | 2026-10-06 | Agent | Generar Cartas: todos los tipos del catálogo (salvo contratación/desvinculación con sus reglas) se pueden imprimir desde ficha con vínculo activo o cerrado. |
| 1.33 | 2026-10-05 | Agent | Carta rápida: si la cédula ya tiene perfil en otra entrada (reingreso duplicado), reasigna ese perfil en lugar de insertar uno nuevo. |
| 1.32 | 2026-10-05 | Agent | Carta Word: temp en `storage/app/tmp/phpword` (Hostinger) + escape XML; carta rápida muestra error en formulario si falla la generación. |
| 1.30 | 2026-10-05 | Agent | Carta rápida habilitada también para **reingresos** en Pendientes. |
| 1.29 | 2026-10-05 | Agent | Unificación: activo y desvinculado usan el mismo modal **Generar Cartas** (tipo preseleccionado según el icono). |
| 1.28 | 2026-10-05 | Agent | Icono **Generar Cartas**: modal con selector de tipo (catálogo Plantillas Word), plantillas en cards y generación según tipo; icono de desvinculación se mantiene. |
| 1.33 | 2026-10-05 | Agent | Alta / Gestionar empleado: botón «Ir al inicio» al final del formulario. |
| 1.32 | 2026-10-05 | Agent | Carta de contratación (Pendientes): botón «Ir al inicio» al final del formulario. |
| 1.31 | 2026-10-05 | Agent | Pendientes: icono de carta de contratación en verde cuando ya se generó. |
| 1.30 | 2026-10-05 | Agent | Modal Generar cartas: pasos numerados, tarjetas más claras y pie con Cancelar / Generar y descargar. |
| 1.29 | 2026-10-05 | Agent | Ficha: botón «Ir al inicio» al final del formulario para subir el scroll. |
| 1.28 | 2026-10-05 | Agent | Cabecera de ficha: nombre destacado, chips de cédula/requisición/vínculo y pill de modo edición. |
| 1.27 | 2026-10-05 | Agent | Modales Consultar cursos / acreditación: más anchos, scroll horizontal/vertical y cabecera con contador. |
| 1.26 | 2026-10-05 | Agent | Ficha: icono Consultar acreditación (modal por cédula) junto a Consultar cursos; mismo permiso view de ficha. |
| 1.25 | 2026-10-05 | Agent | Alta/Gestionar empleado: errores de validación en español, alerta visible, scroll al campo y mensaje si el pendiente ya no existe (sin 404). |
| 1.24 | 2026-10-05 | Agent | Desvinculación bloqueada si hay cruce con Vacaciones/Incapacidad/Permiso (MT-GH-04); forzar solo super-admin. |
| 1.23 | 2026-10-05 | Agent | **Carta de contratación** desde Pendientes (formulario corto; no mueve a En ficha). |
| 1.23 | 2026-10-05 | Agent | Listado Empleados: la tabla ocupa el alto disponible hasta el borde inferior (sin hueco vacío). |
| 1.22 | 2026-10-05 | Agent | Generar/Descargar cartas pasan a iconos en la barra (junto a Historial de vínculos) y en el modal de historial. |
| 1.21 | 2026-10-01 | Agent | Export Excel del listado Pendientes (icono en barra; respeta búsqueda `q`). |
| 1.20 | 2026-10-01 | Agent | Campo obligatorio **Lugar de nacimiento** en create/editar ficha (también `?desde=`); variable Word `[LUGAR_NACIMIENTO]`. Sin cambio en import/Selección. |
| 1.19 | 2026-10-01 | Agent | Pendientes: accion Gestionar Empleado / reingreso pasa a icono en fila. |
| 1.18 | 2026-10-01 | Agent | Alta / Gestionar empleado: toolbar icon-only (Volver/Guardar); seccion Cursos y acreditacion editable desde la creacion. |
| 1.17 | 2026-10-01 | Agent | Ficha: seccion Cursos/acreditacion primero; barra de acciones icon-only (cursos, historial, editar, guardar, desvinculacion, volver). |
| 1.16 | 2026-09-28 | Ficha | Listado Desvinculado: columna Recontratable (Si/No). |
| 1.15 | 2026-09-28 | Ficha | Permiso solo ver: puede abrir la ficha en solo lectura; sin editar/guardar. |
| 1.14 | 2026-09-28 | Ficha | Import masivo repara nombres con `?` (Ñ/Ó); comando `ficha:fix-name-encoding` para datos ya guardados. |
| 1.13 | 2026-09-28 | Ficha | Import masivo: al actualizar una cédula existente, el nombre del listado (`hired_full_name`) se sincroniza con los campos del formulario. |
| 1.12 | 2026-09-18 | Ficha | Listado Empleados: se retira la columna **Fecha contrato** (quedan ingreso y retiro). |
| 1.11 | 2026-09-18 | Ficha | Campo **Fecha desvinculación** visible/editable en el formulario de ficha (junto a fecha ingreso). |
| 1.10 | 2026-09-18 | Ficha | Plantilla import alineada a orden nompr07 (campos nuevos opcionales); normaliza CEDULA/Masculino/Ahorro a C/M/1; plantilla nómina sin cambio. |
| 1.9 | 2026-09-14 | Ficha | Plantilla vacía / import: columnas de primer/segundo apellido y nombre alineadas a BD; `nombre` completo queda opcional. |
| 1.8 | 2026-09-14 | FEAT-031 | Desvincular individual crea seguimiento en Desvinculaciones; Generar cartas marca «tiene carta»; regenerar carta sigue en Ficha (permiso terminate). |
| 1.7 | 2026-08-25 | Ficha | Ciudad de trabajo en perfil (precarga desde requisicion); columnas en plantilla importar/actualizar; sin cambio en plantilla masivos nomina. |
| 1.6 | 2026-08-21 | FEAT-029 | Cartas: modal Generar (seleccion 1/N → docx o zip) en cualquier causal de vinculo cerrado; Descargar ultimo archivo; sin Regenerar aparte; plantillas en tablero Plantillas Word (re-subir legacy Renuncia). |
| 1.5 | 2026-08-13 | FEAT-028 | Formulario ficha completo alineado a plantilla masivos (62 cols): selectores de catalogo, campos obligatorios, referencia de requisicion separada de datos exportables, export/import solo con datos guardados, NIT centro trabajo no exportado, tipo documento CE. |
| 1.4 | 2026-08-03 | FEAT-022 | **Gestionar Empleado** reemplaza a "Agregar a ficha empleados": el boton ahora abre el formulario de ficha precargado desde la requisicion (cedula, nombre y demas datos editables) y el registro solo se mueve a ficha al guardar con **Crear empleado**; se elimino el movimiento inmediato de un clic con confirmacion emergente. |
| 1.3 | 2026-07-31 | Catalogos UI | Pestaña Catalogos: CRUD de payroll_catalog_items para selectores de ficha. |
| 1.2 | 2026-07-31 | Import round-trip | Export plantilla import con datos actuales para actualización masiva. |
| 1.1 | 2026-07-31 | Plantillas | Perfil ficha, export Plantilla masivos, import SJ, catálogos nómina, filtro activos/fechas. |
| 1.0 | 2026-07-30 | FEAT-020 | Version inicial: tablero Ficha empleados, pestaña Empleados, accion Agregar a ficha empleados, export Excel. |
