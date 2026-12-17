# Informe Gerencial — Plataforma SJ Master360

**Preparado para:** Gerencia General / Dirección de Área
**Fecha de corte:** 16 de diciembre de 2026
**Periodo analizado:** 1–16 de diciembre de 2026 *(mes en curso)*
**Elaborado por:** Equipo de desarrollo — SJ Seguridad
**Commit de referencia:** `9f30ba50` (rama `manuel`)
**Marca:** SJ Master360 (antes SJ StatFlow; cambio de identidad el 15-dic)

---

## 1. Resumen ejecutivo

Diciembre concentró el desarrollo en **un entregable transversal de alto impacto** —el **Simulador de Nómina** (validación de costos)— y en **madurar lo que ya estaba en producción**: Gestión Humana, Servicio al cliente (FO-GI-22) y Matrices. No fue un mes de abrir cinco frentes nuevos, como noviembre; fue un mes de **profundizar y operar**.

En 16 días se entregaron **35 commits** que tocaron **434 archivos** (+44.035 / −1.236 líneas). El código funcional creció **31,7%** (de 222.960 a **293.742** líneas). La plataforma sumó **18 tablas de negocio**, **11 permisos** y el primer módulo que no pertenece a un área única: Nómina, usable por Programación, Planeación y Comercial con aislamiento por área.

**Mensaje clave:** la plataforma ya no solo digitaliza procesos de área; ahora **calcula costo de personal** con el mismo criterio que el Excel/VBA vigente, de forma auditable y sin tocar aún la liquidación oficial. El reto inmediato no es construir más cobertura, sino **validar el simulador con datos reales**, **cerrar el smoke de Calidad** y **cargar el Listado Maestro** (711 documentos preparados, pendiente autorización de datos).

---

## 2. Cifras clave

| Indicador | Noviembre 2026 | Diciembre 2026 (al 16) | Variación |
|---|---:|---:|---:|
| Commits en el periodo | 76 | **35** | −41 *(corte a mitad de mes)* |
| Archivos tocados | 796 | **434** | — |
| Líneas de código funcional | 222.960 | **293.742** | **+70.782 (+31,7%)** |
| Tablas de negocio | 126 | **144** | **+18** |
| Migraciones | 188 | **216** | **+28** |
| Modelos Eloquent | 128 | **144** | **+16** |
| Controladores | 75 | **85** | **+10** |
| Vistas Blade | 376 | **393** | **+17** |
| Archivos de prueba | 208 | **238** | **+30** |
| Métodos de prueba | 1.819 | **2.117** | **+298** |
| Permisos granulares | 218 | **229** | **+11** |
| Documentos vivos en `docs/` | 321 | **332** | **+11** |
| Archivos CSS | 126 | **131** | **+5** |

> **Lectura para gerencia:** menos commits, más tamaño entregado. El salto de +31,7% en código funcional se explica sobre todo por el **motor de Nómina** (cálculo, pantallas, importación, histórico y pruebas) y por el endurecimiento operativo de GH y Calidad. El mes calendario aún no cierra.

---

## 3. Entregables del mes

### 3.1 Entregable estrella — Simulador de Nómina (FEAT-056)

Módulo transversal de **validación de costos**, no de liquidación oficial.

| Capacidad | Qué resuelve |
|---|---|
| Motor puro (sin HTTP ni BD) | Replica turnos diurnos/nocturnos, festivos, extras, turnos partidos, novedades y TVF por quincena |
| Dos modos | Exacto (minutos) y compatible con el redondeo del Excel actual |
| Grilla de turnos | Captura mensual, borrado múltiple, series reutilizables, programación por nombre |
| Novedades | Tipos editables; captura desde Turnos; listado de consulta |
| Histórico | Liquidaciones guardadas, detalle por día y export Excel |
| Aislamiento por área | Cada usuario opera solo su `area_key`; un administrador ve todas |
| Permisos | `nomina.view` / `validar` / `parametros.edit` / `exportar`; `nomina.liquidar` **reservado** para Admin y Financiero |

**Valor de negocio:** Programación, Planeación y Comercial pueden contrastar el costo **antes** de la liquidación oficial, con trazabilidad y sin sustituir el proceso de Administración y Finanzas.

**Estado:** implementado; pendiente **prueba con datos reales** frente al Excel/VBA y smoke UI del usuario.

### 3.2 Gestión Humana — control operativo

| Entrega | Fecha | Valor |
|---|---|---|
| **Política de ficha** (apertura de colas) | 02-dic | Define cuándo se abren colas de cursos, acreditaciones y psicofísicos (al pasar a ficha o al marcar Contratado) |
| **Carta de contratación exige ficha completa** | 02-dic | Impide generar la carta si faltan datos; el registro no “se cuela” a En ficha |
| Columna **Cargo** en Cursos y en colas de Acreditaciones | 02–04 dic | El cargo sale en vivo de la ficha; se filtra y se exporta |
| **Grupo** en Centro de trabajo + Incapacidades | 04-dic | Cruce catálogo ficha ↔ novedades (Grupo visible en MT-GH-04) |
| Digest **MT-ST-04** de exámenes VENCERA/VENCIDO (FEAT-054) | 03-dic | Correo diario **solo si cambia** el listado; 06:25 Bogotá |
| Cruce entre **vacaciones, incapacidades y permisos** | 09-dic | Alerta de solape al dar de alta, con confirmación y auditoría |
| **Carga masiva de Permisos** desde Excel | 11-dic | Plantilla, omisión de duplicados y confirmación de cruces |
| Realineación de colas al corregir cédula/nombre | 10-dic | No quedan pendientes huérfanos |
| Vínculos laborales: no duplicar al recontratar | 03-dic | Actualiza el vínculo existente si coincide requisición o ingreso |
| Export Formación: columna **Estado** | 07-dic | Aprobado / Reprobado / No realizada |
| Filtros de novedades que se conservan tras guardar | 09-dic | El usuario no pierde el contexto del listado |

### 3.3 Calidad / Sistema de Gestión

| Entrega | Fecha | Valor |
|---|---|---|
| Dashboard **MT-GI-11** (KPIs + gráficos AJAX) | 01-dic | Visión gerencial de solicitudes de estandarización |
| Import MT-GI-11 **crea o actualiza** + reporte Excel de errores | 01-dic | Subir el mismo archivo ya no duplica filas |
| **DOFA institucional compartido** | 01-dic | Directores diligencian aportes; Calidad ve el consolidado (`planeacion.view_all`) |
| FO-GI-22: consecutivo opcional en carga masiva | 11-dic | Permite migrar el histórico sin romper la secuencia |
| FO-GI-22: **responsable** pasa a texto libre | 15-dic | Se elimina el catálogo; se filtra por coincidencia |
| Permisos FO-GI-22 **eliminar** y **carga masiva** independientes | 16-dic | `edit` ya no habilita borrar ni importar |
| Tipo de cliente **Usuario** (mismo efecto que interno) | 16-dic | Nombre fijo, sin matriz comercial |
| Dashboard FO-GI-22: gráficos 2+2 y recurrencia a ancho completo | 16-dic | Lectura gerencial más clara; filtro mes en curso por defecto |
| Encabezados FO-GI-22 y Listado Maestro (versión 4, dic-2026) | 16-dic | Formatos alineados al SGC |
| Administración de documentos: acciones solo icono + tipo **Matriz** | 16-dic | UI alineada al resto de tableros |
| **Preparación Listado Maestro** (FO-GI-01 + FO-GI-02) | en curso | **711 códigos** listos para cargar; **no se ha ejecutado** sobre la BD de producción sin autorización |

### 3.4 Matrices dinámicas (FEAT-055, parcial)

- Campo tipo **tabla repetible**: columnas, límites de filas, conteo en el listado y hoja extra en el Excel.
- Base para inspecciones y formularios operativos que no caben en un campo simple.

### 3.5 Plataforma

- Identidad **SJ StatFlow → SJ Master360** (15-dic).
- Permisos de Nómina visibles en Admin → Usuarios (grupo transversal **Simulador Nómina**).
- Catálogos de importación de ficha: no se pisan nombres ya existentes; el tipo de cuenta del empleado sí se actualiza desde el Excel.

---

## 4. Avance por área

| Área | Estado | Entregables principales del periodo | Valor para el negocio |
|---|---|---|---|
| **Nómina (transversal)** | 🟡 Implementado — validación de usuario | Simulador: motor, turnos, novedades, series, histórico, aislamiento por área | Contrastar costo de personal antes de liquidar |
| **Gestión Humana** | 🟢 Operativo | Política de ficha, colas, MT-ST-04 digest, cruces de novedades, masivos de permisos | Menos fugas de proceso y más trazabilidad hacia Nómina |
| **Calidad / SGC** | 🟡 Operativo *(validación de usuario pendiente)* | MT-GI-11 dashboard, DOFA compartido, FO-GI-22 permisos y UX, Listado Maestro preparado | Ciclo de calidad usable; carga documental lista para autorizar |
| **Matrices** | 🟢 Operativo | Tablas repetibles (V1.1) | Formularios de inspección sin desarrollo a medida |
| **Compras** | 🟡 En evolución | Sin entregas mayores en el periodo (FEAT-047 sigue abierto) | Autorización de OC de noviembre sigue vigente |
| **Comercial** | 🟡 Operativo con pendientes | Grupos de cliente (catálogo) usados por GH | Pendientes FEAT-014–016 sin movimiento en el mes |
| **Requisiciones** | 🟢 Operativo | Vínculos laborales sin duplicar | Recontratación consistente |
| **Operaciones / Indicadores** | 🟢 Operativo | Sin cambios mayores | Captura e informe FO-GI-39 estables |
| **Admin / Usuarios** | 🟢 Operativo | Grupo Simulador Nómina + ayudas de permiso | Gobierno del acceso al nuevo módulo |
| **Integraciones** | 🟢 Operativo | Sin cambios en el periodo | Sync LegalSuite cada 5 min (entregado en noviembre) |
| **TIC** | 🟢 Operativo con observaciones | Sin cambios | Canal FO-TIC-23 estable |

---

## 5. Distribución de la inversión de desarrollo

| Área | % del código funcional | Interpretación |
|---|---:|---|
| Gestión Humana | 44,4% | Sigue siendo el núcleo; bajó desde 48,6% en noviembre |
| Compras / Suministros | 13,1% | Estable; el mes no invirtió aquí |
| Calidad / SGC | 10,1% | Sube desde 8,6%: FO-GI-22, MT-GI-11, planeación |
| Núcleo / compartido | 8,1% | Componentes, permisos, navegación |
| **Nómina** | **6,5%** | **Área nueva** (cero en noviembre) |
| Requisiciones | 4,5% | Proceso estable |
| Matrices dinámicas | 4,1% | Sube desde 2,7% por V1.1 |
| Operaciones / Indicadores | 3,7% | Alto valor gerencial, bajo volumen |
| Comercial | 2,4% | Sin features nuevas en el mes |
| Admin / Usuarios / Auditoría | 2,3% | Incluye el grupo de permisos de Nómina |
| Solicitudes TIC | 0,7% | Canal formal, sin cambios |

**Lectura gerencial:** se cumplió el propósito de **diversificar**. GH ya no supera la mitad del código. Aparece Nómina como sexta capa y Calidad supera el 10%. El siguiente movimiento de inversión debería ser **validar y adoptar**, no abrir un séptimo frente grande, salvo decisión expresa de gerencia.

---

## 6. Calidad, seguridad y control

| Frente | Resultado del periodo |
|---|---|
| Pruebas automatizadas | **238 archivos** y **2.117 métodos** (+298) |
| Cobertura nueva | Nómina (motor, turnos, visibilidad por área), MT-ST-04 digest, FO-GI-22 permisos/import, novedades (cruces y masivos), política de ficha, matrices tabla |
| Permisos | **229** (+11): cinco de Nómina, `ficha_empleados.policy`, FO-GI-22 `delete`/`import`, `planeacion.view_all` |
| Segregación | En FO-GI-22, **editar no implica eliminar ni importar**. En Nómina, **validar no implica liquidar** |
| Auditoría | Cálculos e importaciones de nómina, digest MT-ST-04, cruces de novedades, política de ficha |
| Documentación | **332** documentos vivos (+11), con `docs/modules/nomina.md` y guía de usuario |
| Datos | Migraciones **aditivas**; no hubo reset de BD. La carga del Listado Maestro está **documentada y no ejecutada** sobre datos vivos |

> **Nota de transparencia:** el conteo de pruebas es **estático**. No se ejecutó la suite completa al corte. El baseline debe generarse con `php -d max_execution_time=0 vendor/bin/phpunit`.

---

## 7. Riesgos y decisiones requeridas

| Riesgo | Nivel | Impacto | Decisión solicitada |
|---|---|---|---|
| Simulador de Nómina sin contraste formal vs. Excel/VBA | 🟡 Medio | Un desvío de recargo/extra se replica a todas las áreas que validen | **Autorizar una ventana de validación con Programación / Admin** sobre un mes real |
| Features de Calidad de noviembre aún sin smoke UI formal | 🟡 Medio | FO-GI-22, Planeación, DOFA y MT-GI-11 pueden fallar en el primer uso masivo | **Cerrar validación con Calidad** antes de declarar el SGC operativo |
| Carga del Listado Maestro (711 códigos) pendiente | 🟡 Medio | Sin ella, el tablero Documentos no refleja el SGC real | **Autorizar explícitamente** la carga (hay procedimiento SQL y rollback) |
| `nomina.liquidar` existe pero no tiene pantallas | 🟢 Bajo | Evita liquidar “por error”; también deja el hito oficial sin fecha | Definir si el 1T 2027 incluye liquidación oficial |
| Tablero `docs/TASKS.md` desactualizado | 🟡 Medio | Distorsiona el avance (FEAT-047/Comercial siguen “en progreso” de octubre) | Instruir limpieza al cierre de cada entrega |
| GH sigue en 44,4% del código | 🟡 Medio | Un cambio transversal sigue impactando sobre todo esa área | Mantener diversificación; no reabrir refactors masivos de GH en paralelo al simulador |
| Controladores grandes (Ficha, Cursos, Requisiciones, Acreditaciones) | 🟡 Medio | Costo de mantenimiento y riesgo de regresión | Aprobar refactor **gradual** en 1T 2027, no en paralelo a Nómina |
| Digest MT-ST-04 aún sin prueba en producción | 🟢 Bajo | Si el hash o los destinatarios fallan, GH no recibe el aviso | Probar un ciclo `--dry-run` y uno real en ventana controlada |

---

## 8. Próximos pasos

### 30 días (cierre de diciembre / enero)
- Validar el **Simulador de Nómina** contra un mes real del Excel y cerrar observaciones de UI.
- Smoke con Calidad: FO-GI-22, MT-GI-11, Planeación/DOFA y Listados Maestros.
- Autorizar (o diferir) la **carga de 711 documentos** del Listado Maestro.
- Activar y vigilar el digest MT-ST-04 en el horario 06:25.
- Depurar `docs/TASKS.md` (mover a Completadas lo ya entregado).

### 60 días
- Decidir alcance de la **liquidación oficial** (`nomina.liquidar`) vs. seguir solo en validación.
- Completar Matrices V1.1 si Calidad/GH lo requieren (consulta Ficha, condicionales, 20 columnas).
- Retomar Compras FEAT-047 (Proveedores + FO-AD-07) o formalizar su aplazamiento.
- Elevar cobertura de pruebas en Comercial y TIC.

### 90 días
- Consolidar Calidad como área operativa certificable ante el SGC.
- Refactorizar de forma gradual los controladores más grandes de GH.
- Evaluar roadmap 2027: Jurídico, Financiero, Programación de servicios y liquidación oficial de nómina.
- Automatizar este informe (`app:code-metrics`) para cifras reproducibles.

---

## 9. Anexo — Metodología y alcance

- **Fuente:** historial git `69ff77fe..9f30ba50` (1–16 de diciembre de 2026) y conteo estático del árbol al commit `9f30ba50`.
- **Commits:** 35 en el periodo (33 sin merges, 2 merges).
- **Cambios:** 434 archivos, +44.035 líneas y −1.236 líneas (neto +42.799).
- **Unidad de código funcional:** líneas físicas de PHP de negocio, Blade, JavaScript, rutas y pruebas. No incluye CSS, migraciones, seeders, configuración ni documentación.
- **Tablas de negocio:** 126 de noviembre + 18 altas de diciembre (13 de Nómina, política de ficha, digest MT-ST-04, grupos comerciales, asignatarios DOFA, consecutivos FO-GI-22). El entorno local puede tener tablas temporales de la preparación del Listado Maestro; **no se cuentan como producto**.
- **Asignación por área:** heurística por ruta y nombre de archivo; los totales por capa son exactos, la distribución por área es aproximada.
- **Estado:** se toma de `docs/TASKS.md`, run logs (FEAT-054) y documentación viva. El tablero de tareas **no está al día**; el estado de este informe prevalece sobre filas antiguas “en progreso”.
- **Limitación:** no hay baseline completo de ejecución de pruebas al corte; el conteo de métodos es estático. El mes de diciembre **no ha terminado**.

**Documentos de respaldo:**
- Informe gerencial noviembre: [`informe-gerencial-2026-11.md`](informe-gerencial-2026-11.md)
- Nómina (técnica): [`docs/modules/nomina.md`](../modules/nomina.md)
- Nómina (usuario): [`docs/user/nomina.md`](../user/nomina.md)
- Servicio al cliente: [`docs/modules/servicio-cliente.md`](../modules/servicio-cliente.md)
- Carga Listado Maestro (procedimiento, no ejecutado): [`docs/README-CARGA-LISTADO-MAESTRO.md`](../README-CARGA-LISTADO-MAESTRO.md)

---

**Fin del informe gerencial.**
