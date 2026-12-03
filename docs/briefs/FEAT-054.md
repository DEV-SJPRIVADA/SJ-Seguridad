# Feature Brief — FEAT-054

> Brief corto (Modo Lite) del chat maestro AgentSj. Decisiones cerradas por el usuario en el prompt de la feature (2026-12-03).

## Identificacion

| Campo | Valor |
| --- | --- |
| ID | FEAT-054 |
| Modulo / area | Gestión humana — MT-ST-04 (`mt_st_04`) + Configuración de notificaciones |
| Titulo | Digest MT-ST-04 de exámenes VENCERA/VENCIDO, enviado solo cuando cambia el listado |
| Triaje | **A — Lite** (extensión de módulo existente, decisiones cerradas, 1 slice) |
| Solicitante | Usuario / chat AgentSj 2026-12-03 |
| Run log | [`docs/runs/FEAT-054-run-log.md`](../runs/FEAT-054-run-log.md) |

## Objetivo

Tras el recálculo diario de estados de MT-ST-04, enviar por correo una tabla de empleados con exámenes psicofísico/psicosensométrico en estado `VENCERA` o `VENCIDO`. El correo solo sale cuando el conjunto de alertas cambia (hash normalizado vs. último snapshot guardado). Sin pantalla, sin endpoint, sin Excel.

## Decisiones de negocio (cerradas por el usuario — no reabrir)

| # | Tema | Decisión |
| --- | --- | --- |
| 1 | Canal | Solo correo; tabla en el cuerpo. Sin UI de listado |
| 2 | Fila | Una fila por empleado; ambos exámenes en dos columnas |
| 3 | Idempotencia | Enviar solo si cambia el hash del conjunto de alertas |
| 4 | Adjuntos | Ninguno (sin Excel) |
| 5 | Universo | Solo Ficha con `employment_status = activo`; excluye desvinculados y sin Ficha |
| 6 | Requisito | `requires_psicofisicos` true o null; excluye false |
| 7 | Estados | Incluye `VENCERA` y `VENCIDO`; excluye `NO APLICA`, `VIGENTE`, null |
| 8 | Disparo | `mt_st_04:sync-estados --notify` (schedule 06:25 Bogotá) + comando manual `mt_st_04:send-vencimientos-digest {--date=} {--dry-run} {--force}` |
| 9 | Destinatarios | Tipo configurable `gestion_humana` / `mt_st_04_vencimientos`; permiso existente `manage.notifications`; fallback configurado |
| 10 | Auditoría | `notification` / `send_vencimientos_digest` (+ `_failed`) con conteos y motivo, sin PII |

## Regla de cambio (hash)

- Normalizar pares ordenados: `document_number`, `exam_kind` (`psicofisico`|`psicosensometrico`), `estado`, `fecha_vencimiento` (`Y-m-d`).
- Ordenar por `document_number` y `exam_kind`; serializar JSON; `hash('sha256', ...)`.
- Excluye del hash: días, nombre, cargo, ciudad, apto, arma.
- Comparar contra el snapshot más reciente (`order by id desc`).
- Disparan: primera corrida con alertas, alerta nueva, `VENCERA`→`VENCIDO`, cambio de fecha de vencimiento, salida de una alerta si quedan otras.
- No disparan: cambio solo de días, cambio de nombre/cargo/ciudad, cambio de destinatarios.
- Lista vacía: no envía; si el hash cambió guarda snapshot `sent=false`, `reason=empty`.
- `--force`: reenvía aunque el hash no cambie, solo si hay alertas.

## Alcance técnico (1 vertical slice)

1. `config/notifications.php` + `NotificationType` constants.
2. Migración `insertOrIgnore` del tipo `gestion_humana` / `mt_st_04_vencimientos`.
3. Migración `mt_st_04_vencimientos_digest_snapshots` + modelo.
4. `MtSt04VencimientosNotificationService` (collect/group/hash/last/send).
5. `MtSt04VencimientosDigestMail` + vista Markdown.
6. `SendMtSt04VencimientosDigestCommand`.
7. `SyncMtSt04EstadosCommand --notify`.
8. `bootstrap/app.php` schedule `--notify`.
9. Tests Feature + ampliación de `NotificationConfigTest`.
10. Docs: módulo, usuario, notifications-config, PROCEDURES.

## Fuera de alcance

- Permisos nuevos (`config/access.php` intacto).
- Cambios en `MtSt04EstadoCalculator`.
- Pestaña, pantalla, endpoint o tabla de listado.
- Adjuntos Excel, `ShouldQueue`, cola.
- Smoke visual (lo hace el usuario).

## Riesgos

| Riesgo | Mitigación |
| --- | --- |
| Fila sin Ficha entra al correo | `leftJoin` + exigir `ficha.id` no nulo y `employment_status = activo` |
| `requires_psicofisicos` default true en BD | Se acepta true y null; solo excluye false explícito |
| Correo gigante con muchos empleados | Tope 200 empleados en cuerpo + nota con total y `truncated` |
| Envío fallido pierde la alerta | No se guarda snapshot si falla el correo; se audita `_failed` |
| Estados desactualizados | `--notify` corre después de `syncAll()`; nunca antes |
