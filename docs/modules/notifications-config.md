# Modulo — Configuracion de notificaciones (admin)

## Objetivo

Centralizar correos destinatarios y asignacion por **tipo de aviso** del sistema (FEAT-013). Comercial FEAT-015 agrega un tipo configurable.

## Acceso

- Ruta: `GET /admin/notificaciones` (`admin.notifications.index`)
- Permiso: `manage.notifications`
- Controlador: `App\Http\Controllers\Admin\NotificationConfigController`
- Servicio: `App\Services\Notifications\NotificationConfigService`

## Interfaz (v2 UX)

Pantalla unica con Alpine.js (`resources/views/admin/notifications/index.blade.php`):

1. **Resumen (KPIs):** modulos, avisos, configurados, sin destinatarios.
2. **Correo de respaldo:** visible en cabecera (`config('notifications.fallback_recipient')`); se usa cuando un aviso no tiene correos activos.
3. **Busqueda y filtro:** texto libre (aviso/modulo) + estado (todos / con destinatarios / sin destinatarios).
4. **Grid de modulos:** tarjetas por area de negocio; badge indica avisos sin correo.
5. **Vista detalle (maestro-detalle):** lista lateral de avisos del modulo + panel de destinatarios del aviso seleccionado.
6. **Chips destinatarios:** cada correo asignado con boton × para quitar (confirmacion).
7. **Agregar correo:** un formulario por aviso; datalist con correos ya usados en otros avisos.

Tras agregar o quitar un correo, el redirect conserva contexto (`?module=&type=#notification-type-{id}`).

## Tipos configurables en admin (`config/notifications.php`)

| Modulo | Slug | Uso |
| --- | --- | --- |
| `requisitions` | `new_requisition` | Nueva requisicion de personal |
| `requisitions` | `requisition_additional` | Destinatarios adicionales (alta normal + cambio de estado en Gestion); no se envia si tipo de cliente es Administrativos |
| `comercial` | `documentation_expiring` | Digest diario documentacion comercial por vencer o vencida (checklist) |
| `calidad` | `mt_gi_11_solicitud_creada` | Correos de Calidad avisados al registrar una solicitud de estandarización MT-GI-11 (cualquier tipo de solicitud) |
| `gestion_humana` | `mt_st_04_vencimientos` | Digest de exámenes psicofísicos/psicosensométricos VENCERA o VENCIDO de MT-ST-04; se envía solo cuando cambia el listado |

Resolucion de destinatarios: `NotificationConfigService::recipientEmails($module, $slug)`. Sin correos activos asignados → fallback `config('notifications.fallback_recipient')`.

## Calidad — solicitudes MT-GI-11

- Alta: `MtGi11Service::create()` → `MtGi11NotificationService::notifySolicitudCreada()` → `MtGi11SolicitudCreadaMail` a los correos del aviso `calidad` / `mt_gi_11_solicitud_creada`.
- Cambio de estado: `MtGi11Service::update()` → `MtGi11NotificationService::notifyEstadoCambiado()` → `MtGi11EstadoCambiadoMail` al solicitante (`created_by`).
- Ambos Mailable son `ShouldQueue`; los fallos se registran en el log y no bloquean el guardado.

Ver [`matrices-mt-gi-11.md`](matrices-mt-gi-11.md).

## Rutas de mutacion

| Metodo | Ruta | Nombre |
| --- | --- | --- |
| POST | `/admin/notificaciones/tipos/{notification_type}/correos` | `admin.notifications.types.emails.attach` |
| DELETE | `/admin/notificaciones/tipos/{notification_type}/correos/{notification_email}` | `admin.notifications.types.emails.detach` |

Solo tipos listados en `config/notifications.php` → clave `admin_configurable`.

## Comercial — documentacion

- Job: `php artisan comercial:send-documentation-notification-digest` (programado 06:00 `America/Bogota`).
- Reglas alineadas a checklist: `CommercialClient::scopeDocumentationExpiring` / `scopeDocumentationExpired`.
- Dedupe: tabla `commercial_client_documentation_notification_logs`.

Ver [`matriz-clientes.md`](matriz-clientes.md).

## Gestión Humana — MT-ST-04

- Comando: `php artisan mt_st_04:send-vencimientos-digest {--date=} {--dry-run} {--force}` (manual) y `mt_st_04:sync-estados --notify` (schedule 06:25 `America/Bogota`).
- Envío **condicionado por hash**: `MtSt04VencimientosNotificationService::snapshotHash()` compara el conjunto de alertas contra el último snapshot de `mt_st_04_vencimientos_digest_snapshots`; sin cambios no se envía correo.
- Los destinatarios de este aviso **no** alteran el hash: cambiar correos no dispara envío.
- Correo: `MtSt04VencimientosDigestMail` (síncrono, sin adjuntos; tope 200 empleados en el cuerpo).

Ver [`mt_st_04.md`](mt_st_04.md#digest-de-vencimientos-feat-054).

## Control de cambios

| Fecha | Cambio |
| --- | --- |
| 2026-08-03 | Rediseño UX: KPIs, grid modulos, maestro-detalle, chips, busqueda/filtros y redirect con contexto. |
| 2026-11-30 | Nuevo modulo configurable **Calidad** con el aviso `mt_gi_11_solicitud_creada` (alta de solicitudes de estandarización MT-GI-11). |
| 2026-12-03 | Nuevo modulo configurable **Gestión Humana** con el aviso `mt_st_04_vencimientos` (digest MT-ST-04 de exámenes por vencer/vencidos). |
