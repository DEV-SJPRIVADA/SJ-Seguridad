# Tablero de tareas — SJ Seguridad

Tablero vivo para el **AgentSj**. Convencion de IDs: `FEAT-001`, `FEAT-002`, …

Workflow: [`docs/AGENT_WORKFLOW.md`](AGENT_WORKFLOW.md)

---

## Estado por área (operativo)

| Área | Estado | Referencia |
| --- | --- | --- |
| **Gestión Humana** | 🟢 Operativo (observaciones cerradas) | [`cierre-operativo`](informes/cierre-operativo-gestion-humana-2026-11-04.md) · [`cierre-observaciones`](informes/cierre-observaciones-gestion-humana-2026-11-04.md) |
| Compras | 🟡 En evolución | FEAT-047 en progreso; ver informe octubre |
| Comercial | 🟡 Operativo con pendientes | FEAT-014–016 en progreso |
| Resto de áreas | 🟢 Operativo | [`informe-gerencial-2026-10.md`](informes/informe-gerencial-2026-10.md) |

---

## En progreso

| ID | Feature | Modo | Fase actual | AgentSj chat | Rama | Brief | Run log | shared-files |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| FEAT-056 | Nómina: motor de cálculo (turnos, festivos, extras, novedades, TVF) + import/export | consulta directa (sin orquestar) | Implementado — smoke UI del usuario (grilla de turnos con borrado múltiple, series de turnos reutilizables, tipos de novedad editables, IBC sin TVF, pantallas operativas rediseñadas) | — | — | — (doc técnica: [`docs/modules/nomina.md`](modules/nomina.md)) | — | Si (`config/access.php`, `config/audit.php`, `routes/web.php`, `AppServiceProvider`, seeders) |
| FEAT-054 | GH MT-ST-04: digest de exámenes VENCERA/VENCIDO (solo cuando cambia el listado) | orquestado (A) | Implementado — listo para prueba manual del usuario | 2026-12-03 digest MT-ST-04 | — | [`docs/briefs/FEAT-054.md`](briefs/FEAT-054.md) · [`plan`](briefs/FEAT-054-plan.md) | [`docs/runs/FEAT-054-run-log.md`](runs/FEAT-054-run-log.md) | Si (`config/notifications.php`, `bootstrap/app.php`) |
| FEAT-053 | Calidad: tablero MT-GI-11 Matrices (Dashboard + Matriz + Catálogos) | orquestado (C) | Implementado — smoke UI del usuario | 2026-11-20 matrices MT-GI-11 | — | [`docs/briefs/FEAT-053.md`](briefs/FEAT-053.md) · [`plan`](briefs/FEAT-053-plan.md) | [`docs/runs/FEAT-053-run-log.md`](runs/FEAT-053-run-log.md) | Si (`config/access.php`, nav, seeder, `PermissionCatalog`, `routes/areas/calidad.php`, `User`, `app.css`) |
| FEAT-052 | Matrices dinámicas (módulo compartido) | orquestado (C) | Entregado — registro retroactivo | — | `matrices` (merge `a754781`) | [`docs/briefs/FEAT-052.md`](briefs/FEAT-052.md) | [`docs/runs/FEAT-052-run-log.md`](runs/FEAT-052-run-log.md) | Si (`config/access.php`, `routes/web.php`, módulo `matrices`) |
| FEAT-051 | Calidad: tablero DOFA, objetivos y estrategias (módulo nuevo) | orquestado (C) | Implementado — smoke UI del usuario | 2026-11-11 DOFA objetivos estrategias | — | [`docs/briefs/FEAT-051.md`](briefs/FEAT-051.md) · [`plan`](briefs/FEAT-051-plan.md) | [`docs/runs/FEAT-051-run-log.md`](runs/FEAT-051-run-log.md) | Si (`config/access.php`, nav, seeder, `PermissionCatalog`, `routes/areas/calidad.php`) |
| FEAT-050 | Calidad: Planeación estratégica fase 1 (indicadores construibles) | orquestado (C) | Listo — smoke UI del usuario | 2026-11-10 planeación estratégica | — | [`docs/briefs/FEAT-050.md`](briefs/FEAT-050.md) · [`plan`](briefs/FEAT-050-plan.md) | [`docs/runs/FEAT-050-run-log.md`](runs/FEAT-050-run-log.md) | Si (`config/access.php`, nav, seeder, `PermissionCatalog`) |
| FEAT-049 | Calidad: tablero Servicio al cliente (FO-GI-22) | orquestado (C) | Listo — smoke UI del usuario | 2026-11-06 servicio al cliente | — | [`docs/briefs/FEAT-049.md`](briefs/FEAT-049.md) · [`plan`](briefs/FEAT-049-plan.md) | [`docs/runs/FEAT-049-run-log.md`](runs/FEAT-049-run-log.md) | Si (`config/access.php`, nav, `routes/web.php`) |
| FEAT-047 | Compras: Proveedores + FO-AD-07 + alinear FO-AD-44 | orquestado | Feature T4 (OC FO-AD-07) | 2026-10-19 compras proveedores OC | — | [`docs/briefs/FEAT-047.md`](briefs/FEAT-047.md) · [`plan`](briefs/FEAT-047-plan.md) | [`docs/runs/FEAT-047-run-log.md`](runs/FEAT-047-run-log.md) | Si (`config/access.php`, rutas/nav Compras) |
| FEAT-034 | Cola «Nuevos sin curso» en Cursos (icono+contador; enqueue post go-live) | orquestado | Feature T2 (hooks Ficha) | 2026-09-21 cola pendientes cursos | — | [`docs/briefs/FEAT-034.md`](briefs/FEAT-034.md) | [`docs/runs/FEAT-034-run-log.md`](runs/FEAT-034-run-log.md) | parcial: rutas GH + `FichaEmpleadosController` + `EmployeeFichaImportService` (**no** `access.php`) |
| FEAT-033 | Solicitudes de desarrollo TIC (FO-TIC-23 + chat) | orquestado | Cierre — Aprobado con observaciones | 2026-09-16 plan TIC | — | [`docs/briefs/FEAT-033.md`](briefs/FEAT-033.md) | [`docs/runs/FEAT-033-run-log.md`](runs/FEAT-033-run-log.md) | `config/access.php`, `routes/web.php`, nav, User, audit/notifications |
| FEAT-032 | Tablero Cursos (GH): vigencia, documento, plantilla/import, bridge Ficha | orquestado | T4 OK — listo Revisor | 2026-09-15 cursos GH | — | [`docs/briefs/FEAT-032.md`](briefs/FEAT-032.md) | [`docs/runs/FEAT-032-run-log.md`](runs/FEAT-032-run-log.md) | `config/access.php`, rutas GH, nav, audit, app.css, Ficha controller/vistas |
| FEAT-013 | Configuracion global de notificaciones (Super Admin) | orquestado | Feature T1-T3 implementado | 2026-07-29 | — | [`docs/briefs/FEAT-013.md`](briefs/FEAT-013.md) | [`docs/runs/FEAT-013-run-log.md`](runs/FEAT-013-run-log.md) | `config/access.php`, rutas admin |
| FEAT-014 | Checklist documental por cliente + vista seguimiento tablero Clientes | orquestado | Feature T1–T4 (implementado) | 2026-07-29 checklist cliente | — | [`docs/briefs/FEAT-014.md`](briefs/FEAT-014.md) | [`docs/runs/FEAT-014-run-log.md`](runs/FEAT-014-run-log.md) | rutas comercial, dashboard, import, vistas servicio |
| FEAT-015 | Notificacion correo documentacion comercial por vencer | orquestado | Feature T1 implementado — Revisor | 2026-07-29 comercial doc por vencer | — | [`docs/briefs/FEAT-015.md`](briefs/FEAT-015.md) | [`docs/runs/FEAT-015-run-log.md`](runs/FEAT-015-run-log.md) | migracion tipo notificacion, `routes/console.php`, admin notificaciones |
| FEAT-016 | Listado servicios: orden columnas y vigencia por contrato | orquestado | Feature T1 implementado — Revisor | 2026-07-29 servicios vigencia | — | [`docs/briefs/FEAT-016.md`](briefs/FEAT-016.md) | [`docs/runs/FEAT-016-run-log.md`](runs/FEAT-016-run-log.md) | export servicios, migracion is_inactive, activar |
| FEAT-020 | Contratado: cedula/nombre + lista espera + tablero Ficha empleados | orquestado | Cierre (T1-T4 + review) | 2026-07-30 ficha empleados | — | [`docs/briefs/FEAT-020.md`](briefs/FEAT-020.md) | [`docs/runs/FEAT-020-run-log.md`](runs/FEAT-020-run-log.md) | `config/access.php`, rutas GH, migraciones, requisitions edit |

---

## Cola

| ID | Prioridad | Feature | Modulo | Dependencias |
| --- | --- | --- | --- | --- |

---

## Completadas (ultimas 10)

| ID | Feature | Modo | Validado | Run log | Fecha cierre |
| --- | --- | --- | --- | --- | --- |
| FEAT-048 | Compras: estados automáticos, FO-AD-07 oficial, Comodato/Activo | orquestado | Si (Aprobado con observaciones; smoke UI pendiente, app local apagada) | [`docs/runs/FEAT-048-run-log.md`](runs/FEAT-048-run-log.md) | 2026-10-20 |
| FEAT-046 | Dashboard de área GH (informe mensual KPI + gráficos) | orquestado | Si — observaciones cerradas 2026-11-04 | [`docs/runs/FEAT-046-run-log.md`](runs/FEAT-046-run-log.md) | 2026-10-13 |
| FEAT-045 | Tablero GH MT-ST-04 (psicofísicos / psicosensométricos) | orquestado | Si — observaciones cerradas 2026-11-04 | [`docs/runs/FEAT-045-run-log.md`](runs/FEAT-045-run-log.md) | 2026-10-09 |
| FEAT-044 | Tablero GH Cartas Notificación (solo edit, lote Word sin BD) | orquestado | Si — observaciones cerradas 2026-11-04 | [`docs/runs/FEAT-044-run-log.md`](runs/FEAT-044-run-log.md) | 2026-10-08 |
| FEAT-043 | Cliente interno — pestaña Cartas Vacaciones (lote cédulas → Word/ZIP) | orquestado | Si — observaciones cerradas 2026-11-04 | [`docs/runs/FEAT-043-run-log.md`](runs/FEAT-043-run-log.md) | 2026-10-07 |
| FEAT-042 | Tablero Cliente interno GH (Dashboard + Solicitudes + Catálogos) | orquestado | Si — observaciones cerradas 2026-11-04 | [`docs/runs/FEAT-042-run-log.md`](runs/FEAT-042-run-log.md) | 2026-10-05 |
| FEAT-041 | Tablero Formación GH (Dashboard + Formaciones: import replace-all) | orquestado | Si — observaciones cerradas 2026-11-04 | [`docs/runs/FEAT-041-run-log.md`](runs/FEAT-041-run-log.md) | 2026-10-01 |
| FEAT-040 | Reportes-Novedades GH→Nómina (4 hojas + review + retiros auto) | orquestado | Si — observaciones cerradas 2026-11-04 | [`docs/runs/FEAT-040-run-log.md`](runs/FEAT-040-run-log.md) | 2026-09-30 |
| FEAT-039 | Export Apo SuperVigilancia (.xls) + Dashboard Acreditaciones | orquestado | Si — observaciones cerradas 2026-11-04 | [`docs/runs/FEAT-039-run-log.md`](runs/FEAT-039-run-log.md) | 2026-09-28 |
| FEAT-038 | Validaciones Acreditaciones (cruces Ficha / Acreditados / Reporte Diario) | orquestado | Si — observaciones cerradas 2026-11-04 | [`docs/runs/FEAT-038-run-log.md`](runs/FEAT-038-run-log.md) | 2026-09-25 |
| FEAT-037 | Reporte Diario APO (carga diaria 2 Excel + histórico) | orquestado | Si — observaciones cerradas 2026-11-04 | [`docs/runs/FEAT-037-run-log.md`](runs/FEAT-037-run-log.md) | 2026-09-24 |
| FEAT-036 | Tablero Acreditaciones GH (shell + Acreditados + catalogo cargos) | orquestado | Si — observaciones cerradas 2026-11-04 | [`docs/runs/FEAT-036-run-log.md`](runs/FEAT-036-run-log.md) | 2026-09-23 |
| FEAT-035 | Tablero Selección GH (Dashboard, Ingreso, Examen ocupacional, Catálogos) | orquestado | Si — observaciones cerradas 2026-11-04 | [`docs/runs/FEAT-035-run-log.md`](runs/FEAT-035-run-log.md) | 2026-09-22 |
| FEAT-031 | Tablero Desvinculaciones (Masivos + Seguimientos) en GH | orquestado | Si | [`docs/runs/FEAT-031-run-log.md`](runs/FEAT-031-run-log.md) | 2026-09-14 |
| FEAT-030 | Adjuntos multiples opcionales en solicitud de compra (detalle plataforma) | orquestado | Si | [`docs/runs/FEAT-030-run-log.md`](runs/FEAT-030-run-log.md) | 2026-08-28 |
| FEAT-029 | Tablero plantillas Word (tipo documento) + modal generar cartas (1/N → docx/zip) | orquestado | Si | [`docs/runs/FEAT-029-run-log.md`](runs/FEAT-029-run-log.md) | 2026-08-21 |
| FEAT-028 | Formulario ficha completo alineado a Plantilla masivos | orquestado | Si | [`docs/runs/FEAT-028-run-log.md`](runs/FEAT-028-run-log.md) | 2026-08-13 |
| FEAT-027 | Cartas desvinculacion Word (paquete RENUNCIA) | orquestado | Si | [`docs/runs/FEAT-027-run-log.md`](runs/FEAT-027-run-log.md) | 2026-08-13 |
| FEAT-026 | Audit log fase 2: Comercial, Suministros, Compras, Calidad, Ficha empleados | orquestado | Si | [`docs/runs/FEAT-026-run-log.md`](runs/FEAT-026-run-log.md) | 2026-08-12 |
| FEAT-025 | Log general admin cross-modulo (sync, sin cola async) | orquestado | Si | [`docs/runs/FEAT-025-run-log.md`](runs/FEAT-025-run-log.md) | 2026-08-11 |
| FEAT-024 | Preview HTML informe PPTX FO-GI-39 (narrativas editables) | orquestado | Si | [`docs/runs/FEAT-024-run-log.md`](runs/FEAT-024-run-log.md) | 2026-08-04 |
| FEAT-023 | Captura delegada indicadores (suplencia vacaciones) | orquestado | Si | [`docs/runs/FEAT-023-run-log.md`](runs/FEAT-023-run-log.md) | 2026-08-04 |
| FEAT-022 | Pendientes ficha: Gestionar Empleado con formulario precargado desde requisicion | orquestado | Si | [`docs/runs/FEAT-022-run-log.md`](runs/FEAT-022-run-log.md) | 2026-08-03 |
| FEAT-021 | Audit log central del sistema | orquestado | Si | [`docs/runs/FEAT-021-run-log.md`](runs/FEAT-021-run-log.md) | 2026-08-03 |
| FEAT-019 | Notificacion contrato servicio por vencer (30 dias) | orquestado | Si | [`docs/runs/FEAT-019-run-log.md`](runs/FEAT-019-run-log.md) | 2026-07-30 |
| FEAT-018 | Comercial: pestaña Parametros selectores servicios | orquestado | Si | [`docs/runs/FEAT-018-run-log.md`](runs/FEAT-018-run-log.md) | 2026-07-30 |
| FEAT-017 | Comercial: tablero Gestion Clientes + pestañas Clientes/Servicios | orquestado | Si | [`docs/runs/FEAT-017-run-log.md`](runs/FEAT-017-run-log.md) | 2026-07-30 |
| FEAT-012 | Autorizacion gerencia cargo nuevo (enfoque A) | orquestado | Si | [`docs/runs/FEAT-012-run-log.md`](runs/FEAT-012-run-log.md) | 2026-07-28 |
| FEAT-011 | Encargados seleccion: usuarios GH activables (Reclutador) | orquestado | Si | [`docs/runs/FEAT-011-run-log.md`](runs/FEAT-011-run-log.md) | 2026-07-28 |
| FEAT-010 | Unificar graficos ApexCharts (GH + Operaciones; quitar Chart.js/ECharts) | orquestado | Si | [`docs/runs/FEAT-010-run-log.md`](runs/FEAT-010-run-log.md) | 2026-07-27 |
| FEAT-007 | Checklist documental: fecha vencimiento por documento | orquestado | Si | [`docs/runs/FEAT-007-run-log.md`](runs/FEAT-007-run-log.md) | 2026-07-27 |
| FEAT-006 | Export Excel Gestion: todos los campos + rango fechas | orquestado | Si | [`docs/runs/FEAT-006-run-log.md`](runs/FEAT-006-run-log.md) | 2026-07-24 |
| FEAT-005 | Campo Estructura del servicio en requisiciones | orquestado | Si | [`docs/runs/FEAT-005-run-log.md`](runs/FEAT-005-run-log.md) | 2026-07-24 |
| FEAT-004 | Ranking dashboard indicadores operaciones | orquestado | Si | [`docs/runs/FEAT-004-run-log.md`](runs/FEAT-004-run-log.md) | 2026-07-23 |
| FEAT-003 | Capturadores en Ajustes indicadores | orquestado | Si | [`docs/runs/FEAT-003-run-log.md`](runs/FEAT-003-run-log.md) | 2026-07-23 |
| FEAT-002 | Export informe gestion FO-GI-39 (PPTX) | directo | Si | — | 2026-07-22 |
| FEAT-PILOT-001 | Doc usuario admin-users (piloto workflow) | orquestado | Si | [`docs/runs/FEAT-PILOT-001-run-log.md`](runs/FEAT-PILOT-001-run-log.md) | 2026-07-22 |
| DOC-ALIGN-001 | Alineacion documentacion IA/dev/usuario (7 modulos) | manual | Si | — | 2026-07-22 |

---

## Ejemplo comentado (no borrar — referencia)

<!--
### Como crear una feature nueva

1. AgentSj agrega fila en Cola o En progreso.
2. Ejemplo:

| ID | Feature | Modo | Fase actual | AgentSj chat | Rama | Brief | Run log | shared-files |
| FEAT-001 | Export Excel ajustes operaciones | orquestado | Analista | chat-2026-07-22 | feat/FEAT-001-export-ajustes | docs/briefs/FEAT-001.md | docs/runs/FEAT-001-run-log.md | config/access.php |

3. Fases tipicas: Analista → Arquitecto → Feature (N tareas) → Revisor → Documentador → Cierre
4. Al completar: mover a Completadas y limpiar En progreso.

### Piloto FEAT-PILOT-001

Validacion del Agente Documentador sin codigo nuevo:
- Entrada: doc tecnica existente docs/modules/admin-users.md
- Salida: docs/user/admin-users.md
- Ver docs/briefs/FEAT-PILOT-001.md y docs/reviews/FEAT-PILOT-001.md
-->
