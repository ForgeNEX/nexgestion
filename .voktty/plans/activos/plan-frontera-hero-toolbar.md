# Plan: frontera entre CoreHero, la franja de modo y la barra de CoreList

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. Lotes 0 (parcial), 1 y 8 ejecutados;
> lotes 2, 3, 4, 6 y 7 intactos; lote 5 bloqueado.
> HECHO: Personalizar vive ya sobre la rejilla que edita
> (`views/partials/clientes/detalle.php:1266` antes de `#client-profile-layout` :1268;
> `views/prospectos.php:1699` antes de `#prospect-profile-layout` :1701);
> `.core-icon-trigger` existe en `assets/css/theme-runtime-v2.css:1478-1508`;
> `$moduleHeroOnCanvas = true` en 33 ficheros (`views/informes.php` es la excepcion
> declarada); el segundo hero de Pizarras esta retirado (`views/whiteboards.php:406,431-433`);
> existen `tests/hero_frontier_lote1_contract_test.php` y `tests/hero_canvas_personalizar_render_test.js`.
> NO HECHO, con ubicacion exacta:
> - Lote 0-b: HECHO 2026-09-09. Retirado `#clients-filter-popover-wrap-legacy` de
>   `views/partials/clientes/lista.php` (46 lineas, :47-92). Estaba permanentemente
>   `hidden`, sin un solo consumidor en PHP ni en JS, y sus URLs de etiqueta omitian
>   `insight`, asi que ya divergian del popover vivo -`core_table_filters_popover.php`
>   con `clients-grid-filter-popover`-. Ninguna clase quedo huerfana. La instantanea
>   `tests/fixtures/ui_field_parity/clientes_lista.signature.txt` se regrabo en el mismo
>   commit: 156 -> 149 controles, y los 7 que se van son exactamente los suyos.
> - Lote 2: `views/tickets.php:499` mantiene "Solo sin leer" con `bg-amber-*` a mano y
>   :537/:543 dejan seleccion masiva y etiquetas dentro de la barra de modo.
> - Lote 3: `views/knowledge.php:366` sigue concatenando modo y acciones de hero, y
>   `CONTRATO_CORE_TOOLBAR.md` NO se ha tocado desde 2026-08-16: el recorte de la
>   segunda barra, que es el entregable del lote, no esta escrito en ningun sitio.
> - Lote 7: `views/usuarios.php:111-137` sigue pintando cabecera a mano sin `module_hero.php`.
> - De las 7 aserciones de texto y 6 de render que el plan especifica solo existen
>   las de los lotes 1 y 8.
> - Lote 5 sigue bloqueado por `CL-600` de `plan-corelist-contrato-completo.md`.
> SIGUIENTE PASO EXACTO: escribir en `CONTRATO_CORE_TOOLBAR.md` la prohibicion de `data-core-list-bulk-*`
> dentro de `core_list_mode_nav.php`.
<!-- /auditoria-planes -->

Estado: inventario cerrado 2026-09-06, decisión de frontera aprobada por el
usuario para el primer lote. **Lote 0 y lote 1 ejecutados 2026-09-06**
(hero-canvas generalizado, Personalizar reducido a icono y reubicado sobre su
rejilla, "?" retirado de los títulos de widget del Dashboard). Detalle y
verificación en `.voktty/continuity/BITACORA_SESION.md`. Lotes 2-8 siguen sin
ejecutar.

Excluidos de este inventario por edición simultánea de otro agente:
`views/dashboard.php` y `views/informes.php`. No se han leído ni se citan
como fuente de ninguna decisión; donde afectan a la frontera quedan
marcados explícitamente "pendiente de confirmar".

Este plan incorpora, desde el origen y no como parche posterior, tres
requisitos añadidos por el usuario durante la investigación: dónde vive
"Personalizar" y qué forma tiene, si la frontera necesita dos o tres
superficies apiladas, y si retirar el fondo propio del CoreHero. Los tres
están resueltos en las secciones "Objetivo y contrato de destino",
"Personalizar: acción de la rejilla, no de la pantalla" y "Fondo del
CoreHero: generalizar `hero-canvas`".

Fuera de este plan, por decisión explícita del usuario: rellenar el grupo
activo del rail (hoy transparente) y unificar su curvatura con la guía base.
Es trabajo del shell (`CONTRATO_CORE_SHELL.md`), no de estas tres
superficies, y queda anotado para otro lote.

## Decisión de ejecución

`CONTRATO_CORE_HERO.md` (UIX-500) y `CONTRATO_CORE_TOOLBAR.md` (UIX-600) fijan
qué es cada superficie, pero ninguno de los dos prohíbe hoy que una vista meta
un buscador, un toggle de filtros, una acción de importar/exportar o el
selector de personalización de widgets dentro de `$moduleHeroActionsHtml`. El
resultado, confirmado archivo por archivo en este plan, es que **cada vista
decidió sola** dónde va cada control: unas ponen el buscador en la barra
(diez vistas), dos lo ponen en el hero porque nunca adoptaron ni siquiera el
compositor mínimo de listado, varias mezclan filtros/exportación/etiquetas
dentro del hero aunque ya tengan barra v2 disponible, y una franja
intermedia ya construida (`core_list_mode_nav.php`) hoy aloja selección
masiva y utilidades que el propio contrato de CoreList ya reclama como
suyas.

Este plan no reescribe código. Fija la frontera entre las tres superficies,
documenta cada elemento mal ubicado con su `archivo:línea`, separa lo que la
frontera resuelve sola de lo que necesita una decisión del usuario, y ordena
el trabajo en lotes que un plan de ejecución posterior (o
`plan-corelist-contrato-completo.md` para la mecánica v1→v2) pueda tomar sin
releer código.

## Objetivo y contrato de destino

### Tres superficies, no dos

Palabras del usuario: *"el CoreHero es para botones CTA y acciones de la
vista principal, y debajo un segundo shell para botones relacionados con
tablas y cosas más específicas."* El inventario confirma que la franja
intermedia ya existe en código (`views/partials/core_list_mode_nav.php`,
documentada en `CATALOGO_PATRONES_UI.md` como "Acciones rápidas... antes de
la superficie CoreList") y tiene siete consumidores reales
(`views/tickets.php`, `views/extracciones.php`, `views/usuarios.php`,
`views/configuracion_seguridad.php`, `views/formularios/manage.php`,
`views/formularios/submissions.php`, `views/partials/knowledge/_books_table.php`).
No hace falta construir una tercera primitive: hace falta **acotar la que ya
existe**, porque hoy no distingue su propio límite del de la barra CoreList.

| Superficie | Qué le corresponde | Techo |
| --- | --- | --- |
| **CoreHero** (`module_hero.php`) | Identidad (título, descripción), navegación entre **superficies hermanas completas** del mismo módulo (secciones, fichas), utilidades que no dependen del estado de ninguna lista, y la acción primaria de creación | Identidad siempre + como mucho 1 primaria + 1 secundaria autorizada, salvo fichas (ver casos límite) |
| **Segunda barra** (`core_list_mode_nav.php`) | **Sólo** conmutadores de representación/modo/scope entre vistas hermanas del mismo dominio: Kanban/Plan/Lista, Registros/Lotes, Cuadrícula/Lista, Agenda/Diario/Mesas... Cambia **qué superficie** estás mirando, no qué muestra la superficie actual | Sin techo de número fijo, pero cero controles que operen sobre las filas/estado de la lista visible |
| **Barra de CoreList** (`core_list_complete.php`) | Buscador, filtros (incluidos los atajos de "vista rápida" tipo Todas/Pendientes/Míos, que son filtros con otro nombre), orden, columnas, selección y acciones masivas (`data-core-list-bulk-*`), personalización de la rejilla del área si la hay, e importar/exportar/utilidades de catálogo (etiquetas, categorías) vía `$coreListUtilityActionsHtml` | Sin techo fijo; el contrato ya impone `Filtros → Orden → Columnas → Restablecer` como orden |

Regla operativa de dos preguntas, en orden:

1. **¿El control cambia qué representación/modo estoy viendo** (una URL,
   pestaña o vista distinta con su propia identidad)? → segunda barra (o hero
   si el contrato de dominio ya lo trata como navegación de superficie
   completa, ver casos límite).
2. Si no cambia de representación, **¿el control cambia lo que la lista
   actual muestra, filtra, selecciona o exporta** (incluida su
   personalización de widgets)? → barra de CoreList. Si no depende de eso y
   no es "crear", → hero como única secundaria autorizada.

### Por qué no bastan dos superficies (y dónde sí sobrarían)

El usuario pidió valorar explícitamente si dos barras bastan. La respuesta
es **tres, pero con un límite mucho más estrecho para la segunda del que
tiene hoy**, por evidencia directa de solape real, no hipotética:

- `views/tickets.php` mete en `core_list_mode_nav.php` (528-549) **selección
  masiva** (`data-core-list-bulk-select-all`, `data-core-list-bulk-select-filtered`,
  barra de acciones masivas) y **"Gestionar etiquetas"** — dos mecanismos que
  `CONTRATO_CORE_LIST.md` ya declara explícitamente como parte de la barra
  CoreList (`data-core-list-bulk-*` en la sección de acciones masivas,
  `$coreListUtilityActionsHtml` en la sección de etiquetas interactivas).
  Tickets no tiene conmutador de modo real, así que hoy esta franja no aloja
  ningún cambio de representación, sólo mecánica de lista.
- `views/formularios/submissions.php` (198-211) mezcla en la misma región
  cinco filtros predefinidos ("Todas", "Sin asignar", "Nuevos hoy",
  "Pendientes", "Míos" — filtros con nombre de atajo, no modos) con el
  checkbox `data-core-list-bulk-select-all`.
- `views/knowledge.php` (338-365) ni siquiera usa la franja formal: concatena
  `$knowledgeModeNavHtml` (Lista + dos botones que abren un modal de gestión
  de catálogo, no cambian de modo) directamente dentro de
  `$moduleHeroActionsHtml` con `trim($knowledgeModeNavHtml . $moduleHeroActionsHtml)`
  — una tercera forma distinta de mezclar las capas, y la prueba de que sin
  un límite documentado cada vista reinventa la región a su manera.

Si la segunda barra conserva la definición amplia de hoy ("cambios de
representación y utilidades contextuales"), seguirá absorbiendo selección
masiva, filtros rápidos y utilidades de catálogo — exactamente el "tercer
cajón desordenado" que el usuario advirtió. **La solución no es eliminar la
segunda barra, es prohibirle explícitamente todo lo que ya tiene contrato en
la barra CoreList.** Con ese recorte:

- Tickets: selección masiva, acciones masivas y "Gestionar etiquetas" bajan
  de `core_list_mode_nav.php` a la barra CoreList (donde ya tienen mecanismo
  declarado); la franja queda vacía en esta vista porque Tickets no tiene
  conmutador de modo real.
- Formularios/submissions: los cinco atajos se reclasifican como filtros
  (candidatos a `ListFilter` o a un patrón de "chips de filtro rápido"
  documentado dentro de la barra) y el checkbox de selección baja también.
- Facturación: "Trazabilidad" (hoy en el hero, navega a un modo hermano de
  solo lectura) es el caso limpio de conmutador que sí pertenece a la
  segunda barra.
- Tareas, Notas, Prospectos (seguimiento): sus conmutadores Lista/Kanban/Plan,
  Lista/Cuadrícula y Lista/Seguimiento siguen siendo candidatos legítimos de
  segunda barra, aunque hoy vivan dentro del hero (ver inventario) — moverlos
  no es obligatorio por la frontera (el contrato de Hero ya permite
  subnavegación bajo el hero como alternativa), pero si el usuario quiere
  homogeneidad visual, la segunda barra es el sitio.

Con este recorte, la frontera entre la segunda barra y la de CoreList deja de
ser ambigua: **la segunda barra nunca lee ni escribe el estado de la lista
actual** (no aparece en la query string de búsqueda/filtro/orden/página, no
toca selección de filas). Todo lo que sí lo hace, aunque hoy esté físicamente
en `core_list_mode_nav.php`, es barra CoreList mal ubicada — el mismo defecto
que motiva este plan, un nivel más abajo.

### Personalizar: acción de la rejilla, no de la pantalla

Ver desarrollo completo en la sección dedicada más abajo. Resumen para el
contrato de destino: el selector de personalización de widgets
(`data-dashboard-grid-toggle`) nunca es una acción de CoreHero ni de la
segunda barra — es una acción de la rejilla que edita, y vive **inmediatamente
encima de esa rejilla**, reducida a un icono con `title`/`aria-label`, sin
etiqueta de texto visible.

### Fondo del CoreHero

Ver desarrollo completo en la sección dedicada. Resumen: `module_hero.php` ya
tiene una variante sin superficie propia (`$moduleHeroOnCanvas`, `data-ds-surface="hero-canvas"`)
construida y en producción desde CRMUI-030. Generalizarla es adoptar algo ya
probado, no construir nada nuevo.

El contrato de destino no crea ninguna primitive nueva: usa las piezas que ya
existen (`module_hero.php` con su variante `hero-canvas`, `core_list_mode_nav.php`
acotado, `core_list_complete.php`, `core_list_surface.php`,
`$coreListUtilityActionsHtml`, `core_mini_dashboard.php`,
`core_dashboard_grid_editor_unlimited.php`). El trabajo es de reubicación,
recorte de alcance documental y, en Clientes/Prospectos, de migración a v2
primero.

## Superficie permitida

- Lectura únicamente. Ninguna escritura de código, CSS ni test.
- Única escritura: este archivo.
- No se edita `.voktty/plans/INDICE.md` (lo enlaza el usuario).
- No se leen ni mencionan como código real `views/dashboard.php` ni
  `views/informes.php`; donde afectan a la frontera se marcan como
  "pendiente de verificar".
- No se duplica el trabajo de `plan-corelist-contrato-completo.md` (dueño de
  la mecánica v1→v2 de CoreList, `CL-600`): este plan sólo añade el ángulo
  hero/barra sobre esa migración, no la repite.

## Inventario, vista por vista

Cuenta de elementos = accionables individuales dentro de
`$moduleHeroActionsHtml` (o su equivalente local), no bloques `ob_start()`.
"Mal ubicado" = opera sobre lo que la lista muestra/filtra/selecciona/exporta,
o es un control de personalización de rejilla, y hoy vive en el hero en vez
de su superficie correcta.

| Vista | Modo | Elementos en el hero (línea) | Mal ubicados | Correctos |
| --- | --- | --- | --- | --- |
| `views/tickets.php` | lista | "Solo sin leer / Ver todos" (493) | 1 (toggle de filtro `unread_only`) | 0 — el resto (bulk select, Gestionar etiquetas, 528-549) vive en `core_list_mode_nav.php`, no en el hero, pero **tampoco** debería vivir ahí (ver "por qué no bastan dos superficies") |
| `views/tareas.php` | lista/kanban/plan | Exportar CSV (1792-1796), Importar CSV (1798-1812), Lista/Kanban/Plan (1817-1833), Etiquetas sólo si `modo!=='lista'` (1835), Flujo (1838), Calendario (1840-1844), Añadir (1845) | 2 (Exportar/Importar CSV, condicionados a permiso) | 5, pero el conmutador de modo (1817-1833) es candidato a segunda barra si se homogeneiza |
| `views/notas.php` | lista/cuadrícula | Lista/Cuadrícula (1180-1181), Categorías (1182), Nueva nota (1183) | 1 ("Categorías" gestiona el catálogo del filtro `category`, mismo patrón que "Gestionar etiquetas" de Tickets — utilidad de la barra, no del hero) | 2 — usa `core_list_surface.php` (v1) y aun así mantiene buscador/filtros fuera del hero (1685, 1714), prueba de que la ausencia de barra en Clientes/Prospectos no es un límite intrínseco de v1 |
| `views/whiteboards.php` | lista | **Bug de render**: dos bloques `$moduleHeroActionsHtml` seguidos dentro del mismo `if($isWhiteboardsList)` (392-400 y 423-431) — el segundo incluye `module_hero.php` *otra vez*, con "Ver dashboard" (424, apunta a `modo=dashboard`, retirado por MD4-500) + "Nuevo tablero" (425) duplicado | 0 mal ubicados de frontera, pero hero duplicado + acción muerta | "Nuevo tablero" (393) |
| `views/prospectos.php` (lista) | lista v1 | buscador (3124-3139), "Vista avanzada" (3140-3142), Exportar CSV (3143-3149), Importar CSV (3150-3160), Nuevo prospecto (3161-3169), Etiquetas (3170-3176), Google Ads (3177-3182) | 5 (buscador, vista avanzada, exportar, importar, etiquetas) | 1 (Nuevo prospecto) + Google Ads discutible (navegación a modo hermano) |
| `views/prospectos.php` (seguimiento/kanban) | 594-609 | Ver listado, Google Ads, Ajustar rutas | 0 | 3, candidato a segunda barra |
| `views/prospectos.php` (detalle/ficha) | 1553-1565 | hero con `core_dashboard_grid_editor_unlimited.php` (1555) dentro del slot de acciones, junto a otras 3 acciones de registro | Personalizar (ver sección dedicada) | Acciones de registro, correctas como ficha |
| `views/prospectos.php` (ads_google/ads_google_config) | 2486-2612 | tabs "Bandeja Google Ads"/"Config. Google Ads" (2599-2600) construidas **fuera** de CoreHero, markup local | — | antipatrón: no usa el contrato en absoluto |
| `views/partials/clientes/lista.php` | lista v1 | buscador (30-41), popover de filtros "legacy" **muerto** (`class="... hidden"` fijo, 47-93), Gestor de etiquetas (95-99), Campos personalizados (101-112, permiso), Vista avanzada (114-116), Exportar CSV (117-123), Importar CSV (125-140), Alta manual (142-144), Invitar cliente (145-147) | 5 (buscador, gestor etiquetas, vista avanzada, exportar, importar) + 1 muerto | 1 (Alta manual) + 2 discutibles (Campos personalizados, Invitar cliente) |
| `views/partials/clientes/detalle.php` (ficha) | única | Registrar interacción (964), `core_dashboard_grid_editor_unlimited.php` (965), Medios (966), Volver a clientes (967) | Personalizar (ver sección dedicada) | Registrar interacción, Medios, Volver — 3 acciones de registro, correctas para una ficha |
| `views/usuarios.php` (`#main-content`, shell principal) | 110-137 | título/subtítulo locales (no CoreHero), Nuevo Registro (120-127), Invitar por email (128-134) | — | antipatrón: bypassa CoreHero por completo en su shell principal |
| `views/usuarios.php` (`#config-seccion`, embebido) | 96-101 | badge estático "Directorio interno" (100), sin acciones | 0 | identidad únicamente, correcto pero el badge encajaría mejor como `$moduleHeroDescription` que como acción |
| `views/booking_panel.php` | única | "Ver Página Pública" (260-263) | 0 | 1 — referencia limpia; buscador y filtros ya en `ListDefinition`/barra |
| `views/extracciones.php` | lista | "Descargar extractor" (603-609, enlace externo al `.exe`, decisión ya documentada en `plan-mini-dashboard-core-cuatro-bloques.md`) | 0 | 1 |
| `views/propuestas_presupuestos.php` | única | "+ Nuevo presupuesto" (556-559, permiso) | 0 | 1 |
| `views/partials/gestion_facturacion.php` | list/composer/traceability | list: "+ Nuevo borrador" (1315-1322), "Ajustes facturación" (1323-1330), "Trazabilidad" (1331-1338); composer/traceability: un botón de vuelta cada uno | 1 ("Trazabilidad" es conmutador de modo, candidato a segunda barra) | 2, pero list acumula 3 acciones simultáneas contra el techo de 1+1 (ver "doble navegación en Gestión") |
| `views/partials/gestion_gastos.php` | única | "Categorías" (431, permiso), "+ Nuevo gasto" (432, permiso) | 1 ("Categorías" gestiona el catálogo del filtro `expense_category`, mismo patrón que "Gestionar etiquetas" de Tickets) | 1 |
| `views/intranet.php` | intranet | "Nueva noticia" (123-125) | 0 | 1 — referencia limpia adicional; buscador/Estado/Etiquetas viven en `core_table_filters_panel.php` y "Filtros"/"Layout" en `core_table_toolbar.php`, ambos fuera del hero pese a ser v1 |
| `views/knowledge.php` | lista/páginas | "Lista" + "Libros" + "Artículos" (`$knowledgeModeNavHtml`, 339-348, concatenado al hero) + "Nueva página" (351-363) | 2 ("Libros"/"Artículos" abren un modal de gestión de catálogo, no cambian de modo — utilidad, no navegación) | 2 ("Lista" sí es conmutador de modo; "Nueva página" es creación), pero los cuatro viven mezclados en el mismo slot sin usar `core_list_mode_nav.php` |
| `views/media_elfinder.php` | archivos | chip informativo "Contexto bloqueado" (302-307, sólo si hay entidad de contexto) | 0 | identidad, sin acciones — elFinder es un motor embebido con su propia toolbar de proveedor (mismo caso que FullCalendar en `CONTRATO_CORE_TOOLBAR.md`); la frontera hero/barra no le aplica |
| `views/tickets_view.php` (ficha) | única | Siguiente sin leer, Gestionar, Abrir CRM, Etiquetas, Marcar no leído, Cerrar/Reabrir, Más acciones, Volver a tickets (212-231) | — | ficha: 7-8 acciones de registro, ninguna opera sobre una lista |
| `views/perfil.php` | única | vacío (206) | — | identidad pura, contrato de ficha |
| `views/configuracion_general.php` (y el resto de `configuracion_*.php`) | única | vacío en la práctica totalidad de ramas | — | navegación entre secciones vive en el shell SPA `#config-seccion`, no en hero ni en CoreList; `views/configuracion_papelera.php` es la única excepción con "Exportar CSV"/"Vaciar todo" en el hero (91-115) sobre una tabla legacy sin `ListDefinition` — fuera del alcance de las "diez vistas" pero anotado por si se extiende el lote |

## Personalizar: acción de la rejilla, no de la pantalla

El usuario lo resume así: hoy "Personalizar" vive en el hero en unas vistas y
encima de los widgets editables en otras, y debe ir **siempre** encima de la
rejilla que edita, reducido a un icono. El inventario confirma que hay tres
implementaciones del mismo patrón (`data-core-dashboard-grid-editor="1"`,
`data-dashboard-grid-toggle="1"`, panel con lista de bloques) y que **sólo
dos consumidores** (de doce mini-dashboards + dos fichas) lo tienen mal
ubicado:

| Superficie | Partial | Ubicación actual | Forma actual | Veredicto |
| --- | --- | --- | --- | --- |
| 12 mini-dashboards de área (Tickets, Tareas, Notas, Pizarras, Prospectos-lista, Presupuestos, Facturación, Gastos, Extracciones, Medios, Knowledge, Intranet, Clientes-lista) | `views/partials/core_mini_dashboard.php` (120-139) | `.core-mini-dashboard__bar`, **inmediatamente encima** de `.core-mini-dashboard__grid` — nunca en `$moduleHeroActionsHtml` | Botón con **solo texto** ("Personalizar", línea 124), sin icono | Ubicación correcta ya hoy; forma incorrecta — hay que reducirlo a icono |
| Ficha Cliente | `views/partials/core_dashboard_grid_editor_unlimited.php`, incluido en `views/partials/clientes/detalle.php:965` | Dentro del `ob_start()`/`$moduleHeroActionsHtml` del hero (963-968), a ~280 líneas de su propia rejilla `#client-profile-layout` (línea 1242) | Botón con icono SVG **y** texto "Personalizar" (línea 17-20 del partial) | **Mal ubicado** — debe moverse justo antes de `#client-profile-layout` |
| Ficha Prospecto | mismo partial, incluido en `views/prospectos.php:1555` | Dentro del hero (1553-1565), a ~120 líneas de `#prospect-profile-layout` (línea 1678) | Mismo botón icono+texto | **Mal ubicado**, mismo arreglo |
| Dashboard global | `views/partials/core_dashboard_grid_editor.php` (sin consumidores en `views/` fuera de `dashboard.php`, según grep repo-wide) | **Pendiente de confirmar**: `CONTRATO_CORE_TOOLBAR.md` documenta hoy que "puede vivir en el slot de acciones del hero o como control local del dashboard hasta que exista una toolbar de dashboard" — el contrato mismo autoriza ambas ubicaciones. No se ha leído `views/dashboard.php` (edición en curso). El ejemplo canónico de `docs/DASHBOARD_GRIDSTACK_CONTRACT.md:221-232` sitúa el include **justo antes** del contenedor de la rejilla, no en el hero | Mismo botón de solo texto (línea 6 del partial) | Confirmar en el lote de implementación; si está en el hero, se mueve con el mismo criterio que las fichas |

Tres partials casi idénticos (`core_dashboard_grid_editor.php`,
`core_dashboard_grid_editor_unlimited.php`, y el editor inline de
`core_mini_dashboard.php`) implementan el mismo botón+panel con variaciones
menores. No es objeto de este plan consolidarlos, pero queda anotado: reducir
los tres a icono es un cambio visual que toca las tres piezas a la vez, y es
buen momento para valorar si deben converger en un único trigger compartido.

Este hallazgo **refuerza la frontera, no la contradice**: bajo la regla
"si el control opera sobre lo que la lista/rejilla muestra, no va en el
hero", Personalizar nunca debería haber estado en el hero de las fichas —
es el mismo síntoma que el buscador de Clientes/Prospectos, aplicado a
widgets en vez de filas.

## Fondo del CoreHero: generalizar `hero-canvas`

Razón del usuario: si un botón o widget queda pegado al CoreHero, no debe
fundirse con su fondo. Confirmado en Theme V2:

- `html[data-ds-v2="1"] [data-ds-component="module-hero"]`
  (`assets/css/theme-runtime-v2.css:308-317`) pinta el hero por defecto con
  `background: linear-gradient(...), var(--ds-component-card-background)`,
  borde y sombra de tarjeta — **el mismo token** (`--ds-component-card-*`)
  que usan las KPI cards, los widgets de mini-dashboard y cualquier tarjeta
  del sistema. Cualquier elemento que comparta ese fondo se funde
  visualmente con el hero porque literalmente es el mismo color.
- La variante `hero-canvas` (`data-ds-surface="hero-canvas"`,
  `assets/css/theme-runtime-v2.css:1061-1103`) ya existe: `background:
  transparent; border: 0; border-radius: 0; box-shadow: none; padding: 0`.
  Título y subtítulo quedan sobre el lienzo continuo, sin banda blanca.
  Activada en producción desde CRMUI-030 en `views/dashboard.php`
  (pendiente de confirmar su estado exacto porque el archivo está en
  edición, pero el mecanismo y su CSS son independientes de ese archivo).

`views/partials/module_hero.php` implementa la variante con un único
booleano (`$moduleHeroOnCanvas`) que conmuta clases PHP-side; **no hace falta
CSS nuevo ni markup nuevo para adoptarla en otra vista**, y la región de
acciones (`data-ds-component="hero-actions"`) usa el mismo wrapper en ambas
variantes — mover una vista a `hero-canvas` no cambia cómo se ven sus
botones, sólo retira el fondo/borde/sombra del contenedor del hero.

Esto es exactamente lo que pide el usuario, ya construido: **generalizar
`hero-canvas` no es inventar nada, es adoptar una pieza probada.**

Coste y riesgo de generalizar a las ~30 vistas que hoy usan `hero`:

- Cambia la etiqueta semántica de `<h2>` a `<h1>` (contrato ya lo hace así
  para `hero-canvas`); a confirmar que ninguna vista anida dos `<h1>` al
  adoptarlo.
- Cambia alineación de fila (`items-end` → `items-center`) y tamaño de
  título/subtítulo — variación cosmética ya validada en el Dashboard global.
- No hay pérdida funcional: ningún atributo HTMX, permiso, ruta ni acción
  cambia; sólo cambia el contenedor visual del hero.
- Riesgo real es de **QA visual por vista**, no de ingeniería: cada
  consumidor necesita confirmarse a 1600/1280/1024/390px en claro y oscuro,
  igual que exige `CONTRATO_CORE_LIST.md` para su propia densidad. No hay
  atajo de texto para esto — es exactamente el tipo de comprobación que debe
  ser una prueba de render, no un grep (ver "Criterios medibles").
- Pregunta abierta para el lote de implementación, no resuelta aquí: si
  `hero-canvas` pasa a ser el valor por defecto de `module_hero.php` (con
  `hero` como variante explícita para quien la necesite) o si cada vista
  sigue optando explícitamente con `$moduleHeroOnCanvas = true`. Este plan
  no lo decide porque es una decisión de producto sobre el look por defecto
  del CRM, no una consecuencia obligada de la frontera.

## Casos que la frontera no resuelve sola

1. **Importar / exportar CSV** (Tareas, Prospectos, Clientes). Todas
   exportan el resultado ya filtrado (`search=`, `f_type=`, `status=` viajan
   en la URL) — por la regla del techo, esto es "opera sobre la lista" y va
   en la barra como utilidad. Pero **Extracciones** ("Descargar extractor")
   y **Booking** ("Ver Página Pública") no dependen del filtro activo: son
   utilidades de superficie legítimas en el hero. La distinción no es
   "importar/exportar = siempre barra", es si el control usa el estado
   filtrado actual.
2. **Invitar** (Clientes: "Invitar cliente"; Usuarios: "Invitar por email").
   No opera sobre la lista ni es "crear" en sentido estricto. Encaja como
   acción secundaria del hero bajo el techo de "1 primaria + 1 secundaria" —
   recomendación: tratarlo como la secundaria autorizada, no como una
   tercera acción adicional.
3. **Configurar** (Clientes: "Campos personalizados"; Facturación: "Ajustes
   facturación"). Navega fuera de la vista actual hacia Configuración. No
   opera sobre la lista. Compite por el mismo techo que "Invitar": con ambas
   presentes en Clientes ya hay 2 candidatas a "secundaria" más la primaria,
   superando el techo. Requiere decisión del usuario sobre cuál se queda
   visible y cuál pasa a un menú "Más" o al propio flujo de configuración.
4. **Conmutador de modo** (Notas Lista/Cuadrícula, Tareas Lista/Kanban/Plan,
   Pizarras Lista/Editor vía navegación, Prospectos Lista/Seguimiento/Google
   Ads, Facturación list/traceability, Knowledge Lista/páginas). El contrato
   ya permite esto en el hero ("subnavegación... puede ir bajo el hero en
   una barra propia"). El inventario muestra que hoy se implementa de
   **cuatro** formas distintas: dentro del hero (Notas, Tareas, Facturación),
   franja separada vía `core_list_mode_nav.php` con alcance ya contaminado
   por selección masiva (Tickets), markup local sin ningún contrato
   (Prospectos ads_google), o concatenado directamente al hero por código de
   dominio (Knowledge). No hay pérdida de capacidad en unificarlo tras el
   recorte de alcance de la segunda barra (ver "Objetivo y contrato de
   destino"), pero sí una decisión de qué vistas migran y cuándo.
5. **Vistas sin listado** (fichas, Configuración). La frontera hero/barra no
   aplica tal cual: una ficha no tiene "la lista" así que ninguna de sus
   acciones de registro puede ser "mal ubicada" por esa regla, y el techo de
   1+1 acciones no es realista (Tickets detalle tiene 7-8 acciones de
   registro legítimas, ya con un "Más acciones" que agrupa el resto). El
   único elemento de ficha que sí es "mal ubicado" es Personalizar, porque
   no es una acción de registro, es una acción de rejilla (ver sección
   dedicada). Configuración resuelve su navegación en el shell SPA, fuera de
   hero y de CoreList.
6. **Acciones autorizadas por permiso que sólo aparecen a veces** (Tareas:
   `canExportTasks`/`canImportTasks`; Facturación: `canCreate`; Gastos:
   `gastosCanEdit`/`gastosCanCreate`). La frontera no puede dejar una acción
   autorizada sin sitio. Si se mueve a la barra como utilidad condicional,
   debe seguir respetando el mismo permiso; no cambia quién la ve, sólo
   dónde vive.
7. **Doble navegación en Gestión** (`views/gestion.php`). El view host pinta
   su propia franja de pestañas (Propuestas y presupuestos / Facturación /
   Gastos, líneas 21-46) con markup propio — no es `module_hero.php` ni
   `core_list_mode_nav.php` — y luego cada partial incluido pinta *su
   propio* CoreHero con más navegación interna (p. ej. Facturación: Ver
   facturas / Nuevo borrador / Trazabilidad). Son dos capas de navegación
   entre superficies hermanas apiladas, con dueños de código distintos. La
   frontera hero/barra no decide esto; es una pregunta de ownership de
   navegación entre módulos de Gestión que el usuario debe resolver antes de
   tocar el hero de Facturación/Gastos.
8. **Bug de render en Pizarras** (`views/whiteboards.php:392-431`). No es un
   caso límite de frontera, es un defecto: el hero se ensambla dos veces
   dentro de la misma condición (`$isWhiteboardsList`), la segunda vez con
   una acción muerta ("Ver dashboard" → `modo=dashboard`, retirado por
   MD4-500 según `plan-mini-dashboard-core-cuatro-bloques.md`). Se documenta
   aquí porque cualquier aserción de render sobre "un solo hero visible" lo
   detectará; su arreglo no depende de esta frontera y puede hacerse en el
   lote 0.
9. **Código muerto en Clientes** (`views/partials/clientes/lista.php:47-93`).
   El popover "legacy" de filtros tiene `class="relative hidden"` fijo — no
   se activa nunca porque el panel real (línea 208 en adelante) ya construye
   los mismos controles. Candidato a retirar en el lote 0, sin relación con
   mover el buscador.
10. **Utilidades de gestión de catálogo mal etiquetadas como "modo"**
    (Knowledge: "Libros"/"Artículos" abren un modal de gestión de contenido,
    no cambian de modo/URL; hoy viven mezcladas con el conmutador real
    "Lista" en el mismo slot). Bajo la frontera de tres superficies, son
    utilidades de catálogo (más cerca de "Gestionar etiquetas" de Tickets
    que de un conmutador de modo) y deberían vivir en
    `$coreListUtilityActionsHtml` de la vista `modo=lista`, no en la franja
    de modo ni en el hero.

## Prerrequisito: Clientes y Prospectos a CoreList v2

`plan-corelist-contrato-completo.md` (rama `feature/corelist-complete-contract`)
ya es dueño de la mecánica v1→v2: es `CL-600`, ola 2, y su inventario dice
textualmente que la brecha de Clientes es "búsqueda alojada en hero y chrome
local" y la de Prospectos "chrome local fuera de una fachada completa". Este
plan no repite esa mecánica; añade sólo lo que hace falta para vaciar el hero
una vez `CL-600` migre esas dos vistas.

Lo que `CL-600` tiene que construir para que el hero quede limpio (derivado
del inventario de arriba, no una re-especificación de CoreList):

- **Clientes**: convertir el buscador de línea 30-41 en `ListSearch::server`;
  declarar `ListFilter` para `client_type`, `insight` y `tag_id` — hoy son
  botones HTMX que reconstruyen la URL a mano, no metadatos declarativos;
  mover "Gestor de etiquetas" (95-99) a `$coreListUtilityActionsHtml`
  siguiendo el patrón ya documentado de Tickets; decidir destino de "Vista
  avanzada" (114-116, hoy redundante con el popover de Filtros que traería
  v2) y retirar el popover muerto (47-93) como parte de la misma pasada.
  "Campos personalizados" e "Invitar cliente" quedan en el hero (ver caso
  límite 2-3).
- **Prospectos**: mismo patrón — buscador (3124-3139) a `ListSearch::server`;
  "Vista avanzada" (3140-3142) a filtros del popover; "Etiquetas"
  (3170-3176) a `$coreListUtilityActionsHtml`; decidir si "Google Ads"
  (3177-3182) se queda como navegación de hero o pasa a la segunda barra
  igual que "Ver listado"/"Ajustar rutas" del modo Seguimiento. El modo
  `ads_google` necesita además adoptar `module_hero.php` en vez de su tab
  bar local (2599-2600) — trabajo de contrato, no de CoreList.
- Ambas vistas pueden quedarse en `legacy_rows` para este objetivo: adoptar
  v2 no exige migrar a `columns` todavía, y `CONTRATO_CORE_LIST.md` permite
  esa distinción explícitamente.
- Ninguna de las dos migra hoy su Personalizar de ficha porque no lo tiene
  en modo lista; el Personalizar mal ubicado de sus fichas (ver sección
  dedicada) es independiente de esta migración y no bloquea ni depende de
  `CL-600`.

Esto es **prerrequisito duro**: sin barra v2, el buscador, los filtros y las
utilidades de etiquetas no tienen otro sitio físico donde vivir, así que
ningún lote de este plan puede mover esos elementos de Clientes/Prospectos
antes de que `CL-600` cierre esa ola. Este plan no estima el esfuerzo interno
de `CL-600` (no es su dueño); sólo constata que es bloqueante y que, una vez
cerrado, mover los elementos del hero a la barra es trabajo de un lote
pequeño (relocalizar markup ya existente, no construir nada nuevo).

## Criterios medibles y verificación

### Aserciones de texto (estáticas, rápidas, ciegas al render)

1. Ningún bloque que alimente `$moduleHeroActionsHtml` (o el markup local que
   lo sustituya, ver Usuarios) contiene un `<input`/`<select` cuyo `name`
   coincida con un parámetro declarado en `ListDefinition`/`ListFilter` de la
   misma vista.
2. Ningún bloque de hero contiene `action=dataport_export` o
   `action=dataport_import` cuando la vista ya declara `ListDefinition` (v2).
   No aplica a vistas sin `ListDefinition` (Extracciones, Booking) porque ahí
   la exportación no depende del filtro activo.
3. Contar nodos accionables (`<button`, `<a`, `<form>` de nivel superior)
   dentro de cada bloque de hero de una vista **con listado** y fallar si
   supera el techo pactado. Excluir explícitamente las vistas de ficha.
4. Ningún archivo incluye `partials/module_hero.php` más de una vez dentro de
   la misma rama condicional de `$modo` — detecta estáticamente el patrón del
   bug de Pizarras si vuelve a aparecer en otra vista.
5. Toda vista con `ListSearch::server` no debe tener un segundo
   `<input name="search"|"q"` con `hx-target="#main-content"` fuera de
   `[data-core-list-toolbar]` en el mismo archivo.
6. Ningún `data-dashboard-grid-toggle="1"` aparece dentro de un bloque que
   alimente `$moduleHeroActionsHtml` — detecta la reaparición del defecto de
   Personalizar en fichas u otras vistas nuevas.
7. `core_list_mode_nav.php` no recibe `data-core-list-bulk-select-all`,
   `data-core-list-bulk-select-filtered` ni `data-core-list-bulk-bar` en su
   contenido — detecta la reaparición de selección masiva en la segunda
   barra una vez corregida en Tickets/Formularios.

Límite explícito de estas aserciones: pueden estar en verde con la pantalla
rota (lección de `tests/dashboard_surface_render_test.js`). Un grep confirma
que un botón "está en la barra" en el HTML fuente y no ve que Theme V2 lo
posiciona visualmente sobre el hero, ni que dos `include module_hero.php`
seguidos lo dupliquen en pantalla sin que ninguna cadena de texto cambie.

### Aserciones de render (montan DOM real, siguiendo
`tests/dashboard_surface_render_test.js` y
`tests/sidebar_clickup_panel_tabs_runtime_test.js`)

Necesarias porque una aserción de texto puede pasar con la pantalla rota: el
botón "Etiquetas" de Tareas sólo existe cuando `$modo !== 'lista'`, así que
leer el PHP condicionalmente sin fijar el modo real cuenta mal; el hero
duplicado de Pizarras sólo se ve montando la respuesta real de `modo=lista`;
y que un botón "esté en la barra" en el HTML fuente no confirma que Theme V2
no lo posicione visualmente sobre el hero, ni que retirar el fondo del hero
no deje un botón fundido con el fondo de su vecino.

1. Montar el fragmento HTMX de cada modo real (`lista`, `kanban`, `plan`,
   `cuadricula`, `seguimiento`, `ads_google`, `editor` según la vista) y
   comprobar que existe **exactamente un** nodo visible
   (`offsetParent !== null` o equivalente) con
   `[data-ds-component="module-hero"]`.
2. Dentro de ese nodo montado, comprobar que ningún control con `name` igual
   a un parámetro de búsqueda/filtro declarado aparece dentro del hero, y que
   sí aparece dentro de `[data-core-list-toolbar]` cuando la vista es v2.
3. Para Personalizar: montar cada mini-dashboard y cada ficha y comprobar que
   `[data-core-dashboard-grid-editor]` es descendiente del contenedor de la
   rejilla (`[data-ds-component="dashboard-layout"]` o su envoltorio
   inmediato) y **no** de `[data-ds-component="module-hero"]`; comprobar
   además que el trigger no tiene texto visible (`offsetWidth` del `<span>`
   de etiqueta es 0, o el nodo no existe) y sí `title`/`aria-label`.
4. Para `hero-canvas`: comprobar mediante las reglas reales de
   `theme-runtime-v2.css` (mismo mecanismo que `dashboard_surface_render_test.js`
   usa para `background`) que ninguna regla con fondo/borde/sombra de tarjeta
   casa con `[data-ds-component="module-hero"][data-ds-surface="hero-canvas"]`,
   y que un elemento inmediatamente adyacente (por ejemplo la barra de un
   mini-dashboard) no hereda ni compite visualmente con un fondo de tarjeta
   del hero que ya no existe.
5. Para la segunda barra: comprobar que ningún nodo dentro de
   `[data-ds-component="core-list-mode-nav"]` tiene
   `data-core-list-bulk-select-all`, `data-core-list-bulk-select-filtered` ni
   aparece como `name` de un `ListFilter` declarado — la contraparte de render
   de la aserción de texto 7.
6. Para Usuarios: una prueba que renderice ambos shells (`#config-seccion` y
   `#main-content`) y verifique que exactamente uno de los dos contiene
   `[data-ds-component="module-hero"]` — hoy la respuesta real es "ninguno
   de los dos de forma consistente" (config sí, main-content no), así que
   esta prueba empezaría en rojo y documentaría el punto de partida real.

## Coste, orden y pérdidas

**Lote 0 — housekeeping sin relación con la frontera (riesgo mínimo).**
- Pizarras: eliminar el segundo `ob_start()`/`include module_hero.php`
  (`views/whiteboards.php:423-431`) y su "Ver dashboard" muerto.
- Clientes: retirar el popover de filtros muerto
  (`views/partials/clientes/lista.php:47-93`).
- Pérdida: ninguna, es código inerte o duplicado que ya no se ejecuta como se
  pretendía.
- **Estado: parcialmente ejecutado 2026-09-06.** Se retiró el segundo hero
  duplicado de Pizarras y su "Ver dashboard" muerto (verificado por
  `tests/hero_frontier_lote1_contract_test.php`). El popover muerto de
  Clientes (`views/partials/clientes/lista.php:47-93`) **no** se tocó: fuera
  del alcance declarado del encargo de este lote (limpiar fondos de hero,
  Personalizar y el "?" de widgets), y no bloqueaba ninguna de las tres
  tareas. Sigue pendiente.

**Lote 1 — Personalizar de fichas (bajo riesgo, alto valor de consistencia).**
Mover `core_dashboard_grid_editor_unlimited.php` de dentro del hero
(`clientes/detalle.php:965`, `prospectos.php:1555`) a justo antes de sus
respectivas rejillas (`#client-profile-layout:1242`,
`#prospect-profile-layout:1678`), siguiendo el patrón ya probado de
`core_mini_dashboard.php` y el ejemplo canónico de
`docs/DASHBOARD_GRIDSTACK_CONTRACT.md`. Reducir el trigger de los tres
partials de edición de rejilla (`core_dashboard_grid_editor.php`,
`core_dashboard_grid_editor_unlimited.php`, el inline de
`core_mini_dashboard.php`) a icono con `title`/`aria-label`, sin texto
visible.
- Se mueve: 1 control por ficha (2 en total), de posición y de forma.
- Se pierde: nada de capacidad; el trigger sigue abriendo el mismo panel con
  la misma persistencia. Cambia el reconocimiento visual (icono en vez de
  botón con texto) — verificar accesibilidad (`title`/`aria-label`) antes de
  cerrar el lote.
- Dashboard global queda **pendiente de confirmar** hasta que el otro agente
  cierre su edición; si su Personalizar está en el hero, aplica el mismo
  movimiento.
- **Estado: ejecutado 2026-09-06.** Confirmado: el Personalizar del Dashboard
  global sí vivía en el hero (`views/dashboard.php`); se movió justo antes de
  `#dashboard-layout`, igual que en las dos fichas. Los tres partials
  (`core_dashboard_grid_editor.php`, `core_dashboard_grid_editor_unlimited.php`,
  editor inline de `core_mini_dashboard.php`) quedaron reducidos a icono
  (`core_icon_attrs('pencil')`) con `title`/`aria-label`, sin texto visible, y
  comparten una única clase de geometría (`.core-icon-trigger`,
  `assets/css/theme-runtime-v2.css`) en vez de reimplementarla cada uno.
  Corrección del usuario durante la ejecución: esa misma clase la adoptó
  también el disparador de la guía contextual de pantalla
  (`assets/js/context-guides.js`, `.crm-context-guide-trigger`) para que
  ambos se lean como la misma familia de controles cuando coinciden junto al
  hero — ver `CONTRATO_CORE_HERO.md` sección "Personalizar" para el detalle y
  el caso en que dejan de coincidir tras este mismo movimiento.

**Lote 2 — mover lo mal ubicado en vistas que ya tienen barra v2.**
Tickets (chip "Solo sin leer" → filtro del popover; selección masiva y
"Gestionar etiquetas" bajan de `core_list_mode_nav.php` a la barra CoreList),
Tareas (Exportar CSV / Importar CSV → utilidad de la barra en modo lista),
Notas y Gastos ("Categorías" → `$coreListUtilityActionsHtml`), Formularios/
submissions (checkbox de selección masiva baja de `core_list_mode_nav.php`;
los cinco atajos se reclasifican como filtros). No toca Clientes/Prospectos
(bloqueados por el prerrequisito).
- Se mueve: 1 filtro en Tickets, selección/etiquetas de Tickets, 2 utilidades
  condicionadas por permiso en Tareas, "Categorías" en Notas y Gastos,
  selección/filtros rápidos en Formularios.
- Se pierde/cambia: el chip "Solo sin leer" y los atajos de Formularios
  pierden la prominencia visual de estar siempre a la vista si pasan a vivir
  dentro de un popover cerrado por defecto — el usuario debe aceptar ese
  cambio de visibilidad, no es gratis aunque el dato y el filtro sigan
  intactos.

**Lote 3 — acotar `core_list_mode_nav.php` por contrato.**
Actualizar `CONTRATO_CORE_TOOLBAR.md` para prohibir explícitamente selección
masiva, filtros y utilidades de catálogo dentro de la segunda barra, y
migrar Knowledge de su concatenación manual (`$knowledgeModeNavHtml` dentro
del hero) al partial formal `core_list_mode_nav.php`, separando "Lista"
(modo real) de "Libros"/"Artículos" (utilidades de catálogo → `$coreListUtilityActionsHtml`
de la vista lista).
- Se mueve: "Libros"/"Artículos" de Knowledge a utilidad de barra; "Lista" a
  la franja formal.
- Se pierde: nada; cambia la región del DOM, no el comportamiento.

**Lote 4 — hero de Facturación/Gastos y doble navegación de Gestión.**
Requiere decisión explícita del usuario (caso límite 7) antes de tocar
`views/gestion.php` o los heroes de Facturación/Gastos. Una vez decidido,
"Trazabilidad" baja a la segunda barra si el hero de Facturación se queda
con Nuevo borrador + Ajustes.
- Ninguna opción pierde capacidad, pero cambian qué archivo es dueño de esa
  navegación.

**Lote 5 — prerrequisito CoreList v2 de Clientes y Prospectos.**
Ejecutado por `plan-corelist-contrato-completo.md` (`CL-600`, ola 2), no por
este plan. Bloqueante para el resto de Clientes/Prospectos.
- Nada se pierde si se preserva 1:1 cada filtro/utilidad documentada arriba;
  el riesgo es de alcance (tentación de migrar a `columns` a la vez, que no
  hace falta para este objetivo).

**Lote 6 — vaciar el hero de Clientes/Prospectos tras el Lote 5.**
Mover buscador, "Vista avanzada", Exportar, Importar y Etiquetas a la barra
recién disponible.
- Se pierde: nada de capacidad. Cambia posición; el buscador dejaría de
  estar fijo junto al título para vivir en la región inicial de la barra.
- Pendiente de decisión del usuario: destino final de "Campos
  personalizados" e "Invitar cliente"/"Invitar por email" (caso límite 2-3).

**Lote 7 — Usuarios: adoptar CoreHero en el shell principal.**
Hoy bypassa el contrato por completo en `#main-content` (110-137). Alinear
con el shell `#config-seccion`, que sí usa `module_hero.php`.
- Se pierde: nada funcional; cambia de dueño el markup del título/subtítulo.
- Requiere decidir "Invitar por email" como secundaria autorizada o moverla
  a otro sitio (mismo dilema que Clientes).

**Lote 8 — generalizar `hero-canvas` (visual, requiere QA por vista).**
Fuera de orden estricto respecto a los anteriores porque es puramente visual
y no depende de dónde viva cada control, sólo de qué fondo tiene el
contenedor. Puede ejecutarse en paralelo a los lotes 1-7 vista por vista, o
al final como pasada única.
- Se mueve: nada de lógica; cambia `$moduleHeroOnCanvas` de cada vista.
- Se pierde: la banda blanca de ancho completo del hero — efecto deseado,
  no pérdida de capacidad. Riesgo real es de QA visual (contraste, `h1`
  duplicado, breakpoints), no de funcionalidad.
- **Estado: ejecutado 2026-09-06** para las 31 vistas identificadas (todas
  menos `views/informes.php`, excepción ya razonada en el propio archivo y
  ahora también en `CONTRATO_CORE_HERO.md`). `views/configuracion_general.php`
  y `views/calendario_fullcalendar.php` sí adoptaron `hero-canvas` en este
  lote (ninguna decisión previa las había declarado excepción), pero su
  composición posterior al hero es un panel propio de ancho completo, más
  cercana al patrón de Informes que al de tarjetas discretas del resto —
  quedan señaladas en `CONTRATO_CORE_HERO.md` para una revisión visual que
  confirme si deben sumarse a la excepción. **QA visual en 1600/1280/1024/390px,
  claro y oscuro, no ejecutado** (requiere navegador); las aserciones de
  render nuevas (`tests/hero_canvas_personalizar_render_test.js`) verifican
  las reglas CSS reales, no una captura de pantalla.

Orden recomendado: Lote 0 (housekeeping, cero riesgo) → Lote 1 (Personalizar
de fichas, bajo riesgo) → Lote 2 (valor rápido en vistas ya v2) → Lote 3
(acotar la segunda barra por contrato) → Lote 4 (Gestión, requiere decisión
previa) → Lote 5 (prerrequisito v2, dueño externo) → Lote 6 (cierre de
Clientes/Prospectos) → Lote 7 (Usuarios) → Lote 8 (hero-canvas, puede
solaparse con cualquiera de los anteriores).

## Terminado cuando

- El usuario ha aprobado la frontera de tres superficies de "Objetivo y
  contrato de destino", incluidos el recorte de alcance de la segunda barra,
  la regla de Personalizar y la generalización de `hero-canvas`.
- Cada caso límite de la sección homónima tiene una decisión registrada (no
  necesariamente ejecutada) para: importar/exportar por vista, invitar,
  configurar, conmutador de modo, permisos condicionales, doble navegación
  de Gestión, y utilidades de catálogo mal etiquetadas como modo.
- `CONTRATO_CORE_HERO.md` y `CONTRATO_CORE_TOOLBAR.md` se actualizan para
  reflejar las tres superficies, el techo de acciones, la distinción
  ficha/lista, el alcance acotado de `core_list_mode_nav.php` y la regla de
  Personalizar, una vez aprobada la frontera (documentación, no código).
- Las aserciones de texto y de render de la sección de criterios existen y
  pasan sobre las vistas migradas de cada lote.
- El lote 0 está aplicado o explícitamente diferido con razón registrada.
- Personalizar vive encima de su rejilla y sólo como icono en las doce
  áreas, las dos fichas y, una vez confirmado, el Dashboard global.
- Ninguna vista con listado activo mantiene fondo de tarjeta propio en su
  hero salvo excepción documentada, o el usuario decide explícitamente no
  generalizar `hero-canvas` y este punto se cierra como "no aplica" con esa
  decisión registrada.
- `plan-corelist-contrato-completo.md` refleja, en su propio inventario, que
  el Lote 5 de este plan es su condición de salida para Clientes/Prospectos
  (enlace cruzado, sin duplicar contenido).
- `composer guard:core-list`, `graphify update .` y `git diff --check` pasan
  sin regresiones en las vistas tocadas; las comprobaciones no ejecutadas
  (por ejemplo, un smoke autenticado en navegador, o la confirmación de
  Personalizar en Dashboard global) quedan declaradas explícitamente en la
  bitácora de cierre del lote correspondiente.
