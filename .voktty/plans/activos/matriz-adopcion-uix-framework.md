# Matriz de adopción del framework UIX

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. Todo lo que la matriz afirma es
> cierto y verificado; le faltan tres familias enteras y tiene una exclusion caducada.
> Evidencia: los 12 ficheros de su seccion "Fuentes de evidencia" (lineas 201-216)
> existen los 12; las tres guardas que declara estan publicadas en `composer.json:68,69,72`;
> `tools/refactor-audit/` contiene exactamente los tres scripts prometidos.
> FALTA:
> - Tres filas nuevas, con adopcion ya medida en el arbol: `buttons`
>   (`ui_button_classes`, 653 llamadas), `selected-state` (`ui_selectable_classes`, 131)
>   y `badges` (`ui_badge_skin_classes`, 483).
> - Corregir la fila `states`, que sigue diciendo "Quedan excluidos de la guarda: badges"
>   cuando `tests/ui_badge_handwritten_guard_test.php` existe desde `8cfc6e1`.
> - La fila `overlays` sigue siendo correcta: no hay `openPopover` en `core-pines.js`.
> SIGUIENTE PASO EXACTO: anadir las tres filas a la tabla de familias (lineas 20-31)
> tomando los consumidores comprobados de `CATALOGO_PATRONES_UI.md:216-228`.
> TAMANO: tres filas de tabla y cuatro lineas de `composer.json`. Una sesion corta.
<!-- /auditoria-planes -->

Estado: UIX-700, familia CoreKpiCard standalone generalizada - 2026-09-05.
Alcance: inventario de familias, contratos y guardas opt-in; sólo migra
consumidores declarados en su lote y no modifica runtime, rutas, permisos,
datos, payloads o respuestas HTMX fuera de ellos.

## Decisión de esta fase

Se reutilizan los contratos y primitives ya publicados. La primera guarda que
se puede preparar con bajo riesgo es la de `lists`: su alcance inicial será
únicamente superficies declaradas CoreList v2 y ya cubiertas por sus pruebas.
No se añade la guarda en esta fase; la matriz debe revisarse antes de autorizar
ese lote.

UIX-700 queda abierto como runtime independiente: los once KPI standalone del
Dashboard CRM y los tres KPI financieros de Gastos adoptan `CoreKpiCard` con
Theme V2; la familia completa todavía no se convierte en una guarda global.

| Familia | Primitive o contrato oficial | Consumidores adoptados comprobados | Legado, excepción y riesgo | Guarda actual / requerida | Primer candidato seguro |
| --- | --- | --- | --- | --- | --- |
| `forms` | CoreForm, CoreChoice y CoreAction; `CONTRATO_CORE_FORM.md` | Perfil es consumidor declarativo; los modales `settings` de Clientes, Prospectos, Usuarios y Hospitalidad reciben el bridge CorePines. | Controles de negocio fuera de modales y wrappers ricos siguen heterogéneos. CoreSelect, CoreTagify, CoreRichEditor, CoreFilePond y booleanos especializados son excepciones contractuales, no campos locales. Riesgo medio: no ampliar el bridge por apariencia. | `tests/core_form_contract_test.php`, `tests/core_form_guard_test.php` y `composer guard:core-form` sobre Perfil y primitives. Requerida: ampliar la lista de archivos sólo después de una adopción explícita o bridge verificado. | Un segundo formulario `settings` ya cubierto por el bridge de Hospitalidad, tras caracterizar sus wrappers especializados. |
| `lists` | CoreList v2, `ListDefinition`, `ListColumn`, `ListAction` y `core_list_complete.php`; `CONTRATO_CORE_LIST.md` | Habitaciones y Estancias de Hospitality usan `columns`; también existen consumidores v2 con contrato focal en Tickets, Usuarios, Tareas, Notas, Pizarras, Formularios, Knowledge, Presupuestos y Extracciones. | Clientes y Prospectos permanecen en v1; `legacy_rows` y modos no tabulares no equivalen a `columns`. La excepción válida es una representación no tabular o una extensión de celda registrada. Riesgo bajo para una guarda declarativa y alto para migración por arrastre. | `guard:core-list:columns-pilots` valida `hospitality-units` y `hospitality-stays` con `--require-columns-surface=<id>`, además de los contratos de renderer, composición, runtime y Hospitality. Requerida: ampliar sólo con superficies declaradas, una por una. | UIX-401 cerrado; no ampliar a Clientes, Prospectos ni otros listados legacy sin lote propio. |
| `detail` | CoreDetail: `core_detail_section.php`, `core_field_grid.php`, `core_setting_row.php`; `CONTRATO_CORE_DETAIL.md` | Perfil compone secciones, grid y ajustes; `tests/core_detail_composition_test.php` cubre la primitive y su piloto. | La mayoría de fichas y configuraciones conserva composición propia. Formularios extensos y datos operativos con visualización específica no se fuerzan al grid. Riesgo medio-alto: sólo hay un consumidor completo. | Prueba de composición de primitive y Perfil. Requerida: segundo consumidor real y después una guarda de inclusión/regiones, no una regla de clases. | Una ficha de Configuración que ya use `module_hero` y edición en Modal CorePines, tras caracterizar sus regiones y contratos HTMX. |
| `overlays` | CorePines Modal, Slideover, ContextMenu, DropdownMenu, Tabs, AssignmentPicker y Copy; `CONTRATO_CORE_PINES.md` y `CONTRATO_CORE_OVERLAY_MENU.md` | Modales de Usuarios, Prospectos, Grupos, Hospitality, Categorías de Gastos y alta/edición de Gastos; AssignmentPicker en Clientes, Prospectos, detalle/listado de Tickets y listado de Tareas; ContextMenu en Calendario/Notas; Dropdown anclado en Tickets `Más acciones`; Tooltip/Hover Card en entidades; Tabs en Configuración y Store interna; Copy en Hover Card y Tickets. | Popover acotado no tuvo consumidor limpio en la caracterización: el popover restante de Tickets es menú de acciones y pertenece a DropdownMenu; las asignaciones de etiquetas pertenecen a AssignmentPicker; CoreList filtros/columnas pertenecen a CoreList; tooltips/hover cards ya tienen primitive. `expense-composer-dialog` permanece legacy por tabla dinámica, preview, Alpine y media picker. Command pertenece al shell/Spotlight; Banner requiere persistencia/audiencia; Switch sigue en CoreChoice/native input. Popups de librerías de calendario, gráficos y editores siguen siendo sus adaptadores. Los `<dialog>` restantes conservan deuda de migración, pero ya no muestran scrollbar nativo discordante. Riesgo medio-alto: foco, z-index, móvil y HTMX se rompen con facilidad tras swaps. | `composer test:core-pines:modal` cubre runtime, contrato visual, Categorías y alta/edición de Gastos; además de las pruebas de AssignmentPicker, Copy, Dropdown, Tags de Tickets detalle/listado y etiquetas de Tareas. Requerida: prueba por primitive nueva, consumidor real y guarda opt-in por raíz adoptada; no una búsqueda global de overlays. | Smoke autenticado conjunto de Categorías y alta/edición; después migrar explícitamente `expense-composer-dialog` en lote separado. |
| `selectors` | CoreSelect, CoreTagify, CoreRichEditor, CoreFilePond y CoreDatepicker. | Perfil, Clientes, Prospectos, Usuarios, formularios de Hospitality y configuraciones usan `data-core-select`; FilePond y Tagify tienen adaptadores y pruebas de runtime/tema. | `<select>` nativo sigue siendo el motor por defecto en catálogos cortos; widgets de biblioteca conservan su wrapper. Riesgo medio-alto: una guarda genérica confundiría motor nativo y selector local. | Pruebas CoreSelect native/live, Theme V2 de controles y contratos de consumidores. Requerida: reglas separadas por wrapper y volumen/cardinalidad. | Ninguno hasta delimitar un caso de selector local repetido fuera de CoreSelect; no usar búsqueda textual global. |
| `toolbar` | CoreList surface y `CONTRATO_CORE_TOOLBAR.md` como frontera fuera de tabla. | Listas v2 comprobadas, incluido el ciclo de filtros, columnas, utilidades y pie. UIX-600 contrasta DashboardGrid, agenda Hospitality y calendarios FullCalendar. | Dashboards, calendarios y fichas no comparten aun responsabilidad ni lifecycle de toolbar. Riesgo alto: extraer antes de dos consumidores equivalentes produciria una API especulativa. | Runtime y contratos de CoreList solo para tabla. CoreToolbar queda documental; una guarda requiere primero partial/runtime y dos adopciones no tabulares declaradas. | Ninguno; mantener CoreList para tablas y documentar cualquier nueva barra no tabular contra `CONTRATO_CORE_TOOLBAR.md`. |
| `hero` | CoreHero / `module_hero.php`; `CONTRATO_CORE_HERO.md`. | Espacios y Hospitality validan dos usos distintos: shell alojado y módulo operativo. También lo reutilizan Configuración, Usuarios, Dashboard, Clientes/Prospectos, Perfil, Tickets y módulos externos mediante helpers. | Topbar es shell y no hero; cabeceras internas, subnavegaciones y widgets embebidos son excepciones de composición. Riesgo medio: el slot de acciones emite HTML servidor y exige escape/autorización del dominio. | Contrato inicial y pruebas de consumidores (`espacios_shell_contract_test.php`, Hospitality UIX/funcional y contratos focales de hero). Requerida: guarda futura sólo sobre superficies adoptadas. | UIX-500 cerrado; no crear guarda hasta inventariar cabeceras internas y legacy declaradas. |
| `dashboard` | Theme V2 `component.dashboardGrid`/`recipes.dashboard`, CoreDashboardGrid y `CONTRATO_CORE_KPI_CARD.md`. | El Dashboard CRM usa `mountSelection()` con orden y tamaños estándar; sus once KPI y los tres KPI financieros de Gastos consumen CoreKpiCard. Smoke Dashboard validado a 1600/390 px, incluida persistencia quitar/añadir/recargar. | Los lienzos que necesitan geometría conservan `mount()`/GridStack; los grupos KPI de Intranet y otros dashboards siguen locales. Riesgo alto: una guarda global bloquearía excepciones legítimas. | `composer test:dashboard-selection`, pruebas CoreKpiCard, lifecycle GridStack, contratos Theme V2 y smoke autenticado Dashboard. Requerida: smoke autenticado de Gastos y temas. | Tras el smoke de Gastos, crear una guarda opt-in para el modo selección y las raíces CoreKpiCard declaradas. |
| `states` | CoreStates `core_state.php`, estado vacío CoreList, feedback HTMX global y tokens semánticos Theme V2; `CONTRATO_CORE_STATES.md`. | CoreList compone `core_table_empty_state.php`; el shell procesa `data-action-feedback`; Theme V2 tematiza `badge`, `icon-tile` y `progress`; Prospectos delega en `core_state.php` error operativo, cero resultados, instalación vacía y columnas ocultas; Clientes delega vacío inicial, cero resultados con filtros y columnas ocultas; smoke manual validado por el usuario. | Loading, skeleton, badges, progreso y errores fuera de CoreList siguen locales. El texto y significado del estado pertenece al dominio; colores de catálogo pueden seguir siendo dato propio. Riesgo medio: dos consumidores de bloque ya tienen guarda, pero no existe guarda global y no se deben auditar familias no adoptadas. | `composer test:core-states` y `composer guard:core-states` validan `prospectos-list` y `clientes-list` por opt-in. Requerida: ampliar sólo con superficies declaradas, una por una. | Elegir una familia pendiente sólo con consumidor real, o pasar a otra familia UIX repetible. |
| `modules` | Contrato UIX modular; `CONTRATO_UIX_MODULOS_EXTERNOS.md` y `modules/STACK_CORE_UI.md`. | Escuela Natación declara CoreHero, CoreList, CoreSelect, CorePines y Theme V2; conserva FullCalendar, Tabulator y drag-and-drop como motores especializados. | La adopción se documenta por módulo; no se puede convertir una regla local en core ni bloquear legacy externo por búsqueda global. Riesgo medio: confundir piel compartida con ownership de negocio. | README local con estados `adopted`, `compatible`, `legacy`, `exception`; pruebas/render del módulo cuando existan; validación de manifests. Requerida: guardas opt-in por familia, no auditor global de módulos. | Usar Escuela Natación como referencia documental; el siguiente código seguro es una primitive puntual CorePines, no migración masiva de módulos. |

## Resultado UIX-401

- Se extendió la auditoría existente `core-list-guard.php` con una opción
  opt-in por superficie: `--require-columns-surface=<id>`.
- El comando `composer guard:core-list:columns-pilots` cubre sólo
  `modules/hospitality_ops/views/habitaciones.php` (`hospitality-units`) y
  `modules/hospitality_ops/views/estancias.php` (`hospitality-stays`).
- Paths excluidos: vistas de Clientes y Prospectos, runtime `core-list.js`,
  rutas, acciones, permisos, SQL, módulos no incluidos en la lista declarada y
  cualquier migración visual.
- Comportamiento que no puede cambiar: contrato v2, render `columns`, filtros,
  HTMX, fallback HTML, acciones de dominio y preferencias de columnas de los
  dos pilotos.
- Verificación: prueba de la guarda con fixture negativo, contratos
  CoreList/Hospitality existentes, `rg` de la lista declarada y `git diff --check`.

## Resultado UIX-600

- Se publica `.voktty/architecture/CONTRATO_CORE_TOOLBAR.md` como frontera
  documental para toolbars fuera de tabla.
- No se crea partial/runtime ni guarda: CoreList ya resuelve tablas, CoreHero
  resuelve cabeceras de superficie y los casos no tabulares contrastados no
  comparten todavia una API comun.
- Evidencia contrastada: `core_list_complete.php`/`core_table_toolbar.php`,
  `core_dashboard_grid_editor.php`, la agenda de Hospitality y calendarios
  FullCalendar.
- Comportamiento que no puede cambiar en una futura extraccion: rutas,
  permisos, parametros GET/POST, fallback HTML, HTMX targets, widgets de
  proveedor, CoreSelect/CoreDatepicker/CorePines y ownership de dominio.

## Resultado UIX-700

- Se publica `.voktty/architecture/CONTRATO_CORE_KPI_CARD.md` como frontera
  runtime para tarjetas métricas y `views/partials/core_kpi_card.php` como
  composición mínima declarativa.
- Los once KPI del Dashboard CRM y los tres KPI de Gastos consumen la misma
  composición simple. No renderizan tooltip, badge ni progreso; las
  comparativas usan mini gráfica o flecha y la altura sigue al contenido sin
  scroll interior. Se conservan `href`, `hx-get`, GridStack y filtros.
- Evidencia contrastada: KPI enlazables del Dashboard CRM, resumen editorial de
  Intranet y KPI financieros filtrados de Gastos.
- Comportamiento que no puede cambiar en una futura extraccion: persistencia y
  posiciones de CoreDashboardGrid, calculos de dominio, formatos, moneda,
  filtros, permisos, rutas, fallback HTML, HTMX y tokens Theme V2.

## Resultado UIX-800

- Se publica `.voktty/architecture/CONTRATO_CORE_STATES.md` como frontera
  documental para estados, badges, indicadores, progreso y feedback visual.
- Se publica `views/partials/core_state.php` como runtime mínimo para estados
  de bloque. Prospectos adopta error operativo, cero resultados, vacío inicial
  y columnas ocultas; Clientes adopta vacío inicial, cero resultados con filtros
  y columnas ocultas.
- UIX-801 publica `tools/refactor-audit/core-states-guard.php` y
  `composer guard:core-states`, limitados a `prospectos-list` y
  `clientes-list`. La guarda falla si una superficie adoptada deja de delegar
  `empty`/`no_results`/`error` en `core_state.php` o reintroduce markup local de
  estados de bloque.
- Evidencia contrastada: `core_table_empty_state.php`, parser global
  `data-action-feedback`, `ListColumn::badge()`/`ui_render_badge()`, Theme V2
  `data-ds-accent`, `core_state.php` y errores/empty/badges de Prospectos y
  Clientes.
- Comportamiento que no puede cambiar en una futura extraccion: textos,
  filtros, severidad funcional, permisos, endpoints, fallback HTML/HTMX, datos
  calculados y colores propietarios de catalogo cuando sean dato del negocio.
- Quedan excluidos de la guarda: badges, indicators, loading, skeleton,
  progress y feedback global hasta que tengan contrato/consumidor propio.

## Resultado UIX-900

- Se publica `.voktty/architecture/CONTRATO_CORE_OVERLAY_MENU.md` como frontera
  documental para overlays ligeros, menús anclados y utilidades.
- No se crea partial/runtime ni guarda en UIX-900: CorePines ya resuelve Modal,
  Slideover, ContextMenu, Tabs, AssignmentPicker, Tooltip, Hover Card y Toast.
  Copy se implementa después en UIX-R100 con consumidor real; Dropdown se
  implementa en UIX-R200 con `Más acciones` de Tickets; Popover acotado sigue
  requiriendo consumidor migrado y prueba antes de ampliar API.
- Evidencia contrastada: ContextMenu en Calendario/Notas/Tickets, popover local
  de etiquetas en Tickets, copia local en Hover Card/Calendario/Tickets/Blog,
  switches locales de módulos, componentes React/Radix de `modules_lab` y tokens
  Theme V2 `component.menu`/`component.dropdown`.
- Comportamiento que no puede cambiar en una futura extraccion: permisos,
  triggers autorizados, items, labels, endpoints, payloads, fallback HTML/HTMX,
  feedback servidor, contenido seguro, adaptadores de proveedor y ownership de
  dominio.

## Resultado UIX-1000

- Se publica `.voktty/architecture/CONTRATO_UIX_MODULOS_EXTERNOS.md` como
  contrato de adopción UIX para módulos externos.
- Se actualiza la guía distribuible `modules/STACK_CORE_UI.md` y sus entradas en
  `modules/README.md`, `modules/INICIAR_IA.md` y
  `modules/EXTERNAL_DEV_GUIDE.md`.
- La adopción se declara por familia como `adopted`, `compatible`, `legacy` o
  `exception`, con evidencia o deuda local en `modules/<slug>/README.md`.
- Evidencia contrastada: `modules/escuela_natacion/README.md` declara CoreHero,
  CoreList, CoreSelect, CorePines y Theme V2, mientras conserva FullCalendar,
  Tabulator y drag-and-drop como excepciones especializadas.
- No se crea runtime, partial, guarda, CSS, ruta, dato, permiso ni migración de
  consumidores. El siguiente lote autorizado debe ser de código puntual.

## Resultado UIX-R100

- `CorePines.copyText()` queda publicado como utilidad mínima de Copy to
  Clipboard.
- El runtime usa Clipboard API y fallback `textarea`, devuelve
  `Promise<boolean>` y centraliza feedback local con `CorePines.toast()`.
- Consumidores reales: Hover Card delega `data-copy-value` en la primitive y
  `views/tickets_view.php` usa `CorePines.copyText()` para `Copiar enlace` en
  el menú CorePines existente.
- No cambian rutas, permisos, payloads, endpoints, fallback HTMX/HTML, datos ni
  CSS. Calendario, Blog, Whiteboards y módulos con copia local quedan como
  candidatos futuros, no migración global.

## Resultado UIX-R200

- `CorePines.openDropdownMenu()` queda publicado como menú de acciones anclado.
- El runtime reutiliza el portal de ContextMenu, posiciona desde `anchor`,
  resuelve colisión de viewport, gestiona `role=menu`, foco inicial,
  flechas/Home/End, `Escape`, clic exterior, `aria-expanded`, separadores,
  `danger` y `disabled`.
- Consumidor real: `views/tickets_view.php` migra `Más acciones` a Dropdown
  anclado y conserva las acciones existentes `Copiar enlace`, `Volver a lista`
  y `Eliminar ticket`, con las mismas rutas, payloads, confirmación, fallback
  HTMX/HTML y feedback.
- No se migran Calendario, Notas, Topbar ni módulos por arrastre. Quedan como
  candidatos de adopción explícita tras smoke real de Tickets.

## Resultado UIX-R210

- Se descarta crear `openPopover()` para etiquetas del detalle de Tickets:
  la interacción ya está cubierta por `CorePines.openAssignmentPicker()`.
- AssignmentPicker añade `closeOnToggle: false` y estado vacío declarado para
  preservar alternancia múltiple sin reabrir cuando el dominio lo necesita; el
  valor por defecto sigue cerrando tras alternar, por lo que Clientes y
  Prospectos conservan su comportamiento.
- `views/tickets_view.php#ticket-detail-tags-btn` elimina el portal local
  `ticket-detail-tags-popover`, usa AssignmentPicker y conserva
  `assign_tag`/`unassign_tag`, payloads, permisos implícitos, feedback de error
  y chips visibles. El render de chips deja de interpolar nombres como HTML y
  normaliza colores antes de estilos inline.
- `views/tickets.php` queda como adopción explícita posterior de la misma
  primitive para etiquetas por fila; no autoriza migraciones por arrastre.

## Resultado UIX-R220

- `views/tickets.php` elimina el portal local `ticket-tags-popover` y usa
  `CorePines.openAssignmentPicker()` para etiquetas por fila.
- El dominio conserva `assign_tag`/`unassign_tag`, payloads, filtros CoreList,
  chips visibles, CRUD del catálogo en su modal propio y feedback local.
- El render de chips normaliza colores antes de estilos inline y mantiene los
  nombres de etiquetas como texto. Popover acotado sigue pendiente sólo para un
  consumidor real que no sea asignación.
- Smoke autenticado de detalle y listado de Tickets validado por el usuario:
  catálogo vacío, varias etiquetas, alternancia múltiple, cierre, chips, tema y
  refresh HTMX funcionan.

## Resultado UIX-R230

- `views/tareas.php` elimina el portal local `task-labels-assign-popover` y usa
  `CorePines.openAssignmentPicker()` para etiquetas por fila en la lista.
- El dominio conserva `assign_label`/`unassign_label`, payloads, recarga HTMX,
  gestión de catálogo en `task-labels-modal`, permisos implícitos y feedback.
- Los nombres llegan al primitive como texto y los colores se normalizan antes
  de exponerlos al estilo del selector.
- No se crea `openPopover()`: etiquetas/asignaciones siguen cubiertas por
  AssignmentPicker. Queda pendiente smoke autenticado específico de Tareas.

## Fuentes de evidencia

- `.voktty/architecture/CONTRATO_UIX_FRAMEWORK.md`
- `.voktty/architecture/REGISTRO_CAPACIDADES.md`
- `.voktty/architecture/CATALOGO_PATRONES_UI.md`
- `.voktty/architecture/CONTRATO_CORE_FORM.md`, `CONTRATO_CORE_LIST.md`,
  `CONTRATO_CORE_DETAIL.md` y `CONTRATO_CORE_PINES.md`
- `tests/core_form_contract_test.php`, `tests/core_detail_composition_test.php`,
  `tests/core_list_view_contract_test.php`,
  `tests/core_pines_assignment_picker_contract_test.php` y
  `modules/hospitality_ops/tools/uix_v2_contract_test.php`
- `.voktty/architecture/CONTRATO_UIX_MODULOS_EXTERNOS.md`,
  `modules/STACK_CORE_UI.md` y `modules/escuela_natacion/README.md`
- `tests/core_pines_copy_runtime_test.js`
- `tests/core_pines_dropdown_runtime_test.js`
- `tests/tickets_view_tags_assignment_picker_contract_test.php`
