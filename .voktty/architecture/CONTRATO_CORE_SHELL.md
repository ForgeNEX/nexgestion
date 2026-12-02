# CoreShell — contrato del marco persistente del CRM

Estado: contrato vigente. Escrito en `CRMUI-010` como caracterización;
geometría, cabecera y primer pintado actualizados en `CRMUI-020b`, rail
primario + panel contextual en `CRMUI-020c`, **rail conmutador de grupos**
(sin flyouts) en `CRMUI-020d`, y **organización del rail y del panel** (un
solo botón de colapso, pines como franja de accesos directos, familias CRM
básico/Colateral, botón propio de módulo por umbral y desbordamiento a "Más")
en `CRMUI-020e`. `CRMUI-020f` hizo el arrastre de esa franja seguro en
táctil (`matchMedia('(pointer: fine)')`). `CRMUI-020g` retiró la franja: con
el rail ya sin navegar (`CRMUI-020d`), un pin y un botón de grupo hacían lo
mismo, y varios pines apuntaban al mismo grupo, así que el rail mostraba
botones repetidos sin destino propio — el rail pasó a ser **una sola lista de
áreas**, calcada de `referencias/dashboard.html`. `CRMUI-020h`, 2026-09-06,
cierra dos huecos que dejó esa simplificación: **icono único por área**
(`ClickupSidebarCatalog::assignUniqueAreaIcons()`, determinista y estable) y
**reordenación del rail** (arrastrar áreas, `ClickupSidebarPins` reconvertida
con un namespace de almacenamiento propio para el orden de áreas).
`CRMUI-053`, 2026-09-06, corrige seis puntos del smoke visual: **logo del
proyecto arriba del rail** (`.crm-brand-logo`, reutilizado de `admin.php`, en
la posición que ocupaba el botón de expandir); **retirada del botón de
expandir del rail** (`.clickup-rail-expand`: pulsar cualquier botón de grupo
estando colapsado ya expandía, así que era redundante); **NAVEGACIÓN y
ACCIONES pasan de dos secciones apiladas a dos pestañas** en la cabecera del
panel; **ACCIONES se amplía** con atajos `type: 'link'` con estado concreto
(`WorkspaceMenuCatalog::actionShortcutsForViews()`), no sólo altas rápidas;
**el shell baja al mismo plano visual que el lienzo en escritorio** (retira la
elevación `--nxg-z-shell`/box-shadow que sostenía los flyouts, ya retirados en
`CRMUI-020d`, y alinea el borde del panel al de la topbar); y **el grupo
Colateral se retira** (sólo alojaba Informes, reasignado a Espacios).

**Retirada de la personalización del sidebar**, 2026-09-07: se elimina por
completo la línea `CRMUI-020d`→`CRMUI-020h` de pines y reordenación —arrastre
del rail, menú contextual, pines por usuario, orden por usuario y "aplicar a
todos" (ni el de usuario ni el de administrador)—. La razón no es de estilo:
esa capa era un SEGUNDO dueño de la composición del sidebar, superpuesto al
que ya existía (el catálogo de módulos instalados y los permisos del grupo).
Con dos dueños, la misma pregunta —"¿qué sale en el rail y en qué orden?"—
tenía dos respuestas posibles según la fila de `user_settings` de cada
cuenta, y ninguna pantalla de administración podía enseñar el resultado real
de nadie. El sidebar pasa a estar determinado **únicamente** por el catálogo
instalado y los permisos del grupo; el único sitio donde se ordena es el
editor de catálogo de `views/configuracion_sidebar.php` ("Estructura de
menús"). Se borran `src/UI/ClickupSidebarPins.php`,
`actions/usuarios/sidebar_clickup_pin.php` y
`actions/modulos/save_sidebar_desktop_defaults.php` con su pestaña "Vista
PC"; desaparecen los runtimes `__clickupPinContextMenu` y
`__clickupSidebarSortRuntime` con sus guards. Sobrevive intacto
`__clickupSidebarActiveState`, que comparte bloque `<script>` con ellos.
Programa: `planes/activos/plan-mini-dashboard-core-cuatro-bloques.md`.

**Topbar más compacta**, 2026-09-07: `component.topbar.height` baja de
`56px` a `44px` (`src/Themes/ThemeSchema.php`, preset `legacy-default`; el
tema instalado `themes/nexo-foundation.json` no declara `topbar.height`
propio, así que hereda el valor del schema vía `extends: enterprise` →
`ThemeResolver::merge` con `legacy-default`). `--nxg-topbar-height`
(`assets/css/theme-runtime-v2.css:24`) actualiza su fallback local al mismo
valor. `admin.php` (`#workspace-header`) reduce su padding vertical de `py-2`
a `py-0.5` para que el contenido más alto de la cabecera (`.topbar-search-trigger`
y `.topbar-tool-cluster`, ambos `2.25rem`/36 px) quepa dentro de los 44 px sin
forzar la barra a crecer por dentro.

**Breadcrumb contextual**, 2026-09-11: la topbar de escritorio retira la
marca textual y los menús `CRM` / `Módulos` / `Acciones`. En su lugar,
`core_workspace_context_nav.php` publica una miga semántica de hasta tres
niveles (módulo + vista padre + vista actual), compuesta según el patrón
PineUI: los ancestros son enlaces HTML/HTMX y la vista actual es sólo
`aria-current="page"`. La ubicación se deriva de manifiestos y permisos mediante
`GestorModulos::obtenerContextosNavegacionVistas()`; no usa el historial como
jerarquía ni mantiene un catálogo visual propio. La única representación
icónica es la casa fija que siempre apunta al Panel global; la
`root_view` de un módulo sólo describe su jerarquía interna. No existe
desplegable ni acción «Subir a …» en esta superficie.
Como la topbar persiste mientras `#main-content` hace swaps, el runtime captura
el clic primario de sus ancestros y entrega a HTMX la URL resuelta en ese
instante; no basta con mutar `hx-get`, porque HTMX conserva el handler montado
en la primera vista. `href` sigue siendo el fallback documental sin HTMX y los
clics modificados conservan su comportamiento nativo.
Las acciones rápidas permanecen en el panel lateral y las
utilidades persistentes permanecen a la derecha de la topbar.
Medios es una de esas utilidades: su icono se muestra junto a Launchpad sólo
con `media.ver` y abre el modal CorePines global `#media-utility-modal` sobre
la vista actual. La cabecera móvil ofrece el mismo acceso. Cerrar el modal no
navega; la ruta `view=media` sigue disponible como compatibilidad directa.

La excepción es únicamente el `dashboard` raíz del CRM: ya es la pantalla de
inicio y no muestra una miga artificial `CRM / Panel`. Conserva un placeholder
invisible, fuera del árbol accesible, para mantener alineadas las utilidades de
topbar. Las raíces de módulos externos sí conservan su contexto de módulo.

El tercer nivel no se infiere desde el fragmento: requiere una vista real
`menu:false` con `parent_view` en el manifiesto. `cliente_ficha` y
`prospecto_ficha` y `tickets_view` son consumidores core. Una ficha puede
declarar dentro de `#main-content` un único nodo oculto
`data-workspace-breadcrumb-label="…"`: el runtime usa ese texto seguro como
último nivel en vez del título genérico de la vista. Es opt-in para que un
módulo externo pueda proyectar su entidad sin acoplarse al shell; sin nodo se
conserva el título del manifiesto. Sus rutas antiguas
`clientes|prospectos&modo=detalle` permanecen como aliases GET sin acción en
`ProfileDetailRoutes`; las mutaciones conservan sus endpoints históricos. Las
rutas canónicas y las pestañas hacen push de URL para que el shell persistente
pueda resolver la jerarquía también después de un swap HTMX.

Este documento es el **dueño único** de la geometría, los estados y el
lifecycle del shell persistente (rail/sidebar, topbar, lienzo, drawer móvil y
overlays de nivel shell). Ningún otro documento repite estos datos: KPI,
listados, heroes y toolbars enlazan aquí y conservan su propio dueño.

Fue escrito **antes** de tocar markup. Describe el estado real en `bc2bd87` y
el destino aprobado, y su sección final es el criterio de aceptación medible
del lote `CRMUI-020`. La prueba de caracterización que lo acompaña es
`tests/core_shell_contract_test.php`.

## 1. Regiones y ownership

Los identificadores de esta tabla son **contrato público**: los consumen CSS,
JavaScript, HTMX, pruebas de contrato y fragmentos de servidor. No pueden
renombrarse ni desaparecer en un rediseño; sólo puede cambiar su composición
interna.

| Región | Selector contractual | Dónde se declara | Dueño del contenido |
|---|---|---|---|
| Cabecera móvil | `#workspace-mobile-header` (`lg:hidden`) | `admin.php:1297` | `admin.php` |
| Contenedor raíz del shell | `#app-shell` | `admin.php:1320` | `admin.php` |
| Backdrop del drawer | `#mobile-sidebar-backdrop` | `admin.php:1323` | `admin.php` |
| Contenedor lateral de escritorio | `#sidebar-clickup-shell` | `admin.php:1337-1341` | `admin.php` (envoltorio) |
| Rail primario, 56 px — conmutador de grupos | `.clickup-shell` (`<aside>`), botones `[data-clickup-rail-group]` | `views/partials/sidebar_clickup_rail.php` | ese partial |
| Panel contextual, 224 px — menú del grupo activo | `.clickup-context-panel` (`<aside>`), `[data-clickup-context-panel="1"]`, grupos `[data-clickup-panel-group]` | `views/partials/sidebar_clickup_panel.php` | ese partial |
| Orquestador del lateral | datos, `<style>`, `<script>` y los dos `include` | `views/sidebar_clickup.php` | `views/sidebar_clickup.php` |
| Drawer móvil legacy | `<div class="lg:hidden">` + `#sidebar-menu-container` | `admin.php:1342-1382` | `views/sidebar_menu.php` / `views/sidebar_admin_menu.php` |
| Carril lateral legacy — escritorio y drawer móvil | `#legacy-sidebar-shell` (`.nxg-rail`, `data-sidebar-rail`) | `admin.php`, rama `else` de `$sidebar_style` | `views/sidebar_menu.php` + `assets/css/crm-compact-base.css` |
| Columna de trabajo | `#workspace-main` | `admin.php:1496` | `admin.php` |
| Topbar de escritorio | `#workspace-header` con `data-ds-component="app-topbar"` | `admin.php:1499` | `admin.php` |
| Breadcrumb contextual de la topbar | `#workspace-context-nav`, `#workspace-breadcrumb`, `#workspace-breadcrumb-catalog` | `views/partials/core_workspace_context_nav.php` | ese partial + `GestorModulos` |
| Utilidades de la topbar | `#topbar-icons-container` | `admin.php:1516` | `views/topbar_icons.php` |
| Lienzo de vistas | `#main-content` | `admin.php:1618` | la vista cargada por HTMX |
| Overlay Spotlight | `#spotlight-modal`, disparador `[data-spotlight-open]` | `admin.php:1650` | `admin.php` |
| Overlay accesibilidad | `#accessibility-modal` | `admin.php:1678` | `admin.php` |
| Overlay Launchpad | `#launchpad-overlay`, disparador `[data-launchpad-open]`, catálogo `#launchpad-catalog` | `admin.php:1704`, `admin.php:1731` | `views/partials/launchpad_catalog.php:77` |
| Utilidad global de Medios | `#media-utility-modal`, disparador `[data-media-utility-open="1"]` | `admin.php`, junto a Launchpad y en cabecera móvil | `views/partials/media_utility.php` + Modal CorePines |

Atributos de `#main-content` que forman parte del contrato y no pueden
retirarse (`admin.php:1618`): `hx-history-elt` (historial HTMX),
`hx-sync="this:replace"` (aborto de carreras entre swaps),
`data-ds-page-root="1"`, `data-ds-page` y `data-ds-view-family` (resolución
Theme V2 por vista).

### Independencia de inclusión

`admin.php` incluye el sidebar y la navegación contextual como superficies
independientes. El breadcrumb ya no consume `$menu_modular` producido durante
el render del sidebar: obtiene su catálogo autorizado directamente de
`GestorModulos`. Cambiar el orden no puede vaciar su contenido.

## 2. Geometría: medida → token → definición única → consumidores

La regla es: **una medida, una definición**. Un literal de ancho, alto o
padding del shell fuera de su bloque de definición es un defecto de contrato.

El bloque de definición es uno solo:
`assets/css/theme-runtime-v2.css`, el `:root` de cabecera del archivo. Se
declara en `:root` y no bajo `html[data-ds-v2="1"]` porque el archivo también
lo cargan `portal.php`, `theme_preview.php` y `public/formularios_form.php`,
donde el tema puede estar desactivado. En cada variable el valor lo manda el
token Theme V2 y el literal actúa **sólo** como fallback local.

| Medida | Variable única | Token que la alimenta | Consumidores |
|---|---|---|---|
| Rail primario, 56 px | `--sidebar-clickup-rail-width` | `component.sidebar.railWidth` → `--ds-component-sidebar-railwidth` | derivadas de abajo |
| Panel contextual, 224 px | `--sidebar-clickup-panel-width` | `component.sidebar.panelWidth` → `--ds-component-sidebar-panelwidth` | `views/sidebar_clickup.php` (`.clickup-context-panel`), derivadas de abajo |
| Ancho colapsado, 56 px | `--sidebar-clickup-collapsed-width` = rail | — | `admin.php` (`#sidebar-clickup-shell`), `views/sidebar_clickup.php` (`.clickup-shell`) |
| Ancho expandido, 280 px | `--sidebar-clickup-expanded-width` = `calc(rail + panel)` | — | `admin.php` (`.is-expanded` y el puente de primer pintado) |
| Altura de la cabecera, 44 px | `--nxg-topbar-height` | `component.topbar.height` → `--ds-component-topbar-height` | `admin.php` (`#workspace-header`), `assets/css/theme-runtime-v2.css`, `--nxg-toast-top-safe` en `assets/css/crm-compact-base.css` |
| Padding del lienzo, 24 px / 32 px ≥768 px | `--nxg-canvas-padding` | — (alineado con `p-6 md:p-8` de `referencias/dashboard.html`) | `admin.php` (`#main-content`) |
| Breakpoint del shell, 1024 px | utilidades `lg:` y `@media (min-width: 1024px)` | — | todo el shell; se mantiene como único corte |

`component.sidebar` **no** declara `width` ni `collapsedWidth`. Es
deliberado: 35 de los 41 temas retirados declaraban `width: 248px` y
`collapsedWidth: 72px` como tokens huérfanos, sin consumidor, porque el schema
nunca definió esas claves. Registrarlas haría que cualquier tema futuro
copiado de aquéllos impusiera 248/72 y rompiese el shell en silencio. El único
tema instalado, `themes/nexo-foundation.json`, no las conserva.
`tests/core_shell_contract_test.php` §7.1 lo comprueba sobre todos los temas
instalados.

### Duplicaciones retiradas en `CRMUI-020b`

- Definición del ancho en `views/sidebar_clickup.php` (`52px`/`172px` sobre
  `.clickup-shell`): la vista ya sólo consume la variable.
- Fallbacks literales `var(..., 52px|172px)` en `admin.php` y en los `left` de
  los flyouts de `assets/css/crm-compact-base.css`.
- `left` del dock fijo `#workspace-header` y su variante
  `body:not(.admin-workspace):has(#sidebar-clickup-shell.is-expanded)`:
  desaparecen con la cabecera en flujo (más abajo), no quedan reglas muertas.
- Alturas concurrentes de la cabecera: `min-height: 3rem` en `admin.php`,
  fallback `52px` y `min(..., 48px) !important` en `theme-runtime-v2.css`,
  `min-height: 2.65rem` del dock, y el token del schema a `64px`.
- Padding del lienzo concurrente: clases `p-4 md:p-5 xl:p-6` del markup,
  `clamp(1rem, 1.4vw, 1.5rem) !important` y el bloque de densidad de escritorio
  de `theme-runtime-v2.css`, el override móvil `spacing-md` del mismo archivo, y
  el `padding-top: 4.25rem !important` compensatorio del dock. Se conserva
  `padding-bottom: calc(1rem + var(--nxg-bottom-safe))`.

`body.admin-workspace #main-content` mantiene su propio `padding-left/right`
(y el ajuste de Configuración): es una variante de modo, no una segunda
definición del padding base.

Fuera de alcance y pendiente: `assets/css/crm-help.css` sigue leyendo
`var(--ds-component-topbar-height, 52px)` para el alto máximo del panel de
ayuda. Es un fallback en un archivo ajeno a este lote; cuando se toque, debe
pasar a `--nxg-topbar-height`.

### Quién crece al expandir (`CRMUI-020c`)

Quien pasa de 56 a 280 px es **`#sidebar-clickup-shell`**, no el rail. Dentro,
en flujo horizontal:

- `.clickup-shell` mide **siempre** `--sidebar-clickup-collapsed-width` (= rail).
  Conserva `:class="sidebarExpanded ? 'is-expanded' : ''"` sólo para orientar el
  chevron del toggle; esa clase ya no cambia su anchura, ni en la vista ni en el
  puente de primer pintado de `admin.php`.
- `.clickup-context-panel` aporta `--sidebar-clickup-panel-width` y su cabecera
  mide `--nxg-topbar-height`, así que alinea con `#workspace-header`.
- En escritorio el panel permanece en flujo mientras el shell anima su ancho:
  su caja flexible se reduce hasta cero y recorta el contenido, evitando que
  aparezca un hueco oscuro al colapsar. Al terminar la transición queda oculto
  con `visibility: hidden`; Alpine aplica `inert` inmediatamente para retirar
  sus controles del teclado. Bajo 1024 px conserva `display: none` y no duplica
  el drawer móvil.
- `.clickup-main-item__label` deja de expandirse: las etiquetas viven en el
  panel y en el rail quedan sólo como texto accesible del icono. Con ello
  desaparece el tope de `112px` pensado para el rail de 172 px y, con él, el
  hueco a la derecha de los iconos.
- Los botones de grupo del rail usan CorePines Tooltip en la variante
  `navigation`, a la derecha del icono. Muestran etiqueta, número de accesos y
  hasta tres destinos del catálogo ya filtrado por permisos, más el resto como
  contador; el mismo resumen queda en `aria-describedby`. El clic conserva
  `setSidebarGroup()` mediante `data-tooltip-click="passthrough"`, y el globo
  nativo de `title` no se emite. El botón de perfil usa la misma presentación.

`--sidebar-clickup-expanded-width` sigue siendo la anchura del contenedor
expandido. Sus consumidores en `assets/css/crm-compact-base.css` (los `left` de
los flyouts) desaparecieron con los flyouts en `CRMUI-020d`: hoy la variable la
consume únicamente `admin.php` (`.is-expanded` y el puente de primer pintado).

### Cabecera en flujo (`CRMUI-020b`)

`#workspace-header` es una **cabecera en flujo** dentro de `#workspace-main`,
no un dock flotante:

- `position: relative`, `flex: 0 0 auto`, alto `var(--nxg-topbar-height)`
  (44 px), fondo plano y `border-bottom` sutil.
- **Sin** `position: fixed`, `left` calculado, `border-radius`, sombra ni
  `backdrop-filter`. El markup perdió `bg-surface/80 backdrop-blur-md` y ganó
  `shrink-0`; el resto de su contenido es intacto.
- **No es `sticky`**: quien scrollea es `#main-content` (`overflow-y-auto`),
  no el `body` — `#app-shell` mide `100dvh` y el `body` va `overflow-hidden`.
  La cabecera es hermana del contenedor que scrollea, así que nunca sale de
  vista y `sticky top-0` sería inerte. Se deja estática a propósito.
- `positionFloatingTopMenu` (`admin.php`) sigue siendo válido: portaliza el
  menú a `body`, lo posiciona con `getBoundingClientRect()` del disparador en
  coordenadas de viewport y escucha `scroll` en captura, así que no dependía de
  que la cabecera fuese fija.
- `--nxg-toast-top-safe` sigue significando "por debajo de la cabecera" y ahora
  se deriva de `--nxg-topbar-height` en lugar de repetir `4.5rem`. El valor
  resultante es el mismo (44 px + 1rem).

En `body.admin-workspace` la cabecera ya estaba en flujo; el lote sólo unifica
su altura y le retira el desenfoque.

### Capa del shell en escritorio (`CRMUI-053`)

`--nxg-z-shell` (170, `assets/css/crm-compact-base.css`) elevaba en conjunto
`#workspace-header` **y** `#sidebar-clickup-shell` sobre el lienzo en
escritorio. Esa elevación conjunta sostenía los flyouts del rail, retirados
en `CRMUI-020d`; sin ellos, el shell lateral no necesita quedar por encima
de `#main-content` — es un hermano en flujo dentro de `#app-shell` (`display:
flex`, `align-items: stretch`), no una capa flotante. `CRMUI-053` retira
`#sidebar-clickup-shell` de esa capa (queda a `z-index: auto`, sin la
utilidad `z-[170]` en `admin.php`) y retira también el `box-shadow: 12px 0
40px …` que el puente Theme V2 aplicaba a `#sidebar-clickup-shell`/
`#legacy-sidebar-shell`: una sombra de esa envergadura es justo lo que hacía
leer el shell como una pieza pegada encima del lienzo en vez de la misma
superficie. **La topbar conserva** su capa (`#workspace-header { z-index:
var(--nxg-z-shell) }`, único selector bajo `@media (min-width: 1024px)` que
la usa): sus desplegables (CRM, Módulos, Acciones) siguen necesitando quedar
por encima del lienzo.

Lo que la capa retirada sostenía sigue protegido por otra vía, sin
necesitar la elevación del contenedor completo:

- **Drawer móvil**: subárbol propio (`<div class="lg:hidden">…</div>`,
  `admin.php`), fuera de `#sidebar-clickup-shell` por completo — su `z-50`
  no depende de esta capa.
- **Menú de perfil** (`.core-pines-navmenu` del pie del rail): `position:
  absolute` con `z-index: 421` inline, misma lógica.
- **Contrato de overlays**: `--nxg-z-modal` (1000) y `body.crm-overlay-active`
  no cambian — siguen por encima de cualquier capa del shell, con o sin la
  elevación retirada.

`tests/modal_layering_contract_test.php` fija estos literales y comprueba que
`#sidebar-clickup-shell` **no** vuelve a compartir `--nxg-z-shell` con la
topbar.

El borde inferior de la cabecera del panel contextual (`.clickup-context-panel__header`,
§5) también se alineó al de la topbar: `--clickup-panel-border` puenteaba
`--ds-semantic-border-subtle` (un token distinto del que usa
`#workspace-header`, `--ds-component-topbar-border` = `semantic.border.default`
en `themes/nexo-foundation.json`), así que aunque ambas cabeceras miden 44 px
sus bordes no coincidían pixel a pixel. Ahora `--clickup-panel-border` puentea
directamente `--ds-component-topbar-border`: el borde del panel (cabecera y
borde derecho) es el mismo valor resuelto que el de la topbar, en vez de un
segundo valor que compite con él. El fallback sin tema (`data-ds-v2="0"`) pasó
de `color-mix(in srgb, var(--color-secondary) 16%, transparent)` a `10%`,
igualando la opacidad de la utilidad Tailwind `border-secondary/10` que usa
`#workspace-header`. El rail (`.clickup-shell`) conserva su propio
`border-right` sobre `--sidebar-clickup-divider`: pertenece a la paleta
oscura de `component.sidebar` (navegación), una familia de superficie
distinta de la clara del panel/topbar (`component.topbar`/`semantic.surface.card`),
igual que en `referencias/dashboard.html` (rail `border-[#14203f]` oscuro
frente a panel `border-slate-200` claro) — no es la misma inconsistencia que
el borde de cabecera, y no se toca.

### Encaje de esquina superior (lote "integración superior", 2026-09)

Antes el cierre del rail, el panel contextual y `#workspace-main` era un
rectángulo recto: tres cajas planas separadas por un `border-right`. Ahora
cada superficie se "mete" dentro de la anterior por su esquina superior
izquierda, con un radio único y generoso:

| Token | Valor | Consumidores |
| --- | --- | --- |
| `--nxg-shell-corner-radius` | `var(--ds-component-shell-cornerradius, calc(var(--ds-primitive-rounded-xl, 16px) * 1.5))` = 24px en Nexo Foundation | `.clickup-context-panel` y, con `layout.shell=framed-workspace`, `#main-content` | `assets/css/theme-runtime-v2.css` `:root` (misma fuente única que el resto de la geometría del shell, §2) |
| `--nxg-frame-gutter` | `var(--ds-primitive-spacing-md, 16px)` = 16px en Nexo Foundation | separación derecha/inferior del lienzo y panel contextual | `assets/css/theme-runtime-v2.css` `:root`; solo consume la receta `framed-workspace` |
| `--nxg-frame-topbar-height` | `calc(var(--nxg-topbar-height) + var(--nxg-frame-gutter))` = 60px en Nexo Foundation | franja superior y desplazamiento vertical del panel contextual | `assets/css/theme-runtime-v2.css` `:root`; solo consume la receta `framed-workspace` |

**Panel sobre rail.** `.clickup-context-panel` es hijo directo de
`#sidebar-clickup-shell`, que ya pinta `--ds-component-sidebar-background`
(el oscuro del rail) en toda su caja, incluida la franja que ocupa el panel.
Basta con `border-top-left-radius: var(--nxg-shell-corner-radius)` en el
panel: su propio fondo se recorta al arco y el oscuro del contenedor asoma
por detrás, sin tocar `overflow` — el `overflow: hidden` del panel (para su
scroll interno) no interfiere, porque `border-radius` recorta el fondo
propio del elemento con independencia de ese valor.

**Contenido sobre panel/rail — RETIRADO (`41e3733`, 2026-09).** Este lote
añadió un remiendo en `#workspace-header::before` que rellenaba la esquina
con el color de la superficie contigua (`--nxg-corner-fill`), porque la
cabecera es HERMANA de `#sidebar-clickup-shell` y no hereda su fondo. Se
retiró: en vez de encajar, pintaba una cuña. Hoy `#workspace-header` cierra
recto, `--nxg-corner-fill` no existe en ninguna hoja, y el acoplamiento que
este apartado pedía vigilar -la cabecera duplicando la expresión de
`--clickup-panel-bg`- desapareció con él. Queda escrito para que el
siguiente no lo reintente sin saber por qué se fue.

### Receta Theme V2 `framed-workspace` (Nexo Foundation)

`themes/nexo-foundation.json` y `themes/nexo-foundation-dark.json` optan por
`layout.shell=framed-workspace`. `admin.php` ya publica esa receta en
`data-ds-layout-shell`; `CoreThemeRuntime` actualiza el atributo al cambiar de
tema sin recarga. Otros temas conservan su propia receta: el CSS del marco solo
se activa con Theme V2 y este valor de `layout.shell`.

En escritorio (≥1024 px), `#app-shell` y `#workspace-main` pintan el mismo
`semantic.navigation.background` que el rail. `#workspace-header` permanece en
flujo, ocupa 60 px derivados de los tokens anteriores y usa esa superficie
oscura; sus controles directos, breadcrumb, hover y foco tienen colores de
navegación legibles. No se oscurecen menús ni modales anidados en la topbar. El
lienzo que scrollea, `#main-content`, pinta `semantic.surface.canvas`, conserva
su padding/HTMX y deja 16 px de marco visibles a derecha e inferior. El
contorno exterior usa `--nxg-shell-corner-radius`; con el panel abierto las
dos esquinas de la unión interior quedan rectas para formar una sola superficie,
y colapsado recuperan el radio. El fondo oscuro real del padre queda visible
detrás, sin pseudoelementos ni cuñas. Todas las superficies Theme V2 usan
barras finas de ancho fijo y pista transparente: con ratón, el pulgar aparece
al tocar la barra o durante 900 ms tras desplazar y vuelve a ocultarse después;
Firefox también lo revela al pasar por la región desplazable. En dispositivos
táctiles permanece tenuemente visible. Su
color deriva de `semantic.content.secondary` en claro y
`semantic.content.tertiary` en oscuro, sin el azul sólido anterior. Alto
contraste no hereda esta ocultación y las superficies que ocultan su barra por
contrato, como CorePines Modal, mantienen ese comportamiento. En la receta
`framed-workspace`, la pista de `#main-content` deja margen junto al radio sin
alterar el ancho ni desplazar el contenido al mostrar el pulgar. Las reglas
locales de `scrollbar-width` y `scrollbar-color` se limitan a Firefox: en
Chromium anularían la apariencia común de `::-webkit-scrollbar`.

El rail empieza arriba y conserva sus iconos. Su logo enmascarado crece a 42 px
y toma `semantic.navigation.content`: `semantic.content.inverse` puede resolver
a negro sobre el botón primario claro del tema oscuro. Los demás logos del
shell oscuro usan también el color de navegación. El icono activo del rail usa
`component.sidebar.buttonActiveContent` sobre fondo transparente; el tema oscuro
lo enlaza al acento de navegación, mientras `navigation.active_content` queda
reservado para contenido sobre el fondo azul sólido. La franja superior muestra,
sobre el espacio del panel,
una cápsula con tres mensajes breves de uso real (búsqueda, tareas y atajos);
rotan cada seis segundos mediante CSS, permanecen estáticos con movimiento
reducido y se ocultan por debajo de 1200 px o en modo administración. Si la
empresa configuró `business_postal_code` en Configuración > General y el tiempo
está disponible, el primer mensaje muestra icono y temperatura, con atribución
visible a MET Norway y enlace a su licencia. La ubicación se resuelve mediante
Zippopotam.us/GeoNames y la previsión mediante MET Norway, desde servidor y
con caché; un fallo externo conserva los consejos. Los consejos no enlazan a
destinos provisionales. La posición de la
cápsula y las migas permanece estable al colapsar/expandir el sidebar; no hay
nuevo estado ni listener. El panel contextual
claro empieza a la altura de la franja superior y termina 16 px antes del
fondo; añade radio inferior izquierdo al superior existente. Colapsado, el
panel queda con ancho cero, el shell pasa de 280 a 56 px por la misma clase
`.is-expanded` y el lienzo ocupa el espacio liberado, redondeando de nuevo las
esquinas izquierdas. Durante la apertura, el panel usa el ancho disponible del
shell y el radio izquierdo del lienzo anima al mismo ritmo, sin desbordamiento
ni esquina cuadrada instantánea. La receta no añade estado JavaScript,
`overflow:hidden` a ancestros
ni otra medida de anchura. Por debajo de 1024 px siguen la cabecera y el drawer
móviles anteriores. La preferencia de alto contraste conserva fondo claro y
texto oscuro incluso con esta receta.

En la carga completa, el marcador inicial de `#main-content` cubre el viewport
con la superficie de navegación y desaparece cuando HTMX sustituye el primer
fragmento. Así el rail, la cabecera y el lienzo se revelan juntos, sin mostrar
el lienzo vacío como un bloque independiente durante Ctrl+F5.

**Límites.** La superficie general del marco sigue el tema también con carril
legacy o en `body.admin-workspace`; la cápsula y el ajuste de la unión interior
exigen el shell ClickUp. En administración el sidebar se oculta y el lienzo
mantiene las cuatro esquinas redondeadas. No se modifica ningún destino,
parámetro ni comportamiento HTMX.

**Superficie del panel.** `--clickup-panel-bg` vale hoy
`var(--ds-semantic-surface-card)` (`assets/css/theme-runtime-v2.css`), con
fallback sin tema `color-mix(in srgb, var(--color-surface) 88%, var(--color-secondary) 12%)`
en la vista. **Lo que es contrato es el puente, no el valor**: la superficie
sale de un token `semantic` y nunca de un color suelto, y eso es lo que
comprueba `tests/core_shell_contract_test.php`.

El lote "integración superior" la llevó a
`color-mix(in srgb, var(--ds-semantic-surface-sunken) 90%, var(--ds-semantic-content-tertiary) 10%)`
para leerse como una tercera superficie entre el rail y el lienzo: midió que
`semantic.surface.sunken` solo queda a menos de un punto de
`semantic.surface.canvas` (contraste de superficie 1.04, prácticamente
indistinguible), de ahí la mezcla. `f5df547` ("Checkpoint theme oscuro") la
devolvió a `semantic.surface.card` a propósito, que es justo lo que dice el
párrafo siguiente: el panel puede ser más claro que el lienzo cuando la
receta del tema lo decida. La prueba se quedó exigiendo la mezcla y pasó
semanas en rojo pidiendo algo que ya nadie quería; ahora exige el puente y
deja el valor a la receta.

El mismo checkpoint movió `--clickup-panel-muted` de `content.tertiary` a
`content.secondary`, así que la nota de contraste que este apartado traía
-texto muted a 3.34:1 sobre la mezcla, por debajo del 4.5:1 de AA- estaba
medida sobre una superficie y un token que ya no son los que se sirven.
**Pendiente**: volver a medir el muted del panel sobre la superficie actual,
en claro y en oscuro.

El `border-right: 1px solid var(--clickup-panel-border)` que separaba el
panel de `#workspace-main` se retira: con el encaje redondeado y el color
propio del panel, esa costura recta competía con el radio en vez de leerse
como parte de él. El panel puede ser más claro que el lienzo cuando la receta
del tema lo decida; el radio y el borde inferior de cabecera delimitan su
función sin convertirlo en otra tarjeta. `--clickup-panel-border` sigue vivo
para el borde inferior de la cabecera del panel y el acento izquierdo del
ítem activo: sólo se retira el borde exterior. El rail conserva su propio
`border-right` (párrafo anterior) - es una costura distinta, entre paletas
oscura/clara, y no entra en este lote.

## 3. Estados

### Expandido / colapsado (escritorio)

- Fuente de verdad: `localStorage['crm_sidebar_clickup_expanded_v2']`, **por
  dispositivo y navegador**, leída en el `x-data` del `<body>`
  (`admin.php:1221-1223`) y escrita por `toggleSidebarExpanded()`
  (`admin.php:1226-1231`).
- Proyección al DOM: `:class="sidebarExpanded ? 'is-expanded' : ''"` sobre
  `#sidebar-clickup-shell` (`admin.php:1338`) y sobre `.clickup-shell`
  (`views/sidebar_clickup.php:2079`).
- **Un único botón de colapso**: `.clickup-context-panel__collapse`, en la
  cabecera del panel contextual. El toggle flotante que tenía el rail
  (`.clickup-sidebar-toggle`, siempre visible, con revelado por hover) se
  retiró en `CRMUI-020e`: duplicaba el mismo `toggleSidebarExpanded()`.
  `CRMUI-020e` había compensado la desaparición del botón de colapso al
  colapsar —y con él su botón— con un botón de **expandir** dedicado en el
  rail (`.clickup-rail-expand`, en `.clickup-shell__top`, calcado de
  `referencias/dashboard.html#rail-expand-btn`). `CRMUI-053` lo retiró por
  completo (markup, CSS y el puente de primer pintado que lo mostraba):
  pulsar cualquier botón de grupo estando colapsado **ya** expande
  (`setSidebarGroup()`, `admin.php`) — esa era la única vía real, el botón
  dedicado era puro redundante. `.clickup-shell__top` aloja hoy, en su lugar,
  el icono de marca del proyecto: `.crm-brand-logo.crm-brand-logo--sm`, la
  MISMA clase reutilizable que ya usaba la cabecera móvil de `admin.php`
  (mask-image sobre `--crm-logo-src`/`--crm-logo-color`, custom properties
  declaradas una sola vez en el `<body>` de `admin.php` y heredadas por todo
  su árbol, incluida `#sidebar-clickup-shell`). Es decorativo —no conmuta ni
  navega— y no requiere resolver de nuevo la ruta del logo en el fragmento
  `sidebar_clickup_fragment`: la variable CSS ya está puesta en `<body>`,
  elemento que un refresco del sidebar nunca reemplaza.
- **Resuelto antes del primer pintado** (`CRMUI-020b`). Un script inline y
  síncrono del `<head>` de `admin.php` (guard `window.__nxgShellPrepaint`) lee
  la misma clave de `localStorage` y publica dos cosas en `<html>`:
  `data-sidebar-expanded="1|0"` y la clase `nxg-no-transitions`. El CSS de
  `admin.php` proyecta el atributo sobre `#sidebar-clickup-shell` y
  `.clickup-shell` con la **misma** variable de anchura, y anula las
  transiciones del shell mientras la clase esté puesta.
- **Relevo a Alpine.** En `alpine:initialized` + un `requestAnimationFrame` el
  script retira el atributo y la clase: a partir de ahí manda `.is-expanded`.
  El atributo es sólo un puente de arranque, nunca un segundo estado que
  compita con el toggle. Si Alpine no llegara a arrancar, un `setTimeout` de
  1500 ms devuelve las transiciones pero conserva el atributo.
- No se introduce una segunda clave ni un segundo mecanismo: se reutilizan
  `crm_sidebar_clickup_expanded_v2`, `sidebarExpanded` y `.is-expanded`, y no
  se toca `user_settings.sidebar_colapsado`.
- El panel contextual se proyecta desde **esas mismas dos vías** y no añade una
  tercera: `html[data-sidebar-expanded="1"] … .clickup-context-panel` antes del
  primer pintado y `#sidebar-clickup-shell.is-expanded .clickup-context-panel`
  después.

### Estado interno del panel contextual (`CRMUI-020c`, `CRMUI-020d`)

`sidebarActualizado` reemplaza el `innerHTML` completo de
`#sidebar-clickup-shell`, así que rail y panel se remontan enteros en cada
refresco y pierden su estado local. Se restaura con el **mismo patrón** en los
tres casos —leer `localStorage` en `x-init`—, sin store nuevo y sin listener
global:

| Estado | Clave | Dónde vive el `x-data` |
|---|---|---|
| Grupo abierto | `localStorage['sideshell_panel_group']` | `#sidebar-clickup-shell` (`admin.php`) |
| Secciones plegadas | `localStorage['sideshell_panel_sections']` (JSON `sección → true`) | el propio panel |
| Scroll de la lista | `localStorage['sideshell_panel_scroll']` | el propio panel |

El grupo abierto es el **único estado compartido** por las dos superficies (el
rail lo escribe, el panel lo lee), así que su `x-data` cuelga de
`#sidebar-clickup-shell`: el refresco sustituye el `innerHTML` de ese nodo, no
el nodo, de modo que el estado sobrevive al swap y `localStorage` sólo cubre la
recarga completa. Si la clave guardada ya no corresponde a ningún grupo visible
—permisos, catálogo—, se resuelve al primer botón del rail.

El componente Alpine del panel sólo escucha `@scroll.passive` sobre su propio
nodo; el plegado y la conmutación de grupo se pintan por clase (`.is-collapsed`,
`.is-active`), no por `x-show`. El servidor marca activo el primer grupo, así
que un fallo de Alpine deja el panel usable en lugar de vacío.

### `sidebarCollapsed` (servidor) — estado del carril legacy

`sidebarCollapsed` se inicializa desde `user_settings.sidebar_colapsado` y se
persiste con `actions/usuarios/save_setting.php` desde
`toggleSidebarCollapse()`. Su valor por defecto —hoy **colapsado**— se declara
en una única línea de `admin.php` (`$sidebar_colapsado`), que es también el
único sitio donde invertirlo. No es la fuente de verdad del rail ClickUp
(`sidebarExpanded`, `localStorage`) y no debe convertirse en ella.

### El carril legacy es el sidebar de escritorio (`CRMUI-061`, 2026-09-07)

`$sidebar_style` sigue siendo la **única** constante que elige shell de
escritorio, y vale `'legacy'`: manda el árbol recursivo de
`views/sidebar_menu.php`. El shell ClickUp se conserva **entero** en su rama
—rail, panel contextual, catálogo y drawer propio—; encender uno no retira el
otro.

En la rama legacy, el mismo `<aside id="legacy-sidebar-shell">` es el cajón
móvil por debajo de 1024 px y el carril de escritorio por encima. De ahí la
regla de frontera:

- El **markup** de `views/sidebar_menu.php` es idéntico en las dos superficies:
  no lleva ningún `x-show` que dependa de `sidebarCollapsed`.
- El **estado** viaja en `data-sidebar-rail="collapsed|expanded"` sobre el
  `<aside>`, renderizado por el servidor y sincronizado por Alpine.
- La **presentación** (colapso a iconos, densidad y tipografía de escritorio)
  vive en `assets/css/crm-compact-base.css`, acotada al breakpoint. La regla
  base del colapso se escribe **sin** media query —para que
  `tests/sidebar_menu_rail_render_test.js` pueda comprobarla, porque jsdom no
  evalúa media queries— y se anula entera bajo `@media (max-width: 1023.98px)`:
  el cajón móvil nunca se compacta.

Con el carril colapsado una entrada con hijos no puede desplegarlos en 96 px:
si tiene destino propio, navega; si es un nodo organizador (`url = '#'`),
expande el carril. En ambos casos el nombre sigue disponible en `title`.

La **visibilidad por entrada** se administra en
`views/configuracion_sidebar.php` y se persiste junto a orden, jerarquía,
icono, renombre y URL (`guardarConfiguracionSidebar`, clave `hidden`). El
editor incorpora también las entradas del `AdminSettingsCatalog` como filas
**Ajuste**: en ellas sólo se modifica la visibilidad, porque su etiqueta,
icono, grupo y ruta pertenecen al catálogo. `views/partials/admin_settings_navigation.php`
aplica el mismo mapa de ocultas en el rail y el drawer de Configuración.
Ocultar es organización de menú, **no** un permiso: la ruta y el permiso siguen
intactos y la vista sigue accesible por URL. Una configuración guardada sin la
clave se lee como visible.

### Responsive

- `≥ 1024 px`: `#sidebar-clickup-shell` visible (`hidden … lg:flex`), drawer
  oculto. Destino: rail + panel contextual dentro del **mismo** contenedor.
- `< 1024 px`: un **único** drawer con `#sidebar-menu-container` y sus dos
  includes según contexto (en la rama legacy ese drawer es el propio
  `#legacy-sidebar-shell`, sin colapso)
  (`views/sidebar_admin_menu.php` en Configuración,
  `views/sidebar_menu.php` en el resto). Los prototipos no definen móvil: **no**
  se extrapola el doble sidebar a pantalla estrecha.
- No puede existir doble sidebar simultáneo en ningún ancho.

### Modo admin — decisión abierta

Con `body.admin-workspace`, `admin.php:737-742` oculta por completo
`#sidebar-clickup-shell` y `#legacy-sidebar-shell` a partir de 1024 px, y el
dock flotante deja de aplicarse (`body:not(.admin-workspace)` en
`assets/css/crm-compact-base.css:1207`). El shell de dos niveles cambia el coste
de esa decisión: el rail podría permanecer visible en Configuración.

**Decisión pendiente, no resuelta en este lote.** `CRMUI-020` implementa el
comportamiento actual (Configuración sin rail) salvo instrucción explícita; el
cambio requiere decisión de producto y una entrada propia.

## 4. Lifecycle HTMX

### Qué se remonta y qué no

- **Se remonta en cada navegación:** sólo `#main-content`. Es el único
  `hx-history-elt` y sincroniza con `hx-sync="this:replace"`.
- **No se remonta nunca en un swap de vista:** `#app-shell`,
  `#workspace-main`, `#workspace-header`, `#sidebar-clickup-shell` y los
  overlays. Un swap **no reconstruye el shell**.

### Ciclo `sidebarActualizado`

Definido en `admin.php:1940-2002`. Se dispara cuando cambia el catálogo
(pines, módulos, permisos) y refresca por `innerHTML`, en este orden:

1. `#sidebar-clickup-shell` ← `router.php?view=sidebar_clickup_fragment` +
   contexto activo (`active_view`, `active_section`, `active_modo`).
   `router.php:1489-1527` rehidrata Theme V2 y hace un **re-render completo**
   de `views/sidebar_clickup.php`, incluidos catálogo, permisos, pines y
   contadores.
2. `#sidebar-menu-container` fuera del shell ClickUp ←
   `router.php?view=sidebar_menu_fragment` (drawer móvil).
3. `#topbar-icons-container` ← `router.php?view=topbar_icons_fragment`,
   cerrando antes los menús abiertos.
4. `#launchpad-catalog` ← `router.php?view=launchpad_fragment`, sólo si el
   usuario puede abrir el Launchpad.

Serialización: `window.__sidebarClickupRefreshing` /
`window.__sidebarClickupRefreshQueued` colapsan eventos concurrentes en una sola
revalidación pendiente; el cierre pasa por `finishSidebarClickupRefresh()`.
Tras el `htmx:afterSwap` del shell se espera un `requestAnimationFrame`
(`finishSidebarSwap`) antes de cerrar el ciclo. `CRMUI-020d` retiró de ahí la
restauración de flyouts (`data-restore-flyout`, `crm-sidebar-open-flyout`,
`window.crmCloseSidebarFlyouts`, `window.__sidebarClickupDesiredFlyout`): el
grupo abierto lo conserva el `x-data` del contenedor, que el swap no reemplaza.

Las mutaciones de ciclo de vida de módulos (`install`, `install_zip`,
`install_from_store`, `toggle`, `uninstall`) usan además
`crm-sidebar-revalidate`. Configuración excluye deliberadamente sus ajustes
ordinarios de la recarga global del shell, pero ese conjunto modifica el
catálogo de navegación. El `HX-Trigger` del router y el respaldo
`htmx:afterRequest` del shell emiten la misma revalidación; su ventana de
1,2 s evita duplicar el refresco de fragmentos.

**Prohibido `Alpine.initTree`** sobre el shell: el montaje lo resuelve el
observer nativo de Alpine 3. La prueba `tests/sidebar_clickup_contract_test.php:58-62`
ya lo protege.

### Listeners únicos

Todo runtime del shell que enlace `document`, `window` o `documentElement` debe
pasar por un guard de montaje único. Guards vigentes:

| Guard | Dónde |
|---|---|
| `window.__clickupSidebarActiveState` | `views/sidebar_clickup.php:1572,1601` |
| `window.__clickupSidebarNavigationBindingsAttached` | `views/sidebar_clickup.php:2269` |
| `document.documentElement.dataset.clickupIconMotionBound` | `assets/js/core-clickup-sidebar-icon-motion.js:71-74` (`SHELL_SELECTOR = '#sidebar-clickup-shell'`) |
| `window.__workspaceBreadcrumbRuntime` | `assets/js/core-workspace-breadcrumb.js` |

Un listener global nuevo sin guard es un defecto de contrato: tras un refresco
del sidebar quedaría duplicado. Un guard que sobreviva a su runtime es el
defecto simétrico: `__clickupPinContextMenu`, `__clickupSidebarSortRuntime`,
`clickupTransferBound` y `clickupSortLifecycleBound` se retiraron con la
personalización del sidebar y `tests/core_shell_contract_test.php` comprueba
ahora su AUSENCIA, no su montaje único.

## 5. Datos del sidebar y su frontera

`views/sidebar_clickup.php` resuelve, en una sola pasada por render:

- Catálogo y permisos (`:103-209`): `$root_entries`, `$children_by_parent`,
  `$main_items`, `$more_items`, `$main_views_lookup`, `$rail_views`. La
  membresía del rail sale de `$sidebar_core_main_views` -catálogo instalado y
  permisos del grupo-, no de una preferencia guardada.
- Contadores (`:328-646`): `$kpis_reales`, `$sidebar_badges`,
  `$recent_by_view`, `$ticketsUnreadForStaff`, cacheados con `app_cache()` bajo
  `sidebar_clickup:metrics:v2:group:{gid}` y TTL 15 s
  (`views/sidebar_clickup.php:366`).
- Render por entrada (`$renderItem`, `:648-1087`), estilos (`:1090-1563`),
  runtime (`:1565-2076`) y markup (`:2078-2705`).

Separar la salida en rail y panel contextual **no puede duplicar** ninguno de
esos cálculos ni introducir una segunda consulta de contadores. Si se extraen a
un servicio, las cuatro variables `$kpis_reales`, `$sidebar_badges`,
`$main_items` y `$more_items` deben seguir existiendo o migrar con prueba.

### Superficie compartida por rail y panel (`CRMUI-020c`, `CRMUI-020d`)

Estas piezas resuelven una sola vez lo que consumen las dos superficies. Ninguna
de ellas puede reimplementarse en un partial:

| Qué | Dónde vive |
|---|---|
| Regla de "vista activa", con sus alias de gestión y formularios | `ClickupSidebarCatalog::isActiveView()` + `ACTIVE_VIEW_ALIASES` |
| Destino de una entrada de NAVEGACIÓN (`url`, `push_url`, `skip_htmx`, apertura flotante) | closure `$clickupEntryLink` de `views/sidebar_clickup.php` |
| Destino de un atajo de ACCIONES (`url`, `push_url` ya construidos con filtro) | closure `$clickupActionLink` de `views/sidebar_clickup.php` (`CRMUI-053`) |
| Mapa de grupos: id, etiqueta, icono y orden | `ClickupSidebarCatalog::CONTEXT_SECTION_GROUPS` |
| Reparto del catálogo en grupos y contadores por entrada | `ClickupSidebarCatalog::buildContextSections()` |
| Submenús por vista: `quick` (altas rápidas) y `link` con estado (`params` más allá de `page`) alimentan ACCIONES; `link` sin filtro queda cubierto por NAVEGACIÓN en el panel | `WorkspaceMenuCatalog::coreSubmenus()` / `quickActionsForViews()` / `actionShortcutsForViews()` (`CRMUI-053`) |
| Permiso de cada alta rápida | `WorkspaceMenuCatalog::QUICK_CREATE_PERMISSIONS` / `resolveQuickCreateAllowed()` |

El runtime JavaScript `window.__clickupSidebarActiveState` sigue siendo el que
reevalúa el activo tras un swap: el panel marca sus enlaces con
`data-clickup-main-item="1"` para entrar en ese mismo barrido en lugar de
registrar un listener propio.

### Modelo de grupos (`CRMUI-020d`, reorganizado en `CRMUI-020e`)

Ni el rail ni el panel **declaran taxonomía en el markup**. Los grupos se
resuelven desde datos, en un único sitio: `src/UI/ClickupSidebarCatalog.php`
(`CONTEXT_SECTION_GROUPS`, con `label`, `icon`, `order` y `family`, y
`CONTEXT_SECTION_BY_VIEW`). `ClickupSidebarCatalog::buildContextSections()`
recibe además `$module_names` (`GestorModulos::obtenerNombresModulos()`, slug
→ nombre, sin consulta nueva: reutiliza el manifiesto ya memoizado) para
etiquetar el botón propio de un módulo, y `$module_icons`
(`GestorModulos::obtenerIconosModulos()`, slug → clave de icono, misma fuente
memoizada) para darle su icono.

Dos familias, la primera decisión del reparto:

| Familia | Grupos | `family` |
|---|---|---|
| CRM básico | Espacios, Comercial, Finanzas, Soporte | `core` |
| Auxiliar | grupos de administrador (`_sidebar_group_title`), botón propio de un módulo externo, "Más" | `collateral` |

`CRMUI-053` retiró el grupo núcleo `colateral` (curado: sólo alojaba
Informes, la única vista Core real entre lo pedido por el usuario — no
existen vistas de sidebar para ayuda, automatización ni puestos de trabajo,
así que no se inventaron). Informes se reasigna a `espacios`
(`CONTEXT_SECTION_BY_VIEW`): es un módulo base del CRM, no una vista suelta
sin hogar. La familia auxiliar `collateral` en sí **sigue existiendo** —la
usan los grupos de administrador, los módulos externos y "Más"—, sólo perdió
su grupo núcleo propio.

`family` sólo orienta el separador visual del rail (`.clickup-rail-divider`,
puramente decorativo, entre el último grupo `core` y el primero
`collateral`); no cambia el reparto ni el orden.

Reparto de cada entrada de `$main_items ∪ $more_items ∪ $sidebar_mounts`, en
este orden de precedencia (`ClickupSidebarCatalog::buildContextSections()`):

1. **Grupo de administrador** (`_sidebar_group_title`, `configuracion_sidebar.php`):
   se respeta tal cual, sea una vista Core o de módulo. Icono
   `CONTEXT_SECTION_GROUP_ICON`, orden fijo tras Soporte (`CUSTOM_GROUP_ORDER`
   = 55, antes de cualquier botón de módulo).
2. **Vista Core** (`slug` vacío, `crm_core` o `is_core`): `CONTEXT_SECTION_BY_VIEW`,
   con `espacios` de reserva — así ninguna vista Core sin mapa desaparece.
3. **Módulo externo con 2 o más entradas propias** (vistas de menú + mounts
   `sidebar.main` del mismo `slug`, contadas antes de repartir): **botón
   propio** (`module:<slug>`), etiquetado con `$module_names[slug]` y con el
   icono de `$module_icons[slug]` —el campo `icon` de su manifiesto, a nivel
   de módulo— si lo declara; si no, con el `icon_key` de su primera entrada
   que lo declare, y si tampoco, `MODULE_GROUP_ICON`.
   Un módulo con varias opciones (p. ej. Taller) nunca comparte botón con uno
   de una sola (p. ej. Fichador).
4. **Módulo externo con una sola entrada**: cae en `Más`, con
   `_panel_subgroup` = nombre del módulo, para no mezclarse con otro módulo
   suelto ni con un grupo del núcleo desbordado.

Los grupos así construidos —núcleo (`core`/`collateral` fijos) primero,
botones de módulo después, en orden de aparición en el catálogo— forman una
**partición exacta** de `$main_items ∪ $more_items ∪ $sidebar_mounts`: toda
entrada visible aterriza en un único grupo, sin excepción y sin espejo (los
pines dejaron de tener grupo propio, ver más abajo). **Un grupo sin entradas
visibles no se devuelve, así que no pinta botón en el rail ni menú en el
panel.**

**Tope del rail: `RAIL_GROUP_LIMIT` = 8 botones**, "Más" incluido cuando
existe. El núcleo nunca desborda: su `order` (20–65) es siempre menor que el
de un botón de módulo (`MODULE_GROUP_ORDER_BASE` = 100 + orden de aparición),
así que un recorte por tope sólo puede afectar a los últimos módulos por
orden de catálogo — la regla es **Core primero, módulos por orden de
catálogo**, estable y predecible. Los módulos que no caben, igual que los de
una sola entrada, aterrizan íntegros en `Más`, tagueados con
`_panel_subgroup` = su grupo de origen. `Más` (`OVERFLOW_GROUP_KEY`) existe
si hay al menos un módulo suelto **o** si el reparto supera el tope; si
ninguna de las dos ocurre, no se pinta.

`icon` es una clave del catálogo de iconos ya existente y se resuelve con la
misma precedencia que cualquier entrada del sidebar: primero
`LineMdSidebarIcons::forView()`, si no `obtenerCatalogoIconosSidebar()`. Un
grupo **nunca** dibuja un SVG propio.

El acento del botón (`--accent`) sale de la paleta por vista del tema
(`$accent_by_view`) tomando la primera vista del grupo que la declare, con el
fallback monocromo `$sidebar_default_accent`: misma regla y mismo fallback que
tenía el rail cuando sus botones eran vistas.

Cada grupo pinta en el panel dos PESTAÑAS (`CRMUI-053`, sustituye las dos
secciones apiladas con acordeón de `CRMUI-020d`), y una pestaña sin contenido
no se renderiza; si sólo queda una con contenido, se pinta directa, sin barra
de pestañas de una sola opción:

| Pestaña | Contenido | Criterio |
|---|---|---|
| NAVEGACIÓN | las vistas del grupo, con enlaces HTMX reales, contadores y activo; un montaje `sidebar.main` se incluye directamente (`<?php include $module_mount_path; ?>`, igual que ACCIONES) en vez de calcular un destino | **Destinos de área**: la vista tal cual, sin filtro ni estado propio |
| ACCIONES | entradas `type: 'quick'` de `WorkspaceMenuCatalog::quickActionsForViews()` para esas vistas, **más** entradas `type: 'link'` de `WorkspaceMenuCatalog::actionShortcutsForViews()` (`CRMUI-053`), más los mounts `topbar.actions` del módulo correspondiente (los que no encajan en ningún grupo caen en `espacios` -reserva, igual que una vista Core sin mapa-, o en el último grupo del rail si tampoco existe) | **Cosas que se hacen** (altas rápidas) o **atajos a un estado concreto**: un `link` sólo entra si declara `params` con al menos una clave distinta de `page` (paginación pura, sin estado). Un destino plano sin filtro (`Ver todos`, `Abrir gestión`…) no se duplica: ya lo lista NAVEGACIÓN |

El destino de un atajo de ACCIONES llega **ya construido**
(`router.php?view=X&filtro=Y`, con todos sus parámetros) y se adapta con un
segundo closure del orquestador, `$clickupActionLink` — deliberadamente
distinto de `$clickupEntryLink`: éste reescribe el destino de NAVEGACIÓN a un
estado limpio para vistas concretas (`tareas`, `whiteboards`), justo lo
contrario de lo que un atajo con filtro necesita conservar. Ninguno de los dos
construye una URL en el partial: sólo adaptan el nombre de los campos que ya
resolvió el orquestador o el servicio.

Contadores: `_panel_badge` sale de `$sidebar_badges` y `_panel_count` de
`$kpis_reales[...]['v2']`, ambos ya calculados por `loadMetrics()`. El panel no
añade ni una consulta, y las acciones respetan `$quick_create_allowed` sin
repetir el mapa de permisos.

### El rail es una sola lista de áreas (`CRMUI-020g`)

`CRMUI-020e` había convertido los pines en una franja corta de accesos
directos encima del conmutador de grupos, con enlaces `<a>` reales. Con el
rail ya sin navegar (`CRMUI-020d`: un botón de grupo conmuta el panel, no
navega), esa franja quedó redundante: un pin y el botón de su propio grupo
llevaban al mismo sitio, y varios pines de un mismo grupo pintaban varios
botones que abrían idéntico menú. `CRMUI-020g` la retiró por completo. El
rail vuelve a ser, como en `referencias/dashboard.html`, **una sola lista de
áreas**: cada botón es un grupo del catálogo (`$context_groups`, resuelto por
`ClickupSidebarCatalog::buildContextSections()`), sin una segunda superficie
de navegación dentro del mismo rail. `Fijar/soltar una vista`
(`data-clickup-pin-target="1"`) se conservó un tiempo en el panel y también
se retiró con el resto de la personalización (2026-09-07): ni el rail ni el
panel declaran ya ese atributo. Cada entrada aparece una sola vez, en su
grupo temático, en el orden que fija el catálogo.

### Icono único por área (`CRMUI-020h`)

Cada botón del rail debe pintar un glifo que ninguna otra área comparta.
`ClickupSidebarCatalog::assignUniqueAreaIcons()` lo garantiza al final de
`buildContextSections()`, sobre la lista ya definitiva de secciones:

- Para cada sección, resuelve la **identidad** del icono deseado con la
  MISMA precedencia que usa la vista para pintar
  (`LineMdSidebarIcons::glyphKeyFor()` primero, el catálogo heredado de
  `GestorModulos::obtenerCatalogoIconosSidebar()` después). Dos claves que
  acaban dibujando el mismo glifo -por la vía que sea- comparten identidad.
- Si la identidad ya la usó una sección anterior, o si la clave deseada no
  resuelve en ningún catálogo (`'default'`, el icono genérico de tres
  barras), sustituye el icono por el primer glifo **libre** de
  `ClickupSidebarCatalog::fallbackIconPool()` (nunca de
  `LineMdSidebarIcons::glyphKeys()` directamente, ver más abajo). Si no
  colisiona y sí resuelve, se conserva tal cual.
- Determinista y estable: sólo depende del contenido y del orden ya fijado de
  `$sections` y del catálogo de glifos instalado. El mismo catálogo produce
  siempre el mismo reparto; una sección nueva al final nunca desplaza el
  icono ya asignado a una anterior.
- El icono de un módulo sale de su manifiesto —primero el campo `icon` a
  nivel de MÓDULO (`$module_icons`), y sólo si no lo declara, el `icon_key` de
  su primera entrada— cuando resuelve y no colisiona; sólo si no resuelve, o
  si colisiona, recibe un icono libre del catálogo.
- El tope del rail (`RAIL_GROUP_LIMIT` = 8) siempre cabe en el catálogo local
  de glifos (80): no hace falta un SVG nuevo por colisión. Un glifo nuevo debe
  seguir el estilo existente (`viewBox` 24x24, el `$stroke` compartido,
  `pathLength="1"`, orden explícito de segmentos en
  `LineMdSidebarIcons::prepareStrokeSequence()`), justificado caso por caso.
- `LineMdSidebarIcons::glyphKeyFor()` añade una segunda vía de resolución al
  alias semántico por vista (`VIEW_ICONS`): si la clave coincide con el
  nombre de un glifo del catálogo (`glyphKeys()`), se usa directamente. Es lo
  que permite reasignar un área a, p.ej., `'account-add'` sin declarar un
  alias por cada glifo.
- `MODULE_GROUP_ICON` pasó de `'modules'` (heredado) a `'file-document'`
  (Line MD). `CONTEXT_SECTION_GROUPS['espacios']['icon']` pasó de `'espacios'`
  (glifo `'folder'`, genérico) a `'dashboard'` (glifo `'home'`): Espacios es
  el CRM básico, no un área más (apartado siguiente). `CRMUI-053` retiró
  `CONTEXT_SECTION_GROUPS['colateral']` por completo (con él, su icono
  `'document-list'`, que había corregido la referencia rota a `'chart'` en
  `CRMUI-020h`): el grupo sólo alojaba Informes, reasignado a `espacios`.

#### Glifos reservados a un grupo núcleo (corrección en vivo, `CRMUI-020h`)

El reparto "siguiente icono libre" garantiza unicidad pero no garantiza
**sentido**: en una verificación en vivo, un módulo de captación de vehículos
-manifiesto con `icon: "directions_car"`, sin equivalente en el catálogo
local- cayó en `'home'` sólo porque era el primer glifo libre del catálogo, no
por ningún parecido con una casa. `ClickupSidebarCatalog::reservedAreaGlyphs()`
cierra ese hueco:

- Devuelve los **cuatro glifos** que usan los grupos núcleo
  (`CONTEXT_SECTION_GROUPS`): `home` (Espacios), `account` (Comercial),
  `briefcase` (Finanzas), `chat` (Soporte). Hasta `CRMUI-053` eran cinco, con
  `document-list` (Colateral); al retirarse ese grupo núcleo, la reserva se
  deriva del mapa reducido -nunca se declaran por separado-, así que un
  cambio futuro en el icono de un grupo núcleo no puede desincronizar la
  reserva.
- `ClickupSidebarCatalog::fallbackIconPool()` los **excluye siempre**: el
  algoritmo de reasignación nunca puede elegirlos para desambiguar otra área,
  aunque estén libres. `home` es el caso que motivó la regla, pero la reserva
  cubre los cuatro: un área de primer nivel no pierde su icono por el simple
  orden de declaración del catálogo de glifos.
- Alcance de la reserva: sólo protege lo que el algoritmo elige por su
  cuenta, no la resolución directa desde un manifiesto. Si el `icon_key` de
  un módulo resuelve, **sin colisión**, al mismo glifo que un grupo núcleo
  ausente de ese catálogo -p.ej. `'briefcase'` cuando Finanzas no tiene
  entradas visibles-, esa resolución viene de su propio manifiesto (más
  arriba, requisito de "sale de su manifiesto cuando se pueda resolver") y se
  conserva: la reserva impide que el algoritmo la **invente**, no que un
  módulo la alcance por su cuenta.
- Elección de diseño (dos caminos posibles, se optó por el primero): en vez
  de añadir un glifo nuevo por cada vocabulario de módulo -habría que
  perseguir `directions_car`, y luego el siguiente, y el siguiente-,
  `fallbackIconPool()` reserva un **subconjunto neutro** del catálogo
  existente para el fallback: `folder`, `document`, `edit`, `image`, `book`,
  `file-document`, `menu`, `clipboard-check` primero -sin carga semántica
  fuerte-, y `account-add`/`calendar` al final -evocan un concepto concreto
  sin ser de un grupo núcleo, así que sólo se usan si los anteriores se
  agotan-. Los reservados (cuatro desde `CRMUI-053`, cinco hasta entonces)
  quedan fuera por completo. Ampliar `LineMdSidebarIcons` con vocabulario de
  módulo (coche, reparación, envío…) no escala -son tantos como módulos
  existan- y desenfoca lo que esa clase es: el catálogo de identidad del
  propio shell, no un traductor universal de iconografía de terceros; esa
  traducción ya vive, y sigue viviendo, en `GestorModulos::resolverIconoSidebar()`.
- Ningún glifo nuevo se añadió para esta corrección: los 15 existentes, menos
  los reservados, siguen sobrando para el peor caso (hasta 7 módulos/grupos de
  administrador sin icono propio, con Espacios como único grupo núcleo
  presente, tope de `RAIL_GROUP_LIMIT` = 8).

#### Icono identificativo por módulo (`icon` de manifiesto, 2026-09)

El apartado anterior cerró el fallo de "una casa para un módulo de vehículos"
reservando un subconjunto neutro para el reparto automático, y decidió
expresamente **no** ampliar `LineMdSidebarIcons` con vocabulario de módulo.
Ese punto se **revisa aquí**, y conviene decirlo sin rodeos porque contradice
la nota de arriba: con el rail reducido a un solo pin de CRM, todo lo que el
usuario ve a partir del separador son módulos, y un reparto neutro garantiza
unicidad pero no identidad. Un pin con un `folder` genérico no le dice a nadie
si es el taller, la correduría o el almacén.

Tres piezas, y las tres hacen falta:

1. **Campo `icon` a nivel de MÓDULO en `manifest.json`** (hermano de `slug`,
   `name`, `description`, `version`). Lo normaliza
   `GestorModulos::normalizarManifestExterno()` con
   `normalizarIconoModuloKey()` —normalizador propio, y no
   `normalizarIconoSidebarKey()`, porque aquél sólo admite `[a-z0-9_]` (el
   vocabulario del catálogo heredado y del desplegable de
   `configuracion_sidebar.php`) y las claves de `LineMdSidebarIcons` llevan
   guion (`file-document`, `hard-hat`, `map-pin`…)—. Sólo se valida la FORMA:
   si la clave no resuelve en ningún catálogo, `assignUniqueAreaIcons()` ya la
   trata como `'default'` y la manda al fondo de reserva, exactamente igual
   que un `icon_key` desconocido.

   Es un campo NUEVO, no una derivación del `icon` de las vistas, por dos
   razones: (a) derivarlo de la primera vista de menú es justo el
   comportamiento frágil de antes —depende del orden de declaración y del
   filtrado por permisos—, y (b) el `icon` de una vista describe esa vista,
   no el módulo. Un manifiesto sin el campo **no cambia de comportamiento**:
   sigue cayendo en `icon_key` y, si tampoco, en el reparto automático. Esto
   es obligatorio, hay módulos de terceros.

2. **Catálogo de glifos ampliado** en `LineMdSidebarIcons::paths()`, de 15 a
   80. El bloque nuevo está separado y anotado in situ con su procedencia:
   trazados dibujados a mano sobre la misma retícula (viewBox 24x24) y con el
   mismo `$stroke` (trazo 2, extremos y uniones redondeados), sin silueta de
   relleno —como ya hacían `account`, `account-add` y `menu`—. **No se añadió
   ninguna librería ni fichero de terceros**: consolidar Lucide y FontAwesome
   sigue siendo un trabajo aparte. Se amplió `LineMdSidebarIcons` y no
   `GestorModulos::obtenerCatalogoIconosSidebar()` porque el primero es el que
   la vista resuelve ANTES (`$clickupGroupIcon`, animado) y el ÚNICO que
   alimenta `fallbackIconPool()`: un glifo que sólo viviera en el catálogo
   heredado se pintaría estático junto a pines animados y seguiría sin
   arreglar el reparto automático.

   Criterio para añadir uno: que exista un módulo real cuyo `name` y
   `description` lo pidan. No hay glifos "por si acaso".

3. **Los 80 manifiestos de `modules/` declaran su `icon`**, elegido leyendo
   nombre y descripción de cada uno, no el slug.

**Colisiones.** La unicidad de `CRMUI-020h` NO se relaja: dos módulos que
declaran el mismo glifo siguen resolviéndose con "gana el primero por orden
del rail (alfabético por etiqueta visible), el segundo cae al fondo de
reserva". Permitir repetir haría identificables a cero de los dos pines, que
es justo lo contrario de lo que pide este lote; y como el rail admite 7
módulos como mucho, una colisión real exige que dos módulos del mismo glifo
estén instalados a la vez Y quepan los dos. Por eso el reparto de los 80 se
hizo garantizando unicidad **dentro de cada suite** (`ofta_*`, `gob_*`,
`erp_logistica_*` —las que de verdad se instalan juntas—) y aceptando 9
repeticiones entre verticales distintas (p. ej. `truck` en Envíos ERP y en
Proveedores).

### Retirada de la personalización del rail (2026-09-07)

`CRMUI-020e`→`CRMUI-020h` habían construido, sobre el rail, una capa de
personalización: pines por vista, arrastre de áreas, menú contextual y un
orden por usuario persistido en `user_settings` (con un valor por defecto que
un administrador podía propagar a toda la plantilla). Esa capa se retira
entera.

El motivo es de propiedad del dato, no de superficie: la composición del
sidebar ya tenía un dueño —el catálogo de módulos instalados y los permisos
del grupo, que es lo que decide qué vistas existen para cada cuenta— y la
personalización añadía un segundo dueño por encima. Con dos dueños, el rail
de un usuario dejaba de ser deducible de la configuración: el editor de
catálogo enseñaba un orden y la pantalla real podía enseñar otro, y ninguna
herramienta de administración podía mostrar lo que veía nadie. Además, desde
`CRMUI-020g` el rail muestra ÁREAS, no vistas, así que "fijar una vista" ya
no describía una operación que el usuario pudiera ver.

Qué desaparece:

- `src/UI/ClickupSidebarPins.php` (clase completa), con sus cuatro claves de
  almacenamiento.
- `actions/usuarios/sidebar_clickup_pin.php` (endpoint de pines y orden, con
  su entrada en `$sessionOnly` de `actions/_http_gate.php`).
- `actions/modulos/save_sidebar_desktop_defaults.php` y la pestaña **"Vista
  PC"** de `views/configuracion_sidebar.php`, con su registro en `router.php`.
- Los runtimes `__clickupPinContextMenu` y `__clickupSidebarSortRuntime` del
  bloque `<script>` de `views/sidebar_clickup.php`, y los guards
  `clickupTransferBound` / `clickupSortLifecycleBound`.
- El markup `#clickup-pin-menu` y los atributos `data-clickup-sortable`,
  `data-clickup-sort-track`, `data-clickup-pin-target`, `data-clickup-pinned`
  y `data-view-title`, con su CSS (`.clickup-pin-menu*`, `cursor: grab`,
  `.is-dragging`, `.is-drop-active`) en `views/sidebar_clickup.php`,
  `assets/css/crm-compact-base.css` y `assets/css/theme-runtime-v2.css`.

Qué se conserva, y por qué no es personalización:

- `data-clickup-rail-group` en cada botón del rail: es el **conmutador de
  grupos** que leen `railGroups()`, `isSidebarGroup()` y `setSidebarGroup()`
  en `admin.php`. Es navegación.
- `data-clickup-main-item="1"` y `data-view-id` en cada enlace del panel: es
  lo único que lee `__clickupSidebarActiveState` para resaltar la vista activa
  tras un swap HTMX. Ese runtime comparte bloque `<script>` con los dos
  retirados y sobrevive intacto; `tests/sidebar_clickup_active_state_runtime_test.js`
  lo monta en jsdom sobre el markup real y comprueba que sigue atado a sus
  tres eventos (`DOMContentLoaded`, `htmx:afterSwap` con target `#main-content`
  y `popstate`), porque un fallo ahí no lanza error: el rail simplemente deja
  de resaltar en silencio.
- El editor **"Estructura de menús"** de `views/configuracion_sidebar.php`
  (acción `save_sidebar_menu`): orden, jerarquía e iconos de las vistas
  instaladas. Es el CATÁLOGO, y pasa a ser el único sitio donde se ordena el
  sidebar.

Cambio de contrato en `ClickupSidebarCatalog`:

- `buildNavigation(array $menu_modular, array $sidebar_core_default_order,
  array $sidebar_core_main_views)`: pierde `$pins_service` y
  `$current_user_id`. La MEMBRESÍA del rail —qué entradas van a `main_items` y
  cuáles caen en `more_items` ("Más")— la decidía `resolvePins()`; ahora la
  decide el catálogo: de `$sidebar_core_main_views` sobreviven las vistas que
  existen como entrada raíz visible para el grupo (`$root_entries_by_view`),
  sin duplicados y sin `dashboard`, que encabeza el rail aparte. El resultado
  se devuelve en la clave nueva `rail_views`, que sustituye a
  `resolved_pins` y `visible_pinnable_views`.
- `buildContextSections()`: pierde `$pins_service` y `$current_user_id`, y con
  ellos `applyAreaOrder()`. El orden de las áreas es el natural del catálogo;
  `Más` sigue quedando al cierre por construcción.

**Filas huérfanas en base de datos.** `sidebar_clickup_pins_v1`,
`sidebar_clickup_defaults_v1`, `sidebar_clickup_area_order_v1` y
`sidebar_clickup_area_order_defaults_v1` viven en las tablas genéricas
`settings` y `user_settings`, sin clave foránea y sin migración que las
creara. Se dejan intactas: ya no las lee nadie y no rompen nada. No se
escribió ninguna migración ni ningún `DELETE`.

### Modelo de interacción del rail (`CRMUI-020d`, `CRMUI-020g`, `CRMUI-020h`)

- Un botón de grupo **conmuta**: no navega. Son `<button type="button">`
  sin `href` ni `hx-get`; los destinos viven en el panel. Un icono de grupo no
  puede tener dos comportamientos. Arrastrar un botón lo reordena
  (apartado anterior): no es una segunda forma de navegar, sigue conmutando
  al soltarlo.
- **No hay flyouts.** El panel hace ese trabajo. Se retiraron el markup
  `.core-pines-navmenu--flyout`, el bloque "Más" flotante original, su estado
  Alpine (`activeFlyout`, `openFlyout`, `closeFlyout`, `queueCloseFlyout`,
  `syncFlyoutLayer`, `flyoutStyle`, `flyoutCloseDelay`), la clase
  `is-flyout-open` con su CSS de capas, los eventos
  `crm-sidebar-open-flyout` / `crm-sidebar-close-flyouts` y sus APIs globales.
  `Más` **reaparece en `CRMUI-020e`** como un grupo de desbordamiento más del
  rail (apartado anterior), con su propio botón y su menú en el panel: no es
  el panel flotante antiguo.
- El panel **persiste** en el grupo elegido: navegar a una vista no lo cambia.
  Sólo cambia al pulsar otro botón de grupo. El botón de la cabecera del panel
  colapsa el shell; pulsar cualquier botón de grupo estando colapsado vuelve a
  expandirlo con ese grupo — es la única vía para volver a expandir desde el
  rail (`CRMUI-053` retiró el botón de expandir dedicado, apartado de
  Estados: era redundante con esta misma propiedad).

## 6. Frontera con CoreHero, CoreToolbar y las vistas

- El shell termina en el borde de `#main-content`. Todo lo que hay dentro
  pertenece a la vista y a sus contratos:
  `arquitectura/CONTRATO_CORE_HERO.md` (identidad y acciones de superficie),
  `arquitectura/CONTRATO_CORE_TOOLBAR.md` (barras de control),
  `arquitectura/CONTRATO_CORE_LIST.md` y
  `arquitectura/CONTRATO_CORE_KPI_CARD.md`.
- `#workspace-header` y `core_workspace_context_nav.php` son **navegación
  global**. El breadcrumb puede proyectar el nombre de la vista como ubicación
  con `aria-current="page"`, pero no como encabezado. No aloja filtros, un
  segundo `h1` ni acciones de dominio.
- **Regla de lienzo:** el título de página y sus acciones van directamente
  sobre el lienzo, no dentro de una banda blanca de ancho completo, salvo que
  una primitive de dominio lo exija (criterio del plan, "Criterios visuales
  medibles"). Un hero no puede reintroducir una segunda topbar.
- El fondo del lienzo es continuo; la referencia es `referencias/dashboard.html`
  (rail `w-14`, panel `w-56`, cabecera `h-14`, lienzo `p-6 md:p-8` sobre
  `#f8fafc`).

## 7. Puntos de extensión

Permitido:

- Añadir tokens Theme V2 al `component.sidebar` / `component.topbar` del schema
  y consumirlos desde una única variable CSS.
- Componer nuevos grupos **declarándolos en
  `ClickupSidebarCatalog::CONTEXT_SECTION_GROUPS` / `CONTEXT_SECTION_BY_VIEW`**,
  nunca escribiéndolos en el markup del rail o del panel. Un grupo nuevo del
  núcleo declara también su `family` (`core` o `collateral`).
- Un módulo externo obtiene botón propio automáticamente al declarar 2 o más
  vistas de menú y/o mounts `sidebar.main`: no hace falta tocar
  `CONTEXT_SECTION_GROUPS` para eso, el umbral vive en
  `buildContextSections()`. Con una sola entrada cae en "Más" sin acción
  adicional.
- Añadir acciones de alta rápida en `WorkspaceMenuCatalog`, consumidas por el
  panel lateral; no reintroducirlas como menú de la topbar.
- Añadir utilidades a `#topbar-icons-container` respetando su fragmento y su
  refresco.
- Añadir un runtime nuevo del shell **con** guard de montaje único.
- Añadir un glifo nuevo a `LineMdSidebarIcons` sólo si `glyphKeys()` se queda
  corto para el tope del rail (8 botones); siguiendo el estilo existente
  (`pathLength="1"`, orden explícito de segmentos) y justificado caso por
  caso, nunca como atajo cuando ya hay un glifo libre.

Prohibido:

- Un segundo selector o menú de navegación global que compita con el rail, el
  panel o `core_workspace_context_nav.php`.
- Colores hex o `rgba()` literales en la vista para superficies temáticas: el
  color se resuelve por tokens Theme V2.
- Un listener global sin guard, o `Alpine.initTree` en el ciclo de refresco.
- Duplicar el cálculo de catálogo, permisos, pines o contadores en un segundo
  punto de render, o reimplementar en un partial la regla de activo o la
  derivación de destinos de la sección 5.
- Escribir en el markup del rail o del panel un grupo, un `href`, un `hx-get`,
  un permiso o un contador literal; o dar `href`/`hx-get` a un botón de grupo
  del rail: el rail es una sola lista de áreas que conmutan, sin excepción
  (`CRMUI-020g` retiró la única que hubo, la franja de accesos directos de
  pines).
- Reintroducir un flyout del rail, o la franja de accesos directos de pines
  retirada en `CRMUI-020g`: un icono, un comportamiento.
- Reintroducir un segundo botón de colapso del shell, o el botón de expandir
  del rail retirado en `CRMUI-053` (`.clickup-rail-expand`): pulsar un grupo
  estando colapsado ya expande, así que un botón dedicado vuelve a ser
  redundante.
- Sustituir el icono de marca de `.clickup-shell__top`
  (`.crm-brand-logo.crm-brand-logo--sm`) por un SVG incrustado o una ruta a
  pelo: sale siempre de la misma fuente que ya resuelve `admin.php`
  (`--crm-logo-src`/`--crm-logo-color` en el `<body>`).
- Volver a mezclar un módulo de una sola entrada con uno de varias en el mismo
  botón, o hardcodear qué módulo monta botón propio en vez de derivarlo del
  umbral de `buildContextSections()`.
- Dos áreas del rail con el mismo glifo, o resolver el icono de un área por
  un camino distinto al de `assignUniqueAreaIcons()`/
  `LineMdSidebarIcons::glyphKeyFor()` (un segundo resolutor de SVG).
- Reintroducir cualquier personalización del sidebar por usuario: pines,
  arrastre, menú contextual, orden por cuenta o "aplicar a todos". La
  composición del rail tiene un solo dueño -el catálogo instalado y los
  permisos del grupo- y el único sitio donde se ordena es el editor
  "Estructura de menús" de `views/configuracion_sidebar.php`.
- Renombrar o eliminar cualquier selector de la tabla de la sección 1.
- Un literal de ancho/alto del shell fuera de su definición única.
- Doble sidebar simultáneo, o extrapolar el rail+panel a `< 1024 px`.

## 8. Estado actual vs destino (criterio de aceptación de `CRMUI-020`)

`CRMUI-020a` extrajo la fase de datos a `src/UI/ClickupSidebarCatalog.php`.
`CRMUI-020b` cerró geometría, tokens, cabecera y primer pintado.
`CRMUI-020c` dividió el markup en rail primario + panel contextual.
`CRMUI-020d` convirtió el rail en conmutador de grupos y retiró los flyouts.
`CRMUI-020e` organizó el rail y el panel: un solo botón de colapso, pines como
franja de accesos directos, familias CRM básico/Colateral, botón propio de
módulo por umbral de 2+ entradas y desbordamiento estable a "Más".
`CRMUI-020f` hizo el arrastre de esa franja seguro en táctil. `CRMUI-020g`
retiró la franja: el rail es una sola lista de áreas, sin destino duplicado.
`CRMUI-020h` añadió icono único por área (determinista y estable, sin SVG
nuevo) y reordenación del rail. La **retirada de la personalización del
sidebar** (2026-09-07) conserva lo primero y elimina lo segundo junto con el
resto de la capa de pines: el rail lo determinan hoy sólo el catálogo
instalado y los permisos del grupo.

| Aspecto | Estado tras `CRMUI-053` | Pendiente |
|---|---|---|
| Estructura lateral | rail 56 px (`.clickup-shell`) + panel contextual 224 px (`.clickup-context-panel`), ambos dentro de `#sidebar-clickup-shell` | — |
| Modelo de interacción | los botones de grupo conmutan y no navegan; el panel muestra el menú del grupo activo en dos PESTAÑAS, NAVEGACIÓN + ACCIONES; sin flyouts, sin franja de pines y sin arrastre | — |
| Colapso | un solo botón (cabecera del panel); sin botón de expandir dedicado en el rail (retirado en `CRMUI-053`: pulsar un grupo estando colapsado ya expande) | — |
| Marca del rail | icono de marca (`.crm-brand-logo.crm-brand-logo--sm`) arriba del rail, en la posición que ocupaba el botón de expandir retirado; misma fuente que la cabecera móvil de `admin.php` | — |
| Ancho expandido total | 280 px = rail + panel, con el panel ocupando el espacio que antes quedaba hueco | — |
| Grupos | núcleo CRM básico (Espacios, Comercial, Finanzas, Soporte) fijo en `ClickupSidebarCatalog`; Colateral se retiró en `CRMUI-053` (sólo Informes, reasignado a Espacios); botón propio de módulo por umbral de 2+ entradas (vistas + mounts); módulo suelto y desbordamiento del núcleo a "Más"; tope de 8 botones; ninguna entrada se pierde; un grupo vacío no pinta botón | — |
| Iconos del rail | un glifo por área, sin colisiones, determinista y estable (`assignUniqueAreaIcons()`); glifos reservados a un grupo núcleo (`reservedAreaGlyphs()`); el icono de un módulo sale de su manifiesto (campo `icon` a nivel de módulo, y sólo si falta, `icon_key` de su primera entrada) cuando resuelve; catálogo local de 80 glifos | — |
| Orden del rail | natural del catálogo (`buildContextSections()`), con "Más" siempre al cierre; se ordena en el editor "Estructura de menús" de `configuracion_sidebar.php`, no por usuario | — |
| Personalización por usuario | retirada por completo (2026-09-07): ni pines, ni arrastre, ni menú contextual, ni orden por cuenta, ni "aplicar a todos" | — |
| NAVEGACIÓN vs ACCIONES | pestañas conmutadas por clase (`activeTab()`/`setActiveTab()`), sin pestaña si sólo hay contenido en una; NAVEGACIÓN son destinos de área, ACCIONES son altas rápidas (`WorkspaceMenuCatalog::quickActionsForViews()`) + atajos con estado concreto (`WorkspaceMenuCatalog::actionShortcutsForViews()`), filtrados por `$quick_create_allowed`; la topbar ya no duplica estos menús | — |
| Estado del panel tras un refresco | grupo abierto, pestaña activa por grupo y scroll restaurados desde `localStorage` (§3); la pestaña reutiliza la clave `sideshell_panel_sections` que antes guardaba las secciones plegadas | — |
| Capa del shell en escritorio | `#sidebar-clickup-shell` ya no comparte `--nxg-z-shell` con la topbar (retirado en `CRMUI-053`: sostenía flyouts ya eliminados); es un hermano en flujo del lienzo, sin `box-shadow` de elevación; la topbar conserva su capa para el breadcrumb y utilidades; el drawer móvil y el menú de perfil conservan su propio z-index explícito | — |
| Ancho colapsado | 56 px, exactamente el rail | — |
| Fuente del ancho | token Theme V2 + **una** variable CSS derivada (§2) | — |
| Altura de topbar | 44 px desde `component.topbar.height`, sin literales concurrentes | `assets/css/crm-help.css` aún usa el fallback `52px` |
| Padding del lienzo | `--nxg-canvas-padding`, 24 px / 32 px ≥768 px, alineado con `p-6 md:p-8` | — |
| Cabecera | en flujo dentro de `#workspace-main`, 44 px, `border-bottom`, sin radio/sombra/desenfoque, no `sticky` (§2) | — |
| Primer paint | estado publicado en `<html>` por script síncrono del `<head>`; transiciones habilitadas tras `alpine:initialized` (§3) | — |
| Título de página | dependiente de cada vista; el breadcrumb sólo muestra ubicación sin heading y CoreHero conserva el único título semántico | título sobre el lienzo continuo |
| Móvil | drawer legacy único (`lg:hidden`) con `sidebar_menu.php`/`sidebar_admin_menu.php` | se conserva; sin doble sidebar |
| Modo admin | shell oculto por completo ≥1024 px (`admin.php`, `body.admin-workspace`) | **decisión abierta** (§3) |
| Rama legacy | `#legacy-sidebar-shell` es el sidebar de escritorio (`$sidebar_style = 'legacy'`, `CRMUI-061`) | se conserva; el shell ClickUp queda intacto en su rama |
| Toggle "Míos/Equipo" de las maquetas | la geometría de pestaña (`bg-slate-100 p-0.5 rounded-lg`, activa `bg-white shadow-xs`, ~32 px) ya tiene precedente real en NAVEGACIÓN/ACCIONES (`CRMUI-053`) | el filtro por propiedad (Míos/Equipo) en sí sigue **fuera de este programa**: no hay fuente de datos |

## 9. Verificación

- `php tests/topbar_view_title_contract_test.php` y
  `node tests/workspace_breadcrumb_runtime_test.js` — el breadcrumb no duplica
  encabezados, conserva fallback HTML/HTMX y se actualiza tras swap e historial
  con un único guard.
- `php tests/core_shell_contract_test.php` — regiones, lifecycle, geometría de
  fuente única, superficie de datos del sidebar y, en su §9, el reparto rail /
  panel contextual: colapso que deja exactamente el rail, panel sólo de
  escritorio, cero literales de color en el partial del panel, cero taxonomía o
  destinos escritos en su markup, un botón de rail por grupo sin `href`/`hx-get`
  (el rail es una sola lista de áreas, sin excepción desde `CRMUI-020g`), cero
  restos de flyout en markup, JS y CSS, y que `isActiveView()` sólo lo llama el
  panel.
- `php tests/clickup_sidebar_catalog_contract_test.php` — frontera datos/render
  de `src/UI/ClickupSidebarCatalog.php` y, en sus §7.1-7.2, el modelo de
  secciones: cuatro grupos núcleo exactos (`espacios`, `comercial`,
  `finanzas`, `soporte` — sin `colateral`, retirado en `CRMUI-053`) con sus
  cuatro metadatos, Informes reasignado a `espacios`, umbral de 2+ entradas
  para botón propio de módulo (vistas + mounts), módulos sueltos y grupos de
  administrador en su orden, tope de 8 con desbordamiento estable por orden
  de catálogo, cobertura total del catálogo como partición exacta (sin espejo
  de pines) y derivación de contadores sin consulta nueva. En su §7.3-7.4
  (`CRMUI-020h`, ajustado en `CRMUI-053`): ningún área comparte glifo con un
  catálogo realista de colisiones (grupo de administrador y módulos), sin
  referencia a `'chart'`, reparto determinista repetible, icono de módulo
  desde su manifiesto cuando resuelve, colisión también detectada vía el
  catálogo heredado (`$iconos_menu`), los **cuatro** glifos núcleo exactos que
  devuelve `reservedAreaGlyphs()` (`home`, `account`, `briefcase`, `chat`; sin
  `document-list`, que era el de Colateral), que ninguno de ellos aparece en
  un módulo sin icono resoluble ni en una colisión entre módulos o entre
  grupos de administrador -reproduciendo el caso real, `directions_car` sin
  equivalente local-, y el orden natural del catálogo con "Más" siempre al
  cierre. En su §6, que `rail_views` es la intersección del catálogo declarado
  con las raíces visibles (sin `dashboard`, sin duplicados y sin vistas no
  instaladas).
- `php tests/sidebar_clickup_contract_test.php` — catálogo, modelo de
  conmutación por grupos, ausencia de restos de flyout y de la franja de pines
  retirada, iconos, serialización del refresco y, tras la retirada de la
  personalización: que no queda markup, CSS, atributo, guard, fichero ni ruta
  de la capa de pines, y que sí siguen el conmutador de grupos del rail y el
  marcado de vista activa del panel.
- `node tests/sidebar_clickup_active_state_runtime_test.js` — el runtime
  `__clickupSidebarActiveState`, extraído por bytes del `<script>` real y
  montado en jsdom sobre el markup real del panel, sigue atado a sus tres
  eventos y corrige el activo obsoleto tras un swap, sin doble enganche al
  reevaluar el fragmento.
- `php tests/sidebar_responsive_configuration_contract_test.php` — frontera
  escritorio/drawer, que "Vista PC" y su acción ya no existen, y que la vista
  móvil y el editor "Estructura de menús" (`save_sidebar_menu`,
  `data-sidebar-row="1"`) se conservan intactos.
- `php tests/workspace_context_nav_contract_test.php` — dueño único del catálogo
  de submenús y de los permisos de alta rápida
  (`src/UI/WorkspaceMenuCatalog.php`).
- `php tests/sidebar_responsive_configuration_contract_test.php` — frontera
  escritorio/drawer.
- `php tests/modal_layering_contract_test.php` — capas `--nxg-z-shell` /
  `--nxg-z-modal`.
- `php tests/espacios_shell_contract_test.php`,
  `php tests/scroll_preservation_contract_test.php`,
  `php tests/themes_contract_test.php`.
