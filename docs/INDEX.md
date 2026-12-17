# Documentacion Viva

Este directorio concentra el contexto necesario para que cualquier desarrollador o IA entienda el proyecto sin depender del historial del chat.

**Guia de las tres capas (IA, desarrollador, usuario):** [`DOCUMENTATION.md`](c:/laragon/www/SJSEGURIDAD/docs/DOCUMENTATION.md)

## Orden recomendado de lectura

1. [`DOCUMENTATION.md`](c:/laragon/www/SJSEGURIDAD/docs/DOCUMENTATION.md) — como esta organizada la documentacion
2. [`PROJECT_CONTEXT.md`](c:/laragon/www/SJSEGURIDAD/docs/PROJECT_CONTEXT.md)
3. [`AGENT_WORKFLOW.md`](c:/laragon/www/SJSEGURIDAD/docs/AGENT_WORKFLOW.md) — workflow multi-agente e IAs
4. [`ARCHITECTURE.md`](c:/laragon/www/SJSEGURIDAD/docs/ARCHITECTURE.md)
5. [`ACCESS_CONTROL.md`](c:/laragon/www/SJSEGURIDAD/docs/ACCESS_CONTROL.md)
6. [`LOCAL_SETUP.md`](c:/laragon/www/SJSEGURIDAD/docs/LOCAL_SETUP.md)
7. [`PROCEDURES.md`](c:/laragon/www/SJSEGURIDAD/docs/PROCEDURES.md)
8. Modulos tecnicos en [`docs/modules`](c:/laragon/www/SJSEGURIDAD/docs/modules)
9. Guias de usuario en [`docs/user`](c:/laragon/www/SJSEGURIDAD/docs/user)

## Workflow multi-agente

- Flujo y roles: [`AGENT_WORKFLOW.md`](c:/laragon/www/SJSEGURIDAD/docs/AGENT_WORKFLOW.md)
- Tablero de tareas: [`TASKS.md`](c:/laragon/www/SJSEGURIDAD/docs/TASKS.md)
- Prompts: [`docs/agents/prompts/`](c:/laragon/www/SJSEGURIDAD/docs/agents/prompts/)
- Plantillas: [`docs/templates/`](c:/laragon/www/SJSEGURIDAD/docs/templates/)
- Feature briefs: [`docs/briefs/`](c:/laragon/www/SJSEGURIDAD/docs/briefs/)
- Review reports: [`docs/reviews/`](c:/laragon/www/SJSEGURIDAD/docs/reviews/)
- Run logs (trazabilidad por agente): [`docs/runs/`](c:/laragon/www/SJSEGURIDAD/docs/runs/)
- Pruebas UI post-implementacion: **manuales del usuario** (tests automaticos + build los ejecuta el agente) — [`.cursor/rules/manual-ui-verification.mdc`](../.cursor/rules/manual-ui-verification.mdc)

## Documentacion de usuario

Guias operativas en [`docs/user/`](c:/laragon/www/SJSEGURIDAD/docs/user/). Matriz completa en [`DOCUMENTATION.md`](c:/laragon/www/SJSEGURIDAD/docs/DOCUMENTATION.md).

| Modulo | Doc tecnica | Doc usuario |
| --- | --- | --- |
| Admin usuarios | [`modules/admin-users.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/admin-users.md) | [`user/admin-users.md`](c:/laragon/www/SJSEGURIDAD/docs/user/admin-users.md) |
| Firmas manuscritas | [`modules/user-signatures.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/user-signatures.md) | [`user/user-signatures.md`](c:/laragon/www/SJSEGURIDAD/docs/user/user-signatures.md) |
| Notificaciones (admin) | [`modules/notifications-config.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/notifications-config.md) | [`user/notifications-config.md`](c:/laragon/www/SJSEGURIDAD/docs/user/notifications-config.md) |
| Requisiciones | [`modules/requisitions.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/requisitions.md) | [`user/requisitions.md`](c:/laragon/www/SJSEGURIDAD/docs/user/requisitions.md) |
| Ficha empleados | [`modules/ficha-empleados.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/ficha-empleados.md) | [`user/ficha-empleados.md`](c:/laragon/www/SJSEGURIDAD/docs/user/ficha-empleados.md) |
| Dashboard área GH | [`modules/gestion-humana-dashboard.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/gestion-humana-dashboard.md) | [`user/gestion-humana-dashboard.md`](c:/laragon/www/SJSEGURIDAD/docs/user/gestion-humana-dashboard.md) |
| Desvinculaciones | [`modules/desvinculaciones.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/desvinculaciones.md) | [`user/desvinculaciones.md`](c:/laragon/www/SJSEGURIDAD/docs/user/desvinculaciones.md) |
| MT-GH-04 Novedades | [`modules/reportes-novedades.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/reportes-novedades.md) | [`user/reportes-novedades.md`](c:/laragon/www/SJSEGURIDAD/docs/user/reportes-novedades.md) |
| Cursos | [`modules/cursos.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/cursos.md) | [`user/cursos.md`](c:/laragon/www/SJSEGURIDAD/docs/user/cursos.md) |
| Formación | [`modules/formacion.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/formacion.md) | [`user/formacion.md`](c:/laragon/www/SJSEGURIDAD/docs/user/formacion.md) |
| Selección | [`modules/seleccion.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/seleccion.md) | [`user/seleccion.md`](c:/laragon/www/SJSEGURIDAD/docs/user/seleccion.md) |
| Cliente interno | [`modules/cliente-interno.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/cliente-interno.md) | [`user/cliente-interno.md`](c:/laragon/www/SJSEGURIDAD/docs/user/cliente-interno.md) |
| Acreditaciones | [`modules/acreditaciones.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/acreditaciones.md) | [`user/acreditaciones.md`](c:/laragon/www/SJSEGURIDAD/docs/user/acreditaciones.md) |
| MT-ST-04 | [`modules/mt_st_04.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/mt_st_04.md) | [`user/mt_st_04.md`](c:/laragon/www/SJSEGURIDAD/docs/user/mt_st_04.md) |
| Plantillas Word | [`modules/plantillas-word.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/plantillas-word.md) | [`user/plantillas-word.md`](c:/laragon/www/SJSEGURIDAD/docs/user/plantillas-word.md) |
| Cartas Notificación | [`modules/cartas-notificacion.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/cartas-notificacion.md) | [`user/cartas-notificacion.md`](c:/laragon/www/SJSEGURIDAD/docs/user/cartas-notificacion.md) |
| Inasistencias | [`modules/inasistencias.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/inasistencias.md) | [`user/inasistencias.md`](c:/laragon/www/SJSEGURIDAD/docs/user/inasistencias.md) |
| Suministros | [`modules/suministros.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/suministros.md) | [`user/suministros.md`](c:/laragon/www/SJSEGURIDAD/docs/user/suministros.md) |
| Solicitudes de compra | [`modules/purchase-requests.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/purchase-requests.md) | [`user/purchase-requests.md`](c:/laragon/www/SJSEGURIDAD/docs/user/purchase-requests.md) |
| Solicitudes de desarrollo | [`modules/development-requests.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/development-requests.md) | [`user/development-requests.md`](c:/laragon/www/SJSEGURIDAD/docs/user/development-requests.md) |
| Documentos calidad | [`modules/quality-documents.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/quality-documents.md) | [`user/quality-documents.md`](c:/laragon/www/SJSEGURIDAD/docs/user/quality-documents.md) |
| Servicio al cliente | [`modules/servicio-cliente.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/servicio-cliente.md) | [`user/servicio-cliente.md`](c:/laragon/www/SJSEGURIDAD/docs/user/servicio-cliente.md) |
| Planeación estratégica | [`modules/planeacion-estrategica.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/planeacion-estrategica.md) | [`user/planeacion-estrategica.md`](c:/laragon/www/SJSEGURIDAD/docs/user/planeacion-estrategica.md) |
| Indicadores | [`modules/indicadores.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/indicadores.md) | [`user/indicadores.md`](c:/laragon/www/SJSEGURIDAD/docs/user/indicadores.md) |
| Audit log | [`modules/audit-log.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/audit-log.md) | [`user/audit-log.md`](c:/laragon/www/SJSEGURIDAD/docs/user/audit-log.md) |
| Integraciones (LegalSuite) | [`modules/integraciones.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/integraciones.md) | [`user/integraciones.md`](c:/laragon/www/SJSEGURIDAD/docs/user/integraciones.md) |
| Matriz comercial | [`modules/matriz-clientes.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/matriz-clientes.md) | [`user/matriz-clientes.md`](c:/laragon/www/SJSEGURIDAD/docs/user/matriz-clientes.md) |
| Matrices dinámicas | [`modules/matrices.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/matrices.md) | [`user/matrices.md`](c:/laragon/www/SJSEGURIDAD/docs/user/matrices.md) |
| MT-GI-11 Matrices (Calidad) | [`modules/matrices-mt-gi-11.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/matrices-mt-gi-11.md) | [`user/matrices-mt-gi-11.md`](c:/laragon/www/SJSEGURIDAD/docs/user/matrices-mt-gi-11.md) |
| Nómina (validación de costos) | [`modules/nomina.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/nomina.md) | [`user/nomina.md`](c:/laragon/www/SJSEGURIDAD/docs/user/nomina.md) |
| Branding | [`modules/branding.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/branding.md) | — |

## Informes

Serie mensual en [`docs/informes/`](c:/laragon/www/SJSEGURIDAD/docs/informes/).

| Periodo | Informe tecnico | Informe gerencial |
| --- | --- | --- |
| Diciembre 2026 (corte 16-dic) | — | [`informe-gerencial-2026-12.md`](c:/laragon/www/SJSEGURIDAD/docs/informes/informe-gerencial-2026-12.md) · [`DOCX`](c:/laragon/www/SJSEGURIDAD/docs/informes/informe-gerencial-master360-2026-12.docx) · [`PPTX`](c:/laragon/www/SJSEGURIDAD/docs/informes/presentacion-gerencial-master360-2026-12.pptx) |
| Octubre 2026 | [`informe-tecnico-2026-10.md`](c:/laragon/www/SJSEGURIDAD/docs/informes/informe-tecnico-2026-10.md) · [`DOCX`](c:/laragon/www/SJSEGURIDAD/docs/informes/informe-tecnico-statflow-2026-10.docx) | [`informe-gerencial-2026-10.md`](c:/laragon/www/SJSEGURIDAD/docs/informes/informe-gerencial-2026-10.md) · [`DOCX`](c:/laragon/www/SJSEGURIDAD/docs/informes/informe-gerencial-statflow-2026-10.docx) |
| Noviembre 2026 | — | [`informe-gerencial-2026-11.md`](c:/laragon/www/SJSEGURIDAD/docs/informes/informe-gerencial-2026-11.md) · [`DOCX`](c:/laragon/www/SJSEGURIDAD/docs/informes/informe-gerencial-statflow-2026-11.docx) |
| Cierre área GH (nov 2026) | [`cierre-observaciones-gestion-humana-2026-11-04.md`](c:/laragon/www/SJSEGURIDAD/docs/informes/cierre-observaciones-gestion-humana-2026-11-04.md) | [`cierre-operativo-gestion-humana-2026-11-04.md`](c:/laragon/www/SJSEGURIDAD/docs/informes/cierre-operativo-gestion-humana-2026-11-04.md) |
| Entrega formal GH para Calidad (nov 2026) | [`informe-implementacion-gestion-humana-2026-11-10.md`](c:/laragon/www/SJSEGURIDAD/docs/informes/informe-implementacion-gestion-humana-2026-11-10.md) | — |
| Septiembre 2026 | — | [`informe-gerencial-statflow-2026-09.docx`](c:/laragon/www/SJSEGURIDAD/docs/informes/informe-gerencial-statflow-2026-09.docx) |

El informe tecnico incluye el conteo de lineas de codigo por area y estado, el detalle de Gestion Humana, la deuda tecnica y las recomendaciones priorizadas. El gerencial resume cifras clave, avance por area, valor de negocio y decisiones requeridas.

### Informe de reconstruccion y presupuesto (nov 2026)

Analisis del costo de construir la plataforma desde cero sin inteligencia artificial (ni en el proceso ni en el producto), con mercado colombiano: [`INFORME_TECNICO_PRESUPUESTO_SJ_STATFLOW_2026.md`](c:/laragon/www/SJSEGURIDAD/docs/INFORME_TECNICO_PRESUPUESTO_SJ_STATFLOW_2026.md) y libro editable [`PRESUPUESTO_SJ_STATFLOW_2026.xlsx`](c:/laragon/www/SJSEGURIDAD/docs/PRESUPUESTO_SJ_STATFLOW_2026.xlsx). Escenario base: 202 persona-mes, 18 meses, $ 4.616.933.750 COP sin IVA.

## Modulos documentados

- [`modules/admin-users.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/admin-users.md)
- [`modules/user-signatures.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/user-signatures.md)
- [`modules/notifications-config.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/notifications-config.md)
- [`modules/branding.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/branding.md)
- [`modules/requisitions.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/requisitions.md)
- [`modules/ficha-empleados.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/ficha-empleados.md)
- [`modules/gestion-humana-dashboard.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/gestion-humana-dashboard.md)
- [`modules/desvinculaciones.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/desvinculaciones.md)
- [`modules/reportes-novedades.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/reportes-novedades.md)
- [`modules/cursos.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/cursos.md)
- [`modules/formacion.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/formacion.md)
- [`modules/seleccion.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/seleccion.md)
- [`modules/cliente-interno.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/cliente-interno.md)
- [`modules/acreditaciones.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/acreditaciones.md)
- [`modules/mt_st_04.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/mt_st_04.md)
- [`modules/plantillas-word.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/plantillas-word.md)
- [`modules/cartas-notificacion.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/cartas-notificacion.md)
- [`modules/inasistencias.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/inasistencias.md)
- [`modules/purchase-requests.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/purchase-requests.md)
- [`modules/development-requests.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/development-requests.md)
- [`modules/suministros.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/suministros.md)
- [`modules/quality-documents.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/quality-documents.md)
- [`modules/servicio-cliente.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/servicio-cliente.md)
- [`modules/planeacion-estrategica.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/planeacion-estrategica.md)
- [`modules/indicadores.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/indicadores.md)
- [`modules/audit-log.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/audit-log.md)
- [`modules/integraciones.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/integraciones.md)
- [`modules/matriz-clientes.md`](c:/laragon/www/SJSEGURIDAD/docs/modules/matriz-clientes.md)

## Objetivo de esta documentacion

- Explicar la intencion del sistema
- Describir la arquitectura actual
- Registrar reglas de seguridad y acceso
- Estandarizar la forma de hacer cambios
- Permitir que una IA retome el proyecto con contexto suficiente

## Stack documentado

- `Laravel 13` + `PHP 8.3` (minimo requerido)
- Desarrollo local: `Laragon 8.6+`, `MySQL 8`, `Node.js` + Vite, `Alpine.js` (layout) + JS vanilla por modulo
- Captura de Indicadores: Controllers + Blade + Vite `resources/js/indicadores-capture.js` (ApexCharts; stub deprecado en `public/js/indicadores-capture.js`; sin Livewire)
- Graficos (estandar): **ApexCharts** via npm/Vite (`resources/js/charts/apex-defaults.js`); dashboards Comercial/GH y captura Operaciones. Sin Chart.js ni ECharts
- Correo local: Laragon Mailpit (`smtp` `127.0.0.1:1025`); ver [`LOCAL_SETUP.md`](c:/laragon/www/SJSEGURIDAD/docs/LOCAL_SETUP.md)

## Regla de mantenimiento

Cada vez que se modifique el proyecto, se debe actualizar al menos uno de estos elementos si aplica:

- Contexto del proyecto (`PROJECT_CONTEXT.md`)
- Arquitectura u ownership (`ARCHITECTURE.md`)
- Procedimientos (`PROCEDURES.md`)
- Documentacion del modulo impactado (`docs/modules/` y `docs/user/` si hay cambio visible)
- Indice y guia maestra (`INDEX.md`, `DOCUMENTATION.md`)

Si un cambio afecta autenticacion, permisos, usuarios, base de datos, despliegue o navegacion, la actualizacion documental es obligatoria.

En features gestionadas por multi-agente, el **Documentador** cierra ambas capas de modulo; ver [`DOCUMENTATION.md`](c:/laragon/www/SJSEGURIDAD/docs/DOCUMENTATION.md).
