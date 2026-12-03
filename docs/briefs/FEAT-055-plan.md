# Plan — FEAT-055 Matrices V1.1

Triaje **C — Full**. Feature sobre módulo compartido `matrices`; **no** nuevos permisos Spatie. Ejecutar fases en orden (F1 amplía `rules` JSON usado por F2–F5).

Referencia brief: [`FEAT-055.md`](FEAT-055.md).

## Resumen de fases

| Fase | Nombre | Entrega principal |
| --- | --- | --- |
| F0 | Listado 20 columnas | Constante, validación, UI, docs |
| F1 | Definición rica | Defaults, unicidad label, secciones, reglas tipo, `default_value` |
| F2 | Lookup Ficha | Config whitelist, servicio, ruta, builder + formulario registro |
| F3 | Búsqueda y filtros | `q` en valores, filterable texto/número/fecha, índice opcional |
| F4 | Condicionales | `show_when` builder + form + validator |
| F5 | Campo tabla | Tipo `table` end-to-end + export hoja extra |
| F6 | Vista previa | Pantalla/modal constructor |
| F7 | Correo compartir usuario | Mailable + hook `MatrixShareService` + config notificaciones |

## F0 — Columnas del listado (máx. 20)

### Backend

- `MatrixSubmissionPresenter::MAX_TABLE_FIELDS` → `20`.
- `MatrixDefinitionService::normalizeFields`: contar `show_in_table`; si `> 20`, `ValidationException` con mensaje único.
- Tests: guardar 20 OK; 21 falla; listado/datatable devuelve 20 columnas dinámicas.

### Frontend

- `resources/views/modules/matrices/builder.blade.php`: texto «máx. 20».
- `resources/js/components/matrix-builder.js`: contador vivo; deshabilitar checkboxes extra o aviso al intentar la 21ª.
- `docs/user/matrices.md`: sustituir «6» por «20».

### Archivos tocados

- `app/Services/Matrices/MatrixSubmissionPresenter.php`
- `app/Services/Matrices/MatrixDefinitionService.php`
- `resources/views/modules/matrices/builder.blade.php`
- `resources/js/components/matrix-builder.js`
- `tests/Feature/Matrices/*` (nuevo caso columnas)

---

## F1 — Definición del formulario

### Reglas en `matrix_fields.rules` (ampliación)

| Clave | Tipo | Uso |
| --- | --- | --- |
| `show_in_table` | bool | (existente) |
| `filterable` | bool | (existente) |
| `preserve_case` | bool | (existente) |
| `min` / `max` | number | número, moneda |
| `max_length` | int | texto / textarea (tope global 500/5000 si null) |
| `unique_in_matrix` | bool | unicidad de valor entre registros no archivados |
| `allowed_extensions` | string[] | adjunto; vacío = cualquiera (comportamiento actual) |

### `default_value` (columna existente)

- Persistir en `MatrixDefinitionService::replaceFields` desde payload del builder.
- Valores soportados V1.1: literal (texto/número/fecha ISO), token `today` (fecha), token `current_user_name` (texto del usuario autenticado).
- `MatrixSubmissionPresenter` / formulario create: prellenar al abrir registro nuevo (no sobreescribir en edición salvo campo vacío — decidir en implementación: **solo create**).

### UX constructor

- Validar `label` único (trim + `mb_strtoupper` para comparar).
- Secciones: datalist / select Alpine con secciones ya usadas + «Nueva…»; acción «Renombrar sección» actualiza todos los `field.section` en memoria.
- Checkboxes y inputs para reglas F1 en tarjeta «Presentación y reglas».

### Archivos tocados

- `app/Services/Matrices/MatrixDefinitionService.php`
- `app/Http/Requests/Matrices/SaveMatrixRequest.php`
- `app/Http/Controllers/Matrices/MatrixBuilderController.php` (`fieldPayload`)
- `resources/js/components/matrix-builder.js`
- `resources/views/modules/matrices/builder.blade.php`
- `app/Services/Matrices/MatrixSubmissionValidator.php` (min/max/length/unique)
- `app/Services/Matrices/MatrixSubmissionService.php` (defaults + uppercase)
- `tests/Feature/Matrices/MatrixDefinitionTest.php` (o ampliar existentes)
- `tests/Feature/Matrices/MatrixSubmissionValidationTest.php`

---

## F2 — Consulta Ficha (cédula → cliente, etc.)

### Config

- `config/matrices.php` (nuevo): `ficha_lookup_attributes` (whitelist), mensajes, rate limit opcional.

### Servicio

- `App\Services\Matrices\MatrixFichaLookupService`:
  - Entrada: `document_number`, `MatrixVersion` (o colección de campos con reglas lookup).
  - Resuelve perfil (misma prioridad activo que `ClienteInternoFichaLookupService`).
  - Para `client_name`, cargar `fichaEntry` y llamar `clientName()`.
  - Salida: solo claves solicitadas por la definición.

### Reglas en campo

| Clave | Uso |
| --- | --- |
| `lookup_role` | `key` \| `fill` \| null |
| `lookup_source` | `employee_ficha` (único en V1.1) |
| `lookup_attribute` | clave del config whitelist |

- Validar en `normalizeFields`: máximo un `lookup_role=key` por matriz; `fill` exige `lookup_attribute`.

### API

- `MatrixSubmissionController::fichaLookup` o controlador dedicado.
- Query: `cedula` / `document_number`.
- Policy: usuario puede `register` en la matriz.
- Respuesta JSON: `{ found, message?, attributes: { ... } }`.

### Frontend registro

- Alpine `matrixSubmissionLookup` (o extensión del form): debounce blur en campo llave; rellena inputs por `field_key` map.
- Indicador «Consultando…» / error no bloqueante si no hay ficha.

### Builder

- UI en campo texto/número/fecha: origen «Manual» vs «Desde Ficha» (llave o atributo).

### Archivos tocados

- `config/matrices.php`
- `app/Services/Matrices/MatrixFichaLookupService.php`
- `app/Services/GestionHumana/ClienteInternoFichaLookupService.php` (reutilizar consulta base o extraer trait interno — evitar duplicar SQL)
- `routes/modules/matrices.php`
- `app/Http/Controllers/Matrices/MatrixSubmissionController.php`
- `resources/views/modules/matrices/submissions/form.blade.php`
- `resources/js/components/matrix-submission-lookup.js` + registro en `app.js`
- Builder JS/Blade (reglas lookup)
- `tests/Feature/Matrices/MatrixFichaLookupTest.php`

---

## F3 — Búsqueda y filtros en listado

### `MatrixSubmissionFilterService`

- `q`: además de folio/creador, `orWhereHas('values', …)` con `value_text LIKE` (y `value_number`/`value_date` si el término es parseable — opcional V1.1 mínimo: solo texto).
- Filtros por campo: extender `filterFields()` en presenter para `text`, `number`, `date` con inputs en `submissions/index.blade.php`.

### Performance

- Migración aditiva: índice `matrix_submission_values(value_text)` o `(field_id, value_text)` — probar explain en MySQL; en sqlite tests sin regresión.

### Archivos tocados

- `app/Services/Matrices/MatrixSubmissionFilterService.php`
- `app/Services/Matrices/MatrixSubmissionPresenter.php` (`filterFields`)
- `app/Services/Matrices/MatrixSubmissionDatatableService.php` (si columnas ordenables por campo custom)
- `resources/views/modules/matrices/submissions/index.blade.php`
- `database/migrations/xxxx_add_index_matrix_submission_values_text.php`
- Tests filtro/búsqueda

---

## F4 — Campos condicionales

### Regla `show_when`

```json
{
  "field_key": "otro_campo",
  "operator": "equals|not_equals|empty|not_empty",
  "value": "opcional"
}
```

- Validar en definición: `field_key` existe, no autorreferencia, detección de ciclo simple (grafo acíclico).
- Formulario: Alpine evalúa visibilidad; inputs ocultos `disabled` + no enviar, o limpiar en servidor.
- `MatrixSubmissionValidator`: si oculto, skip required y no validar valor.
- `MatrixSubmissionService`: descartar claves ocultas al persistir.

### Archivos tocados

- Definition normalizer + builder UI (select campo + operador)
- `form.blade.php` + JS
- Validator + Service
- Tests condicionales (required solo si visible)

---

## F5 — Campo tipo `table`

### Definición

- Incluir `MatrixField::TYPE_TABLE` en `V1_TYPES` (o `V1_1_TYPES` merge).
- `rules.table_columns`: `[{ key, label, type: text|number|date|select, required?, options? }]`.
- Límites: `min_rows`, `max_rows` (p. ej. 1–50).

### Captura

- Blade parcial filas repetibles + Alpine add/remove row.
- Guardar en `value_json` como array de objetos por fila.

### Listado

- Columna derivada: «N filas» o concat de primera columna (config: `rules.table_summary_column`).

### Export

- `MatrixExportController` + export class: hoja 1 registros (como hoy); hoja 2 «Detalle tablas» con folio + filas expandidas.

### Archivos tocados

- `MatrixDefinitionService`, `MatrixField`, builder, form, validator, service, presenter, datatable, export
- CSS en `resources/css/modules/matrices/122-matrices.css` (capa existente, sin nuevo import salvo bloque grande)
- Tests tabla + export

---

## F6 — Vista previa del constructor

### Comportamiento

- Botón «Vista previa» en `builder.blade.php`.
- Ruta GET con matriz en borrador: render `submissions/form.blade.php` en modo `preview` (sin POST, sin CSRF de guardado).
- Condicionales y tabla activos; lookup solo si `$matrix->exists` y ruta apunta a borrador/publicable.

### Archivos tocados

- `MatrixBuilderController::preview`
- `routes/modules/matrices.php`
- Vista form con flag `$isPreview`
- Test acceso solo `updateDefinition`

---

## F7 — Notificación al compartir (usuario)

### Comportamiento

- Tras `MatrixShareService::upsertUser` **create** (no update): encolar Mailable al email del usuario destino.
- Plantilla: nombre matriz, quien compartió, enlace `route('matrices.submissions.index', …)`.
- Área: copy en vista share «Los usuarios del área verán la matriz en su menú cuando tengan acceso».

### Integración notificaciones

- Si el proyecto exige tipo en `config/notifications.php`, añadir slug `matrices_shared` bajo módulo `matrices` (solo si admin debe silenciar — si es directo al usuario, documentar excepción).
- Auditoría: `MatrixAuditService` evento `matrix_shared_user_notified`.

### Archivos tocados

- `app/Mail/MatrixSharedNotification.php` (ShouldQueue)
- `app/Services/Matrices/MatrixShareService.php`
- `app/Http/Controllers/Matrices/MatrixShareController.php` (detectar created)
- `resources/views/mail/matrices/shared.blade.php`
- `config/notifications.php` (si aplica)
- Tests Mail fake + feature share

---

## Shared-files (serie, tocar con cuidado)

| Archivo | Fases |
| --- | --- |
| `routes/modules/matrices.php` | F2, F6 |
| `resources/js/app.js` | F2, F4, F5 |
| `resources/css/modules/matrices/122-matrices.css` | F5, F6 |
| `config/notifications.php` | F7 (opcional) |
| `docs/modules/matrices.md`, `docs/user/matrices.md` | Cierre |
| `docs/briefs/FEAT-052.md` | Cierre (nota V1.1 absorbida) |

**No** modificar `config/access.php` ni permisos Spatie nuevos.

## Orden de ejecución recomendado

```text
F0 → F1 → F2 → F3 → F4 → F5 → F6 → F7 → Documentación
```

F6 puede paralelizarse tras F4 si el preview no requiere tabla (mejor tras F5).

## Verificación por fase

| Fase | Tests sugeridos |
| --- | --- |
| F0 | `MatrixDefinitionTest` columnas; smoke datatable column count |
| F1 | labels únicos, defaults en create, unique_in_matrix |
| F2 | `MatrixFichaLookupTest` + permiso 403 |
| F3 | filter + search value_text |
| F4 | conditional required |
| F5 | table json + export sheet |
| F6 | preview 403/200 |
| F7 | `Mail::fake` share create |

Cierre global:

```bash
php artisan test --compact --filter=Matrix
vendor/bin/pint --dirty --format agent
npm run build
```

## Riesgos

| Riesgo | Mitigación |
| --- | --- |
| Exfiltración datos Ficha vía matriz compartida | Whitelist + solo atributos referenciados en versión + policy register |
| Listado con 20 columnas ilegible | Scroll horizontal existente; doc UX «priorizar columnas clave» |
| Búsqueda `LIKE` lenta | Índice aditivo; acotar longitud mínima de `q` (3 caracteres) si hace falta |
| Condicionales circulares | Validar DAG en `normalizeFields` |
| Unicidad EAV caro | Query indexado por `matrix_id` + `field_id` + `value_text`; solo si regla activa |
| Tabla + versionado | Registros antiguos conservan `value_json` aunque cambie definición de columnas |
| Correo spam al re-guardar share | Notificar solo en `wasRecentlyCreated` del grant usuario |

## Prueba manual sugerida (usuario, al cierre)

1. `/matrices/gestion_humana/crear` — matriz con cédula llave, cliente/nombre fill, 20 columnas en listado.
2. Publicar, compartir con un usuario de prueba; verificar correo una vez.
3. Registrar con cédula de Ficha real; exportar Excel con tabla si aplica.
4. Vista previa en constructor vs formulario de registro (mismo layout).

## Registro de ejecución

Crear al iniciar implementación: `docs/runs/FEAT-055-run-log.md` (plantilla como FEAT-052-run-log).