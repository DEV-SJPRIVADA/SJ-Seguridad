# Modulo Admin Users

## Objetivo

Gestionar usuarios internos del sistema, incluyendo rol principal, permisos directos, estado activo y cambio obligatorio de contrasena.

## Alcance actual

- Panel lateral con listado paginado y busqueda de usuarios; al seleccionar, se restaura el scroll del listado (misma posicion visual). Toolbar: iconos **Editar** (lápiz) y **Nuevo** (+) junto al filtro de inactivos
- Por defecto el listado muestra solo usuarios activos; checkbox **Mostrar usuarios inactivos** amplia la lista
- Resumen del usuario seleccionado: ficha operativa, notas de acceso efectivo por rol y lista plana de permisos directos asignados
- Formulario en pestanas: **Identidad**, **Acceso y permisos**, **Seguridad** (edicion)
- **Crear usuario:** selector opcional **Copiar acceso de otro usuario** (precarga rol, permisos directos, area base y sede)
- **Editar usuario:** accion **Aplicar acceso de otro usuario** con confirmacion (reemplaza rol y permisos directos del destino)
- **Acceso y permisos:** layout maestro–detalle — sidebar con **Solicitar en su area**, **Transversal** y cada area del negocio; panel derecho con subgrupos y toggles de la seleccion
- La estructura logica sigue en tres bloques (`assigned_area`, `global_groups`, `other_areas`); la UI los navega por area via `sections.navigation`
- Avisos de coherencia al guardar (soft warnings)
- La **firma manuscrita** no se carga aquí: cada usuario la sube en **Mi perfil**. Ver [`user-signatures.md`](user-signatures.md)

## Rutas

- `GET /admin/users`
- `GET /admin/users/create` (query opcional: `copy_from`, `include_area`, `include_sede`, `tab=capabilities`)
- `POST /admin/users`
- `GET /admin/users/{user}/edit`
- `PUT/PATCH /admin/users/{user}`
- `POST /admin/users/{user}/apply-access`

## Configuracion UI

`config/access.php` → `admin_ui`:

- `sections` — titulos de los tres bloques
- `assigned_area_permissions`
- `global_groups` (incluye `supplies_calidad`, `supplies_compras`, `supplies_seguimiento` y `nomina`)
- `other_areas` (con `subgroups` por area)

Cada permiso del formulario lleva una explicacion visible debajo del titulo:

- `config/access.php` → `permission_help` (mapa `permiso => texto`).
- `view.board.{area}.{tablero}`, `view.area.{area}` y `manage.area.{area}` se explican automaticamente en `UserPermissionFormBuilder::helpFor()` usando las etiquetas de `areas` y `boards`.
- El buscador de permisos incluye titulo, identificador tecnico y explicacion (`data-search` en `switch-item.blade.php`).

## Servicios

- `UserPermissionFormBuilder` — estructura del formulario (`sections` + `sections.navigation` para sidebar)
- `UserPermissionValidator` — avisos de coherencia (GH, Compras, Calidad, Operaciones, Comercial)
- `UserAccessSummary` — notas de acceso efectivo en el listado
- `UserAccessProfileService` — extraccion y aplicacion de perfil de acceso entre usuarios
- `NavigationResolver` + `SidebarVisibilityService` — sidebar de la app con hogares canonicos (sin preview en Admin)

## Reglas de negocio

- `manage.requisitions` oculto en Admin (legacy migrado a `requisitions.tab.gestion`)
- Tablero `view.board.gestion_humana.suministros` migrado a `view.board.compras.suministros`
- Suministros: aprobacion = Calidad; catalogo = Compras
- **Hogares canonicos:** no asigne `view.board.{area}.requisiciones` en multiples areas a roles transversales; use funcionalidades transversales + hogar GH/Compras (ver `docs/ACCESS_CONTROL.md`)
- Solo `super-admin` puede copiar acceso desde o hacia usuarios con rol `super-admin`
- La copia replica rol + permisos directos; no modifica nombre, correo, cedula ni contrasena
- Evento de auditoria `access_copied` en cambios por **Aplicar acceso**

## Control de cambios

| Version | Fecha | Descripcion |
| --- | --- | --- |
| 1.9 | 2026-12-16 | Listado: **doble clic** en un usuario abre su edición (`data-edit-url` + `edit/{id}`); el clic simple conserva la selección del resumen |
| 1.8 | 2026-12-16 | Grupo transversal **Simulador Nómina** (`nomina.view`, `nomina.validar`, `nomina.parametros.edit`, `nomina.exportar`, `nomina.liquidar`) con explicación visible |
| 1.7 | 2026-11-13 | Firma manuscrita: fuera de Admin; el usuario la carga en Mi perfil ([`user-signatures.md`](user-signatures.md)) |
| 1.6 | 2026-11-09 | Grupo transversal **Suministros — Seguimiento** (`supply.tab.seguimiento`) |
| 1.5 | 2026-11-06 | Permisos: explicacion visible debajo de cada permiso (`access.permission_help` + generacion automatica para tableros y areas); buscador incluye la explicacion |
| 1.4 | 2026-08-20 | Lista de usuarios: scroll al ítem activo tras seleccionar |
| 1.3 | 2026-08-19 | Admin: bloque **Solicitar en su area**; crear/mis compras solo ahi, no en transversal |
| 1.2 | 2026-08-12 | Copiar acceso al crear usuario y aplicar acceso desde edicion |
| 1.1 | 2026-08-03 | Hogares canonicos del sidebar (`SidebarVisibilityService`); avisos en validador de permisos |

## Referencias

- Guia de usuario: [`docs/user/admin-users.md`](../user/admin-users.md)
- Guia documentacion: [`docs/DOCUMENTATION.md`](../DOCUMENTATION.md)
- Gestión/Parametros de requisiciones se asignan en transversales; tablero GH en **Activa visualizacion de otras areas → Gestion humana**
