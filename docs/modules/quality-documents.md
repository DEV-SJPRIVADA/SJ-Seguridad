# Modulo Documentos de Calidad

## Objetivo

Permitir al director de Calidad publicar documentos (Word/Excel) o enlaces externos, registrar la metadata documental del negocio, asignar que areas pueden consultarlos o descargarlos, y activar o inactivar cada publicacion.

## Alcance actual

### Identificacion del documento (formulario Administrar)

| Campo negocio | Columna BD | Catalogo |
|---------------|------------|----------|
| Codigo | `code` | Texto libre |
| Nombre del documento o Registro | `title` | Texto libre |
| Proceso al que pertenece | `process_key` | `quality-documents.processes` |
| Tipo | `document_type` | `quality-documents.types` |
| Origen | `origin` | `quality-documents.origins` |
| Estado del documento | `document_status` | `quality-documents.document_statuses` |
| Estado de la actividad | `activity_status` | `quality-documents.activity_statuses` |
| Tipo de almacenamiento | `storage_type` | `quality-documents.storage_types` |
| Version actual | `current_version` | Texto libre (opcional) |
| Fecha ultima actualizacion | `last_updated_at` | Fecha (opcional) |
| Tiempo de retencion documental | `retention_period` | Texto libre (opcional) |
| Disposicion final | `final_disposition` | Texto libre (opcional) |

- `type` (tipo de recurso: `file` o `link`) es independiente de `storage_type` (Digital / Impreso / Digital e impreso).
- `is_active` controla visibilidad en biblioteca y Mis documentos; es distinto de `document_status` (Elaboracion / Revision / Aprobado).
- `description` permanece en BD pero no se muestra en el formulario principal.

### Tablero y visibilidad

- Tablero compartido `Documentos` integrado en la navegacion por area.
- Sub-pestanas:
  - `Biblioteca` (consulta por area)
  - `Mis documentos` (documentos asignados al usuario)
  - `Administrar` (solo Calidad con permiso de gestion)
- Tipos de recurso soportados:
  - Archivo: `.doc`, `.docx`, `.xls`, `.xlsx` (max. 10 MB)
  - Enlace externo (URL validada)
- Asignacion de visibilidad por area mediante checkboxes.
- Asignacion de visibilidad por usuario especifico mediante checkboxes con buscador.
- Activacion / inactivacion sin eliminar el registro.
- Descarga segura de archivos via controlador (disco `private`).

## Reglas de negocio

- Solo usuarios con el permiso funcional `manage.quality.documents` pueden administrar documentos (por ejemplo, la directora de Calidad).
- Varios usuarios pueden tener acceso al area Calidad; la gestion de documentos se asigna de forma independiente en Admin → Usuarios → pestaña Funcionalidad → categoria Calidad.
- El tablero `Documentos` en el **sidebar** aparece al final de los tableros del **area asignada** del usuario (`users.area_key`). No requiere permisos adicionales.
- La biblioteca de cada area muestra unicamente los documentos activos asignados a esa area.
- Un documento puede asignarse a areas, a usuarios especificos, o ambos (modo combinado).
- Los documentos asignados solo a usuarios no aparecen en bibliotecas de area; el destinatario los ve en la pestaña `Mis documentos` del tablero `Documentos`.
- La pestaña `Biblioteca` esta disponible para cualquier usuario con area asignada en su tablero `Documentos`.
- La pestaña `Mis documentos` aparece junto a `Biblioteca` cuando el usuario tiene al menos un documento activo asignado directamente.
- La pestaña `Administrar` solo aparece en el modulo `calidad` y requiere `manage.quality.documents`.
- Las rutas bajo `/administrar` responden solo con `module=calidad`; cualquier otro modulo devuelve 404.
- **Proceso ≠ Area de acceso:** el select "Proceso al que pertenece" usa el catalogo de procesos de calidad; las areas de visibilidad siguen siendo `access.areas`.
- Documentos inactivos no aparecen en bibliotecas de area.
- La biblioteca filtra por el `{module}` de la URL (area del tablero activo).

### Filtros de documentos (Biblioteca y Administrar)

Ambas pestanas comparten el partial [`partials/filters.blade.php`](c:/laragon/www/SJSEGURIDAD/resources/views/modules/quality-documents/partials/filters.blade.php) y aceptan filtros por query string (GET), que se conservan en el export Excel.

| Parametro | Tipo | Biblioteca | Administrar |
| --- | --- | --- | --- |
| `q` | texto | Si | Si |
| `process_key` | catalogo `quality-documents.processes` | Si | Si |
| `document_type` | catalogo `quality-documents.types` | Si | Si |
| `origin` | catalogo `quality-documents.origins` | Si | Si |
| `document_status` | catalogo `quality-documents.document_statuses` | Si | Si |
| `activity_status` | catalogo `quality-documents.activity_statuses` | Si | Si |
| `resource` | `file` / `link` | Si | Si |
| `updated_from` / `updated_to` | fecha `Y-m-d` | Si | Si |
| `area_key` | area de `access.areas` | — | Si |
| `is_active` | `1` / `0` | — (siempre activos) | Si |

- `q` busca en codigo, titulo, descripcion, nombre de archivo original y version (`LIKE %…%`).
- Valores fuera de catalogo, fechas invalidas y query params no escalares se descartan sin romper el listado.
- La biblioteca **no** amplia visibilidad: siempre parte de `active()` + `forArea({module})`. Administrar ve **todas las areas**, incluidos los inactivos.
- El boton de exportar hereda los filtros activos (mismo query string) en ambas pestanas.
- Layout: primera franja con Buscar, (Area), Proceso, Tipo, Recurso, Origen, Actualizado desde/hasta y Filtrar/Limpiar. Segunda franja con `document_status`, `activity_status` y —en Administrar— `is_active`, como **botones tipo pill** (radios dentro del mismo formulario) que se aplican al elegirlos.
- Estilos en `resources/css/areas/calidad/124-calidad-documentos-biblioteca.css` (clases `calidad-documentos-*`), compartidos por Biblioteca y Administrar.

### Acciones icon-only (Administrar)

- Toolbar de la tabla: `.calidad-documentos-toolbar__actions` con **export Excel** (`--ghost`) y, a su derecha, **Nuevo documento** (`--primary` + `<x-lucide-plus>`), ambos con `.req-manage-filters__icon-btn`.
- Acciones de fila dentro de `.calidad-documentos-admin-table__actions`: editar (`<x-lucide-pencil>`), activar/inactivar (`<x-lucide-power-off>` / `<x-lucide-power>` con `--danger` / `--success`) y eliminar (`<x-lucide-trash-2>` + `--danger`), con `.cursos-catalogo-page__icon-btn`. Todas llevan `title` y `aria-label`.

### Formulario alta/edición

- El bloque **Identificación** usa `.doc-form__grid` (además de `form-grid form-grid--two`): 3 campos por fila desde portátil (≥1024 px, `repeat(3, minmax(0, 1fr))`), 2 por fila en tablet (≤1023 px) y 1 por fila en móvil (≤767 px).
- Las reglas viven en `124-calidad-documentos-biblioteca.css`; no modificar `.form-grid--two` global de `base/030-base.css`.

## Rutas

Definidas en [`routes/modules/quality-documents.php`](c:/laragon/www/SJSEGURIDAD/routes/modules/quality-documents.php):

- `GET /quality-documents/{module}/mis-documentos`
- `GET /quality-documents/{module}/mis-documentos/{document}/descargar`
- `GET /quality-documents/{module}/mis-documentos/{document}/abrir`
- `GET /quality-documents/{module}/biblioteca`
- `GET /quality-documents/{module}/biblioteca/exportar`
- `GET /quality-documents/{module}/biblioteca/{document}/descargar`
- `GET /quality-documents/{module}/biblioteca/{document}/abrir`
- `GET /quality-documents/{module}/administrar`
- `GET /quality-documents/{module}/administrar/crear`
- `POST /quality-documents/{module}/administrar`
- `GET /quality-documents/{module}/administrar/{document}/editar`
- `PATCH /quality-documents/{module}/administrar/{document}`
- `PATCH /quality-documents/{module}/administrar/{document}/estado`
- `DELETE /quality-documents/{module}/administrar/{document}`

## Permisos

- `manage.quality.documents` — administracion completa del modulo (asignacion explicita por usuario).

## Tablas

- `quality_documents` (incluye `code`, `process_key`, `document_type`, `origin`, `document_status`, `activity_status`, `storage_type`, `current_version`, `last_updated_at`, `retention_period`, `final_disposition`)
- `quality_document_areas`
- `quality_document_users`

## Catalogos en config

Archivo principal: [`config/quality-documents.php`](c:/laragon/www/SJSEGURIDAD/config/quality-documents.php)

- `processes` — procesos de calidad (gestion gerencial, SST, gestion documental, etc.)
- `types` — tipos de documento (procedimiento, formato, manual, plan, matriz, etc.)
- `origins` — interno / externo
- `document_statuses` — elaboracion / revision / aprobado
- `activity_statuses` — pendiente / en proceso / actualizada
- `storage_types` — digital / impreso / digital e impreso

Visibilidad por area: `access.areas`

## Archivos clave

- Controlador: [`app/Http/Controllers/QualityDocuments/QualityDocumentController.php`](c:/laragon/www/SJSEGURIDAD/app/Http/Controllers/QualityDocuments/QualityDocumentController.php)
- Modelo: [`app/Models/QualityDocument.php`](c:/laragon/www/SJSEGURIDAD/app/Models/QualityDocument.php)
- Requests: `app/Http/Requests/QualityDocuments/`
- Vistas: `resources/views/modules/quality-documents/`
- Trait de pestanas: [`app/Traits/HasQualityDocumentTabs.php`](c:/laragon/www/SJSEGURIDAD/app/Traits/HasQualityDocumentTabs.php)
- Seeder demo: `database/seeders/QualityDocumentDemoSeeder.php` · comando `calidad:seed-demo`
- CSS biblioteca: `resources/css/areas/calidad/124-calidad-documentos-biblioteca.css`

## Pruebas

- [`tests/Feature/QualityDocumentModuleTest.php`](c:/laragon/www/SJSEGURIDAD/tests/Feature/QualityDocumentModuleTest.php)
- [`tests/Feature/QualityDocumentLibraryFiltersTest.php`](c:/laragon/www/SJSEGURIDAD/tests/Feature/QualityDocumentLibraryFiltersTest.php) — filtros de biblioteca + seeder demo

## Datos de prueba (biblioteca Gestión Humana)

Seeder idempotente con 16 documentos de ejemplo asignados al area `gestion_humana` (uno inactivo a proposito):

```bash
php artisan calidad:seed-demo --force
```

- Clase: `Database\Seeders\QualityDocumentDemoSeeder`
- Comando: `App\Console\Commands\SeedQualityDocumentDemoDataCommand` (`calidad:seed-demo`)
- Busca por `code` (`updateOrCreate`), asi que puede ejecutarse varias veces sin duplicar.
- Los documentos son enlaces (`type = link`); la biblioteca los muestra con el boton **Abrir enlace**.
- Textos libres (titulo, descripcion, retencion, disposicion) se guardan en MAYUSCULAS; las claves de catalogo quedan intactas.
- No se registra en `DatabaseSeeder`: se ejecuta a demanda en local/demo.

## Riesgos

- En hosting compartido verificar `upload_max_filesize` y `post_max_size` >= 10M.
- Los archivos se almacenan en `storage/app/private/quality-documents`; al eliminar un documento se borra el archivo fisico.
- Documentos migrados desde `root_process` pueden requerir revision manual si el proceso no tenia equivalente en el nuevo catalogo.

## Carga masiva del listado maestro (FO-GI-01 + FO-GI-02)

Procedimiento **manual por SQL** (phpMyAdmin) para unificar en `quality_documents` el
contenido de los dos listados maestros de Calidad. No hay comando artisan ni importador
web para esto: es un procedimiento de DBA asistido.

- Guia completa: [`docs/README-CARGA-LISTADO-MAESTRO.md`](../README-CARGA-LISTADO-MAESTRO.md)
- Scripts: `docs/01-respaldo.sql` … `docs/10-limpieza-staging.sql` (ejecutar en orden)
- Volumen verificado: 811 filas crudas → **711 documentos únicos**; 11 quedan inactivos.
- Solo se carga texto: `type = 'file'` con `file_path = NULL`, sin adjuntos ni enlaces.
- Homologaciones de catálogo sin crear claves nuevas: `Aprobación`/`Realizado` → `aprobado`,
  `Modificación` → `revision`, `Eliminado` → `aprobado` + `is_active = 0`,
  `Comercial` (FO-GI-02) → proceso `comercial_servicios_conexos`.
- Visibilidad: el área se deriva del proceso (mapa en el README). Tres perfiles de cargo
  sin proceso en el origen quedan sin área.
- `FO-GF-05` se excluye: ya existe con archivo adjunto propio.

**Pendiente de UI asociado:** con `type = 'file'` y sin `file_path`, el botón *Descargar*
de la biblioteca responde 404 (`streamFileDownload` aborta si no hay archivo). Falta
condicionar las acciones de fila a la existencia real de archivo o URL.


## Pendientes (v2)

- Categorias o etiquetas de documentos.
- Notificaciones por correo al publicar.
- Versionado historico de revisiones.

## Referencias

- Guia de usuario: [`docs/user/quality-documents.md`](../user/quality-documents.md)
- Guia documentacion: [`docs/DOCUMENTATION.md`](../DOCUMENTATION.md)
