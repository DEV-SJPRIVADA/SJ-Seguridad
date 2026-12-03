# Plan de orquestación — FEAT-054 (Modo Lite)

## Triaje

**A — Lite**. Un solo vertical slice implementado por el chat maestro (el slice toca 1 módulo + 1 tipo de notificación; sin `config/access.php` ni rutas nuevas).

## Slice único — Digest de vencimientos MT-ST-04

| Paso | Archivo / artefacto |
| --- | --- |
| 1 | `config/notifications.php` (+`gestion_humana`, +`mt_st_04_vencimientos`) |
| 2 | `app/Models/NotificationType.php` (constantes) |
| 3 | `database/migrations/2026_12_03_100000_add_mt_st_04_vencimientos_notification_type.php` |
| 4 | `database/migrations/2026_12_03_100100_create_mt_st_04_vencimientos_digest_snapshots_table.php` |
| 5 | `app/Models/MtSt04VencimientosDigestSnapshot.php` |
| 6 | `app/Services/GestionHumana/MtSt04VencimientosNotificationService.php` |
| 7 | `app/Mail/MtSt04VencimientosDigestMail.php` |
| 8 | `resources/views/emails/gestion_humana/mt-st-04-vencimientos-digest.blade.php` |
| 9 | `app/Console/Commands/SendMtSt04VencimientosDigestCommand.php` |
| 10 | `app/Console/Commands/SyncMtSt04EstadosCommand.php` (`--notify`) |
| 11 | `bootstrap/app.php` (schedule `--notify`) |
| 12 | `tests/Feature/GestionHumana/MtSt04VencimientosNotificationTest.php` + `tests/Feature/NotificationConfigTest.php` |
| 13 | Docs: `docs/modules/mt_st_04.md`, `docs/user/mt_st_04.md`, `docs/modules/notifications-config.md`, `docs/PROCEDURES.md` |

## Fases omitidas (Skip)

| Fase | Motivo |
| --- | --- |
| Analista | Decisiones 1–10 cerradas en el prompt del usuario |
| Arquitecto | Brief corto en maestro; sin esquema ambiguo ni permisos nuevos |
| Revisor (Task) | Checklist en maestro al cierre (no toca `access.php` ni auth) |
| Documentador (Task) | Delta de docs del módulo + notifications-config en el mismo slice |

## Validación

```text
php artisan migrate
php artisan schedule:list
php artisan mt_st_04:send-vencimientos-digest --dry-run
php artisan mt_st_04:send-vencimientos-digest --force --dry-run
php artisan test --compact tests/Feature/GestionHumana/MtSt04VencimientosNotificationTest.php tests/Feature/NotificationConfigTest.php
vendor/bin/pint --dirty --format agent
```
