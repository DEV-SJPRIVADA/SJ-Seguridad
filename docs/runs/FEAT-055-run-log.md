# Run log — FEAT-055 Matrices V1.1

| Campo | Valor |
| --- | --- |
| Feature | FEAT-055 — Matrices V1.1 |
| Brief | [`docs/briefs/FEAT-055.md`](../briefs/FEAT-055.md) |
| Plan | [`docs/briefs/FEAT-055-plan.md`](../briefs/FEAT-055-plan.md) |
| Inicio | 2026-12-03 |
| Carril | Fix/feature directo en un solo corte (sin orquestación) |

## Registro de ejecución

| # | Fecha | Fase | Entregable | Archivos | Estado |
| --- | --- | --- | --- | --- | --- |
| 1 | 2026-12-03 | F0 | Tope 20 columnas con validación | `config/matrices.php`, `MatrixDefinitionService`, `MatrixSubmissionPresenter`, builder | OK |
| 2 | 2026-12-03 | F1 | Nombres únicos, secciones, `default_value`, reglas de tipo, unicidad | `MatrixDefinitionService`, `SaveMatrixRequest`, `matrix-builder.js`, builder | OK |
| 3 | 2026-12-03 | F2 | Lookup Ficha (whitelist, endpoint, formulario) | `MatrixFichaLookupService`, `MatrixSubmissionController`, `matrix-submission-form.js`, form | OK |
| 4 | 2026-12-03 | F3 | Búsqueda en valores y filtros texto/número/fecha | `MatrixSubmissionFilterService`, `MatrixSubmissionPresenter`, `submissions/index` | OK |
| 5 | 2026-12-03 | F4 | Condicionales con descarte de valores ocultos | `MatrixConditionEvaluator`, validador, servicio, form | OK |
| 6 | 2026-12-03 | F5 | Campo tabla + hoja de detalle en export | `MatrixField`, validador, servicio, `MatrixSubmissionsExport`, form, show | OK |
| 7 | 2026-12-03 | F6 | Vista previa del formulario | `MatrixBuilderController::preview`, ruta, form | OK |
| 8 | 2026-12-03 | F7 | Correo al compartir con usuario | `MatrixSharedNotification`, mail view, `MatrixShareController` | OK |
| 9 | 2026-12-03 | Cierre | Docs + tests + build | `docs/modules/matrices.md`, `docs/user/matrices.md` | OK |

## Verificación

- `php artisan test --compact tests/Feature/Matrices tests/Unit/Matrices` → **52 passed (146 assertions)**.
- `vendor/bin/pint --dirty --format agent` → OK.
- `npm run build` → OK.

## Notas

- No se crearon permisos Spatie nuevos; el lookup usa `registerSubmission`.
- No hubo migraciones: todas las reglas nuevas viven en `matrix_fields.rules` (JSON existente) y se activó `matrix_fields.default_value`.
- Pendiente manual del usuario: smoke visual (constructor, vista previa, diligenciamiento con cédula real, export con tabla).
