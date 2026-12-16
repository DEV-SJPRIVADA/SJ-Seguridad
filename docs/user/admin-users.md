# Administracion de usuarios — Guia de usuario

## Objetivo

Permitir a los administradores del sistema crear y mantener cuentas de usuarios internos, asignarles permisos de acceso y controlar su estado (activo/inactivo y cambio de contrasena).

## Alcance

Esta guia aplica al modulo **Administracion de usuarios**, accesible desde el menu de administracion para quienes tienen permiso de gestionar usuarios.

El administrador puede:

- Ver el listado de usuarios y buscar por nombre o correo
- Crear nuevos usuarios
- Editar datos del usuario y sus permisos
- Activar o desactivar cuentas
- Indicar si el usuario debe cambiar la contrasena en el proximo ingreso

Queda fuera de alcance de este modulo la gestion de contenido de otros tableros (requisiciones, suministros, etc.); aqui solo se configura **quien puede acceder** a que funciones.

## Definiciones

| Termino | Significado |
| --- | --- |
| Usuario activo | Puede iniciar sesion en la plataforma. |
| Usuario inactivo | No puede iniciar sesion; la sesion se cierra si se desactiva mientras usa el sistema. |
| Rol | Conjunto base de permisos (por ejemplo super-admin, administrador, usuario). |
| Permiso directo | Permiso adicional asignado a un usuario concreto, mas alla de su rol. |
| Area asignada | Departamento base del usuario (gestion humana, operaciones, comercial, etc.). |
| Cambio obligatorio de contrasena | El usuario debe definir una nueva clave antes de usar el sistema. |
| Permisos en su area | Pedir en el area de Identidad (requisiciones, suministros, solicitudes de compra propias). |
| Funcionalidades transversales | Permisos que aplican en varias areas (gestion de requisiciones GH, suministros Calidad/Compras, administracion). |
| Visualizacion de otras areas | Permite ver tableros de otras areas del negocio segun la matriz configurada. |

## Responsabilidades

| Rol / perfil | Responsabilidad en este modulo |
| --- | --- |
| Super-admin / Administrador con `manage.users` | Crear, editar y desactivar usuarios; asignar permisos y roles. |
| Usuario estandar | No accede a este modulo; solo usa las funciones que le hayan sido asignadas. Su firma manuscrita la sube en **Mi perfil**, no desde aquí. |
| Soporte / capacitacion | Usar esta guia para orientar a administradores en altas y cambios de acceso. |

## Desarrollo

### Acceder al modulo

1. Inicie sesion con una cuenta que tenga permiso de administrar usuarios.
2. En el menu lateral, abra la seccion de **Administracion** o **Usuarios** (segun la navegacion de su instalacion).
3. Se mostrara el listado de usuarios.

### Consultar usuarios

1. En el listado, use el campo de búsqueda y el icono de lupa para filtrar por nombre, cédula o correo; el icono **X** limpia los filtros.
2. Por defecto solo se muestran usuarios **activos**.
3. Marque **Mostrar usuarios inactivos** si necesita ver cuentas deshabilitadas.
4. Seleccione un usuario del listado para ver su resumen y permisos efectivos.
5. **Doble clic** sobre un usuario del listado abre directamente su formulario de edición.

### Crear un usuario

1. En la barra del listado, pulse el icono **+** (Nuevo usuario).
2. En la pestana **Usuario**, complete: nombre, correo, area asignada, rol y contrasena temporal si aplica.
3. Indique si el usuario debe **cambiar la contrasena** en el primer ingreso.
4. En la pestana **Que puede hacer**, asigne permisos en tres bloques:
   - **Solicitar en su area:** pedir personal, insumos o compras en el area de Identidad (no son ficha, archivo ni otros modulos del departamento).
   - **Funcionalidades transversales:** gestion GH, Calidad, autorizacion/bandeja de compras, admin, documentos, etc.
   - **Activa visualizacion de otras areas:** tableros y modulos de cada departamento.
   - Debajo del nombre de cada permiso se muestra una explicacion de que podra hacer el usuario al activarlo. El buscador tambien encuentra permisos por esa explicacion.
5. Revise los avisos de coherencia que muestre el sistema (son recomendaciones, no bloqueos).
6. Guarde el formulario.

### Editar un usuario

1. Seleccione al usuario en el listado.
2. Pulse el icono de lápiz (**Editar usuario**) junto a Nuevo, o haga **doble clic** sobre el usuario en el listado.
3. Modifique datos personales, área, rol o estado activo según necesite.
4. Ajuste permisos en la pestaña **Qué puede hacer**. Cada permiso muestra debajo la explicacion de lo que permite hacer al activarlo.
5. Guarde los cambios.

### Desactivar un usuario

1. Edite el usuario.
2. Desmarque o cambie el estado a **inactivo**.
3. Guarde. El usuario no podra volver a iniciar sesion.

### Buenas practicas

- Asigne solo los permisos necesarios para el puesto.
- Use contrasenas temporales y exija cambio en el primer ingreso para cuentas nuevas.
- Desactive cuentas de personal que ya no pertenezca a la organizacion.
- Ante dudas sobre un permiso transversal, consulte con el responsable del area (GH, Compras, Calidad, etc.).
- **Evite duplicar tableros:** los permisos transversales (gestion GH, autorizacion director, bandeja Compras) muestran el menu en su **hogar canonico** — Gestion humana o Compras — sin necesidad de marcar Requisiciones/Suministros en todas las areas.

## Control de cambios

| Version | Fecha | Autor | Descripcion del cambio |
| --- | --- | --- | --- |
| 1.10 | 2026-12-16 | Agent | En el listado, **doble clic** sobre un usuario abre su formulario de edición (el clic simple sigue mostrando el resumen). |
| 1.9 | 2026-11-13 | Agent | Cada usuario sube su firma manuscrita en Mi perfil; Admin no la carga por él. |
| 1.8 | 2026-11-06 | Agent | Acceso y permisos: cada permiso muestra debajo una explicacion de lo que permite hacer; el buscador tambien filtra por esa explicacion. |
| 1.7 | 2026-10-08 | Agent | Editar usuario: acciones Volver/Guardar/Cancelar/Sedes/Copiar acceso como iconos. |
| 1.6 | 2026-10-08 | Agent | KPIs (total/activos/bloqueados) encima de Lista de usuarios; sin cabecera soft. |
| 1.5 | 2026-10-08 | Agent | Listado: Buscar y Limpiar filtros como iconos (lupa / X). |
| 1.4 | 2026-10-08 | Agent | Listado: icono Editar usuario junto a Nuevo (requiere selección). |
| 1.0 | 2026-07-22 | Alineacion documental | Version inicial — guia de usuario Admin Users |
| 1.1 | 2026-07-22 | Alineacion documental | Sincronizada con matriz DOCUMENTATION.md |
| 1.3 | 2026-08-19 | Alineacion documental | Bloque **Solicitar en su area**; crear/mis compras no se marcan en transversal |
| 1.2 | 2026-08-03 | Navegacion canonica | Hogares canonicos del sidebar; guia para no duplicar tableros |
