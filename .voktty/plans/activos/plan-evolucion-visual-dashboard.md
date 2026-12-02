# Plan: evolución visual gradual del Dashboard CRM

Estado: implementado hasta `DASHVIS-014`: contraste claro autenticado,
CoreHero global, lectura enriquecida de KPI y bandeja operativa inicial. Sigue
pendiente validar la receta oscura y continúa con identidad comercial y edición
intencional de widgets.

## Objetivo

Elevar la jerarquía visual del Dashboard de escritorio mediante primitives y
read models compartidos: una bandeja inicial operativa, identidad visual de
Clientes/Prospectos y controles de edición deliberados, sin duplicar medios,
permisos, rutas ni lifecycle HTMX.

## Checkpoints

- [x] **DASHVIS-010 — receta local y reversible:** `views/dashboard.php` declara
  `data-dashboard-visual="elevated-hierarchy"`; `theme-runtime-v2.css` ajusta
  exclusivamente dentro de ese marcador separación, superficies, cabeceras y
  hover de KPI navegables. Verificado con `composer test:dashboard:surface`,
  contratos CoreKpiCard, `php -l` y `git diff --check`.
- [x] **DASHVIS-011 — jerarquía perceptible:** el hero del Dashboard recupera
  el lienzo continuo y los KPI forman una banda agrupada; no se cambian
  CoreHero, CoreKpiCard ni DashboardGrid. Verificar en el tenant vivo antes de
  extender el lenguaje a otra superficie.
- [x] **DASHVIS-012 — frontera CoreHero sin superficie duplicada:** Theme V2
  convierte la piel transparente y la separación hacia la siguiente tarjeta en
  contrato de `module-hero`, para `hero` y `hero-canvas`. El Dashboard sólo
  ajusta el hueco ya aportado por su layout y conserva su banda de KPI como
  composición propia; no retira fondo, borde o sombra localmente.
- [x] **DASHVIS-013 — señal útil dentro del KPI:** `CoreKpiCard` reutiliza
  `CoreECharts` cuando el dominio aporta `trend.series`: renderiza un sparkline
  Canvas compacto sin ejes, leyenda ni tooltip y resuelve su tono desde Theme
  V2. Dashboard suministra sus series reales de evolución comercial; sin serie
  la primitive conserva flecha y comparación textual. No se altera GridStack,
  rutas, permisos ni consultas de módulos.
- [x] **DASHVIS-014 — bandeja inicial curada:** la primera visita muestra
  tareas abiertas priorizadas por urgencia, tickets recientes sólo con
  `tickets.ver`, leads recientes y acciones rápidas. Los once KPI, gráficas y
  análisis se conservan en el mismo catálogo para recuperarlos desde
  Personalizar; una selección existente no se toca. `recent_tasks` pertenece
  al read model compartido de Dashboard/API y el lector de tickets queda
  autorizado antes de renderizar. Verificado con contrato de Dashboard, prueba
  del lector de tickets, sintaxis PHP y `git diff --check`.
- [ ] **DASHVIS-020 — contraste visual autenticado:** abrir Dashboard a 1600,
  1280, 1024 y 390 px, en claro/oscuro y con reducción de movimiento. Confirmar
  que la jerarquía se percibe sin recortes, overflow, saltos ni pérdida de foco.
  Evidencia 2026-09-12: sesión autenticada en `webs.labs.forgenex.com` aprueba
  claro en los cuatro anchos, sin overflow horizontal (`scrollWidth =
  clientWidth`) y con transición de KPI anulada bajo reducción de movimiento
  (`0.00001s`). Sigue abierto: el tenant no aplica una receta oscura al cambiar
  `data-ds-appearance`/`prefers-color-scheme`; la captura oscura permanece clara
  y no puede considerarse una validación de contraste oscuro.
- [ ] **DASHVIS-030 — decidir extensión del shell:** sólo tras el contraste,
  evaluar topbar y navegación lateral como lote separado; conservar sus medidas
  y contratos de `CONTRATO_CORE_SHELL.md`.
- [ ] **DASHVIS-040 — identidad comercial persistente:** publicar una capacidad
  core para `clients` y `prospects` con avatar generado DiceBear o foto
  protegida en `MediaLibrary`; migraciones MySQL/SQLite asignan un preset a los
  registros existentes. La foto tiene prioridad y se autoriza por permiso de
  entidad, no por `media.ver` ni sólo por propietario. Verificar fresh/upgrade,
  acceso autorizado/no autorizado y que no haya URL pública de fichero ni un
  almacenamiento alternativo.
- [ ] **DASHVIS-041 — edición reutilizable y continuidad de dominio:** adoptar
  un único control visual en formularios de Cliente y Prospecto para elegir
  preset, subir/reemplazar/retirar foto mediante `CoreFilePond`, con HTMX
  multipart seguro. Aplicar el fallback a altas no interactivas y preservar la
  identidad durante la conversión Prospecto → Cliente sin dejar medios huérfanos.
  Verificar crear, editar, importar/API/automatizaciones afectadas y conversión.
- [ ] **DASHVIS-042 — bandeja con identidad:** reutilizar la primitive de avatar
  en los perfiles/listados pertinentes y enriquecer `recent_leads` para que el
  Dashboard muestre la misma representación, con fallback generado, permisos y
  enlaces HTMX intactos.
- [ ] **DASHVIS-043 — edición intencional de widgets:** `CoreDashboardGrid`
  sólo muestra y habilita quitar, intercambiar o reordenar tras activar
  **Personalizar/Editar widgets**. En modo normal no se revelan por hover, foco
  ni en táctil; el botón global queda disponible incluso con rejilla vacía.
  Verificar teclado: activar, operar, cerrar y recuperar una vista limpia.
- [ ] **DASHVIS-044 — guardas y cierre:** actualizar contratos de Core/Medios/
  Dashboard, catálogo de capacidades y pruebas de render/contrato; ejecutar
  sintaxis PHP/JS, pruebas focales, `git diff --check` y `graphify update .`
  tras modificar código.
- [x] **DASHVIS-045 — composición KPI e intercambio abierto:** la banda inicial
  del Dashboard CRM muestra ocho KPI en 2 / 2 / 4 columnas y retira
  `kpi_conversion_rate_total` de la composición anterior sin sacarlo del
  catálogo. `CoreDashboardGrid.mountSelection()` admite `allowReplace` para
  intercambiar un bloque visible por uno oculto exclusivamente dentro de
  Personalizar; Dashboard, Cliente y Prospecto lo adoptan, mientras los mini
  dashboards conservan `replaceOnly`. Verificado con las guardas de Dashboard,
  mini dashboard, lint PHP/JS, `git diff --check` y `graphify update .`.

## Límites

No se cambian `component.dashboardGrid` ni `component.card` del tema: son
contratos transversales. El piloto mantiene la rejilla 2/2/4 del Dashboard CRM,
los once KPI del catálogo,
`data-layout-item`, selección, persistencia y enlaces HTMX. La extensión de
CoreKpiCard sólo consume histórico que ya aporte su dominio y se puede adoptar
en otras superficies sin copiar una visualización local. Los registros de
Tickets no entran en `DashboardResource`: ese scope sigue exponiendo métricas y
la cola de Tareas; el widget staff se compone sólo después de `tickets.ver`.
La identidad comercial compone `MediaLibrary` y `CoreFilePond`: no crea uploads
ad-hoc, rutas públicas directas ni una biblioteca de avatar paralela.

## Terminado cuando

El contraste autenticado aprueba claro y oscuro; Clientes y Prospectos tienen
una identidad persistente visible sólo a quien puede ver la entidad; la bandeja
de leads reutiliza esa misma representación; y las tarjetas permanecen limpias
hasta que la persona activa explícitamente Personalizar.
