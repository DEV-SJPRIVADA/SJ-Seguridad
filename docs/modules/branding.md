# Modulo Branding

## Objetivo

Centralizar la identidad visual base de `SJ Master360` (marca corporativa SJ Seguridad) para que cabecera, accesos y futuras vistas reutilicen la misma marca.

## Implementacion actual

- Componente reutilizable: [`resources/views/components/application-logo.blade.php`](c:/laragon/www/SJSEGURIDAD/resources/views/components/application-logo.blade.php)
- Uso en layout de invitados: [`resources/views/layouts/guest.blade.php`](c:/laragon/www/SJSEGURIDAD/resources/views/layouts/guest.blade.php)
- Uso en navegacion autenticada: [`resources/views/layouts/navigation.blade.php`](c:/laragon/www/SJSEGURIDAD/resources/views/layouts/navigation.blade.php)
- Pie de sidebar (desktop): [`resources/views/components/app-sidebar-footer.blade.php`](c:/laragon/www/SJSEGURIDAD/resources/views/components/app-sidebar-footer.blade.php) — nombre, rol, area asignada, cerrar sesion y logo compacto
- Tokens globales de color: [`resources/css/base/001-base.css`](c:/laragon/www/SJSEGURIDAD/resources/css/base/001-base.css) (`:root`)
- Entrada de estilos: [`resources/css/app.css`](c:/laragon/www/SJSEGURIDAD/resources/css/app.css) (solo `@import`, en orden de cascada)
- Tipografía corporativa: **Neue Haas Grotesk Display** (`resources/fonts/nhg-display/`) — Roman 400, Italic 400, Bold 700; token `--font-sans`

## Organización del CSS

Un archivo por área o tablero. `app.css` no contiene reglas: importa las capas en el orden en que se pintan.

| Carpeta | Contenido |
| --- | --- |
| `resources/css/base/` | Chrome de toda la app: tokens, layout, pills, botones, formularios, tablas, shell de listados |
| `resources/css/areas/gestion-humana/` | Tableros de Gestión Humana (Ficha, Cursos, Acreditaciones, etc.) |
| `resources/css/areas/comercial/` | Comercial |
| `resources/css/areas/compras/` | Compras y suministros |
| `resources/css/areas/calidad/` | Documentos de calidad y Servicio al cliente |
| `resources/css/areas/operaciones/` | Operaciones |
| `resources/css/areas/tic/` | TIC |
| `resources/css/areas/admin/` | Administración |
| `resources/css/modules/requisiciones/` | Requisiciones |

El número al inicio del archivo (`098-gh-dashboard.css`) es su puesto en la cascada. El mismo tablero puede tener varias capas porque, en el CSS histórico, otro bloque quedó en medio. La capa de número mayor pisa a la anterior. No se fusionan ni se reordenan: Gestión Humana en productivo depende de ese orden.

Estilo nuevo de un tablero: archivo nuevo en su carpeta e `@import` al final de `app.css`. Ajuste de una clase que ya existe: editar la capa que ya la tiene. Regla: [`.cursor/rules/css-cascade.mdc`](../../.cursor/rules/css-cascade.mdc).

## Paleta corporativa base

Extraida visualmente de la imagen corporativa compartida por el usuario y tomada como referencia oficial inicial:

- `--brand-navy`: `#20214f`
- `--brand-blue`: `#1984c7`
- `--brand-blue-soft`: `#dceffc`
- `--brand-blue-pale`: `#eef7fd`
- `--brand-white`: `#ffffff`
- `--brand-silver`: `#d9d9d9`
- `--brand-steel`: `#9ca3af`
- `--brand-ink`: `#10233f`

## Regla obligatoria de uso

- Toda nueva vista, componente o modulo debe usar primero los tokens `--brand-*` o sus alias `--color-*` definidos en `resources/css/base/001-base.css`.
- No introducir hexadecimales nuevos en vistas o componentes si el mismo resultado puede lograrse con la paleta corporativa.
- Si una nueva pantalla necesita una variacion adicional, primero debe incorporarse como token reutilizable y documentarse en este archivo.
- La tabla de permisos, navegacion, botones principales y elementos de marca deben priorizar `--brand-navy` y `--brand-blue` como colores base.

## Tipografía

| Archivo | Peso / estilo |
| --- | --- |
| `NHG_DSPRO-55-Roman.ttf` | 400 normal |
| `NHG_DSPRO-56-Italic.ttf` | 400 italic |
| `NHG_DSPRO-75-Bold.ttf` | 700 normal |

- Familia CSS: `"Neue Haas Grotesk Display"`
- Token: `--font-sans` en `resources/css/base/001-base.css`
- Tailwind: `theme.extend.fontFamily.sans`
- No cargar Figtree por CDN; las fuentes se empaquetan con Vite

## Formato de fechas en tablas

- **Visualizacion** en tablas, listados DataTables y exportaciones Excel orientadas al usuario: **`dd/mm/yy`** (`App\Support\DisplayDate`, componente Blade `<x-date-table />`).
- **Formularios** (`input type="date"`) y persistencia/API siguen en **ISO `Y-m-d`**.
- Con hora en columna de tabla: **`dd/mm/yy HH:mm`** (`<x-date-table datetime />` o `DisplayDate::dateTime()`).

## Estandar de navegacion (areas, tableros, pestanas)

Los tres niveles de navegacion autenticada usan **el mismo look de pill**:

| Nivel | Clase | Contenedor |
| --- | --- | --- |
| Areas / Procesos (sidebar) | `.sidebar-link` | `.app-sidebar__nav` |
| Tableros del area | `.module-tab` | `.module-strip__inner` |
| Pestanas del modulo | `.module-tab` | `.module-subnav__inner` / `.requisition-subtabs__inner` |

- Estilos compartidos en `resources/css/base/001-base.css` (selectores `.sidebar-link, .module-tab`).
- Estado activo (`.sidebar-link--active`, `.module-tab--active`): fondo `--color-primary` con **borde de acento `#f7a823`**; el pie del sidebar usa el mismo acento en su `border-top`.
- Padding entre botones y contenedor de franja: **`0.2rem`**.
- **Sidebar Procesos (desktop):** scroll de áreas oculto (sin barra visible); botón pill con chevrones (`chevrons-left` / `chevrons-right`) para **colapsar/mostrar** la barra (preferencia en `localStorage` `sj.sidebarCollapsed`). En ≤1024px sigue el select móvil (sin colapso).
- **Tableros del area:** una sola fila (`.module-tabs--scroll`) con scroll horizontal oculto (sin barra visible); flechas laterales (`.module-tabs-scroller`) en desktop y móvil cuando hay overflow; swipe nativo en el track (sin capturar pointer, para no romper clics). Sin wrap a segunda fila.
- No crear otra familia visual para tableros/subnavs; reutilizar estas clases.
- Regla Cursor: [`.cursor/rules/nav-chrome-ui.mdc`](../../.cursor/rules/nav-chrome-ui.mdc).

## Controles de formulario (altura compacta)

Inputs, selects y botones secundarios (`btn--sm`) comparten altura con las pills de navegacion:

| Token | Valor | Uso |
| --- | --- | --- |
| `--control-height-chrome` | `2rem` (32px) | `.form-input`, `.form-select`, `.btn--sm`, filtros |
| `--control-padding-x` | `0.65rem` | Padding horizontal de controles |
| `--control-font-size` | `0.8125rem` | Texto en controles compactos |
| `--control-line-height` | `1.35` | Evita recorte de texto en altura fija |
| `--control-radius` | `12px` | Borde de inputs/selects |

Excepciones documentadas:

- `.form-textarea`: altura libre (multilinea).
- `.form-input--auth`: `52px` en login y pantallas de invitado.
- `.btn` (primario): `44px` para acciones principales.

No reintroducir `min-height` fijos (38px, 42px, etc.) en modulos; usar los tokens anteriores.

## Iconos (Blade Icons)

Toda la UI usa [Blade Icons](https://github.com/blade-ui-kit/blade-icons). No agregar SVG embebidos ni un componente local tipo `<x-lucide-icon name="...">`.

| Uso | Paquete / set | Ejemplo |
| --- | --- | --- |
| Iconos de interfaz | `mallardduck/blade-lucide-icons` | `<x-lucide-search width="18" height="18" aria-hidden="true" />` |
| Marca Excel | `robertboes/blade-selfhst-icons` | `<x-selfhst-microsoft-excel-2013 width="16" height="16" aria-hidden="true" />` |
| Iconos puntuales Remix (pendiente / reabrir) | set local `resources/svg/remix` (prefijo `ri`) | `<x-ri-pass-pending-fill width="24" height="24" aria-hidden="true" />` |

El set Remix local se registra en `AppServiceProvider`. Para un icono Lucide nuevo, usar el componente del paquete (`<x-lucide-{nombre} />`); no copiar paths SVG a Blade.

## Botones icon-only

Un solo look. Regla Cursor: [`.cursor/rules/icon-buttons-ui.mdc`](../../.cursor/rules/icon-buttons-ui.mdc).

| Contexto | Clases | Uso |
| --- | --- | --- |
| Chrome / filtros / toolbar / modales | `.req-manage-filters__icon-btn` + `--primary` \| `--ghost` \| `--danger` | Filtrar, limpiar, export, import, nuevo, cerrar |
| Acciones de fila | `.cursos-catalogo-page__icon-btn` (+ `--danger` / `--success` / `--disabled`) | Editar / eliminar / carta / acción no disponible |

| Accion | Variante | Icono |
| --- | --- | --- |
| Filtrar | `--primary` | `lucide-search` |
| Limpiar / cerrar | `--ghost` | `lucide-x` |
| Exportar | `--ghost` | `selfhst-microsoft-excel-2013` |
| Importar / masivos | `--ghost` | `lucide-upload` |
| Nuevo | `--primary` | `lucide-plus` |
| Elegir archivo | `--ghost` | `lucide-file-up` |
| Editar (fila) | `cursos-catalogo-page__icon-btn` | pencil |
| Ver solicitud / ver (fila) | `cursos-catalogo-page__icon-btn` | eye |
| Ver formulario / Ver Rq (fila) | `cursos-catalogo-page__icon-btn` | file-text |
| Descargar reporte de importacion | `--ghost` | `lucide-download` |
| Confirmar / Entendido (modal) | `--primary` | `lucide-check` |
| Eliminar (fila) | `…--danger` | trash-2 |

Obligatorio: `title` + `aria-label`. Prohibido crear `*{modulo}*__icon-btn` o usar `ficha-empleados-filters__bulk-icon` en codigo nuevo.

**Resultado de importacion:** el componente compartido `<x-import-result-modal>` muestra el resumen de toda carga masiva (conteos + filas fallidas) y ya usa icon-buttons canonicos (`--ghost` descargar reporte / cerrar, `--primary` entendido). Acepta `download-route` + `download-params` (array; util cuando la ruta lleva `{module}`) y `import_result.skipped_label` para renombrar el conteo de omitidos cuando no son errores. El resumen no debe mostrarse como alerta superior de la pagina.

## Calidad al crear tableros / pantallas nuevas

**Objetivo:** el front de una feature nueva debe salir al mismo nivel que cuando se **mejora** una vista existente. Prohibido entregar Blade “mínimo viable feo” y posponer el look.

Regla Cursor (obligatoria para agentes): [`.cursor/rules/module-ui-quality.mdc`](../../.cursor/rules/module-ui-quality.mdc).

### Método

1. Elegir una **pantalla referencia** del mismo tipo (listado, dashboard, modal import, subnav) y clonar su shell (`req-manage-page`, filtros `details`, toolbar icon-only, DataTables, modales opacos).
2. Reutilizar tokens `--brand-*`, alturas `--control-*`, pills `.module-tab`, `<x-searchable-select>`, icon-btn canónicos.
3. No inventar tipografías, gradientes ajenos, Select2, ni `{modulo}__icon-btn`.
4. Cerrar con checklist de `module-ui-quality.mdc` (+ `dashboard-ui.mdc` si es dashboard) + `npm run build` si hubo CSS/JS + smoke DevTools si hay UI.

### Referencias Blade

| Tipo | Vista modelo |
| --- | --- |
| **Dashboard KPI + ApexCharts** | `areas/gestion_humana/dashboard.blade.php` + `resources/js/gh-area-dashboard-charts.js` (regla [`.cursor/rules/dashboard-ui.mdc`](../../.cursor/rules/dashboard-ui.mdc)) |
| Listado + filtros + DT | `areas/gestion_humana/desvinculaciones/seguimientos.blade.php` |
| Listado cursos | `areas/gestion_humana/cursos/registros.blade.php` |
| Import modal | `areas/gestion_humana/formacion/formaciones.blade.php` (+ partial import) |
| Resultado de import (modal compartido) | `resources/views/components/import-result-modal.blade.php` |
| Subnav tablero | `areas/gestion_humana/desvinculaciones/partials/subnav.blade.php` |

## Guía lateral de formularios (`<x-form-aside-guide>`)

Tarjetas de la columna derecha de formularios y detalles: "Antes de enviar", "Qué pasa después", "Resumen", "Al editar", "Recordatorio". **No** se escriben a mano: se usa el componente compartido.

| Pieza | Ubicación |
| --- | --- |
| Componente | `resources/views/components/form-aside-guide.blade.php` |
| CSS | `resources/css/base/120-base.css` (`.form-aside-guide*`, `.form-aside-panel`) — chrome compartido, capa 120 |
| Columna | Cada módulo conserva su `. {modulo}-form-aside` (sticky + breakpoint propios) |

Props: `title`, `subtitle`, `icon` (nombre Lucide: `list-checks`, `route`, `info`), `items` (array) y `numbered` (pasos). Sin `items`, el componente usa el slot con `<li class="form-aside-guide__item">`, para ítems con enlaces, `<strong>` o `@if`.

```blade
<x-form-aside-guide title="Antes de enviar" subtitle="Reduce devoluciones." icon="list-checks" :items="['Punto uno.', 'Punto dos.']" />
<x-form-aside-guide title="Qué pasa después" icon="route" numbered :items="['Primero.', 'Segundo.']" />
```

### Tarjetas laterales que no son guías

Historiales, resumen, acciones o formularios cortos del `aside` usan `<div class="panel form-aside-panel">`. La clase `.form-aside-panel` aplica el **mismo acabado** (borde, sombra en capas, franja de acento superior de 3px, header con tinte degradado y elevación en hover) **sin imponer estructura interna**: el contenido sigue siendo libre.

```blade
<aside class="req-form-aside">
    <div class="panel form-aside-panel">
        <div class="panel__header">…</div>
        <div class="panel__body">…</div>
    </div>
</aside>
```

Aplicada en: requisiciones (`edit`, `tracking/view-rq`), Compras (`show`, panel de autorización, catálogo de IVA), Calidad Planeación (`version-history` solo cuando va en el aside) y TIC (`show`, rail de acciones).

**Regla:** la franja de acento se dibuja con `background-image` y `background-size: 100% 3px`, **no** con `::before` + `overflow: hidden`. `overflow: hidden` recortaría los desplegables de `<x-searchable-select>` (son `position: fixed`, pero dentro de un ancestro recortado pierden clic en algunos navegadores). No reintroducirlo.

Migradas: Compras (create/edit/show/orders/procesamiento/evaluación), Suministros (create/show), Requisiciones (create/edit), Calidad (Planeación y Servicio al cliente), TIC (Solicitudes de desarrollo) y Comercial (servicios y detalle de cliente). **Gestión Humana no se tocó**: no usa estas tarjetas y sus capas CSS siguen intactas.

## Regla de mantenimiento

Si cambia el logo oficial de la empresa, la actualizacion debe hacerse primero en el componente `application-logo` para evitar inconsistencias entre pantallas.

## Riesgos

- Cambios directos en vistas individuales pueden duplicar branding y desalinear la identidad visual.
- Si en el futuro se agrega un archivo raster o vector oficial, este documento debe actualizarse para indicar su ubicacion y formato fuente.
- Inventar clases de icon-btn por modulo rompe el estandar; migrar a las clases canónicas.
- Entregar UI genérica en el primer slice obliga a rediseños posteriores; la regla `module-ui-quality` evita ese ciclo.
- Reordenar un `@import` de `resources/css/app.css`, o meter el CSS de un tablero en el archivo de otro, cambia lo que se pinta en Gestión Humana aunque el selector sea el mismo.
