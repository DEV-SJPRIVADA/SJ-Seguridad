# Feature Brief — FEAT-055

> Extensión del módulo **Matrices dinámicas** ([FEAT-052](FEAT-052.md)). Decisiones acordadas en conversación con el usuario (2026-12-03).

## Identificación

| Campo | Valor |
| --- | --- |
| ID | FEAT-055 |
| Módulo / área | Compartido — `matrices` (`/matrices/{module}`) |
| Título | Matrices V1.1 — consulta Ficha, reglas avanzadas, listado 20 columnas, tabla repetible |
| Triaje | **C — Full** (8 fases verticales; constructor + registro + listado + export + correo) |
| Base | [`docs/modules/matrices.md`](../modules/matrices.md), [`docs/briefs/FEAT-052.md`](FEAT-052.md) |
| Plan de ejecución | [`docs/briefs/FEAT-055-plan.md`](FEAT-055-plan.md) |

## Objetivo

Mejorar el constructor y el diligenciamiento de matrices para que formularios operativos (p. ej. inspecciones en Gestión Humana) puedan **consultar la Ficha del empleado por cédula** y autollenar datos permitidos (nombre, cargo, cliente, etc.), junto con reglas de definición más ricas (valores iniciales, unicidad, condicionales, campo tabla), un listado con **hasta 20 columnas** configurables y notificación por correo al compartir con un usuario.

## Decisiones de negocio (cerradas — no reabrir sin OK del usuario)

| # | Tema | Decisión |
| --- | --- | --- |
| 1 | Columnas del listado | Máximo **20** campos con `show_in_table`; validar en guardado del borrador y en UI del constructor (hoy el backend corta en silencio a 6). |
| 2 | Permisos consulta Ficha | **No** se crean permisos Spatie nuevos. El lookup al diligenciar exige **poder registrar** en esa matriz (`MatrixAccessResolver` / policy existente). |
| 3 | Fuente de datos | Primera fuente: **Ficha del empleado** (`EmployeeFichaProfile` + `PersonalRequisitionFichaEntry::clientName()` para cliente). |
| 4 | Llave de consulta | **Un solo** campo por matriz marcado como llave (`lookup_key`) — típicamente cédula (`document_number`). |
| 5 | Catálogo de atributos | Lista **cerrada** en config (whitelist). **Excluidos** salario, banco, cuenta, EPS, AFP y datos sensibles de familia. |
| 6 | Snapshot al guardar | Los valores consultados se **copian** al registro; no se sincronizan si la Ficha cambia después. |
| 7 | Mayúsculas | Textos de formulario siguen regla del proyecto; **correo** y campos con `preserve_case` no se fuerzan a MAYÚSCULAS. |
| 8 | Condicionales | **Una** condición por campo (`show_when`): igual / distinto / vacío respecto a otro campo; sin cadenas AND/OR en V1.1. |
| 9 | Campo oculto al guardar | Si la condición no se cumple, el valor del campo **no se persiste** (se descarta en servidor). |
| 10 | Filtros de listado | `filterable` también en **texto, número y fecha** (no solo selects). Búsqueda global `q` incluye valores en `matrix_submission_values`. |
| 11 | Unicidad | Regla **por campo** «único en la matriz»; validación en aplicación al crear/editar registro (sin índice único compuesto en BD por modelo EAV). |
| 12 | Campo tabla | Tipo `table` activo; filas en `value_json`; en listado se muestra **conteo de filas**, no columna ancha; export con **hoja adicional** desnormalizada. |
| 13 | Vista previa | Modal o ruta de solo lectura que renderiza el mismo layout que registro; lookup deshabilitado si la matriz aún no está guardada. |
| 14 | Notificación compartir | **Solo por usuario** al **crear** el acceso (no reenviar en update). **Por área**: sin correo masivo; mensaje en UI. |
| 15 | Permisos pestaña | **No** nuevos permisos Spatie; sigue `matrices.manage` + capacidades en tablas de acceso. |

## Alcance V1.1 (entra)

- F0: tope 20 columnas + validación explícita.
- F1: nombres de campo únicos, secciones reutilizables, `default_value`, reglas min/max y adjuntos, unicidad por campo.
- F2: consulta Ficha (constructor + endpoint + JS en formulario de registro).
- F3: filtros ampliados + búsqueda en valores + índice DB si aplica.
- F4: visibilidad condicional en formulario y validación.
- F5: tipo `table` (definición, captura, listado, export).
- F6: vista previa del formulario en el constructor.
- F7: correo al compartir usuario + entrada en `config/notifications.php` si el patrón del proyecto lo exige.

## Fuera de V1.1

- Múltiples fuentes de lookup (cliente comercial por NIT, requisiciones, catálogos arbitrarios).
- Condicionales compuestos (AND/OR), campos calculados con fórmulas.
- Flujo de aprobación / estados extra en registros.
- Notificación masiva por área.
- Bandeja in-app de notificaciones.
- Variables tipo `{{cedula}}` incrustadas en labels (se usa configuración de reglas, no plantillas en texto libre).
- Permisos granulares `matrices.{pestana}.view|edit` (modelo por pestaña no aplica al módulo compartido actual).

## Modelo de datos (cambios)

Sin tablas nuevas salvo necesidad de snapshot de notificaciones (reutilizar logs existentes si el módulo lo permite).

| Elemento | Cambio |
| --- | --- |
| `matrix_fields.rules` | Ampliar JSON documentado: `lookup_*`, `show_when`, `min`/`max`, `unique_in_matrix`, `allowed_extensions`, `table_columns`, etc. |
| `matrix_fields.default_value` | **Usar** columna existente (hoy siempre `null` al guardar definición). |
| `matrix_submission_values.value_json` | Filas de campo tipo `table`. |
| Migración opcional | Índice en `value_text` (y/o compuesto `field_id` + `value_text`) para búsqueda/filtro en volúmenes grandes — solo aditiva, sqlite + MySQL. |

### Atributos whitelist — lookup Ficha (config)

| Clave config | Origen |
| --- | --- |
| `document_number` | Perfil |
| `full_name` | `full_name` |
| `position_name` | `position_name` |
| `work_center_name` | `work_center_name` |
| `client_name` | `PersonalRequisitionFichaEntry::clientName()` vía relación del perfil |
| `hire_date` | `hire_date` (ISO en API) |
| `email` | `email` |

## Rutas nuevas (propuesta)

Prefijo existente `matrices/{module}`; autorización por matriz.

| Método | Ruta | Uso |
| --- | --- | --- |
| `GET` | `/{matrix}/registros/ficha-lookup` | JSON por cédula; solo atributos referenciados en la versión publicada |
| `GET` | `/{matrix}/vista-previa` | HTML del formulario según borrador o versión en edición |
| (opcional) | `GET` | `/{matrix}/registros/vista-previa` | Alias solo diseño si se separa de registros reales |

## Permisos

| Permiso / capacidad | Uso |
| --- | --- |
| `matrices.manage` | Definir campos, reglas, vista previa (diseño) |
| `can_register` en matriz | Lookup Ficha al diligenciar |
| `can_view` en matriz | Ver listado; vista previa de registro no aplica lookup sin register |

## Criterios de aceptación

1. Matriz con 20 columnas marcadas guarda y listado muestra las 20 (scroll horizontal); la 21ª falla validación con mensaje claro.
2. Dos campos con el mismo `label` (normalizado) no permiten guardar definición.
3. Cédula en campo llave + campos enlazados rellenan nombre/cliente; al guardar, valores quedan fijos aunque cambie la Ficha.
4. Usuario sin derecho a registrar en la matriz recibe 403 en lookup aunque tenga acceso a Ficha en otro tablero.
5. Campo condicional oculto no es obligatorio y no guarda valor.
6. Campo con regla única rechaza duplicado en otro registro activo de la misma matriz.
7. Campo tabla guarda N filas; listado muestra conteo; Excel incluye hoja de detalle de filas.
8. Compartir con usuario nuevo envía un correo; actualizar flags no reenvía; compartir área no dispara correos.
9. `php artisan test --compact --filter=Matrix`, `pint` y `npm run build` en verde tras cada fase integrada.

## Documentación al cierre

- Actualizar [`docs/modules/matrices.md`](../modules/matrices.md) y [`docs/user/matrices.md`](../user/matrices.md).
- Marcar en FEAT-052 «Fuera de V1» los ítems absorbidos por este brief.

## Control de cambios

| Fecha | Cambio |
| --- | --- |
| 2026-12-03 | Creación del brief y plan (usuario: listado máx. 20 columnas; paquete de mejoras constructor + Ficha). |
| 2026-12-03 | **Implementado** en un solo corte. Run log: [`docs/runs/FEAT-055-run-log.md`](../runs/FEAT-055-run-log.md). |