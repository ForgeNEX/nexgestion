# Plan de universalización UIX del core

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. El codigo del plan esta hecho;
> el documento va tres dias por detras del arbol.
> Evidencia de lo cerrado: `views/partials/core_form_field.php`, `core_form_choice.php`,
> `core_action.php`, `core_kpi_card.php` y `core_state.php` existen; las guardas
> `guard:core-form`, `guard:core-states` y `guard:core-list:columns-pilots` estan
> publicadas en `composer.json:68,69,72`; los ocho contratos citados existen con
> contenido real en `.voktty/architecture/`.
> FALTA:
> - Registrar las tres familias unificadas el 2026-09-07/08 que el plan no recoge:
>   `ui_button_classes()` (helpers.php:649), `ui_selectable_classes()` (:783),
>   `ui_selected_attribute()` (:834) y `ui_badge_skin_classes()` (:338).
> - Cablear en `composer.json` las cuatro guardas huerfanas que existen como test y
>   que nadie ejecuta: `tests/ui_button_handwritten_guard_test.php`,
>   `ui_badge_handwritten_guard_test.php`, `ui_selected_handwritten_guard_test.php`,
>   `ui_tab_bar_single_origin_guard_test.php`.
> - Absorber el residuo de `inventario-corepines-pineui.md`: Spotlight como Command (UIX-900).
> - `expense-composer-dialog` sigue sin migrar (declarado legacy).
> - Smoke autenticado de los dos modales de Gastos: NO EVALUABLE sin app y base de datos.
> SIGUIENTE PASO EXACTO: abrir `UIX-1100` con las familias `button-skin`, `selected-state`
> y `badges` sobre sus primitivas reales, y cablear sus cuatro guardas en `composer.json`.
<!-- /auditoria-planes -->

Estado: activo — UIX-R230 AssignmentPicker reutilizado en Tareas listado
Inicio: 2026-08-16  
Decisión actual: construir contratos obligatorios de interacción y presentación; no migrar NEXGestion a TailAdmin ni copiar vistas completas.

## Problema

El framework dispone de Theme V2, CorePines, CoreSelect, CoreList y compositores parciales, pero muchas vistas todavía deciden localmente el markup, el espaciado y los estados de una misma capacidad. Por ello un campo, una acción, una tabla o una selección de etiquetas cambia entre Clientes, Prospectos, Perfil y módulos aunque represente la misma interacción.

TailAdmin se usa como referencia local bajo licencia MIT. Su valor para este plan no es la apariencia aislada, sino la disciplina con la que repite una gramática estable de labels, controles, acciones, cards y tablas mediante partials y cadenas de clases idénticas.

El contrato marco de esta iniciativa vive en
`.voktty/architecture/CONTRATO_UIX_FRAMEWORK.md`. Ese documento gobierna el
ownership entre Theme V2, primitives core, compositores y dominios. Este plan
mantiene el estado, orden de adopción, pilotos y criterios de salida.

## Gate de alcance

- Objetivo: hacer que una capacidad UI tenga una única gramática declarativa y una única capa de presentación temable.
- Superficie inicial: formularios y acciones de `views/perfil.php`, más la familia de campos/acciones de Modal CorePines ya consumida por Clientes, Prospectos y Usuarios.
- Rutas permitidas en UIX-100: `views/partials/core_form_field.php`, `views/partials/core_action.php`, `views/perfil.php`, `assets/css/core-pines.css`, pruebas y documentación canónica.
- Rutas excluidas: acciones PHP, rutas, permisos, SQL, migraciones, datos, CoreSelect runtime, reglas de identidad y lógica de negocio de Clientes/Prospectos.
- Capacidades a reutilizar: Theme V2 `component.input`/`component.button.*`, Modal CorePines, CoreSelect y CoreIcons.
- Comportamiento a preservar: nombres de campos, endpoints, targets/swap HTMX, validación, máscaras, selección de tema/avatar, contraseña y foco/cierre de modales.
- Reglas: un consumidor declara intención; no aporta clases físicas para label, control o acción salvo una extensión contractual documentada.

## Contrato objetivo

```text
Theme V2 (tokens)
        ↓
Primitives core (gramática, estados, accesibilidad y lifecycle)
        ↓
Compositores: CorePines, CoreForm, CoreList, CoreDetail, CoreDashboardGrid
        ↓
Clientes, Prospectos, Perfil, Usuarios, Hospitality y módulos externos
```

Theme V2 conserva colores, radios, alturas, sombras y tipografía por tema. Las
primitives fijan estructura, densidad, jerarquía, foco, disabled, ayuda/error,
iconografía, portal, teclado y lifecycle. Las vistas sólo deciden datos,
semántica, layout contractual, permisos, endpoints y comportamiento de dominio.

## Reglas de expansión

- No se migra una vista por estética; se extrae o adopta una capacidad repetible.
- Una capacidad estable exige contrato, consumidor real, prueba y regla de
  adopción.
- Un dominio conserva rutas, payloads, permisos, SQL y fallback HTML/HTMX.
- Un cambio visual transversal se hace en Theme V2, CSS core o partial core,
  nunca en cada vista.
- TailAdmin se consulta para detectar familias y disciplina de composición, no
  como fuente de runtime.
- Cada fase cierra con una guarda o criterio claro para no volver al patrón
  local en superficies adoptadas.

## Fases

### UIX-000 — Inventario y decisión

Estado: cerrado.

- Comparar formularios, botones y tablas de TailAdmin con Theme V2, CorePines, CoreList y consumidores reales.
- Confirmar que los tokens existentes no sustituyen un contrato de markup.
- Registrar la separación entre capacidad, composición y piel.

### UIX-100 — CoreForm y CoreAction

Estado: cerrado en código; smoke autenticado pendiente. La corrección posterior de regresiones extiende sus adapters a CoreTagify/CoreRichEditor y añade un bridge automático para controles nativos heredados dentro de Modal CorePines, de modo que la gramática se propaga sin migración vista a vista.

- Crear partials declarativos para campos y acciones.
- Centralizar label, control, ayuda/error, required, readonly, disabled, foco e icono.
- Hacer que las clases heredadas `core-pines-modal__field`, `__input` y acciones sean aliases de la misma gramática, sin romper consumidores actuales.
- Migrar Perfil como consumidor explícito y mantener Clientes/Prospectos/Usuarios como consumidores compatibles mediante CorePines.
- Añadir pruebas de render, escape, variantes y adopción.
- CoreChoice cubre checkbox/radio con input nativo, variantes `compact`/`card` y bridge automático de Modal settings; FilePond y elecciones complejas continúan como primitives especializadas.

### UIX-200 — CoreList visual completo

Estado: estable; depende de UIX-100 y del plan CoreList vigente.

- Normalizar toolbar, búsqueda, filtros, cabecera, celdas, badges, acciones y estados vacíos. La primera entrega fija geometría de tabla v2 en Theme V2, pero la validación visual de Notas/Pizarras confirmó que no basta: ambas siguen usando `$coreListRowsHtml` con `<tr>/<td>` de dominio y eluden el renderizador de `ListColumn`. CoreList ya ofrece `columns` opt-in y los tipos `text`, `meta`, `badge` y `entity`; la receta `standard` centraliza jerarquía meta, grupos de badges y columna de acciones no configurable. Hospitalidad → Habitaciones fue el primer piloto real y Hospitalidad → Estancias el segundo: ambos usan `columns`; Estancias valida además `ListAction::post()` para mutaciones con fallback HTTP. Sus smoke visuales/HTMX autenticados fueron validados, por lo que el contrato queda estable para adopciones nuevas; las migraciones heredadas siguen siendo explícitas y por lote.
- El dominio entregará datos y tipos de celda, no HTML visual arbitrario salvo una extensión registrada.
- Adoptar dos listados funcionalmente distintos antes de declarar estable el contrato.

### UIX-300 — Capacidades de dominio repetidas

Estado: estable tras validación autenticada de Clientes y Prospectos.

- Inventario inicial: Clientes y Prospectos tienen catálogos, tablas de asignación, acciones, permisos y semántica de creación masiva distintos (`client_tags`/`client_tag_assignments` frente a `prospect_labels`/`prospect_label_assignments`). No se unifican datos ni endpoints.
- Evidencia de interacción repetida: ambas listas construyen localmente un popover portalizado, calculan selección desde la fila, alternan asignar/quitar por `fetch` y recargan el fragmento; hoy difieren en escape, lifecycle y presentación.
- Decisión: extraer una primitive de selector de asignación por fila que reciba `anchor`, catálogo normalizado, IDs asignados y callbacks ya autorizados. El core gobierna portal, cierre, teclado, foco, selección y escape; cada dominio conserva endpoint, payload, permiso, feedback, recarga, gestión del catálogo y operaciones masivas.
- Excluidos del primer corte: CRUD de catálogos, creación de etiqueta al asignar, filtros, etiquetas de Tareas/Tickets/Notas, acciones masivas y cambios de SQL/migraciones.
- `CorePines.openAssignmentPicker()` es la primitive resultante: recibe `anchor`, `title`, items normalizados, `onToggle` y opcionalmente `closeOnToggle`; el runtime crea un único portal, aplica tema, no interpola etiquetas como HTML, valida el color opcional, gestiona teclado/foco/cierre, estado vacío y espera del callback. Clientes y Prospectos conservan `assign_tag/remove_tag` y `assign_label/remove_label` respectivamente, incluido feedback y recarga. El detalle/listado de Tickets y el listado de Tareas adoptan la misma primitive con `closeOnToggle: false` cuando necesitan alternancia múltiple sin reabrir.

### UIX-400 — Adopción y guardas

Estado: matriz de adopción cerrada; primera guarda CoreList ejecutada para
pilotos `columns`.

- `core-form-guard.php` detecta nuevos controles/acciones con gramática local en superficies migradas; aplicar su lista de archivos de forma incremental, no sobre todo el legado.
- Añadir una matriz de adopción por familia: `forms`, `lists`, `detail`,
  `overlays`, `selectors`, `toolbar`, `hero`, `dashboard`, `states`.
- La matriz vive en `matriz-adopcion-uix-framework.md`: separa consumidores
  comprobados, legado, excepciones, riesgo y guardas por familia. Propone como
  siguiente lote una guarda CoreList limitada a Habitaciones y Estancias,
  ambos pilotos v2 declarativos ya verificados.
- `UIX-401` extiende `core-list-guard.php` con
  `--require-columns-surface=<id>` y Composer publica
  `guard:core-list:columns-pilots` sobre `hospitality-units` y
  `hospitality-stays`. La guarda es opt-in por superficie y no inspecciona
  legado ni otros listados del archivo.
- Crear guardas pequeñas por contrato cuando haya al menos una superficie
  adoptada y una excepción documentada.
- Exigir primitive oficial en el catálogo y registro de capacidades antes de
  aceptar nuevas variantes.
- Verificar que las guardas no bloquean legado fuera de la lista declarada.

### UIX-500 — Hero, navegación local y acciones de superficie

Estado: contrato inicial estable; guardas pendientes.

- `CONTRATO_CORE_HERO.md` formaliza `views/partials/module_hero.php` como
  CoreHero/ModuleHero: titulo, descripcion, clave semantica, slot de acciones,
  embedding de Espacios y supresion para widgets.
- Espacios valida el patron de shell persistente: el hero global no se
  sustituye y las vistas alojadas usan `space-module-nav` como navegacion
  secundaria dentro de `#espacios-module-content`.
- Hospitality valida el patron de modulo operativo: la navegacion principal se
  inyecta en `$moduleHeroActionsHtml` y las subrutas internas viven bajo el hero
  como acciones compactas con tooltip.
- Se mantiene el topbar como shell global. Filtros, orden, columnas,
  paginacion y toolbar no suben al hero.
- No se crea guarda en este tramo; una futura guarda solo podra activarse sobre
  superficies declaradas como adoptadas y no sobre cabeceras internas o legacy.

### UIX-600 — Toolbar y filtros fuera de tabla

Estado: frontera documentada; Copy y Dropdown anclado implementados; Popover y
guarda pendientes.

- `CONTRATO_CORE_TOOLBAR.md` formaliza `CoreToolbar` como contrato de frontera:
  la unica toolbar estable es la de CoreList; fuera de tabla no se crea partial
  ni runtime hasta demostrar dos consumidores no tabulares equivalentes.
- CoreHero conserva identidad, navegacion contextual, utilidades globales y CTA;
  busqueda, filtros, orden, columnas y reset de listas permanecen en CoreList.
- Se contrastaron DashboardGrid, agenda de Hospitality y calendarios
  FullCalendar. Tienen controles de panel/proveedor distintos, por lo que no
  autorizan una API comun cerrada.
- Una futura primitive debera separar `context`, controles principales,
  secundarios, utilidades, accion primaria y feedback, preservando rutas,
  permisos, parametros, fallback y HTMX del dominio.

### UIX-700 — KPI, cards y dashboards mixtos

Estado: familia standalone adoptada en los once KPI del Dashboard CRM y los
tres KPI de Gastos; smoke del Dashboard validado, smoke de Gastos y guarda
opt-in pendientes.

- `CONTRATO_CORE_KPI_CARD.md` formaliza `CoreKpiCard` como contrato de frontera:
  CoreDashboardGrid gobierna flujo/persistencia/editor; CoreKpiCard gobierna
  label, valor, unidad, comparación visual y navegación. Tooltip, badge y
  progreso dejan de formar parte de la tarjeta compacta.
- Se contrastaron Dashboard CRM, Intranet y Gastos. La repeticion justifica una
  familia reutilizable; Dashboard CRM adopta sus once KPI y Gastos sus tres
  KPI financieros fuera de GridStack mediante la misma primitive.
- Theme V2 ya expone `component.dashboardGrid.kpi`, `component.card` y acentos
  semánticos; el dominio conserva cálculos y comparativas,
  formato, filtros, moneda, permisos, rutas, fallback y HTMX.
- El Dashboard CRM usa el modo selección estándar de CoreDashboardGrid: orden
  de catálogo, tamaños responsive y persistencia exclusiva de visibilidad, sin
  drag, resize, huecos de coordenadas ni carga de GridStack. Gastos mantiene su
  grid CSS local. Ambos usan altura por contenido y contención horizontal.
- El runtime usa `views/partials/core_kpi_card.php`, conserva el
  fallback `admin.php`, el `hx-get` hacia la lista de Clientes y el wrapper de
  CoreDashboardGrid; Gastos conserva sus filtros, cálculo, signo y formato. La
  primitive no calcula datos ni decide permisos.

### UIX-800 — Estados, badges e indicadores

Estado: runtime piloto y guarda opt-in publicados.

- `CONTRATO_CORE_STATES.md` formaliza `CoreStates` como contrato de frontera:
  empty, no_results, error, loading, skeleton, badge, indicator, progress y
  feedback.
- `views/partials/core_state.php` publica una composición mínima de estados de
  bloque con `data-core-state`, región declarada, roles ARIA, `aria-live`,
  iconografía decorativa y tono Theme V2.
- Se contrastaron CoreList empty tabular, feedback HTMX global, badges
  semánticos Theme V2, `ListColumn::badge()`/`ui_render_badge()` y los estados
  reales de Prospectos.
- Prospectos adopta el partial para error operativo, cero resultados por
  filtros, vacío inicial y estado inline de columnas ocultas sin cambiar rutas,
  consultas, filtros, permisos, fallback ni feedback HTMX.
- Clientes adopta el partial para vacío inicial, cero resultados con filtros
  activos y estado inline de columnas ocultas sin cambiar rutas, consultas,
  filtros, permisos, acciones, paginación ni feedback HTMX.
- `tools/refactor-audit/core-states-guard.php` y `composer guard:core-states`
  validan por opt-in `prospectos-list` y `clientes-list`: contrato mínimo del
  partial, delegación en `core_state.php` y ausencia de markup local conocido de
  estados de bloque.
- Decisión: no crear guarda global. CoreList conserva su empty de tabla, el
  shell conserva el feedback HTMX global y Theme V2 conserva
  acentos/componentes; el dominio mantiene texto, filtros, severidad funcional,
  permisos, endpoints y colores de catálogo cuando sean dato de negocio.
- La siguiente adopción segura debe partir de smoke autenticado de Prospectos y
  Clientes y después elegir una familia pendiente (`loading`, `skeleton`,
  badge/indicator/progress o feedback) sólo con consumidor real.
- Smoke manual posterior a UIX-801 validado por el usuario: los estados de
  Prospectos y Clientes parecen correctos. La siguiente decisión ya no debe
  repetir esta validación salvo regresión observable.

### UIX-900 — Overlays avanzados y menús

Estado: runtime CorePines estable para overlays adoptados; guarda y migración
de legado pendientes.

- `CONTRATO_CORE_OVERLAY_MENU.md` formaliza `CoreOverlayMenu` como contrato de
  frontera para overlays ligeros, menús anclados y utilidades de interacción.
- Se contrastaron CorePines Modal, Slideover, ContextMenu, Tabs,
  AssignmentPicker, Tooltip, Hover Card y Toast contra Dropdown, Popover
  genérico, Accordion, Command, Banner, Switch y Copy to Clipboard.
- Decisión inicial: Dropdown Menu, Popover acotado y Copy to Clipboard eran
  candidatos CorePines P1. UIX-R100 implementa Copy y UIX-R200 implementa
  Dropdown anclado con `views/tickets_view.php#ticket-detail-more-btn` como
  consumidor real. UIX-R210/R220/R230 reutilizan AssignmentPicker para
  etiquetas de Tickets y Tareas, por lo que esas superficies no justifican
  Popover genérico. Popover acotado permanece pendiente. Command pertenece al
  shell/Spotlight, Banner a avisos persistentes/CoreStates/Notificaciones y
  Switch a CoreChoice/native input salvo evidencia de una primitive accesible
  repetida.
- No se crea guarda global. Una futura adopción debe empezar por un consumidor
  real: filtros/ayuda que no quepan en AssignmentPicker, o Spotlight como
  Command. Otros dropdowns se migrarán por lote explícito a la primitive
  existente que corresponda, no por búsqueda global.
- UIX-R240 corrige el contrato geométrico de Modal CorePines: la viewport no
  desplaza, el cuerpo es la única región scrollable y el scrollbar nativo se
  oculta sin desactivar rueda/teclado. `views/partials/gestion_gastos.php`
  adopta ese contrato para la gestión de categorías, conserva Alpine/HTMX y
  elimina el `<dialog>` nativo y su listado con scroll anidado.
- La regresión vive en `tests/gastos_modal_scroll_contract_test.php` y se
  publica con `composer test:core-pines:modal`, junto con runtime y contrato
  general de Modal. Los `<dialog>` legacy conservan scroll usable y scrollbar
  oculto mientras migran por lotes.
- UIX-R241 migra también `expense-form-dialog` de alta/edición en
  `views/partials/gestion_gastos.php` a Modal CorePines. Conserva el endpoint,
  los diez nombres de campo, el foco inicial, CoreSelect, CoreDatepicker y el
  refresco HTMX; `tests/gastos_expense_form_modal_contract_test.php` protege
  la estructura y el ciclo de montaje. `expense-composer-dialog` permanece
  legacy porque combina Alpine, tabla dinámica, vista previa y media picker.

### UIX-1000 — Módulos externos y contrato de adopción

Estado: cerrado documentalmente, 2026-08-16.

- `CONTRATO_UIX_MODULOS_EXTERNOS.md` publica la frontera interna: el módulo
  conserva manifest, SQL, permisos, endpoints, textos, payloads, cálculos,
  hooks, migraciones y motores verticales; el core conserva primitives, Theme
  V2, wrappers, foco, teclado, portal, geometría, lifecycle HTMX y guardas.
- `modules/STACK_CORE_UI.md`, `modules/README.md`, `modules/INICIAR_IA.md` y
  `modules/EXTERNAL_DEV_GUIDE.md` publican la parte distribuible para
  desarrolladores externos.
- La adopción se declara por familia como `adopted`, `compatible`, `legacy` o
  `exception` en el README local del módulo.
- Evidencia real contrastada: `modules/escuela_natacion/README.md` y sus
  pruebas `tools/uix_v2_contract_test.php` / `tools/uix_v2_render_test.php`.

## Criterios de salida del programa

- Cada familia repetible tiene un dueño core explícito o una excepción
  documentada.
- Las vistas nuevas no crean variantes locales de capacidades cubiertas.
- Al menos CoreForm, CoreList, CoreDetail, CorePines overlays y estados
  compartidos tienen guardas o pruebas de adopción.
- Theme V2 gobierna la piel de primitives y compositores.
- Los contratos HTMX, rutas, permisos, datos y fallback permanecen en dominio.
- La continuidad indica siempre el siguiente consumidor por capacidad, no por
  preferencia visual.

## Referencia y licencia

- Código consultado: `PROMPTS/referencias/tailadmin-free-tailwind-dashboard-template-main/`.
- Fuente upstream declarada por el usuario: `https://github.com/TailAdmin/tailadmin-free-tailwind-dashboard-template`.
- Licencia local: MIT, copyright 2023 TailAdmin.
- En UIX-100 se adopta la gramática de interacción observada; no se copian assets, fuentes, SVG ni bloques sustanciales. Cualquier copia sustancial futura debe conservar el aviso MIT correspondiente.

## Siguiente paso exacto

UIX-R241 queda implementado con Categorías y alta/edición como consumidores
CorePines en Gastos. Siguiente paso exacto: smoke autenticado de ambos modales
en escritorio y móvil; comprobar apertura de alta y edición, foco, selects de
Cliente/Prospecto, Datepicker, scroll de página bloqueado, rueda/teclado sin
barra nativa, acciones fijas, cierre por X/Cancelar/Escape y guardado HTMX. Si
pasa, migrar explícitamente `expense-composer-dialog` en un lote separado por
su tabla dinámica, preview, Alpine y media picker, antes de crear una guarda
de adopción.
