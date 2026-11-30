# Informe Gerencial — Plataforma SJ StatFlow

**Preparado para:** Gerencia General / Dirección de Área
**Fecha de corte:** 30 de noviembre de 2026
**Periodo analizado:** noviembre 2026
**Elaborado por:** Equipo de desarrollo — SJ Seguridad
**Commit de referencia:** `d7e0c6e` (rama `manuel`)

---

## 1. Resumen ejecutivo

Noviembre fue el mes en que **Calidad (Sistema de Gestión) pasó a ser el centro del desarrollo**. Se entregaron **cinco iniciativas nuevas** en ese frente —Servicio al cliente (FO-GI-22), Planeación estratégica, Estrategia (DOFA/objetivos), Matrices dinámicas (módulo compartido) y el tablero MT-GI-11— y se cerró la entrega formal de Gestión Humana ante Calidad.

En paralelo, **Compras** recibió el cambio funcional más sensible del mes: la **autorización de órdenes de compra en dos pasos con firma manuscrita**, que impide emitir una orden sin la aprobación del director que autorizó la solicitud y del Director Administrativo. También se completó la **modularización del CSS** (de un archivo monolítico de 15.232 líneas a 126 archivos por área), una de las deudas técnicas señaladas en el informe de octubre.

**Mensaje clave:** la plataforma creció **23,6% en código funcional** (de 180.390 a 222.960 líneas) y sumó **22 tablas** y **17 permisos**. El reto ya no es construir cobertura, sino **validar con usuarios las cinco entregas de Calidad** y **cerrar la deuda de documentación de estado** antes de abrir nuevos frentes.

---

## 2. Cifras clave

| Indicador | Octubre 2026 | Noviembre 2026 | Variación |
|---|---:|---:|---:|
| Commits en el mes | 118 | **76** | −42 |
| Archivos nuevos | — | **483** | — |
| Líneas de código funcional | 180.390 | **222.960** | **+42.570 (+23,6%)** |
| Tablas en base de datos | 104 | **126** | **+22** |
| Migraciones | 159 | **188** | **+29** |
| Modelos Eloquent | 88 | **128** | **+40** |
| Controladores | 61 | **75** | **+14** |
| Vistas Blade | 310 | **376** | **+66** |
| Archivos de prueba | 173 | **208** | **+35** |
| Métodos de prueba | 1.509 | **1.819** | **+310** |
| Permisos granulares | 201 | **218** | **+17** |
| Documentos vivos en `docs/` | 285 | **321** | **+36** |
| Archivos CSS | 1 | **126** | Modularizado |

> **Lectura para gerencia:** el volumen de commits bajó, pero el tamaño entregado subió. No fue un mes de “muchos cambios pequeños”, sino de **pocas entregas grandes y estructuradas** (cinco features de Calidad, autorización de compras y modularización de estilos).

---

## 3. Entregables del mes

### 3.1 Nuevas features (Calidad / Sistema de Gestión)

| Feature | Entregable | Fecha | Estado |
|---|---|---|---|
| **FEAT-049** | Tablero **Servicio al cliente (FO-GI-22)**: casos de petición, queja, reclamo y sugerencia, seguimiento, adjuntos, dashboard y KPIs clicables | 06-nov | Implementado — validación de usuario |
| **FEAT-050** | **Planeación estratégica fase 1**: indicadores construibles (campos + fórmula), publicación, captura mensual, ficha anual y exportación Excel/PDF | 10-nov | Implementado — validación de usuario |
| **FEAT-051** | Pestaña **Estrategia**: DOFA con misión y visión, objetivos y estrategias | 11-nov | Implementado — validación de usuario |
| **FEAT-052** | **Matrices dinámicas** (módulo compartido): constructor de formularios, versiones, permisos por matriz, registros, adjuntos y firmas | 20-nov | Entregado |
| **FEAT-053** | Tablero **MT-GI-11 Matrices** (Calidad): solicitudes de estandarización, catálogos, validaciones de estado GESTIONADO, importación y notificaciones por correo | 20–30 nov | Implementado — pendiente smoke UI |

### 3.2 Compras — control de autorización

- **Autorización obligatoria de órdenes de compra:** las órdenes nacen en `pendiente_aprobacion` y no se pueden imprimir ni evaluar hasta ser autorizadas.
- **Flujo en dos pasos:** primero aprueba el director que autorizó la solicitud y luego el Director Administrativo.
- **Firmas manuscritas del perfil** incorporadas en los PDF de órdenes de compra y en los formatos FO-AD-07 y FO-GH-22.
- **Vista previa de la cotización aprobada** durante la autorización, con control de acceso por aprobador.
- **Exportación a Excel de órdenes autorizadas** y formato de moneda colombiana en todo el flujo.
- **Contadores de pendientes** en las cuatro subpestañas de autorizaciones (solicitudes, cotizaciones, órdenes y anulaciones).

### 3.3 Gestión Humana — consolidación operativa

- **Entrega formal del área a Calidad** (informe INF-GH-001, 10-nov) con alcance, evidencias, controles y riesgos residuales.
- **Desvinculación individual:** el cruce con vacaciones, incapacidades y permisos ya no bloquea el proceso; se exige aprobación con motivo y queda en auditoría.
- **Recontratación de empleados desvinculados:** validación por escenarios y precarga de datos desde la ficha al crear la requisición.
- **Archivo:** exportación de historias laborales a Excel y filtros por rango de fechas en el historial de consultas.
- **Acreditaciones:** actualización masiva en colas de validación y simplificación del módulo (eliminación de clases y servicios obsoletos).
- **Indicadores:** pestaña **Mis indicadores** con filtro por año y estado anual.
- **Novedades:** detección de cédulas duplicadas, ordenamiento en reportes y nuevos campos en vacaciones (reintegro, períodos y firma para carta Word).
- **Incapacidades:** adjuntos PDF/JPG, vista previa en overlay y filtro de extemporánea.
- **Dashboard GH:** exportación a Excel con KPIs, gráficos y hojas de detalle; columna **Marca GH** editable.
- **Selección:** rediseño del dashboard con filtros rápidos, KPIs clicables y rango “Mes actual” por defecto.

### 3.4 Integración y plataforma

- **Integración con SJ LegalSuite:** sincronización incremental de empleados cada **5 minutos**, corrección del watermark para evitar reenvíos y configuración por variables de entorno.
- **CSS modular:** separación de `app.css` en capas `base/`, `areas/` y `modules/`, con reglas de cascada documentadas.
- **Admin de usuarios:** explicación visible de cada permiso en el formulario.
- **Calidad / Documentos:** filtros en biblioteca y administración, y renombrado a **Listados Maestros Calidad**.
- **Compras / Suministros:** permiso de seguimiento para las pestañas Historial, Órdenes y Gasto.

---

## 4. Avance por área

| Área | Estado | Entregables principales del mes | Valor para el negocio |
|---|---|---|---|
| **Calidad / SGC** | 🟢 Operativo *(validación de usuario pendiente)* | Servicio al cliente FO-GI-22, Planeación estratégica, DOFA, Matrices dinámicas, MT-GI-11, Listados Maestros | Digitaliza el ciclo de calidad y estandarización documental |
| **Gestión Humana** | 🟢 Operativo | Entrega formal a Calidad, desvinculación/recontratación, Archivo, Acreditaciones, Indicadores, Novedades | Ciclo laboral completo y trazable |
| **Compras** | 🟡 En evolución | Autorización de OC en dos pasos, firmas, cotización, exportaciones, contadores | Control del gasto y segregación de aprobaciones |
| **Integraciones** | 🟢 Operativo | Sync LegalSuite cada 5 min, watermark corregido | Empleados consistentes entre plataformas |
| **Requisiciones** | 🟢 Operativo | Recontratación y precarga desde ficha | Agilidad en la solicitud de personal |
| **Operaciones / Indicadores** | 🟢 Operativo | Mis indicadores, filtro anual | Seguimiento gerencial del desempeño |
| **Comercial** | 🟡 Operativo con pendientes | Sin cambios mayores en el mes | Control documental y comercial |
| **Suministros** | 🟢 Operativo | Permiso de seguimiento en Compras | Control de insumos por sede |
| **Solicitudes TIC** | 🟢 Operativo con observaciones | Sin cambios mayores en el mes | Canal formal de solicitudes |
| **Admin / Usuarios** | 🟢 Operativo | Explicación de permisos | Gobierno y seguridad del acceso |
| **Autenticación** | 🟢 Operativo | Sin cambios | Seguridad de la plataforma |

---

## 5. Distribución de la inversión de desarrollo

| Área | % del código funcional | Interpretación |
|---|---:|---|
| Gestión Humana | 48,6% | Área núcleo; sigue siendo la mayor inversión |
| Compras / Suministros | 15,9% | Crecimiento fuerte por autorización de OC |
| Calidad / SGC | 8,6% | Área nueva que pasó de 1,2% a 8,6% en un mes |
| Núcleo / compartido | 5,6% | Navegación, permisos, componentes y auditoría |
| Requisiciones | 5,2% | Proceso estable |
| Operaciones / Indicadores | 5,0% | Alto valor gerencial con bajo volumen |
| Comercial | 3,4% | Cobertura con pendientes de revisión |
| Admin / Usuarios / Auditoría | 2,8% | Seguridad y control transversal |
| Matrices dinámicas | 2,7% | Módulo compartido nuevo |
| Solicitudes TIC | 1,7% | Canal formal operativo |
| Autenticación | 0,3% | Infraestructura de acceso |

**Lectura gerencial:** la inversión se diversificó. Gestión Humana bajó de 53,1% a 48,6% y Calidad subió de 1,2% a 8,6%. Ese es exactamente el efecto buscado: **reducir la dependencia de un solo módulo** y abrir el Sistema de Gestión.

---

## 6. Calidad, seguridad y control

| Frente | Resultado del mes |
|---|---|
| Pruebas automatizadas | **208 archivos** y **1.819 métodos** (+310 en el mes) |
| Cobertura funcional | Nuevas pruebas en Calidad (Planeación, Servicio al cliente, MT-GI-11), Compras (autorización de OC), Matrices y Ficha |
| Permisos | **218 permisos** (+17), con control por pestaña y `manage.users` como bypass |
| Auditoría | Eventos de desvinculación, adjuntos de incapacidades, autorizaciones de compra y cambios de estado |
| Integración | Sync idempotente por `document_number`, sin observers ni colas, con tablas de control y log |
| Documentación | **321 documentos vivos** (+36), con doc técnica y de usuario para cada módulo nuevo |
| Build | `npm run build` ejecutado en las entregas con UI |

> **Nota de transparencia:** el conteo de pruebas es **estático** (métodos declarados). No se ejecutó la suite completa al cierre porque el entorno local la aborta por `max_execution_time`. El baseline debe generarse con `php -d max_execution_time=0 vendor/bin/phpunit`.

---

## 7. Riesgos y decisiones requeridas

| Riesgo | Nivel | Impacto | Decisión solicitada |
|---|---|---|---|
| Cinco features de Calidad entregadas sin smoke UI formal | 🟡 Medio | Puede aparecer un defecto de flujo en el primer uso real | **Autorizar una ventana de validación con Calidad** antes de declarar el área operativa |
| Tablero de tareas (`docs/TASKS.md`) desactualizado | 🟡 Medio | Distorsiona el reporte de avance y la priorización | Instruir la limpieza del tablero al cierre de cada entrega |
| Concentración del 48,6% del código en Gestión Humana | 🟡 Medio | Un cambio transversal impacta principalmente esa área | Mantener la diversificación hacia Calidad y Compras |
| Controladores grandes pendientes (`Ficha`, `Cursos`, `Requisiciones`) | 🟡 Medio | Mayor costo de mantenimiento y riesgo de regresión | Aprobar refactorización gradual en el próximo trimestre |
| Integración LegalSuite en producción cada 5 min | 🟡 Medio | Un fallo de red o token puede dejar empleados desincronizados | Aprobar monitoreo y alerta sobre `integration_sync_log` |
| Sin baseline completo de pruebas al cierre | 🟢 Bajo | El conteo estático no garantiza que todo pase | Programar una corrida completa en ventana controlada |
| Cobertura desigual en áreas nuevas | 🟡 Medio | Calidad creció rápido y sus pruebas aún son proporcionalmente menores | Asignar esfuerzo de pruebas en el siguiente sprint |

---

## 8. Próximos pasos

### 30 días
- Validar con usuarios las **cinco features de Calidad** (FEAT-049 a FEAT-053) y cerrar observaciones.
- Depurar `docs/TASKS.md`: mover a “Completadas” las features ya entregadas y reflejar el estado real de FEAT-047.
- Ejecutar el **baseline completo de pruebas** en ventana controlada y registrar el resultado.
- Verificar en producción la sincronización con LegalSuite (frecuencia, errores y tiempos).

### 60 días
- Refactorizar los controladores más grandes que quedan: `FichaEmpleadosController`, `CursosController` y `RequisitionController`.
- Elevar cobertura de pruebas en Calidad, Comercial y TIC.
- Revisar índices y consultas de los tableros con más volumen (Acreditaciones, Ficha, Cursos, MT-GI-11).
- Completar la documentación de usuario de los módulos nuevos de Calidad.

### 90 días
- Consolidar Calidad como área operativa certificable ante el SGC.
- Evaluar el roadmap de nuevos módulos (Jurídico, Financiero, Programación de servicios) con priorización de gerencia.
- Automatizar este informe con un comando de métricas (`app:code-metrics`) para tener cifras reproducibles.
- Revisar el costo/beneficio de la integración con LegalSuite y su nivel de servicio.

---

## 9. Anexo — Metodología y alcance

- **Fuente:** historial git del rango `2e38eb5..d7e0c6e` (3–30 de noviembre de 2026) y conteo estático del árbol de trabajo al commit `d7e0c6e`.
- **Commits:** 76 en el mes (70 sin merges, 6 merges).
- **Cambios:** 796 archivos, +85.836 líneas y −23.215 líneas (neto +62.621).
- **Unidad de código funcional:** líneas físicas de PHP de negocio, Blade, JavaScript, rutas y pruebas. No incluye CSS, migraciones, seeders, configuración ni documentación.
- **Asignación por área:** heurística por ruta y nombre de archivo; los totales por capa son exactos, la distribución por área es aproximada.
- **Estado:** se toma de `docs/TASKS.md`, los run logs de features y la documentación viva de cada módulo.
- **Limitación:** no hay baseline completo de ejecución de pruebas al cierre; el conteo de métodos es estático.

**Documentos de respaldo:**
- Informe técnico de octubre: [`informe-tecnico-2026-10.md`](informe-tecnico-2026-10.md)
- Cierre operativo de Gestión Humana: [`cierre-operativo-gestion-humana-2026-11-04.md`](cierre-operativo-gestion-humana-2026-11-04.md)
- Entrega formal de Gestión Humana a Calidad: [`informe-implementacion-gestion-humana-2026-11-10.md`](informe-implementacion-gestion-humana-2026-11-10.md)

---

**Fin del informe gerencial.**
