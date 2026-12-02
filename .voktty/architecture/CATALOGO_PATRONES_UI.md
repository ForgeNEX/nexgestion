# Catálogo de patrones UI del framework

Este catálogo evita que cada área o módulo invente una variación visual. Antes de crear una superficie visible, la IA debe elegir un patrón existente; si no existe, extraer el nuevo patrón al core y registrarlo aquí.

El marco operativo completo está en `CONTRATO_UIX_FRAMEWORK.md`. Este catálogo
enumera patrones concretos; el contrato UIX define ownership, ciclo de vida,
antipatrones, backlog de familias y criterios para declarar una primitive como
estable.

## Tablas y listados

- Contrato: `CONTRATO_CORE_LIST.md`.
- Composición: `src/UI/List/`, `assets/js/core-list.js`, `views/partials/core_list_*` y `views/partials/core_table_*`.
- Superficie: `views/partials/core_list_surface.php` compone modos, toolbar, paneles, feedback, datos y pie; no contiene consultas, permisos, endpoints ni renderizadores de celda.
- Patrón: buscador persistente a la izquierda y utilidades autorizadas del dominio seguidas de `Filtros -> Orden -> Columnas -> Restablecer` a la derecha; Filtros y Columnas son popovers responsivos superpuestos y mutuamente excluyentes. El buscador no entra en Filtros; los filtros secundarios se aplican en vivo y su popover se conserva abierto tras el swap HTMX. Una utilidad como `Etiquetas` se entrega mediante `$coreListUtilityActionsHtml`: el dominio conserva modal, permisos y mutación. Solo los datos/tabla forman card y el footer queda fuera. Para colecciones editoriales usar `dataMode = collection` sin perder las mismas regiones.
- Filas: las superficies nuevas declaran `$coreListRowsMode = 'columns'`. `ListColumn::meta()` aporta lectura principal/secundaria, los grupos declarados de badges se distribuyen como chips y `ListAction` produce una columna `Acciones` obligatoria, alineada y con fallback HTML. Para mutaciones por fila ya autorizadas, `ListAction::post()` recibe `action`, HTMX y campos ocultos del dominio y compone el formulario POST estándar. Theme V2 aplica la receta `standard`; una vista heredada en `legacy_rows` no se considera equivalente hasta migrarla explícitamente.
- Acciones rápidas: `views/partials/core_list_mode_nav.php` sitúa una franja compacta bajo el hero del módulo y antes de la superficie CoreList. Alberga cambios de representación y utilidades contextuales; el hero conserva identidad y creación, mientras que filtros, orden y columnas permanecen en la toolbar.
- Referencias: `views/whiteboards.php` es la referencia visual de Espacios. `views/tareas.php` usa la superficie para su tabla, conservando Kanban y Plan; `views/notas.php` reutiliza el mismo contrato para tabla y cuadrícula. `views/formularios/submissions.php` y `views/partials/knowledge/_books_table.php` separan navegación, filtros, controles, datos y pie mediante el mismo surface. `views/booking_panel.php`, `views/tickets.php`, `views/extracciones.php` y `views/usuarios.php` son consumidores completos CoreList v2.

### Celda compuesta ("dos datos en una celda")

- Contrato y medidas: `CONTRATO_CORE_LIST.md#medidas-de-densidad-crmui-040-y-su-dueño`.
- Patrón: cuando una fila tiene un dato principal y uno secundario que hoy
  ocupan dos columnas (título + descripción; identificador o fecha + su
  detalle), se componen en una sola celda en vez de ensanchar la tabla. El
  dominio marca `data-core-list-cell="meta"` en el contenedor y
  `data-core-list-cell="primary"`/`"secondary"` en sus dos líneas; Theme V2
  aporta jerarquía tipográfica (14px/600 y 12px) sin CSS local. La variante
  `data-core-list-cell-variant="datetime"` en el mismo contenedor `meta`
  compone fecha (12px, monoespaciada) y hora (11px) cuando ambos datos ya
  existen; `data-core-list-cell="identifier"` monoespacia un valor aislado
  (ID, referencia) sin el contenedor `meta`. Disponible en cualquier tabla
  `[data-core-list-contract="v2"]`, tanto en `columns` como en `legacy_rows`.
- Límite: el patrón nunca fabrica un segundo dato que no exista en la fila;
  una lista sin descripción no queda con una celda `meta` vacía.
- Referencias: `views/tickets.php` (id, fecha/hora), `views/partials/notas/core_list_rows.php` (título/descripción, fecha/hora), `views/tareas.php` (id, inicio/límite), `views/extracciones.php` (lote, recibido), `views/whiteboards.php` (id, actualizado), `views/partials/gestion_facturacion.php` (documento/descripción), `views/partials/gestion_gastos.php` (concepto/descripción), `views/propuestas_presupuestos.php` (id, fecha) y `views/partials/knowledge/_books_table_rows.php` (libro/descripción, id).

## Toolbars fuera de tabla

- Contrato: `CONTRATO_CORE_TOOLBAR.md`.
- Estado: frontera documentada; no existe partial/runtime universal estable fuera de CoreList.
- Patrón: una barra de controles no tabular sólo pertenece al core cuando transforma un panel o colección ya visible y repite responsabilidad, regiones y lifecycle en dos consumidores reales. Antes de extraer, separar `context`, controles principales, controles secundarios, utilidades, acción primaria y feedback.
- Límites: CoreHero conserva identidad/navegación/CTA de superficie; CoreList conserva búsqueda, filtros, orden, columnas y reset de tablas; FullCalendar y otros proveedores conservan su toolbar mediante adaptadores y tokens. No usar `core_table_toolbar.php` para obtener piel en dashboards, calendarios o fichas.
- Referencias contrastadas: editor `CoreDashboardGrid` (`views/partials/core_dashboard_grid_editor.php`, `views/dashboard.php`, `views/notas.php`), agenda de Hospitality (`modules/hospitality_ops/views/dashboard.php`) y calendarios FullCalendar (`views/calendario_fullcalendar.php`, `modules/hospitality_ops/views/calendario.php`). Ninguna autoriza todavía una primitive global.

## Modales: cerrar es un gesto deliberado

- **Ningún modal del CRM se descarta haciendo clic fuera.** Ni el backdrop ni
  el viewport de `CorePines` cierran, y ninguna capa de modal del core lleva
  `@click.self`, `@click.away` ni `@click.outside`. Se cierra con sus botones
  -X, Cancelar, Cerrar- o con Escape.
- **Por qué.** Medio modal es fondo: un clic perdido borraba un formulario a
  medio rellenar sin preguntar. Y en los modales de Alpine el mismo clic que
  ABRE el modal llegaba también al oyente de `click.away` con el diálogo ya
  visible, así que el botón parecía no funcionar y el modal se quedaba
  "oculto" sin poder reabrirse (reportado en Agenda, 2026-09).
- **Escape sigue disponible** y lo gobierna `data-core-pines-modal-dismissible`:
  un modal marcado `false` tampoco se cierra con Escape y exige su botón.
- **Lo que sí cierra al pulsar fuera** son menús y popovers -desplegable de
  cuenta, selector de fecha-, donde no hay nada que perder. Van declarados uno
  a uno en `tests/modal_dismissal_contract_test.php`; uno nuevo sin declarar
  pone la prueba en rojo para que alguien decida si es menú o es modal.
- Un modal de módulo que use `CorePines` hereda esto sin tocar nada. El que
  monte su propio overlay con Alpine tiene que quitar su `@click.self` o
  `@click.away` y ofrecer un botón de cierre.

## Formularios y controles

- Contrato de campo y acción: `CONTRATO_CORE_FORM.md`.
- Superficie de decisión: `CONTRATO_CORE_DECISION_SURFACE.md`.
- Composición: `views/partials/core_form_field.php` y `core_action.php`; el layout usa `.core-form-grid` y el span se declara en el campo.
- Patrón: una vista declara tipo, label, valor, estados y atributos funcionales. CoreForm genera label/control/ayuda/error y CoreAction genera jerarquía/icono/label; el consumidor no añade utilidades de color, altura, padding, radio, tipografía o hover. Theme V2 continúa gobernando la piel mediante `component.input` y `component.button.*`.
- Compatibilidad: los campos y acciones existentes de Modal CorePines son aliases de la misma gramática. El bridge de `CorePines.mountModals()` además marca los controles nativos legacy de un modal `settings`, por lo que heredan CoreForm sin una migración vista a vista; los controles enriquecidos y booleanos conservan sus adapters o contrato especializado. Perfil es el primer consumidor explícito; Clientes, Prospectos y Usuarios la consumen mediante sus clases CorePines sin cambiar contrato de dominio.
- Select: `CoreSelect` mediante `data-core-select`; su contrato de valor, montaje, reset, HTMX y catálogos dependientes se define a continuación.
- Archivos: `CoreFilePond` mediante `data-core-filepond`.
- Contexto por coordenadas: `window.CorePines.openContextMenu(...)`.
- Menú de acciones anclado: `window.CorePines.openDropdownMenu({ anchor, items, placement })`.
- Asignación contextual por fila o ficha: `window.CorePines.openAssignmentPicker({ anchor, title, items, onToggle, closeOnToggle })`. Es la primitive para alternar etiquetas u otra asignación existente; el core portaliza, posiciona, aplica tema, gestiona foco/flechas/Escape/clic exterior, estado vacío y no interpola etiquetas como HTML. La vista aporta sólo catálogo normalizado y su mutación autorizada; `closeOnToggle: false` conserva alternancia múltiple cuando el flujo lo necesita. Consumidores declarados: Clientes, Prospectos, Tickets detalle/listado y Tareas listado. No se reutiliza para CRUD de catálogos, filtros ni campos persistentes.
- Detalle rápido: `window.CorePines.openSlideover(...)`.
- Feedback HTMX: runtime global y atributos `data-action-feedback`.

### Overlays avanzados y menús

- Contrato: `CONTRATO_CORE_OVERLAY_MENU.md`.
- Estado: Copy y Dropdown anclado tienen runtime CorePines; Popover acotado
  sigue como candidato.
- Patrón: `CorePines.openDropdownMenu()` resuelve menús de acciones anclados a
  un trigger visible. Comparte el esquema de `items` con ContextMenu y el core
  conserva portal, posicionamiento, cierre, foco, teclado, tema y ARIA. El
  dominio conserva permisos, items, labels, endpoints, payloads, fallback y
  refresco.
- Copy to Clipboard ya publica `CorePines.copyText()`: una vista aporta el valor
  y los mensajes; el core resuelve Clipboard API, fallback `textarea` y toast
  local. No llamar `navigator.clipboard.writeText()` directamente en nuevas
  superficies.
- Límites: Dropdown no sustituye `CoreSelect`; Popover no sustituye Modal,
  Slideover, Hover Card ni AssignmentPicker; un popover de etiquetas/asignación
  debe usar AssignmentPicker. Copy no lee ni expone secretos sin opt-in de
  dominio. Command pertenece al shell/Spotlight, Banner a estados o
  notificaciones persistentes y Switch a CoreChoice/native input salvo evidencia
  de una primitive accesible repetida.
- Referencias contrastadas: context menus reales en Calendario y Notas;
  Dropdown anclado en `views/tickets_view.php` para `Más acciones`;
  AssignmentPicker en Clientes, Prospectos, detalle/listado de Tickets y
  listado de Tareas; copia local en Hover Card, Calendario, Tickets y Blog;
  switches locales en módulos.

## Módulos externos

- Contrato: `CONTRATO_UIX_MODULOS_EXTERNOS.md`.
- Guía distribuible: `modules/STACK_CORE_UI.md`.
- Patrón: una vista staff convencional de módulo compone CoreHero, declara
  listas nuevas con CoreList v2, usa CoreForm/CoreAction para campos y botones
  cubiertos, `data-core-select` para selects, CorePines para overlays y feedback
  único, y Theme V2/CoreStates para acentos, badges e indicadores.
- Documentación local: cada módulo registra en su `README.md` qué familias UIX
  están `adopted`, `compatible`, `legacy` o `exception`, con evidencia y deuda.
- Límites: FullCalendar, Tabulator, mapas, drag and drop, canvas y editores
  visuales pueden permanecer como motores especializados si cargan vendors por
  contrato, sobreviven a HTMX y no duplican primitives del core.

## Detalle y configuración

- Contrato: `CONTRATO_CORE_DETAIL.md`.
- Composición: `views/partials/core_detail_section.php`, `core_field_grid.php` y `core_setting_row.php`.
- Patrón: el hero oficial presenta la vista; cada área de lectura o configuración se declara como una sección con título, descripción, acciones y contenido. Los valores de negocio pasan por el grid escapado. Las ediciones breves, reversibles y de una sola intención viven en Modal CorePines; un CRUD que requiera revisión, varios bloques, adjuntos o configuración técnica guiada abre una vista in-page con retorno explícito. Conservan endpoint, permisos y semántica HTMX del dominio.
- Referencia: `views/perfil.php` es el piloto de cuenta personal. No copiar su contenido o queries: reutilizar la composición y declarar los datos del dominio consumidor.

### Contrato CoreSelect

El markup canónico es un `<select>` semántico con `id` estable, `name`, opciones y `data-core-select`. `CoreSelect` mantiene ese nodo como fuente de verdad y delega valor, validación, `FormData`, reset y eventos al navegador. El motor por defecto es `native`; `data-core-select-engine="pines"` activa el selector PineUI buscable sobre el mismo nodo, sin crear una segunda fuente de datos.

La presentación de los controles pertenece a Theme V2: `component.input` cubre el elemento nativo y `component.select` cubre trigger, búsqueda, menú y opciones PineUI. Los booleanos o elecciones únicas visibles usan `core_form_choice.php`; el input nativo conserva valor y accesibilidad, mientras `component.choice` controla superficie, selección, foco y acento. Modal CorePines adapta automáticamente elecciones legacy simples a esa gramática; el layout sigue siendo de la vista y esta primitive no fuerza columnas ni anchos globales.

Tabs, context menu, selector de asignación, hover card, tooltip y rating también mantienen su semántica y runtime en CorePines, pero reciben su presentación exclusivamente de sus tokens CorePines y Theme V2. Como estos overlays se portalizan, Theme V2 les inyecta variables locales; una vista consumidora no añade colores, bordes, sombras o estados activos físicos.

CoreDatepicker, CoreFilePond, Slideover y Floating View siguen la misma frontera: `component.datepicker`, `component.filepond`, `component.slideover` y `component.floatingView` gobiernan superficie, selección, foco, profundidad y backdrop; cada primitive conserva su API, valor y ciclo de vida. Theme Studio sólo expone un subconjunto curado de estos tokens junto con controles y selección; el JSON de Theme V2 sigue siendo la fuente de verdad completa.

## CoreDashboardGrid y Theme V2

Los dashboards personalizables montan `CoreDashboardGrid`; su apariencia se declara en `component.dashboardGrid` y, cuando aplique, en `recipes.dashboard`. `mount()` encapsula artículos en GridStack cuando la vista declara geometría libre. `mountSelection()` conserva los artículos en grupos CSS por perfil, con tamaños responsive y personalización limitada a visibilidad; los paneles de altura variable fluyen en columnas independientes para no reservar huecos por la altura del vecino. Las vistas no fijan colores, bordes, radios ni sombras. El contrato completo y sus límites de persistencia están en `docs/DASHBOARD_GRIDSTACK_CONTRACT.md`.

Las fichas de Cliente y Prospecto (CRMUI-050) son el piloto de `mountSelection()` sin `capacity` fuera del Dashboard global: usan el mismo editor de selección ilimitada `views/partials/core_dashboard_grid_editor_unlimited.php` sobre un scope compartido `entity_profile` (`scopeEntityId: 0`) porque un prospecto es un cliente futuro y su ficha no cambia de forma al convertirlo. Su catálogo unión, con la aplicabilidad por tipo de entidad de cada widget, vive en `src/Layout/EntityProfileWidgetCatalog.php`. Desde CRMUI-051 su rejilla de paneles ya no reutiliza el flujo de dos columnas de altura libre del Dashboard: es una rejilla compacta propia de 2/1 columnas (2 en tablet/escritorio, 1 en móvil) con altura uniforme por fila; una rejilla de 3/4 columnas se probó y se descartó por dejar gráficas ilegibles y espacio sobrante, así que la densidad la da el `span` (`wide`/ausente) declarado por widget en el catálogo, no más columnas. El conjunto visible por defecto queda acotado (6 widgets en Cliente, 5 en Prospecto) y siempre abre con `change_history` (el historial de cambios) como primer bloque; ver `docs/DASHBOARD_GRIDSTACK_CONTRACT.md#rejilla-compacta-y-curaduría-crmui-051`.

El Dashboard global (`views/dashboard.php`) es la referencia visual del CRM. Su geometría vive completa en `assets/css/theme-runtime-v2.css` bajo `#dashboard-layout`: el grupo `kpi` es un *ribbon* de 2 / 3 / 6 columnas; cada tarjeta que reciba una serie real muestra un sparkline CoreECharts compacto, sin ejes ni tooltip, y las restantes conservan su indicador direccional. La composición inicial es una bandeja breve de trabajo —tareas por atender, tickets recientes cuando `tickets.ver` está autorizado, leads recientes y acciones rápidas—; KPI, gráficas y análisis quedan en el mismo catálogo, recuperables desde Personalizar, sin alterar preferencias ya guardadas. Un panel que tenga filas operativas puede declarar `data-ds-surface="contextual"`; la tarjeta permanece neutra y cada fila declarada con `data-dashboard-context-row` aporta su propio `data-ds-accent` para recibir una escuadra semántica en la esquina inicial. No se declara por categoría, no se emite para `neutral`, no usa `data-ds-tone` y no se extiende fuera del Dashboard. El grupo `panel` fluye en dos columnas editoriales independientes de altura natural (`break-inside: avoid`; una sola columna por debajo de 1024 px) y el grupo `external` aloja los mounts `dashboard.widgets` a ancho completo. Ningún widget de dashboard puede declarar `overflow-x-auto`, `overflow-y-auto`, `overflow: auto` ni `min-w-[`: una tabla que no quepa se compacta en un resumen de altura natural que enlaza al listado filtrado, o se retira del catálogo. La guarda es `tests/dashboard_gridstack_pilot_contract_test.php`.

### KPI, cards y dashboards mixtos

- Contrato: `CONTRATO_CORE_KPI_CARD.md`.
- Estado: runtime adoptado por los once KPI del Dashboard CRM y los tres KPI de Gastos; guarda global pendiente.
- Patrón: CoreDashboardGrid gobierna flujo responsive, visibilidad y
  persistencia; CoreKpiCard
  gobierna label, valor, unidad, comparación visual y enlace. La tarjeta no
  presenta tooltip, badge ni progreso; una serie breve se dibuja como mini
  gráfica y una comparación sin serie usa una flecha.
- Límites: el dominio conserva cálculo, permisos, formato, filtros, moneda,
  rutas, fallback, HTMX y el significado de la comparación. Theme V2 controla
  superficie y acento; una vista adoptada no hardcodea colores físicos ni
  inventa una tendencia sin datos.
- Referencias contrastadas: KPI enlazables del Dashboard CRM
  (`views/dashboard.php`), resumen editorial de Intranet (`views/intranet.php`)
  y KPI financieros filtrados de Gastos (`modules/gastos/views/panel.php`).
  Los KPI ajustan su altura al contenido, contienen textos y números dentro de
  su ancho y no crean scroll interior.

Los catálogos grandes de clientes, leads, usuarios u otras entidades usan el motor `pines` de `CoreSelect`; una selección múltiple local sin chips puede optar explícitamente por PineUI y expone un listbox `aria-multiselectable`, mientras los multi-valor que necesiten chips o búsqueda avanzada usan `CoreTagify` o un combobox remoto con su contrato de datos. `data-core-select-search="true"`, `data-core-select-options-count` igual o superior a 12 o un catálogo renderizado con 12 opciones o más activan PineUI automáticamente salvo que el control fuerce `native`; en un `<select multiple>` la activación debe ser explícita. No se carga Virtual Select ni se introduce otra librería raw.

- Leer con `CoreSelect.getValue(control)` y escribir o rehidratar con `CoreSelect.setValue(control, value)`. No asumir que una referencia conservada al `<select>` seguirá siendo el control vivo.
- Una rehidratación válida limpia el estado visual de error heredado. Los modales no manipulan `has-error` localmente.
- Cambiar catálogos dependientes con `CoreSelect.setOptions(control, options, selectedValue)`. `getOptions(control)` conserva el catálogo maestro aunque la UI muestre un subconjunto.
- Si código heredado modifica valor u opciones nativas, debe ejecutar `CoreSelect.sync(formOrRoot)`. `form.reset()` restaura también la UI; para reset programático se expone `CoreSelect.reset(formOrRoot)`.
- `CoreSelect.mount(root)` es idempotente y se ejecuta al cargar y tras swaps HTMX. `mountAll` y `refresh` permanecen como aliases de compatibilidad; el motor PineUI genera sólo trigger, buscador y listbox alrededor del `<select>` fuente.
- En una frontera HTMX crítica puede fijarse `evt.detail.parameters.campo = CoreSelect.getValue(control)`.
- No invocar librerías raw de select directamente. Una capacidad reusable se añade primero a `CoreSelect`/PineUI, `CoreTagify` o el combobox remoto correspondiente.

Para catálogos dependientes: renderizar el catálogo completo, proyectar el subconjunto con `setOptions`, rehidratar crear/editar con `setValue`, descartar valores incompatibles y probar crear, editar, reabrir, reset, `FormData` y un swap HTMX. La regresión de referencia es `tests/core_select_live_element_test.js`.

El piloto nativo de identidad está en las fichas comerciales de Clientes y Prospectos. `assets/js/core-identity-profile.js` concentra la matriz Persona/Autónomo/Empresa y DNI/NIE/Pasaporte/CIF sobre nodos nativos; NIE vuelve Nacionalidad visible y obligatoria. `tests/core_select_native_engine_test.js`, `tests/core_select_live_element_test.js` y `tests/core_identity_profile_ui_test.js` fijan que el nodo nunca se reemplaza, que el valor visible coincide con el enviado y que un selector obligatorio válido no bloquea el formulario.

### Fichas comerciales en modal

- Clientes y Prospectos usan la variante `core-pines-modal--commercial` sobre Modal CorePines `settings`: diálogo acotado, rejilla de dos columnas, secciones explícitas y campos editables con superficie blanca. `readonly` y `disabled` conservan un fondo diferenciado.
- El alta completa de Clientes admite `contextual_create=1`: conserva el mismo modal comercial y la acción `clientes&action=create`, solicita JSON con `ajax=1` y emite `crm:client-created` desde la raíz del modal. La superficie anfitriona escucha el evento dentro de su propio root, actualiza su `CoreSelect` y no crea formularios reducidos paralelos.
- En Clientes y Prospectos, el formulario comercial completo usa el motor nativo; Tipo, Tipo de documento, Estado y extensiones `data-core-select` no necesitan `remount()` ni puentes de referencias. Clientes delega la matriz en `CoreIdentityProfile.apply(...)`; Prospectos debe converger al mismo helper al retirar su proyección local.
- La identidad fija (`document_type`, `nationality`, `iban`) pertenece a Clientes/Prospectos y no se vuelve a renderizar ni validar como custom field. Las definiciones históricas de módulos se ignoran durante el guardado; el IBAN core es opcional y sólo se valida cuando contiene un valor.
- Empresa proyecta únicamente CIF, sin opción vacía ni botón de limpieza, y muestra Razón social; Persona/Autónomo proyectan DNI, NIE y Pasaporte. Nacionalidad sólo aparece para NIE. El tipo persistido se pasa de forma explícita al sincronizador y se reaplica después de los custom fields para que una lectura transitoria del control enriquecido no degrade Empresa a Persona.
- Todo submit HTMX de una ficha comercial debe declarar `hx-disabled-elt` y `hx-indicator` sobre su acción primaria. El botón alterna `data-core-pines-submit-idle`/`data-core-pines-submit-pending`, muestra `Guardando…` y bloquea dobles envíos mientras exista `.htmx-request`.

## Shell staff y títulos de vista

- `admin.php` mantiene la topbar de escritorio como navegación global: breadcrumb, búsqueda, notificaciones, launchpad y utilidades. La marca textual y los menús `CRM` / `Módulos` / `Acciones` no se duplican aquí.
- `views/partials/core_workspace_context_nav.php` compone la miga semántica PineUI de módulo + vista padre + vista actual. Los ancestros son enlaces directos con fallback HTML y HTMX; la página actual usa `aria-current="page"`. El tercer nivel requiere una vista `menu:false` con `parent_view`; no se declara desde el fragmento. Su catálogo procede de `GestorModulos::obtenerContextosNavegacionVistas()`, incluidos destinos internos autorizados; nunca usa `history.back()` ni un desplegable.
- La vista actual puede aparecer en la topbar sólo como ubicación (`aria-current="page"`), sin `h1`–`h6`. Cada superficie conserva el único título visible y semántico mediante CoreHero o su cabecera.
- Las altas rápidas y mounts `topbar.actions` permanecen en el panel lateral. `topbar.icons` queda reservado para utilidades persistentes a la derecha; `topbar.module_menu` deja de tener superficie de render en la topbar.

## Shell SPA de Configuración

- Shell: `views/configuracion.php`; destino canónico: `#config-seccion`.
- Navegación y acciones HTMX internas deben reemplazar únicamente ese destino y conservar `admin.php?view=configuracion&section=...` mediante `hx-push-url` o `window.CoreConfigSpa.reload(...)`.
- Primitive: `assets/js/core-config-spa.js`, con `window.CoreConfigSpa.request/reload` y evento `crm:configuration-updated` después del swap.
- Permisos y acceso de módulos: `views/modulos.php` usa el mismo destino cuando está montado bajo Configuración. No se permite hard refresh de navegador para asignar permisos, aplicar plantillas o guardar una opción.
- Excepción contextual: `configuracion_campos` puede usar `#main-content` al abrirse desde Clientes (`from=clientes`) para devolver el control a la superficie anfitriona; sigue siendo HTMX y no un hard refresh.
- Excepciones: una URL externa o un estado técnico irrecuperable puede navegar fuera del fragmento, pero debe ser explícito; no se usa como fallback funcional silencioso.

## Preservación de scroll SPA

- Primitive global: `assets/js/core-scroll-preservation.js`, expuesta como `window.CoreScrollPreservation` y cargada por `admin.php`.
- Contrato: conservar `#main-content.scrollTop/scrollLeft` durante `htmx:beforeRequest` → `htmx:afterSwap`/`htmx:afterSettle`; el valor se limita al nuevo tamaño disponible si la respuesta es más corta.
- Regla: no usar `show:window:top` ni `window.scrollTo({ top: 0 })` en una mutación normal -filtro, paginación, guardado-. La primitive neutraliza la compatibilidad heredada y decide ella.
- Excepción marcada: una superficie de NAVEGACIÓN lleva `data-scroll-allow-top="1"` y su swap empieza arriba. La llevan `#sidebar-clickup-shell`, `#sidebar-menu-container` y `[data-admin-settings-nav]`. Marcar un contenedor entero sólo es seguro mientras todo lo que sale de él cambie de pantalla; `tests/scroll_preservation_contract_test.php` lo vigila.
- Pruebas: `tests/scroll_navigation_reset_runtime_test.js` ejerce la primitive sobre un DOM real -navegar, cambiar de sección y filtrar- y comprueba en rojo que sin la marca vuelve el fallo.

## Navegación interna SPA

- Las acciones que sustituyen una superficie del CRM deben responder en el fragmento HTMX correspondiente, no cambiar el documento completo del navegador.
- Para cambiar de contexto se usa `HX-Retarget`, `HX-Reswap: innerHTML` y `HX-Push-Url` cuando proceda. El runtime de scroll conserva el punto donde se ejecutó la acción.
- `HX-Redirect` y `window.location` solo son válidos como salida externa, sesión expirada o recuperación técnica visible; nunca como camino normal de una mutación interna.

## Acentos, badges e indicadores

- Contrato: `CONTRATO_CORE_STATES.md`.
- Composición de bloque: `views/partials/core_state.php` para `empty`,
  `no_results` y `error` cuando la región no pueda usar el empty tabular de
  CoreList.
- La intención cromática se declara en el contenedor con `data-ds-accent`; se admiten `primary`, `info`, `success`, `warning`, `attention`, `danger`, `special` y `neutral`.
- Las piezas hijas usan `data-ds-accent-role`: `text`, `value`, `link`, `badge`, `icon` o `indicator`.
- Para una primitive completa usar `data-ds-component="badge"`, `icon-tile` o `progress`; el tema controla superficie, borde, radio, tamaño y color.
- `data-ds-tone` continúa como compatibilidad para superficies ya tintadas. Las superficies nuevas usan acentos por rol cuando la card debe permanecer neutral.
- El dominio conserva texto, severidad funcional, filtros, permisos y colores de catálogo cuando sean dato de negocio; CoreStates sólo puede gobernar geometría, accesibilidad, región y tono temable.
- Consumidores piloto: `views/prospectos.php` delega error operativo, vacío por
  filtros, vacío inicial y estado de columnas ocultas; `views/partials/clientes/lista.php`
  delega vacío inicial, cero resultados con filtros y columnas ocultas. No
  cambian rutas, consultas, filtros, permisos, fallback ni feedback HTMX.
- Guarda: `composer guard:core-states` valida sólo las superficies opt-in
  `prospectos-list` y `clientes-list`; no audita badges, indicators, loading,
  skeleton, progress ni feedback global.

## Estado seleccionado

- Primitiva: `ui_selectable_classes($forma)` y `ui_selected_attribute($cond, $semantica)` en `helpers.php`; piel en `assets/css/src/app.css`, bloque delimitado `INICIO/FIN PIEL SELECCIONADO` dentro de `@layer components`.
- Cubre lo que distingue a un hermano ACTIVO de los demás: pestañas, chips de filtro, controles segmentados, filas de navegación, tarjetas seleccionables y conmutadores. No cubre severidad, deshabilitado, ni un color que sea dato de negocio.
- Formas: `tab` (filete inferior), `chip` (superficie hundida y borde definido), `segment` (se eleva sobre una pista hundida), `row` (filete izquierdo), `card` (borde en color de acción) y `toggle` (no repinta; sólo marca, para el control que ya pasa por `ui_button_classes()`).
- El estado es un ATRIBUTO, no una clase. `selected` → `aria-selected` (pestaña u opción), `pressed` → `aria-pressed` (conmutador de filtro), `current` → `aria-current` (estás aquí de navegación), `data` → `data-selected` (envoltorio sin ARIA que encaje). Los cuatro comparten selector.
- El servidor lo imprime, Alpine lo enlaza (`:aria-selected="tab === 'x'"`) y el JavaScript lo conmuta (`setAttribute`). Ninguna de las tres familias vuelve a escribir clases de estado.
- Línea visual: gris por defecto; el activo se distingue por contraste y peso, y el color de acción aparece sólo como marca de posición. Sin rellenos saturados.
- Al migrar se retira el ternario COMPLETO del atributo `class`, incluidas las utilidades de color en reposo: `utilities` es capa posterior a `components` y ganarían a la piel.
- Origen adyacente: CorePines Tabs (`.core-pines-tabs__trigger[aria-selected="true"]`, `assets/css/core-pines.css`) ya resolvía su activo por el mismo atributo y conserva su hoja; CoreChat y el rail de ClickUp usan su propio `is-active`. No son piel escrita a mano y quedan fuera de la guarda, declarados.
- Excepciones declaradas donde el COLOR ES EL DATO y no la posición: los chips de insight de Clientes (`client_insight_filter_options()`, `views/clientes.php`: rojo y ámbar son severidad de riesgo), el par permitido/denegado del editor de permisos (`views/partials/grupo_permiso_editor.php`) y el filtro «Solo sin leer» de Tickets (`views/tickets.php`, ámbar de no leído). Migrarlos a la piel neutra les quitaría información; si algún día pasan, la primitiva necesitará un eje de tono.
- Guarda: `php tests/ui_selected_handwritten_guard_test.php`. Recorrido: `node tests/ui_selected_render_test.js`.

## Heroes y cabeceras de superficie

- Contrato: `CONTRATO_CORE_HERO.md`.
- Composición: `views/partials/module_hero.php`.
- Patrón: la vista declara `$moduleHeroTitle`, `$moduleHeroDescription`,
  `$moduleHeroKey` y `$moduleHeroActionsHtml`. CoreHero gobierna identidad,
  acento y slot de acciones de superficie; el dominio conserva permisos,
  endpoints, fallback, HTMX y textos de negocio.
- Orden de acciones: navegación contextual de superficie, utilidades
  autorizadas y acción primaria. Búsqueda, filtros, orden, columnas y
  paginación pertenecen a CoreList o al futuro contrato de toolbar, no al hero.
  Personalizar (edición de rejilla) tampoco: vive como icono minimalista
  inmediatamente encima del contenedor que edita (`.core-icon-trigger`, ver
  `CONTRATO_CORE_HERO.md`).
- Superficie y variantes: CoreHero siempre es transparente y reserva una
  separación tokenizada antes de la siguiente tarjeta. `$moduleHeroOnCanvas`
  publica `data-ds-surface="hero-canvas"` sólo para su geometría editorial;
  `hero` sigue disponible cuando se conserva la tipografía compatible, sin
  recuperar una banda blanca de tarjeta.
- Referencias: Hospitality usa el hero para la navegación principal del
  módulo y deja las subrutas operativas en una barra secundaria de iconos.
- Excepciones: cabeceras internas de sección, widgets embebidos y helpers de
  módulo que delegan en `module_hero.php` sin cambiar su API.

## Regla de alta de patrón

Un patrón nuevo se acepta solo cuando no existe uno aplicable y aporta reutilización real. La entrega debe incluir:

- implementación en la capa core apropiada;
- una primera adopción real;
- contrato de uso y excepciones;
- entrada en este catálogo;
- actualización de `FRAMEWORK.md` si expone una capacidad transversal.

Hasta entonces, la IA debe reutilizar la referencia existente más cercana, no crear alternativas estéticas.
