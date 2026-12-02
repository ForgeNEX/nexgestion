# Contrato de dashboards y widgets CoreDashboardGrid

Este es el único contrato vigente para dashboards personalizables del CRM y de módulos externos. CoreDashboardGrid ofrece dos modos explícitos: geometría libre sobre GridStack cuando el dominio necesita un lienzo, y selección estándar cuando sólo necesita mostrar u ocultar bloques dentro de un grid responsive. No se crean editores ni preferencias locales ad hoc.

## Componentes canónicos

- Runtime: `assets/js/core-dashboard-grid.js` (`window.CoreDashboardGrid.mount()` y `mountSelection()`).
- Dependencia y carga deduplicada: `CRMAssetLoader.load('gridstack')` y `CRMAssetLoader.load('dashboardGrid')`.
- Editor visible: `views/partials/core_dashboard_grid_editor.php`.
- Persistencia y validación: `router.php?view=layout`, respaldado por `src/Layout/LayoutEngine.php` y `core_layouts`.

## Modos oficiales

- `mount()` conserva GridStack, coordenadas, tamaños, breakpoints, drag y resize
  para lienzos donde la geometría forma parte de la experiencia.
- `mountSelection()` conserva catálogo, identidad, visibilidad, editor,
  persistencia y lifecycle HTMX, pero no carga GridStack ni serializa una
  geometría elegida por el usuario. CSS ordena los bloques por el catálogo y
  los encaja por perfil; personalizar permite quitar, añadir, mostrar todos y,
  cuando la vista declara `allowReplace`, intercambiar un bloque visible por
  otro del catálogo.
- `mountSelection({ capacity, replaceOnly })` es la variante de slots fijos que
  usa el mini dashboard de área. Ver «Mini dashboard Core de cuatro bloques».
- Una vista elige un modo completo. No combina coordenadas manuales y reflujo
  automático en el mismo dashboard.

### Selección inicial del Dashboard CRM

Una primera visita al Dashboard global muestra ocho KPI de lectura operativa en
una banda 4×2 de escritorio, además de las bandejas `list_recent_tasks`,
`list_recent_tickets` (cuando existe `tickets.ver`) y `list_recent_leads`
(cuando existe `prospectos.ver`). `kpi_conversion_rate_total`, análisis y
`quick_actions` permanecen en el catálogo; la tasa total puede intercambiarse
desde **Personalizar**, pero no duplica la lectura inicial de conversión a 30
días. Una selección ya persistida conserva su elección salvo una migración de
composición explícitamente declarada.

Los controles compactos de un widget declaran `data-dashboard-widget-menu`,
trigger, panel y, cuando procede, campos y acción de limpieza. `mountSelection()`
centraliza la interacción: sólo un menú queda abierto, un clic fuera de él o
`Escape` lo cierra, y **Limpiar** restaura los campos declarados y lo cierra.
Los listeners pertenecen al ciclo de vida del Dashboard y se retiran antes de
un swap HTMX; una vista no añade listeners globales por widget.

## Opciones de `mountSelection()`

`mountSelection(options)` devuelve `{ destroy(), ready }` o `null` cuando el
contenedor no existe o ya está montado. Sus opciones son:

| Opción | Regla |
| --- | --- |
| `containerId` | Obligatoria. Id del contenedor con los `[data-layout-item]`. |
| `scope` / `scopeEntityId` / `layoutVersion` | Identidad de persistencia en `core_layouts`. |
| `labels` | Mapa `id → texto` para el editor. |
| `defaultVisibleIds` | Sin `capacity`, conjunto visible al montar. Con `capacity`, **orden de slots**. |
| `capacity` | Entero. Ausente o `0` conserva el modo abierto sin tope. `> 0` fija el número de slots. |
| `replaceOnly` | Requiere `capacity > 0`. Sustituye «quitar» por «reemplazar», retira «Mostrar todos» y ofrece «Añadir» sólo si queda un slot libre. |
| `allowReplace` | Sólo en selección abierta. Mantiene quitar/añadir y añade «Cambiar» a cada bloque visible durante Personalizar. El candidato oculto ocupa la posición DOM del bloque sustituido y ambos cambios se persisten en una sola petición. |
| `editorId` / `editor` | Id o elemento del editor de esta superficie. Sin él se busca el primer `[data-core-dashboard-grid-editor="1"]` del documento, lo que sólo es correcto si hay un único dashboard en la página. |

Con `capacity > 0` el runtime serializa `y` como índice de slot: `0..capacity-1`
para los visibles, en orden DOM, y `capacity + n` para el catálogo oculto.
`w` y `h` se mantienen por compatibilidad con los layouts ya persistidos, porque
`LayoutEngine::sanitizeLayoutItems()` sólo conserva
`widget_id`, `x`, `y`, `w`, `h`, `span` y `visible`; no existe un campo `slot`.
`balanceKpiTail()` no se aplica: la fila nunca queda incompleta. El evento
`crm:layout-ready` publica `{ scope, mode: 'selection', capacity }`.

Una evolución de composición puede retirar de forma puntual un widget de las
preferencias anteriores sin borrar el resto de la selección: el consumidor
declara el id y la nueva `layoutVersion` al resolver el servidor. Al guardar o
intercambiar de nuevo bajo esa versión, prevalece la elección explícita de la
persona.

## Mini dashboard Core de cuatro bloques

`views/partials/core_mini_dashboard.php` es la composición compartida que un
área Core coloca encima de su vista operativa. No sustituye al Dashboard global
ni introduce una vista de dashboard dedicada.

```php
$coreMiniDashboard = [
    'container_id' => 'tickets-mini-dashboard',
    'scope' => 'tickets_mini',
    'scope_entity_id' => 0,
    'layout_version' => 1,
    'capacity' => 4,
    'catalog' => ['visibles' => ['label' => 'Visibles', 'card' => [/* CoreKpiCard */]]],
    'default_ids' => ['visibles', 'nuevos', 'pendientes', 'cerrados'],
];
include __DIR__ . '/partials/core_mini_dashboard.php';
```

- La selección se resuelve en servidor con `LayoutEngine::resolveSelection()`:
  toma los items guardados con `visible !== false`, los ordena por `y`, filtra
  por catálogo, recorta a `capacity` y rellena con los defaults. Un payload
  antiguo con más visibles de la cuenta no puede pintar cinco bloques.
- El partial declara todo el catálogo; los bloques fuera de slot llegan con
  `hidden` para que un reemplazo no necesite otra petición.
- Cada bloque es una `CoreKpiCard` dentro de un `<article data-layout-item>`
  con `data-ds-widget-kind="kpi"` y `data-ds-layout-profile="kpi"`.
- La rejilla es 4 / 2 / 1 (≥1280, ≥640, móvil) y vive en
  `assets/css/theme-runtime-v2.css` bajo `.core-mini-dashboard`. Ninguna vista
  declara un `<style>` propio. Los slots usan `min-width: 0`, `overflow: clip`
  y altura natural uniforme; **cualquier scroll interno está prohibido**.
- El editor del partial declara su propio `editorId`, de modo que una vista Core
  embebida en otra superficie no captura el editor anfitrión.
- No se carga GridStack ni sus hojas de estilo, y no existe reset de fábrica.

## Fichas de entidad con selección abierta (CRMUI-050)

Las fichas de Cliente (`views/partials/clientes/detalle.php`) y Prospecto
(`views/prospectos.php`) eran las dos únicas superficies que conservaban
geometría GridStack (`mount()`). Migran a `mountSelection()` **sin**
`capacity` — el mismo modo abierto del Dashboard global, no el `capacity: 4`
+ `replaceOnly: true` del mini dashboard de área — porque sus widgets son
gráficas y resúmenes, no métricas de una cifra, y no hay tope de bloques
visibles.

- Un prospecto es un cliente futuro: al convertirlo, su ficha no debe cambiar
  de forma. Por eso ambas fichas comparten un único scope de persistencia,
  `entity_profile`, con `scopeEntityId: 0` — un solo layout por usuario para
  las dos, no uno por cliente/prospecto ni por entidad concreta.
- El catálogo unión de widgets vive en un solo sitio,
  `src/Layout/EntityProfileWidgetCatalog.php`: cada id declara su `label` y
  los tipos de entidad (`cliente`, `prospecto`, o ambos) a los que aplica.
  Cada vista construye su `labels`/`defaultVisibleIds` filtrando ese catálogo
  por su propio tipo; un widget que sólo aplica al otro tipo simplemente no
  se declara ni se ofrece ahí. `change_history` es el único widget
  literalmente igual entre ambas fichas (mismo patrón de snapshot/revert) y
  vive una sola vez en el catálogo para los dos tipos.
- `LayoutEngine::resolveSelection()` ya filtra por `$catalogIds`: una
  selección guardada bajo el scope compartido que incluya un widget no
  aplicable al tipo de entidad actual se descarta sin romper el render (no
  hace falta lógica adicional en la vista).
- Las filas de `core_layouts` con `scope` `client_profile`/`prospect_profile`
  y `scope_entity_id` por entidad, que guardaban la geometría anterior,
  quedan huérfanas a propósito: no se leen ni se migran al scope nuevo, y no
  se borran.
- El editor de personalización reutiliza
  `views/partials/core_dashboard_grid_editor_unlimited.php` (quitar con la
  ×, lista de bloques ocultos y «Mostrar todos»), con las mismas clases
  `.nxg-dashboard-editor` / `.nxg-dashboard-editor__panel` que ya usa el
  Dashboard global — no el editor `core_dashboard_grid_editor.php` de
  geometría GridStack, que sigue vigente para las superficies que aún montan
  `mount()`.
- Cabecera de widget (`.nxg-widget__head`/`.nxg-widget__title`/`.nxg-widget__meta`)
  y superficie de tarjeta comparten selector con el Dashboard global. Ninguna
  ficha declara la fila KPI tipo ribbon (`data-dashboard-layout-group="kpi"`):
  sus widgets son gráficas y resúmenes.
- Guarda: `tests/dashboard_gridstack_pilot_contract_test.php`.

### Rejilla compacta y curaduría (CRMUI-051)

CRMUI-050 heredó el tratamiento de paneles del Dashboard global (dos columnas
de altura natural, `columns: 2` + `break-inside: avoid`). Con bloques de
altura muy dispar ese flujo dejaba huecos, tenía un `gap` pensado para pocos
paneles grandes y mostraba casi todo el catálogo por defecto, incluidos
widgets que en datos reales no tienen nada que enseñar; además duplicaba en
`profile_base` (Prospecto) la tarjeta de perfil que ya vive fija a la
izquierda de la ficha. CRMUI-051 corrige esos puntos sin tocar
`mountSelection()`, `LayoutEngine` ni el Dashboard global:

- **Rejilla propia de 2/1 columnas.** `:is(#client-profile-layout,
  #prospect-profile-layout) [data-dashboard-layout-group="panel"]` en
  `assets/css/theme-runtime-v2.css` deja de heredar el `columns` del
  Dashboard y pasa a CSS Grid: 1 columna por defecto (móvil), 2 desde 640px.
  Una rejilla de 3 o 4 columnas se probó y se descartó explícitamente: con
  sólo dos columnas ya cabía media gráfica ilegible (un donut de 40px,
  etiquetas apelotonadas) y aun así sobraba media pantalla vacía —
  estrechar no es compactar. El selector compartido con el Dashboard sigue
  existiendo tal cual (lo exige el guardián de esta misma prueba para el
  propio Dashboard); la regla nueva, de igual especificidad y posterior en el
  CSS, la deja inerte para las dos fichas sin reescribirla.
  `--nxg-profile-panel-gap` (`1rem`, techo tomado de `referencias/notas.html`)
  y `--nxg-profile-card-min-height` (`15rem`) son los tokens que fijan
  separación compacta y altura uniforme por fila; un widget con más
  contenido puede crecer más allá del suelo sin abrir scroll, y el resto de
  la fila se estira para igualarlo (`align-items: stretch`), así que no
  queda hueco entre tarjetas de alturas distintas.
- **Span por catálogo: la palanca real de densidad.** Con sólo 2 columnas,
  la compactación no la da el número de columnas sino qué widget ocupa una
  (pequeño) o las dos (ancho). Un widget que necesita más ancho para leerse
  lo declara en el catálogo (`EntityProfileWidgetCatalog::spanFor()`) con
  `'span' => 'wide'`, nunca en el markup de la vista; la vista traduce eso a
  `data-ds-widget-span="wide"` en su `<section>` y Theme V2 le da
  `grid-column: span 2` (`span 1` por debajo de 640px, donde sólo hay una
  columna). La usan hoy `w_knowledge_map` y `w_timeline_heatmap` (Cliente:
  treemap y heatmap de 5×7 celdas, ilegibles a media columna) y
  `conversion_activity` y `documents` (Prospecto: serie de 30 categorías
  diarias y panel de presupuestos/facturas con su propia rejilla interna a
  2 columnas). El resto de widgets — donut, radar, polar, barra horizontal,
  listas cortas — cabe legible en una sola columna y se queda estrecho.
- **Gráficas compactas.** Cada `data-crm-chart="echarts"` de ficha pasa su
  propio `'height'` en el config PHP (170px; 190px para los dos widgets de
  Cliente con span ancho) en vez de heredar el `min-height: 280px` por
  defecto de `core-echarts.js`.
- **Estados vacíos reales, no simulados.** Antes de este cambio varios
  widgets disfrazaban la ausencia de datos con una serie de relleno
  (`[0]`, `['Sin entregas']` + `[1]`, `max(1, ...)` en cada serie de un
  donut) y dibujaban una gráfica vacía a altura completa. Las 17 gráficas de
  ambas fichas (10 en Cliente, 7 en Prospecto) comprueban ahora la condición
  real — antes del relleno — con una bandera `...HasData` por widget y, si no
  hay datos, sustituyen el contenedor del gráfico por
  `views/partials/core_state.php` (`kind: empty`, `region: inline`,
  `class: core-state--compact`) en vez de crear un bloque vacío nuevo. En
  Cliente, `w_health_risk` (tabla `client_health_snapshots` vacía en esta
  instalación) y `w_time_investment`/`w_notes_time_correlation` (tabla
  `mod_time_entries` inexistente) están siempre vacíos en la instalación
  auditada; por eso además quedan fuera del conjunto por defecto.
- **`profile_base` retirado del catálogo de Prospecto.** Duplicaba la
  tarjeta de perfil fija de la izquierda (nombre, valoración, estado,
  etiquetas, teléfono, correo, DNI). De sus cuatro acciones, "Editar" ya
  vivía en esa tarjeta; "Nueva nota" y "Ver notas 360" son alcanzables desde
  la pestaña Notas de la propia ficha (`profile_activity_hub.php`); sólo
  "Convertir" (transformar el prospecto en cliente) no tenía otro punto de
  entrada dentro de la ficha, así que se reubicó como un cuarto botón de
  icono en la tarjeta fija, con el mismo `hx-post`, permiso y confirmación
  que tenía en el widget retirado.
- **`change_history` primero.** `mountSelection()` en modo abierto no
  reordena el DOM, sólo alterna `hidden`; el orden visual es el orden de
  aparición en el markup. El historial de cambios es ahora el primer
  `<section data-layout-item>` dentro del primer
  `data-dashboard-layout-group="panel"` de cada ficha.
- **Curaduría del conjunto por defecto.** `EntityProfileWidgetCatalog`
  reduce `defaultVisible` a 6 ids en Cliente (de 16 aplicables) y 5 en
  Prospecto (de 9, tras retirar `profile_base`): lo que responde de un
  vistazo a quién es la entidad, qué tiene abierto, qué viene ahora y qué ha
  pasado últimamente, verificado contra los datos reales de la instalación
  (43 clientes, 14 prospectos), no por intuición. El resto queda en
  catálogo, recuperable desde Personalizar. El criterio y la lista completa,
  widget a widget, están en la sesión que cerró CRMUI-051
  (`continuidad/CHANGELOG_IMPACTO.md`); aquí sólo vive el mecanismo
  (`defaultVisible => false` por entrada).

## Presentación Theme V2

`component.dashboardGrid` es el contrato visual de CoreDashboardGrid. Sus grupos son `canvas`, `gap`, `widget`, `kpi`, `panel` y `editor`. Theme V2 lo proyecta sobre el widget real dentro de `.grid-stack-item-content`, por lo que funciona igual en el markup inicial y tras un swap HTMX.

- `canvas` y `gap` controlan el lienzo y la separación de GridStack. El runtime lee `gap` al montar; una vista puede fijar `margin` en `CoreDashboardGrid.mount()` solo cuando tenga una necesidad documentada.
- `widget`, `kpi` y `panel` controlan superficie, contenido, borde, radio y sombra. `kpi` añade `accent`, `label` y `value`; la receta `recipes.dashboard.kpi: "accented"` habilita el borde de acento sin introducir colores físicos en una vista.
- `editor` controla el contorno de edición y el manejador de arrastre. No debe crearse CSS local para recolorear estos elementos.
- `recipes.dashboard` puede declarar `surface`, `kpi` y `panels` para elegir una composición visual del bridge. `nexo-foundation` es el piloto: `framed`, `accented`, `quiet`.

Estos tokens no cambian `x`, `y`, `w`, `h`, visibilidad, columnas, `layoutVersion`, `scope` ni la serialización. La geometría y los datos pertenecen a CoreDashboardGrid/LayoutEngine; un tema nunca debe migrar ni reordenar layouts persistidos.

## Contrato de una vista

Una vista declara un único contenedor y widgets hijos directos con identidad estable:

```php
<?php include __DIR__ . '/partials/core_dashboard_grid_editor.php'; ?>

<div id="orders-dashboard-layout" class="min-w-0" style="opacity:0;pointer-events:none;">
    <section data-layout-item="summary" data-ds-widget-kind="kpi">…</section>
    <section data-layout-item="trend" data-ds-widget-kind="chart">…</section>
</div>
```

Los ids de `data-layout-item` son parte de la persistencia. Deben ser únicos dentro del dashboard, estables entre versiones y no reutilizarse para contenido distinto.

La vista declara el catálogo en PHP y monta el runtime una sola vez:

```php
<?php
$ordersGridLabels = [
    'summary' => 'Resumen',
    'trend' => 'Evolución',
];
$ordersGridDefaults = [
    'summary' => ['w' => 12, 'h' => 2, 'hByBreakpoint' => ['mobile' => 6], 'minW' => 4, 'minH' => 2, 'maxW' => 12, 'maxH' => 3, 'maxHByBreakpoint' => ['mobile' => 7]],
    'trend' => ['w' => 12, 'h' => 5, 'minW' => 4, 'minH' => 4, 'maxW' => 12, 'maxH' => 7],
];
?>
<script>
Promise.all([
    window.CRMAssetLoader.load('gridstack'),
    window.CRMAssetLoader.load('dashboardGrid'),
]).then(() => window.CoreDashboardGrid.mount({
    containerId: 'orders-dashboard-layout',
    scope: 'orders_dashboard',
    layoutVersion: 2,
    labels: <?= json_encode($ordersGridLabels) ?>,
    widgets: <?= json_encode($ordersGridDefaults) ?>,
    defaultVisibleIds: <?= json_encode(array_keys($ordersGridDefaults)) ?>,
    initialBreakpoint: matchMedia('(max-width:767px)').matches ? 'mobile' : 'desktop',
}));
</script>
```

## Especificación de widget, tamaño y perfil

Cada entrada de `widgets` admite `w`, `h`, `minW`, `minH`, `maxW`, `maxH` y visibilidad por breakpoint. Para la altura, también admite `hByBreakpoint`, `minHByBreakpoint` y `maxHByBreakpoint`. La cuadrícula usa 12 columnas en escritorio, 8 en tablet y 1 en móvil.

Por defecto, un widget conserva el alto contractual `h`. Puede declarar explícitamente `heightMode: 'content'` cuando el contenido sea naturalmente variable:

- `heightMode: 'content'` delega en `sizeToContent` de GridStack y toma la altura natural del único hijo de `.grid-stack-item-content`. El runtime elimina el `height: 100%` heredado, vuelve a medir tras el render y observa cambios posteriores con `ResizeObserver`. Al crecer, conserva la coordenada contractual del propio widget y desplaza los widgets posteriores; la resolución de colisiones de GridStack no puede invertir el orden según el momento de medición.
- Un widget con altura gobernada por contenido queda necesariamente sin redimensionado manual. Puede moverse, ocultarse y conservar su ancho persistido, pero no mantener a la vez una altura manual contradictoria.
- Sin `heightMode: 'content'`, el widget mantiene el shell declarado y puede combinarse con `resizable: false` para bloquear ese alto.
- Los mounts opacos de `dashboard.widgets` deben preferir altura de contenido y reposición. El core no intenta estirar una estructura interna que el módulo no ha declarado como adaptable.

Una superficie puede activar resize horizontal contractual mediante `snapToWidthPresets: true`, `resizeHandles: 'e,w'` y `widthPresets`/`widthPresetsByBreakpoint` por widget. Al terminar el gesto, el runtime encaja el ancho en el preset más cercano. Los presets también gobiernan `minW` y `maxW`, por lo que nunca se crea en tablet un nodo más estrecho que su propio mínimo.

`dashboard_main` es el consumidor de referencia de `mountSelection()` y declara
tres perfiles explícitos:

- `layoutProfile: 'kpi'`: ribbon compacto de seis columnas en escritorio, tres
  en tablet y dos en móvil. Sin mini serie: label 11 px, valor 24 px y pie
  10 px.
- `layoutProfile: 'panel'`: dos columnas independientes en escritorio y una en
  tablet/móvil. Cada columna fluye por altura natural, de modo que un gráfico o
  tabla alta no reserva una fila vacía bajo el panel vecino; el bloque no se
  divide entre columnas ni crea scroll interno.
- `layoutProfile: 'external'`: ancho completo y altura natural.

El orden de catálogo es la única fuente de orden de `dashboard_main`. KPI,
paneles y módulos externos viven en grupos de presentación separados; el
runtime sigue descubriendo y persistiendo un único catálogo. Ocultar un bloque
hace que CSS refluya los posteriores y rellene su espacio; no existen
`x`, `y`, drag, resize, handles, compactación ni una composición distinta por
breakpoint. La visibilidad se resuelve también en servidor antes del render para
que un bloque oculto no parpadee durante un swap HTMX. Desde CRMUI-030 el ribbon
usa columnas fijas y no reparte el ancho sobrante de su última fila, igual que la
referencia; `balanceKpiTail()` permanece en el runtime para cualquier layout
abierto que sí lo declare.

La geometría completa de `dashboard_main` (grupos, ribbon, paneles editoriales,
cabecera de widget y panel de personalización) vive en
`assets/css/theme-runtime-v2.css` bajo `#dashboard-layout`. La vista no declara
`<style>` ni color literal. Ningún widget puede declarar `overflow-x-auto`,
`overflow-y-auto`, `overflow: auto` ni `min-w-[`: una tabla que no quepa se
compacta en un resumen de altura natural que enlaza al listado filtrado, o se
retira del catálogo.

`factoryGroup` separa estas familias durante una restauración. El empaquetador solo estira una fila hasta otro preset permitido; nunca inventa anchos intermedios para rellenar espacio.

- `data-ds-widget-kind`: `kpi`, `kpi_group`, `chart`, `table`, `list` o `module`.
- Un `kpi_group` puede agrupar tarjetas. Si su rejilla interna mantiene el mismo número de filas, su `h` es contractual; si cambia de filas según el ancho, debe declarar `hByBreakpoint` o adoptar explícitamente `heightMode: 'content'`, `resizable: false` y un `maxH` suficiente. El runtime no infiere esa decisión desde clases CSS.
- Todo widget nuevo debe declarar `maxH`. Si no lo hace, el runtime limita su altura a ocho filas; no se permiten widgets redimensionables sin límite.
- Si el contenido cambia de columnas en móvil (por ejemplo, un grupo de KPI que pasa de cuatro columnas a una), se debe declarar `hByBreakpoint.mobile` o la política explícita de altura natural descrita arriba. No se reutiliza ciegamente la altura de escritorio.
- Las alturas guardadas se conservan. Cuando una revisión de altura las excede, el runtime solo limita `h` al rango contractual y lo guarda una vez, sin cambiar `x`, `y`, `w`, orden ni visibilidad. Un layout que ya cumple no se reescribe.
- Las gráficas deben usar `data-crm-chart="echarts"`; el runtime las remonta y redimensiona después de mover la cuadrícula.
- No añadir scroll interno indiscriminado como parche de contención. Solo un perfil fijo de datos (`table`, `list`, `health`) puede declararlo en su shell; gráficos y mounts naturales deben adaptar o medir su contenido.

## Persistencia y comportamiento

La composición se guarda por usuario, `scope`, entidad opcional y breakpoint. Un `scope` debe ser estable y específico de la superficie, por ejemplo `orders_dashboard`, o compartido entre varias superficies afines cuando así lo decide el dominio, como `entity_profile` (ver «Fichas de entidad con selección abierta» más abajo). `scopeEntityId` sólo tiene sentido cuando la composición debe aislarse por entidad; un scope compartido usa `scopeEntityId = 0` para todos sus consumidores.

Cada carga pertenece a la instancia y al breakpoint que la inició. Una respuesta que llegue después de cambiar de breakpoint o desmontar la vista por HTMX se descarta antes de renderizar, normalizar o guardar una migración; nunca puede sobrescribir la composición activa ni persistir coordenadas obsoletas.

Al abandonar una superficie, el runtime restaura el markup original de los widgets y devuelve el panel de edición portalizado a su fragmento, oculto. Es obligatorio antes de `htmx:beforeSwap`: el historial puede capturar ese fragmento y debe poder rehidratar tanto el dashboard como el editor al usar Atrás/Adelante.

En modo GridStack, el editor separa dos operaciones:

- `Compactar huecos` ejecuta `grid.compact('compact')`, conserva tamaños y visibilidad, y persiste las posiciones resultantes.
- `Restablecer de fábrica` descarta las coordenadas manuales y reconstruye una plantilla determinista desde `factoryGroup`, altura contractual y presets de ancho. No mide el DOM para decidir el orden. Los mounts naturales quedan al final y a ancho completo, donde `sizeToContent` puede crecer sin crear huecos laterales.

El movimiento o resize manual nunca dispara compactación ni restauración: el usuario conserva libertad total y su composición se guarda tal cual. Solo el botón de restablecimiento descarta posiciones manuales y recupera widgets ocultos. Los widgets `heightMode: 'content'` continúan siendo únicamente reposicionables.

En modo selección, cada tarjeta visible recibe una acción `×` sólo mientras el
editor está abierto. Al quitarla desaparece y pasa a la lista de bloques ocultos;
`Añadir` la recupera. Cuando el consumidor declara `allowReplace`, aparece
además `Cambiar`: el candidato oculto entra en la posición del bloque elegido.
Cada cambio se guarda inmediatamente y en serie para que dos clics rápidos no
inviertan el estado persistido. El endpoint sigue recibiendo todos los ids con
`visible`; cualquier geometría incluida es un detalle de compatibilidad del
`LayoutEngine` y no se vuelve a aplicar al render.

Al subir `layoutVersion` o la política común de grid, el runtime normaliza una vez los layouts de versiones anteriores y conserva la visibilidad elegida por el usuario; solo `Restablecer de fábrica` recupera widgets ocultos. La política común actual es la revisión 5: corrige los resúmenes KPI que la revisión 4 guardó con una fila vacía adicional. La política de altura actual es la revisión 3: revierte de manera conservadora la revisión 2, que convirtió implícitamente widgets no declarados en contenido natural; únicamente recupera su `h` contractual sin reordenar ni modificar `x`, `y`, `w` u orden. Solo se incrementan estas políticas para una migración visual global y deliberada; `layoutVersion` queda reservado a cambios de composición de una vista concreta.

## Reglas para módulos externos

1. Reutilizar siempre el editor y runtime canónicos.
2. No incluir bibliotecas propias de drag-and-drop ni guardar layouts en `user_settings`.
3. Declarar todos los widgets en el DOM, incluso los inicialmente ocultos: GridStack controla su visibilidad.
4. Al añadir widgets, incluirlos en `labels`, `widgets` y `defaultVisibleIds`.
5. Declarar `layoutVersion`, `layoutProfile`, `factoryGroup`, `maxH` y presets responsive cuando el widget sea adaptable.
   Para mounts opacos de altura natural, declarar `layoutProfile: 'external'`, ancho completo por breakpoint, `heightMode: 'content'`, `resizable: false`, `minH: 1` y un `maxH` suficiente para no recortar su salida completa.
6. Añadir una prueba de contrato que compruebe el `scope`, el catálogo, los límites de altura y el montaje `CoreDashboardGrid`.

## Verificación mínima

```bash
php -l modules/<slug>/views/dashboard.php
node --check assets/js/core-dashboard-grid.js
php tests/dashboard_gridstack_pilot_contract_test.php
php tests/themes_contract_test.php
node tests/dashboard_gridstack_factory_layout_test.js
composer test:dashboard-selection
composer test:mini-dashboard
```

Los comandos deben terminar correctamente. Tras cambiar código, ejecutar `graphify update .`.
