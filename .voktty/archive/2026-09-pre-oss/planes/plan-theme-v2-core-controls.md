# Theme V2 — cobertura visual de primitives Core

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO**. Cerrado y archivado.
> Evidencia: las cuatro familias de `TVC-500` existen token a token en
> `src/Themes/ThemeSchema.php` (`richEditor` :414, `tagInput` :417, `calendar` :420,
> `dataGrid` :423); la regresion declarada esta en el codigo
> (`'markerContent' => '{semantic.status.warning}'`, :415) y la ruta canonica
> corregida tambien (`'optionSelected' => '{semantic.surface.selected}'`, :204).
> Cero literales de color: todos los tokens resuelven contra `{semantic.*}`/`{primitive.*}`.
> Las seis fronteras de "Quedan fuera" son planes independientes, no deuda de este.
> No queda trabajo de codigo. El smoke contra tenant remoto es comprobacion de
> despliegue, no deuda del contrato.
<!-- /auditoria-planes -->

Estado: cerrado técnicamente, 2026-08-12.

## Objetivo

Eliminar colores, bordes, radios y focos físicos de las primitives visuales del
core para que Theme V2 gobierne su presentación, sin cambiar contratos de
datos, formularios, HTMX, rutas ni runtime de cada primitive.

## Decisión de arquitectura

- Theme V2 es dueño de los tokens de componente y de los estados visuales.
- CorePines y wrappers especializados son dueños de markup, semántica,
  accesibilidad, portalización y ciclo de vida.
- La superficie consumidora decide solamente composición, ancho y densidad;
  ningún token global fuerza todos los controles a ocupar una fila completa.
- Nexo Foundation es la referencia base. Los temas existentes heredan defaults
  seguros desde el esquema; no se reescriben sus JSONs en bloque.

## Inventario y olas

| Ola | Familias | Estado | Criterio de salida |
| --- | --- | --- | --- |
| TVC-100 | `input`, `choice` nativo y `CoreSelect` PineUI; piloto Accesibilidad | Cerrado | checkbox, select nativo y buscable reaccionan al tema activo y conservan foco/valor/FormData |
| TVC-200 | tabs, tooltip, context menu, hover card y rating | Cerrado | no quedan colores físicos en estados interactivos de estas primitives |
| TVC-300 | CoreDatepicker, CoreFilePond, slideover y Floating View | Cerrado | overlays y herramientas portalizadas consumen el mismo lenguaje Theme V2 |
| TVC-400 | Theme Studio, pruebas de cobertura y retirada de hardcodes | Cerrado | Studio expone tokens curados; guardrails y contrastes pasan para todos los temas |
| TVC-500 | CoreRichEditor/EditorJS, CoreTagify, FullCalendar y Tabulator | Cerrado | wrappers, dropdowns y overlays consumen contratos de componente sin alterar valor, eventos ni lifecycle |

## Barrido de cobertura 2026-08-12

La expansión TVC-500 añade `component.richEditor`, `component.tagInput`,
`component.calendar` y `component.dataGrid`. El esquema aporta defaults
semánticos a todos los temas y Nexo Foundation concreta la referencia visual.
Theme Studio expone ocho decisiones curadas (superficie/editor, toolbar, chip,
acento, hoy, evento por defecto, cabecera y hover de fila). También se conecta
el `focusShadow` de Rating que ya existía, se corrige la ruta canónica
`component.select.optionSelected` y el shell publica `appearance`,
`color-scheme` y `theme-color` desde el tema activo.

Quedan fuera, con causa identificada:

| Superficie | Cobertura actual | Próxima frontera contractual |
| --- | --- | --- |
| Leaflet / CoreGeo | popup básico usa semánticos; controles, attribution y chrome no tienen `component.map` | separar chrome temable de tiles/proveedor, que no deben recolorearse globalmente |
| elFinder | stylesheet físico y documento/iframe propio | propagar un paquete reducido de variables al documento hijo antes de sustituir su piel |
| CoreChat editor | shell/composer heredan card/semantic; editor interno mantiene bundle propio | inventariar estados del editor sin mezclar protocolo de chat ni streaming |
| GrapesJS y Excalidraw | editores especializados con DOM y temas propios | contrato por adaptador, no reglas globales de `theme-runtime-v2.css` |
| FullCalendar por dominio | chrome y evento por defecto cubiertos; clases `crm-cal-*` conservan colores funcionales | mapear categorías a intención/data tokens sólo cuando Calendario formalice esa semántica |
| Tabulator por módulo | tabla, selección, footer, menú y popup cubiertos; formatters locales pueden fijar piel | retirar hardcodes únicamente dentro de una ola del módulo consumidor |

QR, Motion, Confetti e IMask no se consideran gaps visuales de Theme V2: son
capacidades de comportamiento o salida y no poseen una superficie persistente
que el tema deba gobernar.

## Cierre visual 2026-08-12

Un smoke automatizado en Chromium ejercitó Nexo Foundation y Motor Bike a
1440 px y 400 px. La preview de Theme Studio y los controles reales quedaron
sin desbordamiento horizontal ni errores de página. Se comprobaron montaje,
piel, contraste y ciclo básico de CoreSelect PineUI, CoreDatepicker,
CoreFilePond, Slideover, Floating View, CoreRichEditor/EditorJS, CoreTagify con
dropdown, FullCalendar y Tabulator con selección.

El smoke descubrió y cerró dos regresiones antes de dar por finalizada la ola:

- el marcador del editor carecía de color de contenido contractual en temas
  oscuros; `component.richEditor.markerContent` cubre ahora ese par de
  contraste;
- CoreTagify leía el valor inicial después de que Tagify sustituyera el CSV por
  JSON e ignoraba `dropdownEnabled: 0`; el wrapper conserva el valor fuente
  antes del montaje y respeta el umbral cero.

La previsualización de Theme Studio representa ya las cuatro familias TVC-500,
por lo que sus ocho decisiones curadas tienen feedback visual inmediato. No se
ejecutó el smoke contra un tenant remoto autenticado porque este workspace no
conserva su contraseña; queda como comprobación de despliegue y no como deuda
del contrato del framework.

## Alcance inicial permitido

- `src/Themes/ThemeSchema.php`, `ThemeResolver.php` y Nexo Foundation.
- `assets/css/theme-runtime-v2.css`, `assets/css/core-pines.css` y el CSS local
  del piloto de Accesibilidad.
- `admin.php` sólo para adoptar markup CorePines de controles.
- Contratos, pruebas de Theme/CorePines y continuidad.

## Exclusiones

- No se modifican endpoints, persistencia, permisos ni JavaScript de valor de
  CoreSelect.
- No se cambian módulos externos ni overlays vanilla locales hasta su ola.
- No se sustituye el `<select>` fuente ni se reintroduce Virtual Select.

## Verificación

- Contrato de Theme V2 y contraste contextual.
- Runtime CoreSelect existente y nuevo contrato visual de controles.
- `php -l`, `node --check`, `git diff --check` y `graphify update .`.
- Smoke autenticado: Accesibilidad con Nexo Foundation y un tema alternativo;
  seleccionar/limpiar checkbox, abrir y buscar un CoreSelect PineUI y comprobar
  foco por teclado.

## Siguiente paso

Iniciar el análisis medido de rendimiento, caché, carga SPA y runtime general
del CRM. `component.map` y las demás fronteras inventariadas requieren planes
independientes y no reabren este cierre.
