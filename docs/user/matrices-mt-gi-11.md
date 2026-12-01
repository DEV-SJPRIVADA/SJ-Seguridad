# MT-GI-11 Matrices — Guía de usuario

## ¿Para qué sirve?

Para **solicitar la estandarización de un documento** del sistema de gestión (procedimientos, formatos, instructivos, manuales…) usando el formato **MT-GI-11** de Calidad, y hacerle seguimiento hasta que quede estandarizado.

Está en **Calidad → MT-GI-11**, con tres pestañas:

- **Dashboard**: cuántas solicitudes hay y en qué estado.
- **Matriz**: el listado donde trabajas.
- **Catálogos**: procesos, tipos de documento, tipos de solicitud, cargos y estados (solo quien administra).

## ¿Qué veo y qué ve Calidad?

- **Ves tus propias solicitudes**: las que registraste tú.
- **Calidad ve todas** las solicitudes del tablero.
- Nadie más puede abrir, editar ni descargar los adjuntos de una solicitud ajena.
- **Puedes crear** solicitudes con solo el permiso de consulta de la matriz. Editar, eliminar e importar requieren el permiso de edición.

## Registrar una solicitud

1. Entra a **MT-GI-11 → Matriz**.
2. Pulsa el botón **+** (arriba a la derecha del listado).
3. Completa:
   - **Consecutivo**: el número de la solicitud (ej. `MT-GI-11-001`). Es **opcional**: si lo dejas vacío el sistema asigna uno provisional. Puedes repetirlo si después registras otra versión del mismo documento.
   - **Proceso** y **Tipo de documento**.
   - **Nombre del documento**.
   - **Tipo de solicitud** (creación, actualización, eliminación, estandarización…).
   - **Código actual** y **Versión actual** (los que tiene hoy el documento).
   - **Justificación**: explica por qué se solicita. Es obligatoria.
   - **Nombre y cargo del responsable del proceso**.
   - **Estado**: está dentro de la sección **Estandarización**; por defecto queda en *Pendiente*.
4. Puedes **adjuntar archivos** (PDF, JPG o PNG, hasta 10 de 10 MB).
5. Pulsa **Guardar solicitud**.

> La sección **Estandarización** (estado, código y fecha de estandarización y versión actualizada) **solo aparece** si tienes permiso de edición o eres de Calidad. Si solo consultas, la solicitud se crea en estado *Pendiente* y Calidad la completa después.

> **Si eliges el estado GESTIONADO** la solicitud queda cerrada y **todos los campos son obligatorios**: consecutivo, código y versión actual, código, fecha y versión de estandarización. Los adjuntos siguen siendo opcionales.

> Todos los textos se guardan en **MAYÚSCULAS** automáticamente; escríbelos como quieras.

> La **fecha de solicitud no se pide**: el sistema la pone con el día en que registras la solicitud. Aparece como dato informativo en la parte superior del formulario.

## Consultar y editar

- En **Matriz** puedes filtrar por **fecha de solicitud, proceso, consecutivo, tipo de documento** y por **estado** (botones de colores).
- El **buscador de la tabla** busca en todos los campos, incluidos los nombres de los catálogos y de quien solicitó.
- Puedes elegir cuántos registros ver (10, 25, 50 o 100) y moverte entre páginas.
- Pulsa el **lápiz** de una fila para ver o editar la solicitud.

## Registrar una nueva versión

Si un documento ya tiene solicitud y necesitas una versión nueva:

1. En la fila de la solicitud original pulsa el botón **Nueva versión** (icono de copiar).
2. El formulario se abre con los datos ya cargados y el mismo consecutivo.
3. La **versión actualizada** viene sumada en uno.
4. Escribe la **justificación** de esta nueva versión y adjunta lo que corresponda.
5. Guarda.

La solicitud original no se toca: queda el historial de ambas.

## Adjuntos

- Se pueden **ver en el navegador** los PDF y las imágenes.
- Todos se pueden **descargar**.
- Los que ya no necesites se pueden eliminar (queda registrado en la auditoría).

## Cargar muchas solicitudes a la vez

En la barra de la tabla, el botón de **subir** abre el panel de *Masivos*:

1. **Descargar plantilla**.
2. Llena el Excel: la fila 3 en adelante son los datos. Los catálogos se escriben por **nombre** (ej. `FORMATO`, `GESTIÓN HUMANA`).
3. **Importar archivo**.

- Puedes repetir el consecutivo si son versiones del mismo documento (distinta versión, tipo de solicitud o nombre).
- Si vuelves a subir el **mismo archivo** (o uno con las mismas solicitudes), el sistema **actualiza** lo que ya existe en vez de crear duplicados.
- La coincidencia usa el **ID** (si lo pones en el Excel) o, si no hay ID, el consecutivo + versión actualizada + tipo de solicitud + nombre del documento. Si hay varias iguales, se actualiza la más reciente. Solo se actualizan **tus** solicitudes; Calidad puede actualizar las de todos.
- Si una fila tiene un error (un proceso que no existe, una fecha mal escrita, la justificación vacía, un ID que no existe o que no es tuyo), esa fila **no se guarda** y se te informa cuál y por qué; las demás sí se cargan.
- Al terminar se abre el **Resultado de carga masiva**. Desde ahí puedes **descargar el reporte en Excel** (cuántas se crearon o actualizaron y el detalle de las filas con error).

## Exportar

El botón de **Excel** exporta exactamente lo que tienes filtrado. Incluye una columna **ID** al inicio: es el identificador único de cada solicitud (útil porque el consecutivo puede repetirse).

## Dashboard

Al entrar ves el resumen del tablero con los filtros arriba (fechas, proceso, tipo de documento y estado).

**Indicadores (arriba):**

- **Total solicitudes**: todas las que entran en el filtro actual.
- **% Gestionado**: qué parte del total ya llegó al estado GESTIONADO (avance del proceso).
- **Días promedio**: cuánto tarda en promedio una solicitud desde que se registra hasta que se estandariza (solo cuenta las que ya tienen fecha de estandarización; si ninguna la tiene, muestra `—`).
- Un recuadro por **estado**, con su color, y el número de solicitudes en ese estado.

**Gráficos:**

- **Evolución mensual de solicitudes**: los últimos 12 meses.
- **Distribución por estado**: dona con el total al centro.
- **Solicitudes por tipo de solicitud** (creación, actualización, eliminación, estandarización).
- **Solicitudes por proceso**.
- **Solicitudes por tipo de documento**.
- **Solicitudes por cargo responsable**.

**Cómo se usa:**

- Cambia cualquier filtro y el tablero se actualiza solo, sin recargar la página.
- Al pulsar el **Total** o el recuadro de un **estado** te lleva al listado ya filtrado con esas mismas condiciones.
- El botón de la **X** limpia todos los filtros y devuelve el tablero al estado inicial.
- Todo lo que ves respeta tu alcance: si no tienes visibilidad total, solo se cuentan tus solicitudes.

## Catálogos (solo administradores)

Si administras los catálogos, en la pestaña **Catálogos** puedes crear, renombrar, activar/desactivar y eliminar valores de:

- Procesos
- Tipos de documento
- Tipos de solicitud
- Cargos del responsable
- Estados (aquí también eliges el **color**: ámbar, azul, verde, rojo o gris)

Un valor **inactivo** deja de aparecer en los formularios, pero no se borra. Un valor **en uso** no se puede eliminar: desactívalo.

## Correos que se envían

- **Al registrar una solicitud** (de cualquier tipo: creación, actualización, eliminación o estandarización) llega un correo a los encargados de Calidad con el consecutivo, el documento, el proceso, el estado y la justificación.
- **Cuando Calidad cambia el estado** de tu solicitud, te llega un correo a tu dirección con el estado anterior y el nuevo. Si en la edición no se cambia el estado, no se envía correo.

Los correos de Calidad se configuran en **Administración → Configuración de notificaciones**, en el módulo **Calidad**, aviso *«Nueva solicitud de estandarización (MT-GI-11)»*. Si ese aviso no tiene correos asignados, el sistema usa el correo de respaldo que se muestra en esa misma pantalla.

## Preguntas frecuentes

**¿Puedo crear una solicitud si solo tengo permiso de consulta?**
Sí. El botón **+** aparece con el permiso de consulta de la matriz. Para editar, eliminar o importar necesitas el permiso de edición.

**¿Qué pasa si dejo el consecutivo vacío?**
El sistema asigna uno provisional (`MT-GI-11-` y el número interno del registro). Quien tenga permiso de edición puede reemplazarlo después.

**¿Por qué no veo la sección Estandarización al crear?**
Porque esa sección es de Calidad y de quien tiene permiso de edición (ahí también se elige el estado). La solicitud se crea en estado *Pendiente* y Calidad la completa al estandarizar el documento.

**¿Qué pasa si elijo el estado GESTIONADO?**
La solicitud queda cerrada: el sistema exige consecutivo, código y versión actual, código, fecha y versión de estandarización. Si falta alguno, no deja guardar y señala cuáles. Los adjuntos siguen siendo opcionales.

**¿Por qué puedo repetir el consecutivo?**
Porque un mismo documento puede tener varias solicitudes (versiones). Lo que identifica cada fila es el **ID**, no el consecutivo.

**¿Qué pasa si cargo el mismo Excel dos veces?**
La segunda vez se **actualizan** las solicitudes que ya coinciden (por ID o por consecutivo + versión + tipo + nombre). No se duplican. Si el archivo no trae ID, solo se actualizan las tuyas.

**¿Por qué no puedo cambiar la fecha de solicitud?**
Porque el sistema la registra automáticamente el día en que haces la solicitud y no debe alterarse después. Al editar se conserva la fecha original.

**¿Puedo borrar una solicitud?**
Sí, con el permiso de edición y si es tuya. Se borran también sus archivos. Calidad puede borrar cualquiera.

**¿Quién cambia el estado a «Aprobada»?**
Quien tenga permiso de edición sobre esa solicitud (su autor o Calidad) desde el formulario.

**No veo el tablero MT-GI-11.**
Necesitas el permiso de tablero y al menos el de consulta. Pídelo al administrador.

**No me llegó el correo de Calidad cuando alguien registró una solicitud.**
Revisa en **Administración → Configuración de notificaciones** que el aviso *«Nueva solicitud de estandarización (MT-GI-11)»* tenga correos asignados y activos; si no tiene ninguno, el sistema envía al correo de respaldo de esa pantalla.

## Control de cambios

| Fecha | Cambio |
| --- | --- |
| 2026-12-01 | La carga masiva actualiza solicitudes existentes (por ID o por consecutivo + versión + tipo + nombre) en vez de duplicarlas al subir el mismo archivo. |
| 2026-12-01 | El resultado de la carga masiva incluye la descarga del reporte en Excel. |
