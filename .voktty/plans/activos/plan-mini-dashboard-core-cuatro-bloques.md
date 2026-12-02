# Plan: shell CRM de referencia y mini dashboards Core de cuatro bloques

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **SUPERADO**. Once de doce lotes hechos y el alcance real
> EXCEDE el inventario del propio plan. Solo queda la verificacion visual.
> Evidencia: el shell de dos niveles tiene las medidas exactas del plan
> (`assets/css/theme-runtime-v2.css:25-28`, rail 56px y panel 224px) con el catalogo como
> fuente unica (`views/sidebar_clickup.php:115-122,216,267-271`); el contrato `capacity: 4`
> con `replaceOnly` esta probado en `tests/core_mini_dashboard_contract_test.php:51-54`,
> :104-107 y :119-128; `MD4-020` es real: `views/dashboard.php` ya no tiene NINGUN
> `overflow-x`, `overflow-auto` ni `min-w-[`; `views/partials/clientes/panel.php` fue
> efectivamente retirado; `CRMUI-050` usa el scope compartido `entity_profile` sin
> `capacity` en ambas fichas.
> SUPERACION MEDIBLE: `views/partials/core_mini_dashboard.php` esta incluido en CATORCE
> superficies, dos mas que las doce filas de la tabla del plan: `views/tareas.php:1962` y
> `views/knowledge.php:632` no figuran en su inventario.
> FALTA: solo `CRMUI-600 / MD4-600`, el smoke autenticado por area a 1600/1280/1024/390 px
> en tema claro y oscuro mas una pagina de modulo externo. NO EVALUABLE estaticamente.
> SIGUIENTE PASO EXACTO: ejecutar el smoke sobre las catorce superficies, empezando por
> `views/tareas.php` y `views/knowledge.php` por ser las que el plan nunca inventario.
> TAMANO: 0 ficheros de codigo. 14 vistas x 4 anchos x 2 temas = 112 comprobaciones visuales.
<!-- /auditoria-planes -->

Estado: alcance ampliado y aprobado para implementación; inventario cerrado el
2026-09-05.
Primer corte ejecutable: `CRMUI-010` + `CRMUI-020` + `CRMUI-100`, piloto vertical
en Tickets.

## Decisión de ejecución

El rediseño del shell y la sustitución de dashboards forman un solo programa.
Comparten `admin.php`, la anchura disponible, los breakpoints, Theme V2, la
navegación HTMX y la composición inicial sin parpadeos. Separarlos en dos
migraciones completas obligaría a ajustar dos veces cards, listados y
responsive. No se hará un cambio masivo de todas las vistas a la vez: primero se
fija el shell, después la composición de cuatro bloques y finalmente se prueba
la unión completa en Tickets antes de extenderla al resto del Core.

La referencia visual se reproducirá en geometría, jerarquía, densidad y estados
con los recursos locales del CRM. No se copiarán el CDN de Tailwind, Google
Fonts, datos ficticios ni JavaScript inline de los prototipos. Los permisos,
rutas, contadores, acciones, Theme V2 y lifecycle HTMX existentes siguen siendo
la fuente de verdad.

## Referencias y traducción al producto

Las referencias efectivas están en `referencias/dashboard.html`,
`referencias/notas.html` y `referencias/tareas.html`.

| Elemento de referencia | Contrato de destino |
|---|---|
| Rail primario oscuro | 56 px, iconos Core autorizados, activo azul, accesos fijos y perfil al pie |
| Sidebar secundario | 224 px abierto, blanco, secciones y contadores reales, colapsable sin ocultar el rail |
| Cabecera | 56 px, breadcrumb/contexto a la izquierda y búsqueda/utilidades existentes a la derecha |
| Lienzo | Fondo neutro continuo, contenido con 32 px en escritorio y títulos directamente sobre el lienzo |
| Cards | Superficie blanca, borde sutil, radio uniforme, sombra mínima y tipografía del sistema local |
| Mini dashboard de área | Cuatro cards iguales en una fila de escritorio, dos en tablet y una en móvil |
| Contenido operativo | Toolbar y CoreList inmediatamente después de los cuatro bloques, sin vista de dashboard separada |

Los selectores de referencia “Vista Dashboard”, “Volver al dashboard” y
equivalentes no se incorporan porque contradicen la decisión aprobada de retirar
las vistas dedicadas. El Dashboard global conserva su función agregada. Las
tablas operativas pueden aplicar el contrato responsive de CoreList; la
prohibición de scroll interior es absoluta dentro de widgets y paneles de
dashboard.

## Objetivo y contrato de destino

El CRM de escritorio usará un shell persistente de dos niveles: rail primario de
56 px y sidebar contextual de 224 px. Al colapsar el secundario, el contenido se
recalcula junto al rail sin superposiciones ni reserva vacía. La cabecera ocupa
el ancho del contenido y las vistas se presentan sobre un lienzo continuo, sin
una tarjeta hero gigante. En tablet y móvil se conserva un único drawer que
reutiliza el mismo catálogo y permisos; los prototipos no definen móvil y por
ello no se extrapolará su doble sidebar a una pantalla estrecha.

Las áreas internas del CRM abrirán su vista operativa principal con un mini
dashboard encima. El mini dashboard tendrá cuatro slots iguales en escritorio,
dos por fila en tablet y uno por fila en móvil. El catálogo puede contener más
opciones, pero nunca habrá más de cuatro visibles. Personalizar permitirá
reemplazar un slot por otro de forma atómica; no habrá drag, resize, cambio de
tamaño, orden libre ni acción para añadir un quinto bloque.

Cada bloque será `CoreKpiCard` o una métrica compacta equivalente con mini serie.
No admitirá tablas, listas, formularios, leyendas extensas ni contenido con
scroll horizontal o vertical. El bloque debe usar altura natural uniforme,
`min-width: 0`, texto acotado y una visual breve. Si una lectura no cabe, se
reduce a total, variación o top resumido y enlaza al listado filtrado que contiene
el detalle. El Dashboard global conserva su función propia y sirve de referencia
visual; sus tablas internas que hoy generan scroll se compactarán o retirarán.

La capacidad se construirá sobre `CoreDashboardGrid.mountSelection()`,
`LayoutEngine`, `core_layouts`, `CoreKpiCard`, Theme V2 y las vistas CoreList ya
existentes. El modo nuevo debe aceptar `capacity: 4` y `replaceOnly: true`,
resolver selección y orden en servidor para evitar flashes y guardar el reemplazo
sin geometría. Las URLs antiguas de dashboard seguirán funcionando como aliases
de la vista principal durante la migración.

El primer HTML debe conocer el estado abierto/cerrado del sidebar y la selección
de bloques antes de mostrarse. Las transiciones sólo se habilitan después de esa
resolución. Un swap HTMX no reconstruirá el shell ni registrará listeners
globales adicionales. Atrás/Adelante, cambio de vista y personalización no deben
producir flash, desplazamiento lateral o doble montaje.

## Superficie permitida

- Shell Core: `admin.php`, `views/sidebar_clickup.php`,
  `views/partials/core_workspace_context_nav.php`, CSS/JS compartido del shell,
  `src/UI/ClickupSidebarPins.php`, Theme V2 y pruebas de navegación.
- Runtime y presentación compartidos: `assets/js/core-dashboard-grid.js`,
  `assets/css/theme-runtime-v2.css`, `src/Layout/`, `views/partials/` y pruebas.
- Vistas Core inventariadas en la tabla inferior, sus enlaces internos y la
  documentación canónica de Dashboard/CoreKpiCard/rutas.
- Se preservan consultas, filtros, parámetros, acciones, permisos, HTMX,
  `HX-Push-Url`, fallbacks HTML y scopes persistidos salvo migración explícita.

Quedan fuera `modules/**`, `modules_lab/**`, `app_android_flutter/**`, mounts
`dashboard.widgets`, dashboards suministrados por plugins y cualquier contrato
local de módulo externo. Configuración de correo es una pantalla de ajustes y
no entra en este programa.

**CRMUI-050 (widgets seleccionables de Cliente/Prospecto):** ampliación de
alcance decidida por el usuario el 2026-09-06. Las fichas de Cliente
(`views/partials/clientes/detalle.php`) y Prospecto (`views/prospectos.php`)
eran la exclusión explícita de este plan porque son composiciones de ficha por
entidad, no vistas dedicadas de dashboard; siguen siéndolo, así que no se
suman al inventario de mini dashboards de cuatro bloques de la tabla
siguiente. Lo que cambia es que ambas fichas abandonan la geometría GridStack
(`CoreDashboardGrid.mount()`) y pasan a `mountSelection()` **sin** `capacity`
— el mismo modo abierto de quitar/añadir que usa el Dashboard global, no el
`capacity: 4` + `replaceOnly: true` del mini dashboard de área—. Ambas
comparten un único scope `entity_profile` con `scope_entity_id = 0` (un solo
layout por usuario para las dos fichas, porque un prospecto es un cliente
futuro y su ficha no debe cambiar de forma al convertirlo); el catálogo unión
vive en `src/Layout/EntityProfileWidgetCatalog.php`, con `change_history`
declarado una sola vez para ambos tipos de entidad. Las filas antiguas de
`core_layouts` con `scope` `client_profile`/`prospect_profile` quedan
huérfanas a propósito: no se leen ni se migran, y no se borran. Detalle
completo, catálogo y verificación en `docs/DASHBOARD_GRIDSTACK_CONTRACT.md` y
`tests/dashboard_gridstack_pilot_contract_test.php`.

El shell global envolverá también las páginas de módulos porque pertenece al
Core, pero no se editará código de módulos ni se les impondrá el mini dashboard.
El piloto comprobará que sus mounts y menús siguen resolviendo permisos y que
una página externa no queda oculta por la nueva geometría.

## Capacidades existentes que se reutilizan

- `views/sidebar_clickup.php` ya resuelve navegación, pines, permisos, mounts,
  iconos, activos y perfil; se separará su salida en rail y panel contextual sin
  duplicar esos cálculos.
- `views/partials/core_workspace_context_nav.php` y la topbar actual conservan
  búsqueda, acciones, notificaciones y extensiones autorizadas; sólo cambia su
  composición visual.
- `crmOpenView`, `#main-content` y el historial HTMX conservan URL, aborto de
  carreras, fallback y swaps.
- `CoreDashboardGrid.mountSelection()`, `LayoutEngine`, `core_layouts` y
  `CoreKpiCard` sostienen selección, SSR, persistencia y cards.
- Theme V2 controla colores, radios, sombras, tipografía y estados; el nuevo
  shell añadirá tokens/receta en vez de fijar una paleta aislada en las vistas.

## Mapa técnico del shell

| Responsabilidad | Implementación que se evoluciona | Comportamiento que se preserva |
|---|---|---|
| Marco persistente y carga | `admin.php` | IDs `#workspace-header`/`#main-content`, assets, overlays y estado inicial |
| Catálogo lateral | `views/sidebar_clickup.php` | permisos, pines, mounts `sidebar.main`, orden, activo, perfil y refresh `sidebarActualizado` |
| Navegación contextual | `views/partials/core_workspace_context_nav.php` | rutas Core, menús de módulos, acciones rápidas y atributos HTMX |
| Apariencia | `assets/css/crm-compact-base.css`, `assets/css/theme-runtime-v2.css` y Theme V2 | temas, accesibilidad, foco, contraste y capas |
| Iconografía | `src/UI/LineMdSidebarIcons.php`, `assets/js/core-clickup-sidebar-icon-motion.js` | glifos locales y montaje idempotente |
| Persistencia | estado del shell en `admin.php` y `ClickupSidebarPins` | preferencia por usuario/dispositivo y defaults administrativos |
| Regresión | `tests/sidebar_clickup_contract_test.php`, pruebas de workspace/HTMX/overlays | listeners únicos, navegación, mounts y z-index |

## Criterios visuales medibles

- Escritorio: rail 56 px, sidebar 224 px, topbar 56 px y cuatro slots iguales en
  el ancho útil; el colapso deja exactamente el rail.
- Las cards de una fila comparten altura natural, tienen `min-width: 0` y no
  superan su celda con títulos, valores, unidades ni miniseries.
- El título de página y sus acciones no quedan dentro de una banda blanca de
  ancho completo salvo que una primitive de dominio lo exija.
- No existe scroll horizontal o vertical dentro de KPI, gráfica o resumen del
  dashboard; una visual que no pueda compactarse se retira del catálogo.
- El shell llega visible en su geometría final: cero salto de 52/172/224 px,
  cero canvas oculto y cero remontaje del sidebar durante un swap.
- El resultado se contrasta a 1600, 1280, 1024 y 390 px, en tema claro y oscuro,
  y con reducción de movimiento.

## Inventario de migración

| Área Core | Dashboard actual | Vista principal de destino | Cuatro bloques iniciales |
|---|---|---|---|
| Dashboard global | `views/dashboard.php`, `dashboard_main`; 22 bloques Core más mounts autorizados | Permanece como dashboard global | Conservar selección actual; compactar `table_user_workload` y `conversion_attribution` para eliminar sus tablas con `min-width`/scroll, o retirarlas del catálogo si el resumen no cabe |
| Clientes | migrado en MD4-200 a `clients_mini` sobre la lista | `views/clientes.php?modo=lista` | Total, con teléfono, con correo, nuevos 7 días; alternativas: provincias activas, empresas, personas y etiqueta líder |
| Prospectos | migrado en MD4-200 a `prospects_mini` sobre la lista | `views/prospectos.php?modo=lista` | Total, nuevos 7 días, activos, conversión; alternativas: nuevos 30 días y descartados |
| Tickets | `views/tickets.php?modo=dashboard`, `tickets_dashboard`; 6 grupos y 5 KPI | `views/tickets.php?modo=lista` | Visibles, nuevos, pendientes de staff, cerrados; alternativa: respondidos |
| Notas | `views/notas.php?modo=panel`, `notes_dashboard`; 8 grupos y 5 KPI | `views/notas.php?modo=lista` | Visibles, manuales, automáticas, vinculadas; alternativas: categorías y asignación compactas |
| Pizarras | `views/whiteboards.php?modo=dashboard`, `whiteboards_dashboard`; 5 grupos y 5 KPI | `views/whiteboards.php?modo=lista` | Tableros, editables, públicos, colaborativos; alternativa: media de equipo |
| Intranet | `views/intranet.php?modo=dashboard`, `intranet_dashboard`; 5 grupos y 4 KPI | `views/intranet.php?modo=intranet` | Publicaciones, publicadas, borradores, movidas en 7 días |
| Medios | `views/media_elfinder.php?modo=dashboard`, `media_dashboard`; 5 grupos y 6 métricas | `views/media_elfinder.php?modo=archivos` | Archivos, espacio usado, vinculados, públicos; alternativas: privados y papelera sin acción destructiva dentro del bloque |
| Extracciones | `views/extracciones.php?modo=panel`, `extracciones_dashboard`; 5 grupos y 3 métricas más descarga | `views/extracciones.php?modo=lista&scope=records` | Lotes, registros, pendientes y estado de entrada compacto; la descarga queda como acción de la vista, no como KPI |
| Gestión comercial | `views/gestion.php?section=resumen`, `gestion_dashboard`; 6 grupos y 6 KPI | `views/propuestas_presupuestos.php` integrado bajo la entrada Gestión | Propuestas, presupuestos, propuestas enviadas y presupuestos enviados; alternativas: aceptadas y vencimientos compactos |
| Facturación | `views/partials/gestion_facturacion.php`, `billing_dashboard`; 10 widgets | `view=gestion&section=facturacion&mode=list` | Documentos, borradores, emitidas y errores; alternativas: AEAT OK y pendientes |
| Gastos Core | `views/partials/gestion_gastos.php`, `gastos_dashboard`; 4 grupos y 4 KPI | `view=gestion&section=gastos&mode=list` | Este mes, últimos 30 días, registros y vinculados |
| Espacios | `views/espacios.php?area=dashboard`, `espacios_dashboard`; catálogo dependiente de permisos | Primera área operativa Core autorizada | Retirar la pestaña Dashboard agregada; cada área embebida mostrará su propio mini dashboard una sola vez. No migrar Formularios ni otros consumidores que pertenezcan a módulos |

## Lotes ejecutables

- [x] **CRMUI-010 — contrato visual del shell:** documentar las regiones, las
  medidas, los estados responsive, la relación con CoreHero, los puntos de
  montaje y el lifecycle HTMX. Añadir una prueba de estructura que preserve IDs,
  permisos, overlays y navegación antes de cambiar markup.
- [x] **CRMUI-020 — shell de dos niveles:** transformar el sidebar existente en
  rail de 56 px más panel contextual de 224 px, recomponer la topbar y el lienzo
  usando Theme V2, y resolver el estado inicial antes del paint. Verificar
  colapso, activo, Míos/Equipo, contadores, pines, módulos, Spotlight,
  notificaciones, perfil y drawer móvil.
- [x] **MD4-010 — contrato y guarda:** añadir composición compartida del mini
  dashboard y extender `mountSelection()` con cuatro slots reemplazables; probar
  límite, reemplazo, SSR, permisos, cleanup HTMX y ausencia de GridStack.
- [x] **MD4-020 — contención global:** eliminar las tablas desplazables de
  `table_user_workload` y `conversion_attribution`, manteniendo sólo resúmenes
  compactos enlazados; verificar cero scroll dentro de todos los widgets Core del
  Dashboard global.
- [x] **CRMUI-030 — Dashboard global de referencia:** recomponer
  `views/dashboard.php` sobre el nuevo lienzo con fila KPI uniforme y paneles
  editoriales de altura natural inspirados en `referencias/dashboard.html`.
  Mantener selección, catálogo y mounts autorizados, sin drag/resize ni scroll
  interno; verificar que paneles anchos refluyen sin huecos.
- [x] **CRMUI-100 / MD4-100 — piloto vertical Tickets:** aplicar el shell de
  referencia, colocar el mini dashboard sobre la lista,
  cambiar el modo predeterminado a `lista`, convertir `modo=dashboard` en alias
  compatible y retirar su montaje GridStack. Verificar filtros desde cada KPI,
  personalización de cuatro slots, recarga, Atrás/Adelante, temas y ausencia de
  flash/overflow. Este hito decide el despliegue; no se migran más áreas hasta
  que pase el contraste visual con `referencias/tareas.html`.
- [x] **MD4-200 — comercial:** migrar Clientes y Prospectos sobre sus listas y
  conservar detalle, creación, contexto de filtros y permisos. Hecho sobre
  `clients_mini` y `prospects_mini`; `modo=panel` queda como alias y
  `views/partials/clientes/panel.php` se retira. Alternativas del inventario no
  incluidas por no tener destino filtrado en la lista: `origen`, `seguimiento` e
  `inactividad` de Prospectos —el listado no expone filtro por origen, por
  próximo paso ni por inactividad— sustituidas por «Nuevos 30 días» y
  «Descartados».
- [x] **MD4-300 — productividad:** migrar Notas, Pizarras, Intranet y Medios;
  conservar modos Cuadrícula/Editor, contexto de entidad y embeddings de Espacios.
- [x] **MD4-400 — gestión:** migrar Extracciones, Gestión comercial, Facturación
  y Gastos a sus listados principales sin trasladar acciones o formularios al
  mini dashboard.
- [x] **MD4-500 — Espacios y navegación:** retirar las entradas dedicadas de
  dashboard, resolver aliases/`HX-Push-Url` y evitar mini dashboards duplicados
  al embeber una vista Core. Completar grupos y destinos del sidebar secundario
  con rutas Core reales. No modificar áreas de módulos.
- [ ] **CRMUI-600 / MD4-600 — verificación final:** ejecutar contratos PHP/JS, rutas,
  permisos, Theme V2, `git diff --check`, Graphify y smoke autenticado de cada
  área a 1600, 1280, 1024 y 390 px; incluir navegación a una página de módulo
  externo sin editarla.

## Terminado cuando

- El shell reproduce la estructura visual de las referencias, conserva toda
  capacidad autorizada y no parpadea al navegar o recargar.
- Ninguna vista operativa Core necesita abrir un dashboard separado.
- Todo mini dashboard muestra como máximo cuatro bloques y nunca genera scroll
  interno, overflow horizontal, recorte de texto crítico o salto al cargar HTMX.
- Con cuatro slots ocupados sólo se puede reemplazar; la selección persiste por
  usuario y scope, y los aliases históricos aterrizan en la vista principal.
- No hay cambios bajo `modules/**`. Las fichas de Cliente y Prospecto sí
  cambian (CRMUI-050, ampliación de alcance): pasan de geometría GridStack por
  entidad a `mountSelection()` sin `capacity` sobre el scope compartido
  `entity_profile`; no se suman al inventario de mini dashboards de cuatro
  bloques porque su composición sigue siendo de ficha, no de dashboard.
- Las discrepancias intencionales frente a los prototipos quedan limitadas a
  datos reales, Theme V2, responsive móvil y la eliminación de accesos a
  dashboards dedicados.
