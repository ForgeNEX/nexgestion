# Contrato CorePines — catálogo PineUI

Estado: inventario base y contrato de adopción, 2026-08-08.

Actualización UIX-R231, 2026-08-17: `CorePines.openDropdownMenu()` queda
publicado como menú de acciones anclado y `CorePines.openAssignmentPicker()`
cubre etiquetas en Clientes, Prospectos, Tickets y Tareas. AssignmentPicker
permite scroll interno de listas largas sin disparar cierre exterior; el scroll
del documento/viewport, `Escape`, resize y clic exterior siguen cerrando.
Popover acotado, Command, Banner y Switch siguen gobernados por
`CONTRATO_CORE_OVERLAY_MENU.md` antes de ampliar runtime.

Actualización 2026-09-08 (c): la regla de cierre de las superficies flotantes
ancladas -menú de acciones, selector de asignación, ficha flotante y globo de
ayuda- se escribe UNA sola vez y las cuatro la consumen. Cada superficie se
declara en `FLOATING_SURFACES` (raíz y selector de panel) y registra su ancla al
abrir con `rememberFloatingAnchor()`; el cierre se decide con
`scrollOrphansFloating()` -no nace dentro del panel y el ancla se ha movido- y
`clickLeavesFloating()` -no nace dentro del panel ni sobre el ancla-. `resize` se
mide con el mismo criterio que `scroll`: sin ancla registrada, cualquiera de los
dos cierra, que es el caso del menú contextual abierto en un punto.

Lo que esto corrige: la ficha flotante y el globo de ayuda tenían cuatro oyentes
en fase de captura SIN NINGUNA condición -cerrar ante cualquier clic y cualquier
desplazamiento-, y los tres `resize` cerraban también sin condición. Eso es el
mismo defecto que ya se había arreglado para el selector, sin llegar a ellos: el
desplazamiento que provoca la propia apertura los mataba en el fotograma en que
nacían, y un clic dentro de la ficha -que trae enlaces, copiar y valoración- la
cerraba y le vaciaba el contenido antes de que el botón respondiera.

El globo de ayuda NO hereda la regla entera, y la diferencia está escrita en el
código: su vida la gobiernan el puntero y el foco (`mouseenter`/`focus` lo abren,
`mouseleave`/`blur` lo cierran con retardo), así que del "clic fuera cierra" sólo
conserva la parte que sigue teniendo sentido -un clic ajeno a él y a lo que
describe-; el clic sobre su propio disparador es el que lo abre en pantallas
táctiles y no puede cerrarlo.

Actualización 2026-09-08 (b): el cierre por desplazamiento deja de ser "cualquier
scroll" y pasa a ser "un scroll que MUEVE el ancla". El motivo del cierre es que
un panel anclado queda huérfano cuando su ancla se va; un contenedor puede
emitir `scroll` sin mover nada -es lo que hace el navegador al enfocar algo que
ya está a la vista- y cerrar ahí mataba el menú en el mismo fotograma en que
nacía. `openAssignmentPicker()` anota la posición del ancla al abrir, de forma
síncrona, y sólo cierra si ha cambiado. Además, el foco de apertura de los
paneles flotantes usa `preventScroll` -el panel ya se coloca dentro del viewport,
no hace falta desplazar nada para revelarlo- y el menú de acciones deja de
cerrarse cuando el desplazamiento es el de su propia lista.

Actualización 2026-09-08: `openAssignmentPicker()` deja de cerrarse en silencio
cuando el catálogo llega vacío. Antes exigía `emptyMessage` para no
desaparecer, y sin él un botón anclado respondía al clic sin levantar nada ni
dejar rastro en el DOM —el fallo reportado en la columna Etiquetas de la tabla
de Clientes en un espacio sin etiquetas creadas—. `emptyMessage` vuelve a ser
personalización y se suma `emptyAction` para salir del vacío. `openContextMenu()`
y `openDropdownMenu()` conservan su cierre con lista vacía: sus items los compone
la vista en el propio manejador, así que "vacío" significa "ninguna acción
aplica" y no un catálogo que aún no existe.

## Propósito

`CorePines` es la fachada UI del CRM para adoptar patrones de [Pines UI](https://devdojo.com/pines/docs/introduction) sin repartir snippets Alpine/Tailwind, CSS local ni dependencias externas por las vistas. El contrato permite que el core, los módulos y los agentes conozcan el catálogo disponible y decidan, antes de escribir vanilla, si deben reutilizar un primitive existente, componer uno nuevo o dejar el patrón fuera por no aportar valor al CRM. Los modales CorePines tienen un único scroll interno en el cuerpo: la viewport exterior permanece fija, el scrollbar nativo se oculta sin desactivar rueda/teclado y las acciones quedan fuera de la región desplazable.

Pines es una biblioteca de ejemplos y elementos construidos con AlpineJS y TailwindCSS; no es un runtime que deba cargarse completo. El repositorio oficial se publica bajo MIT y su snapshot de referencia para este inventario es `thedevdojo/pines` commit `58ef28b` (2025-08-23). La fuente local de licencia y procedencia es `assets/vendor/pines/README.md` y `assets/vendor/pines/LICENSE.md`.

## Fuentes y alcance del inventario

- Catálogo oficial: los 42 elementos publicados en `data.json` y enlazados desde la documentación de Pines.
- Material adicional del repositorio: `combobox`, `full-screen-menu`, `sticky-header`, `table-of-contents` y `marquee-additional`. Se registran como plantillas auxiliares no catalogadas; no se presentan como contrato oficial.
- Bloques de marketing (headers, navigations, heros, pricing, etc.) quedan catalogados en este documento como patrones de superficie, no como primitives runtime del CRM. Se podrán consultar como referencia visual, pero requieren una necesidad de producto concreta y deben conservar la frontera del editor o módulo que los consume.
- Los ejemplos oficiales son material de referencia, no código para pegar literalmente: sus imágenes, vídeos, CDN, nombres de estado, z-index y textos de demostración no pasan al CRM.

## Reglas del contrato

1. `window.CorePines` es la única fachada pública para capacidades PineUI que el CRM centralice.
2. No cargar Pines completo, Alpine plugins ni CDN sólo para usar un elemento. Las dependencias deben ser locales, diferibles y declaradas en el wrapper correspondiente.
3. Todo mount debe tolerar `DOMContentLoaded`, swaps HTMX y scopes parciales. El binding debe ser idempotente.
4. El marcado visible consume tokens Theme V2 y primitives core; no copia una paleta fija de la demo de Pines.
5. Los overlays deben respetar foco, `Escape`, backdrop, `aria-*`, scroll del body y la capa global del shell. `x-teleport="body"` de una demo no es por sí mismo el contrato del CRM.
6. El feedback HTMX del servidor sigue teniendo una única fuente de verdad. `CorePines.toast()` se reserva para flujos locales que no pasan por el parser global.
7. `openSlideover({ html })` sólo recibe HTML confiable ya generado por el servidor o una plantilla controlada. No insertar HTML crudo procedente de usuario, API externa o modelo.
8. Los componentes de negocio con entidades, permisos, endpoints o persistencia conservan esas reglas fuera del primitive visual. `CorePines` no crea rutas ni tablas para resolver una demo.
9. Una capacidad nueva se implementa cuando existe un consumidor real, se prueba en un caso representativo y se registra en este documento, `FRAMEWORK.md` y `REGISTRO_CAPACIDADES.md`.
10. Ninguna primitiva PHP se invoca dentro de un `<script>` sin imprimirla. `ui_button_classes('primary')` suelto en un bloque de JavaScript no es PHP: el navegador lo lee como una función que no existe y el bloque **entero** muere con un `ReferenceError`, sin error de PHP ni página en blanco. La única forma válida es la isla: `<?php echo json_encode(ui_button_classes('primary')); ?>`.
11. El JavaScript de un fragmento se acota a su raíz y es seguro de reejecutar tras un swap HTMX. Nada de oyentes globales de `document`/`window` añadidos en cada swap: el segundo swap abre el modal dos veces.

## Ejemplos mínimos completos para un módulo

Las tablas de esta página describen la API. Estos dos bloques son lo que se copia.

### Modal de alta o edición

```php
<?php if ($abrirFormulario): ?>
<div id="mm-item-modal"
     data-core-pines-modal-root="1"
     data-core-pines-modal-variant="settings"
     data-core-pines-modal-size="wide"
     hidden
     aria-hidden="true"
     class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
    <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
    <div class="core-pines-modal__viewport">
    <section role="dialog" aria-modal="true" aria-labelledby="mm-item-modal-title" tabindex="-1"
             data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
        <header class="core-pines-modal__header">
            <div>
                <h3 id="mm-item-modal-title" class="text-xl font-display font-bold text-primary">Nuevo item</h3>
                <p class="mt-1 text-sm text-secondary">Datos basicos del item.</p>
            </div>
            <a href="admin.php?view=mi_modulo_items"
               data-core-pines-modal-close="1"
               hx-get="router.php?view=mi_modulo_items"
               hx-target="#main-content" hx-swap="innerHTML"
               hx-push-url="admin.php?view=mi_modulo_items"
               class="core-pines-modal__close" aria-label="Cerrar">&times;</a>
        </header>
        <form method="post"
              action="router.php?view=mi_modulo_items&action=create_item"
              hx-post="router.php?view=mi_modulo_items&action=create_item"
              hx-target="#main-content" hx-swap="innerHTML"
              hx-push-url="admin.php?view=mi_modulo_items"
              class="core-pines-modal__form">
            <div class="core-pines-modal__body grid gap-4 md:grid-cols-2">
                <div>
                    <label for="mm-nombre" class="<?php echo s(ui_field_label_classes()); ?>">Nombre</label>
                    <input id="mm-nombre" type="text" name="nombre" required
                           class="<?php echo s(ui_field_classes('text')); ?>">
                </div>
            </div>
            <div class="core-pines-modal__footer">
                <a href="admin.php?view=mi_modulo_items"
                   data-core-pines-modal-close="1"
                   hx-get="router.php?view=mi_modulo_items"
                   hx-target="#main-content" hx-swap="innerHTML"
                   class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">Cancelar</a>
                <button type="submit"
                        class="<?php echo s(ui_button_classes('primary', 'md')); ?> core-pines-modal__primary-action inline-flex">Guardar</button>
            </div>
        </form>
    </section>
    </div>
</div>
<script data-fragment-script="mm-item-modal">(function(){var r=document.getElementById('mm-item-modal');if(!r||!window.CorePines)return;window.CorePines.mountModals(r.parentNode||document);window.CorePines.openModal(r,{initialFocus:'[name="nombre"]'});}());</script>
<?php endif; ?>
```

Lo que hace que ese bloque funcione y no otro parecido:

- `core-pines-modal__*` son **ganchos estructurales**, no piel. La piel del campo la da `ui_field_classes()` y la del botón `ui_button_classes()`; los alias `core-pines-modal__input` y `core-pines-modal__primary-action` sólo se conservan como nombre estable (el indicador de envío HTMX cuelga de `.core-pines-modal__primary-action.htmx-request`).
- El cierre y el cancelar llevan `href` **y** `hx-get`: el fallback documental es parte del contrato.
- El `<script>` está acotado a su raíz, es idempotente y **no invoca ninguna primitiva PHP**.
- El servidor decide si el modal existe (`$abrirFormulario`); el cliente no lo oculta con `.hidden`.

### Barra de pestañas o de secciones

Dos vocabularios distintos y no intercambiables:

- **CorePines Tabs** (`data-core-pines-tabs*`) para paneles conmutados dentro de la misma vista.
- **`ui_selectable_classes()`** para el ESTADO seleccionado de cualquier disparador —incluidos los triggers de CorePines Tabs, que ya consumen el mismo contrato de atributo—.

```php
<div class="ui-selectable-track inline-flex max-w-full flex-wrap items-center gap-1 rounded-md p-1 align-middle">
    <?php foreach ($secciones as $seccion):
        $activa = $seccion['view'] === $vistaActual; ?>
        <a href="admin.php?view=<?php echo s($seccion['view']); ?>"
           hx-get="router.php?view=<?php echo s($seccion['view']); ?>"
           hx-target="#main-content" hx-swap="innerHTML"
           hx-push-url="admin.php?view=<?php echo s($seccion['view']); ?>"
           <?php echo ui_selected_attribute($activa, 'current'); ?>
           class="<?php echo s(ui_selectable_classes('segment')); ?> inline-flex h-8 items-center rounded-md px-3 text-xs font-semibold">
            <?php echo s($seccion['label']); ?>
        </a>
    <?php endforeach; ?>
</div>
```

Las tres piezas son obligatorias y ninguna sustituye a otra:

1. **La pista.** `ui-selectable-track` en el CONTENEDOR. La forma `segment` marca lo activo pintándolo del blanco de tarjeta y elevándolo; sobre un contenedor blanco eso es blanco sobre blanco. **La barra parece migrada y no se distingue nada, sin ningún error.** Antes de esta clase, once de veintiuna barras del core estaban en ese estado.
2. **El gancho.** `ui_selectable_classes($forma)`. No devuelve la piel: el estado cambia en ejecución y una cadena de clases sólo cubriría la familia del servidor. La piel vive en `@layer components` de `assets/css/src/app.css` y selecciona por ATRIBUTO, así que Alpine (`:aria-selected="..."`) y JavaScript (`setAttribute`) accionan exactamente la misma.
3. **El atributo.** `ui_selected_attribute($cond, 'selected'|'pressed'|'current'|'data')`. La ARIA correcta depende del control: `aria-selected` para un `role="tab"`, `aria-pressed` para un conmutador de filtro, `aria-current` para un enlace a la vista que ya se ve. Emitir la equivocada es peor que no emitirla.

La GEOMETRÍA —alto, relleno, radio, tipografía— se queda en el marcado; la primitiva no la declara. Una barra sin `h-8 px-3` sale sin caja.

`segment` frente a `tab`: `tab` marca con un filete inferior y necesita una LÍNEA BASE (`border-b`) en el contenedor; `segment` marca elevándose y necesita una PISTA. Si el contenedor no tiene ni una ni otra, el sitio no ha elegido todavía y hay que dárselo antes de pintar nada.

### Lo que NO hay que hacer

1. **Escribir la piel del modal o de sus controles a mano** (`rounded-md border border-secondary/20 bg-neutral px-3 py-2 text-sm`). Es el dialecto más repetido de `modules/` y la razón de que `core-pines-modal__input` siga vivo, acotado con `:not(.ui-field)`.
2. **Usar un matiz de la paleta de Tailwind** (`bg-emerald-500/10`, `text-slate-700`) para el modal, el aviso o la pestaña activa: no responde al tema.
3. **Componer la clase por interpolación** (`'bg-' . $tono`): Tailwind no la extrae, el elemento se queda sin piel y no hay error.
4. **Llamar a una primitiva dentro de un `<script>` sin imprimirla** (regla 10). Es lo que tumbó el calendario: `ReferenceError`, bloque entero muerto, ningún síntoma en el servidor.
5. **Pintar la barra `segment` sin pista**, o resolver el estado activo con un ternario que devuelva clases de color: `utilities` es capa posterior y ganaría a la piel de la primitiva.
6. **Duplicar el toast.** El feedback de servidor viaja en `data-action-feedback` / `data-feedback-type` / `data-feedback-message` y el runtime global de `admin.php` lo convierte en el único toast. `CorePines.toast()` es sólo para flujos locales que no pasan por ese parser.

### Referencia viva

`modules/_plantilla/` compone el modal, la barra de secciones y el portador de feedback exactamente así. `php modules/_plantilla/tools/plantilla_contract_test.php` afirma, entre otras cosas, que ninguna primitiva viaja dentro de un `<script>` sin imprimir y que toda barra `segment` declara su pista.

## Estado de adopción

- **Existente:** ya hay contrato runtime compatible en `assets/js/core-pines.js`.
- **Equivalente core:** existe otro wrapper contractual que resuelve mejor el caso CRM; no duplicar la versión raw de Pines.
- **Pendiente:** el catálogo es conocido, pero todavía no hay primitive pública CorePines para ese patrón.
- **Composición visual:** se puede usar markup Tailwind siguiendo patrones canónicos, sin runtime nuevo.
- **Especializado:** útil sólo para una necesidad concreta (editor, marketing, multimedia o canvas); no entra en el barrido general sin consumidor.
- **Auxiliar no catalogado:** plantilla encontrada en el repositorio oficial, registrada para conocimiento, no considerada elemento oficial del catálogo.

## API CorePines actualmente publicada

La implementación actual expone estas capacidades. Sus contratos funcionales reales son los del código, no una equivalencia automática con los snippets de Pines:

| Capacidad | Entrada pública | Particularidad CRM |
| --- | --- | --- |
| Toast | `CorePines.toast({ type, message, duration, actorName, avatarUrl, actorInitials })` | deduplicación breve, tipos `success/error/warning/info`, texto escapado y actor opcional; el toast HTMX global sigue siendo la fuente principal |
| Montaje global | `CorePines.mountAll(root)` | remonta de forma idempotente ratings, hover cards, tooltips, tabs, modales y los runtimes `CoreSelect`/`CoreList` disponibles; debe invocarse después de `htmx:afterSwap` y `htmx:afterSettle` cuando una vista compuesta lo necesite |
| Select PineUI | `CorePines.mountSelect(root)` / `CoreSelect.mount(root)` sobre `select[data-core-select-engine="pines"]` | trigger, búsqueda y listbox locales sobre el `<select>` fuente; conserva `FormData`, validación, reset y eventos sin cargar Virtual Select |
| Tooltip | `data-core-pines-tooltip="1"`, `data-tooltip-content`, `data-tooltip-placement`; opcionales `data-tooltip-title`, `data-tooltip-variant="navigation"`, `data-tooltip-click="passthrough"`; `openTooltip(anchor, options)` | hover y foco; click abre por defecto, `passthrough` deja ejecutar el control y cierra el globo; posiciones `top`/`right`/`bottom`/`left` con fallback de viewport |
| Modal | `data-core-pines-modal-root="1"`; `openModal(target, { initialFocus })`, `closeModal(target)`, `mountModals()`; opcional `data-core-pines-modal-dismissible="false"` | dialog accesible portalizado a `document.body`, foco inicial/retorno, trampa de Tab, backdrop/viewport fija y `Escape`, un único scroll interno del cuerpo, bloqueo de scroll y montaje HTMX idempotente. El backdrop y la viewport no cierran el diálogo; `Escape` sí, salvo `data-core-pines-modal-dismissible="false"`, que exige cierre explícito. En `settings`, el montaje aplica los bridges CoreForm y CoreChoice a controles nativos legacy sin tocar valor, eventos o HTMX; archivos y wrappers enriquecidos permanecen excluidos. Las acciones canónicas son `core-pines-modal__primary-action`, `__secondary-action` y `__danger-action`; Theme V2 les aporta tokens de botón/modal. El selector universal de Medios es el caso anidado de referencia y no debe manipularse con `.hidden` desde sus llamadores. Las superficies `<dialog>` legacy conservan scroll usable sin scrollbar nativo visible mientras migran al markup contractual. |
| Hover card | `data-core-hover-card="1"`, `data-hover-entity-type`, `data-hover-entity-id`; `openHoverCard()` | entidades permitidas `client`, `prospect`, `user`; contenido llega del endpoint seguro de hover card y puede incluir rating/copia/navegación |
| Rating | `data-pines-rating-group="1"`, `data-star-value`; `mountRatings()` / `setRatingGroup()` | escala 0–5 y persistencia opcional para entidades CRM; no es un rating genérico ilimitado |
| Tabs | `data-core-pines-tabs="1"`, `data-core-pines-tab-trigger="1"`, `data-core-pines-tabs-panel="1"`; clases visuales `core-pines-tabs`, `core-pines-tabs__list`, `core-pines-tabs__trigger`, `core-pines-tabs__panel`; `activateTab()` | enlaces HTMX para vistas servidor y botones con `aria-controls` para contenido local; teclado Left/Right/Home/End; el estado activo deriva de `is-active`/`aria-selected` y un panel con `hidden` permanece en `display:none` aunque componga utilidades `grid`/`flex` |
| Slide-over | `openSlideover({ title, html, node, width })` / `closeSlideover()` | panel lateral global reutilizable; revisar compatibilidad de opciones antes de usar parámetros no implementados |
| Context menu | `openContextMenu({ x, y, items })` / `closeContextMenu()` | items de acción, separadores, `danger` y `disabled`; cierra al click externo, scroll, resize o `Escape` |
| Dropdown menu | `openDropdownMenu({ anchor, items, placement })` / `closeContextMenu()` | menú de acciones anclado a un trigger visible; comparte esquema de items con ContextMenu, usa portal único, colisión de viewport, `role="menu"`, flechas/Home/End/Escape, `aria-expanded` y retorno de foco. El dominio conserva permisos, acciones, rutas, payloads, confirmaciones, fallback HTML/HTMX y feedback. |
| Selector de asignación | `openAssignmentPicker({ anchor, title, items, onToggle, closeOnToggle, emptyMessage, emptyAction })` / `closeAssignmentPicker()` | panel portalizado para alternar elementos ya autorizados por un dominio. Cada item declara `id`, `label`, `selected` y `color` hexadecimal opcional; el core valida la presentación, posiciona, gestiona clic exterior, scroll exterior, resize, `Escape`, flechas, foco, estado vacío y espera del callback. **Con ancla, el selector abre SIEMPRE**: un catálogo vacío es un estado del panel, no un motivo para no aparecer. `emptyMessage` personaliza el rótulo (hay uno por defecto) y `emptyAction: { label, onSelect }` da salida al vacío -crear el primer elemento- porque sólo el dominio sabe abrir su gestor. El scroll interno del panel se preserva para catálogos largos. Por defecto cierra tras alternar; `closeOnToggle: false` permite varias asignaciones en la misma apertura. El dominio conserva datos, endpoint, payload, permiso, feedback y recarga. |
| Copy to Clipboard | `copyText({ value, successMessage, errorMessage, sensitive })` | copia texto mediante Clipboard API y fallback `textarea`, usa `CorePines.toast()` para feedback local y devuelve `Promise<boolean>`. El dominio aporta el valor, decide si el dato sensible tiene intención explícita de copia y conserva permisos, visibilidad del trigger y contexto. |

### Resolución del hallazgo de Tooltip

La implementación lee `data-tooltip-content`. Los dos consumidores antiguos que usaban `data-core-pines-tooltip-message` se corrigieron y tienen regresión contractual. El nombre canónico es `data-tooltip-content`; no se admite el alias antiguo como API nueva.

La variante `navigation` añade un título opcional y una segunda línea de detalle mediante nodos de texto escapados, sin HTML aportado por el consumidor. En el rail de `sidebar_clickup_rail.php`, el detalle resume sólo los destinos visibles del grupo; el botón conserva `aria-label` y una descripción oculta para lectores de pantalla. `data-tooltip-click="passthrough"` es obligatorio en controles que ya tienen acción: CorePines no cancela ni detiene ese clic y cierra el tooltip. La colocación lateral invierte el lado si no cabe y después limita ambas coordenadas al viewport. El montaje sigue siendo idempotente tras un swap HTMX.

## Catálogo oficial de 42 elementos

### Estructura y presentación

Estos elementos son principalmente markup + Tailwind en el upstream. No necesitan un runtime CorePines por el mero hecho de estar en Pines; la decisión correcta suele ser composición con un partial/patrón visual del core.

| Elemento | Qué resuelve | Dependencia upstream | Decisión CorePines |
| --- | --- | --- | --- |
| [Alert](https://devdojo.com/pines/docs/alert) | Aviso visible para llamar la atención sobre información o estado. | Tailwind | **Composición visual**; evaluar partial semántico para estados y feedback persistente. |
| [Badge](https://devdojo.com/pines/docs/badge) | Etiqueta compacta para estado, novedad o clasificación. | Tailwind | **Composición visual**; usar roles semánticos Theme V2, no colores físicos de la demo. |
| [Breadcrumbs](https://devdojo.com/pines/docs/breadcrumbs) | Ubicación jerárquica y navegación contextual. | Tailwind + Alpine local | **Composición core adoptada:** `core_workspace_context_nav.php` resuelve el breadcrumb desplegable del shell; `GestorModulos` aporta la jerarquía base autorizada y el fragmento puede declarar un tercer nivel contextual. El runtime sincroniza URL y metadatos tras HTMX/historial. No crear otro breadcrumb global. |
| [Button](https://devdojo.com/pines/docs/button) | Acción primaria, secundaria o de peligro. | Tailwind | **Composición visual**; reutilizar contratos de botones y accesibilidad de cada superficie. |
| [Card](https://devdojo.com/pines/docs/card) | Contenedor visual de contenido relacionado. | Tailwind | **Composición visual**; respetar patrón de tablas, dashboard y module hero según contexto. |
| [Checkbox](https://devdojo.com/pines/docs/checkbox) | Selección múltiple o estado booleano. | Native input + CoreChoice | **Existente adaptado:** `core_form_choice.php` conserva el input nativo y Theme V2 controla `component.choice`; Modal CorePines adapta elecciones legacy simples. |
| [Quotes](https://devdojo.com/pines/docs/quotes) | Presentación de una cita o testimonio. | Tailwind | **Especializado**; fuera del barrido CRM salvo contenido editorial/marketing real. |
| [Range Slider](https://devdojo.com/pines/docs/range-slider) | Entrada numérica continua mediante `input[type=range]`. | Tailwind/native input | **Pendiente**; mantener valor accesible visible y no usarlo para filtros donde un campo exacto sea más claro. |
| [Table](https://devdojo.com/pines/docs/table) | Tabla visual de datos. | Tailwind | **Equivalente core:** `CoreList` y `core_table_*`; no crear tablas raw nuevas. |
| [Text Input](https://devdojo.com/pines/docs/text-input) | Campo de texto corto. | Tailwind/native input | **Composición visual**; usar contratos de formulario, máscara y saneado cuando aplique. |
| [Textarea](https://devdojo.com/pines/docs/textarea) | Campo multilinea fijo. | Tailwind/native textarea | **Composición visual**; elegir `CoreRichEditor` sólo cuando el dominio necesite edición rica. |
| [Textarea auto-resize](https://devdojo.com/pines/docs/textarea-auto-resize) | Textarea que ajusta altura al contenido. | Tailwind + Alpine | **Pendiente** como micro-primitive si aparece en varias superficies; no añadir listeners locales repetidos. |
| [Pagination](https://devdojo.com/pines/docs/pagination) | Navegación entre páginas. | Tailwind | **Equivalente core:** `CoreList`/partials de footer y paginación; conservar URL, filtros y HTMX. |

### Interacción, overlays y navegación

| Elemento | Qué resuelve | Estado/dependencias relevantes | Decisión CorePines |
| --- | --- | --- | --- |
| [Accordion](https://devdojo.com/pines/docs/accordion) | Mostrar y ocultar secciones, normalmente una activa. | Alpine; la demo usa `x-collapse`. | **Pendiente**; candidato de alto valor para formularios, filtros y paneles compactos. Requiere decidir single/multiple, ARIA y animación sin depender obligatoriamente de Collapse. |
| [Banner](https://devdojo.com/pines/docs/banner) | Banda de aviso/CTA fijada arriba o abajo. | Alpine; visibilidad y delay. | **Pendiente**; candidato para avisos globales, con reglas de persistencia, dismiss y z-index del shell. |
| [Command](https://devdojo.com/pines/docs/command) | Menú de comandos buscable con categorías, teclado y selección. | Alpine; filtrado, item activo, scroll y teclado. | **Pendiente** de alto valor; debe integrarse con permisos, navegación HTMX y búsqueda del CRM, no copiar la lista demo. |
| [Context Menu](https://devdojo.com/pines/docs/context-menu) | Acciones posicionadas en click/contexto, incluidos submenús en la demo. | Alpine + teleport; posicionamiento de viewport. | **Existente:** `CorePines.openContextMenu()`. Comparte renderer con Dropdown para separadores, danger, disabled y teclado básico; submenús e iconos quedan fuera hasta consumidor real. |
| [Dropdown Menu](https://devdojo.com/pines/docs/dropdown-menu) | Menú desplegable simple anclado a un trigger. | Alpine; estado booleano. | **Existente:** `CorePines.openDropdownMenu()`. No sustituye `CoreSelect`, filtros CoreList ni navegación principal; sólo acciones ancladas ya autorizadas por el dominio. |
| [Full Screen Modal](https://devdojo.com/pines/docs/full-screen-modal) | Overlay de pantalla completa para contenido inmersivo. | Alpine + teleport + Escape. | **Pendiente/especializado**; revisar primero `CoreFloatingView`, slideover y overlays existentes para evitar otro root. |
| [Hover Card](https://devdojo.com/pines/docs/hover-card) | Previsualización contextual al pasar el cursor o enfocar un trigger. | Alpine; delay de entrada/salida y posicionamiento. | **Existente adaptado:** `CorePines.openHoverCard()` para entidades CRM. No convertirlo en HTML arbitrario ni quitar la alternativa de navegación accesible. |
| [Modal](https://devdojo.com/pines/docs/modal) | Dialog centrado con contenido y foco atrapado. | Alpine + teleport + Focus plugin en upstream; CorePines usa runtime local. | **Existente en primera versión:** `data-core-pines-modal-root`, `openModal()` y `closeModal()`; piloto operativo en `views/configuracion_api.php`, con arnés técnico en `views/prospectos_etiquetas.php`. |
| [Menubar](https://devdojo.com/pines/docs/menubar) | Barra persistente de menús tipo aplicación de escritorio. | Alpine; menú activo. | **Especializado**; sólo para una superficie que necesite comandos persistentes, no como navegación staff general. |
| [Navigation Menu](https://devdojo.com/pines/docs/navigation-menu) | Navegación con paneles/menús hover y retraso de cierre. | Alpine; timers y reposicionamiento. | **Pendiente/especializado**; el sidebar y ClickUp shell son la fuente actual de navegación. |
| [Popover](https://devdojo.com/pines/docs/popover) | Panel rico anclado a un trigger. | Alpine + Focus plugin; posición y focus trap. | **Parcial:** `CorePines.openAssignmentPicker()` cubre selección contextual de asignaciones existentes, incluso cuando el consumidor lo llamaba “popover” local. Filtros compactos y ayuda contextual siguen requiriendo un contrato separado; no crear `openPopover()` para asignar etiquetas. |
| [Slide-over](https://devdojo.com/pines/docs/slide-over) | Panel lateral que entra desde un borde. | Alpine + teleport; Escape/backdrop. | **Existente:** `CorePines.openSlideover()`. La versión CRM usa root global y tokens propios; no pegar el HTML upstream. |
| [Tabs](https://devdojo.com/pines/docs/tabs) | Alternar paneles con indicador y tab seleccionado. | Alpine; `$id`, marker y contenido. | **Existente:** tabs CorePines declarativas, con soporte HTMX y teclado. La variante visual se gobierna por CSS core. |

### Formularios, selección y feedback

| Elemento | Qué resuelve | Estado/dependencias relevantes | Decisión CorePines |
| --- | --- | --- | --- |
| [Copy to Clipboard](https://devdojo.com/pines/docs/copy-to-clipboard) | Copiar texto y mostrar confirmación. | Alpine + `navigator.clipboard`; fallback no garantizado por la demo. | **Existente:** `CorePines.copyText()` centraliza Clipboard API, fallback y feedback mediante `CorePines.toast()`. No copia secretos, tokens o datos sensibles salvo opt-in explícito del dominio. |
| [Date Picker](https://devdojo.com/pines/docs/date-picker) | Calendario mensual para elegir fecha y formatearla. | Alpine; estado de mes/día y navegación. | **Equivalente core:** `CoreDatepicker`/Flatpickr local. No añadir el datepicker raw a catálogos grandes o rangos sin comparar UX y locale. |
| [Progress](https://devdojo.com/pines/docs/progress) | Barra de progreso, incluso con avance simulado. | Alpine; porcentaje e intervalo. | **Composición visual** sobre Theme V2; separar progreso real de animación decorativa y exponer texto/ARIA. |
| [Radio Group](https://devdojo.com/pines/docs/radio-group) | Selección única con opciones, título y descripción. | Native input + CoreChoice | **Existente adaptado:** CoreChoice conserva radio nativo y ofrece variantes `compact`/`card`; un grupo complejo sigue declarando su layout sin runtime paralelo. |
| [Rating](https://devdojo.com/pines/docs/rating) | Valoración por estrellas con hover, selección y reset. | Alpine; escala y estado disabled. | **Existente especializado:** `data-pines-rating-group`, escala 0–5 y persistencia CRM. No asumir equivalencia con cualquier rating externo. |
| [Select](https://devdojo.com/pines/docs/select) | Select custom con búsqueda por teclado y reposicionamiento. | Alpine en el upstream; el CRM usa runtime local y fuente semántica nativa. | **Existente adaptado:** `CoreSelect` con `data-core-select-engine="pines"` genera trigger, búsqueda y listbox PineUI sobre el `<select>` original. El select nativo conserva valor, validación, `FormData`, reset y eventos; un multi-valor local básico puede usar PineUI explícitamente y los que necesiten chips siguen en `CoreTagify`/combobox remoto. |
| [Switch](https://devdojo.com/pines/docs/switch) | Toggle booleano. | Alpine; estado on/off. | **Pendiente** como patrón accesible; no reemplazar checkboxes semánticos sin revisar el contrato de datos. |
| [Toast Notification](https://devdojo.com/pines/docs/toast) | Notificaciones apiladas, posiciones y animación. | Alpine + teleport; objetos de toast y eventos globales. | **Existente adaptado:** `CorePines.toast()` y feedback HTMX global. El CRM no permite HTML arbitrario del objeto PineUI. |
| [Tooltip](https://devdojo.com/pines/docs/tooltip) | Ayuda breve en hover/foco con posición y flecha. | Alpine; posiciones top/right/bottom/left. | **Existente adaptado:** `data-core-pines-tooltip`; soporta los cuatro lados, fallback de viewport y variante de navegación para el rail. |

### Multimedia, edición, movimiento y efectos

| Elemento | Qué resuelve | Estado/dependencias relevantes | Decisión CorePines |
| --- | --- | --- | --- |
| [Image Gallery](https://devdojo.com/pines/docs/image-gallery) | Galería con imagen activa, anterior/siguiente y fullscreen. | Alpine + teleport + Focus plugin; URLs de imágenes. | **Especializado/evaluar:** componer con media picker/CoreFilePond y un lightbox sólo si existe un flujo real; no usar imágenes CDN de la demo. |
| [Marquee](https://devdojo.com/pines/docs/marquee) | Cinta de contenido que se desplaza horizontalmente. | Alpine/CSS; la demo requiere CSS de animación. | **Especializado:** marketing o dashboards muy concretos; respetar `prefers-reduced-motion`. |
| [Monaco Editor](https://devdojo.com/pines/docs/monaco-editor) | Editor de código con lenguaje, placeholder y eventos. | Monaco externo cargado por CDN en la demo. | **Especializado/pendiente:** sólo para configuración o código; primero crear loader local y contrato de seguridad, no importar la demo CDN. |
| [Retro Grid](https://devdojo.com/pines/docs/retro-grid) | Fondo de cuadrícula animada inclinado. | Tailwind/CSS + Alpine en el ejemplo. | **Especializado:** decorativo; no priorizar en superficies operativas ni usar como sustituto de información. |
| [Text Animation](https://devdojo.com/pines/docs/text-animation) | Anima caracteres desde un estado inicial a otro. | GSAP externo; la demo puede inyectar CDN. | **Especializado:** sólo marketing/onboarding con motion opt-in; no llevar GSAP CDN al shell. |
| [Typing Effect](https://devdojo.com/pines/docs/typing-effect) | Escribe/borrar una secuencia de textos con velocidades configurables. | Alpine + timers. | **Especializado:** no usar para labels operativos, accesibilidad o información que deba estar disponible de inmediato. |
| [Video](https://devdojo.com/pines/docs/video) | Player custom con controles, volumen, timeline y fullscreen. | Alpine + HTML5 video; fuentes mp4/webm/ogg. | **Especializado:** sólo multimedia real del CRM; requiere media policy, poster local, teclado, captions y no autoplay invasivo. |

## Plantillas auxiliares no catalogadas

Estas cinco piezas están en `elements/` del repositorio oficial, pero no aparecen en el mapa `data.json` que alimenta el catálogo público de elementos.

| Plantilla | Tratamiento |
| --- | --- |
| `combobox.html` | Registrar como referencia de selección avanzada; no compite con `CoreSelect` hasta definir búsqueda remota, accesibilidad y contrato de datos. |
| `full-screen-menu.html` | Registrar como variante de overlay/navegación; no confundir con `full-screen-modal`. |
| `sticky-header.html` | Registrar como patrón de layout; el shell del CRM debe gobernar sus propias cabeceras y z-index. |
| `table-of-contents.html` | Registrar como navegación documental; puede relacionarse con el lector de Conocimiento, pero no crear un índice paralelo. |
| `marquee-additional.html` | Es material adicional del marquee, no un componente independiente. |

## Catálogo de Marketing visible

Estos grupos forman parte del catálogo visual de PineUI, pero no deben convertirse en 17 APIs globales de `CorePines`. Son composiciones de página o bloques editoriales; el contrato centraliza tokens, reglas de accesibilidad, variantes y decisiones de adopción, mientras que cada módulo conserva su contenido, permisos y persistencia.

| Grupo | Uso CRM propuesto | Decisión CorePines |
| --- | --- | --- |
| Headers | Cabeceras de landing, portal o páginas públicas. | **Composición de superficie**; no sustituir el topbar autenticado del shell. |
| Navigations | Navegación de sitios públicos y menús de una landing. | **Composición de módulo**; el shell autenticado mantiene su navegación contractual. |
| Heros | Cabecera de impacto para landing, portal o campaña. | **Especializado**; candidato en `landing_builder` y superficies públicas reales. |
| Coming Soon | Página de espera o lanzamiento. | **Especializado**; sólo en una ruta pública con estado de producto definido. |
| Titles | Jerarquía de títulos y encabezados visuales. | **Composición visual** con tipografía Theme V2 y semántica HTML. |
| Logos | Presentación de marcas, clientes o integraciones. | **Composición de contenido**; usar logos autorizados y assets del tenant. |
| Content | Bloques de texto e imagen editorial. | **Composición de editor**; no copiar contenido de ejemplo del upstream. |
| Features | Beneficios o capacidades en tarjetas/listas. | **Composición de superficie**; reutilizar Card, Badge, Icon y tokens core. |
| Integrations | Logos o fichas de integraciones disponibles. | **Especializado**; sólo con catálogo real y permisos del producto. |
| Teams | Presentación de personas o equipos. | **Especializado**; requiere consentimiento, avatar policy y datos reales. |
| Blog | Listados, destacados y tarjetas de artículos. | **Composición de módulo**; el módulo Blog gobierna rutas, estado y contenido. |
| Forms | Formularios públicos o de captación. | **Composición contractual**; conservar validación, CSRF, permisos y feedback core. |
| Call to Actions | Llamadas a una acción dentro de una superficie pública. | **Composición visual** con Button y enlaces del dominio; no acción ficticia. |
| Testimonials | Testimonios o prueba social. | **Especializado**; sólo con contenido autorizado y trazable. |
| FAQs | Preguntas frecuentes, normalmente desplegables. | **Composición** con Accordion cuando el contenido y la accesibilidad lo justifiquen. |
| Pricing | Planes, precios y comparación de prestaciones. | **Especializado y sensible**; sólo con contrato de billing vigente, no datos demo. |
| Footers | Pie de página de landing, portal o blog. | **Composición de superficie**; no duplicar el footer del shell autenticado. |

### Consumidores de Marketing que deben entrar en el barrido

- `modules/store_builder/views/editor.php`: bloques GrapesJS `Hero Pro`, `Logos`, `Features 3`, `Testimonials`, `FAQs`, `Pricing` y `Footer`. Se debe normalizar la definición de bloques y sus tokens, no sustituir GrapesJS por un runtime CorePines.
- `modules/landing_builder/`: hero, CTA, footer y bloques JSON de landing pública. Es el candidato principal para validar composiciones Marketing reales.
- `modules/blog/views/plantillas.php`: navegación de plantillas y previews; puede adoptar Tabs CorePines si no rompe el iframe ni la aplicación de plantillas.
- `modules/gestor_rrss/views/post_form.php`: compositor con formularios, tabs y previews; debe evaluarse como superficie operativa, no como página Marketing genérica.

La matriz de propuestas, prioridades y criterios de piloto vive en [`inventario-corepines-pineui.md`](../planes/activos/inventario-corepines-pineui.md).

## Matriz de equivalencias con el core

| Necesidad | Core contractual que debe inspeccionarse primero | Elementos PineUI relacionados |
| --- | --- | --- |
| Listado, tabla o paginación | `CoreList`, `core_table_*`, contratos de listas | Table, Pagination |
| Select de catálogo | `CoreSelect` | Select, Combobox, Radio Group |
| Fecha | `CoreDatepicker` | Date Picker |
| Subida/medios | `CoreFilePond`, media picker y elfinder | Image Gallery, Video |
| Feedback servidor | parser global HTMX + `CorePines.toast()` sólo para local | Alert, Toast |
| Ayuda breve | `CorePines` Tooltip | Tooltip, Hover Card, Popover |
| Acción contextual | `CorePines.openContextMenu()` | Context Menu, Dropdown Menu, Menubar |
| Asignación contextual por fila | `CorePines.openAssignmentPicker()` | Popover, Checkbox, Radio Group |
| Detalle o edición lateral | `CorePines.openSlideover()` | Slide-over, Modal, Full Screen Modal |
| Vistas relacionadas | `CorePines` Tabs | Tabs, Accordion |
| Campo booleano/opción | HTML nativo + patrón de formulario vigente | Checkbox, Radio Group, Switch |
| Progreso/estado | Theme V2 + patrón de superficie | Progress, Badge, Alert |

## Gaps que gobernarán el barrido futuro

1. Mantener regresión del contrato canónico de Tooltip (`data-tooltip-content`) durante el barrido.
2. Migrar modales locales por familias, empezando por `grupos.php` y `usuarios.php`, sin saltar la matriz de foco, z-index y HTMX.
3. Implementar la decisión UIX-900 de `CONTRATO_CORE_OVERLAY_MENU.md`: Dropdown
   y Popover acotado deben reutilizar la disciplina de portal, posicionamiento,
   foco y cierre de `openAssignmentPicker()` sin convertir su API de asignación
   en popover genérico.
4. Evaluar Accordion, Command, Banner, Switch, Radio Group y Checkbox como primera ola de alto valor operativo; Copy to Clipboard ya tiene runtime mínimo en `CorePines.copyText()`.
5. Mantener Select, Date Picker, Table y Pagination delegados a sus wrappers core especializados.
6. Crear inventario de usos vanilla con `rg` + Graphify y etiquetar cada caso como `migrar`, `componer`, `mantener` o `excepción justificada`.
7. Antes de cada migración visual, comprobar foco/teclado, `aria-*`, HTMX afterSwap, móvil, tema, reducción de movimiento, permisos y feedback único.

## Referencias internas

- Runtime: `assets/js/core-pines.js` y `assets/css/core-pines.css`.
- Uso desde módulos: `modules/STACK_CORE_UI.md`.
- Capacidades reutilizables: `.voktty/architecture/REGISTRO_CAPACIDADES.md`.
- Decisiones de framework: `.voktty/architecture/FRAMEWORK.md`.
- Patrones visuales: `.voktty/architecture/CATALOGO_PATRONES_UI.md`.
- Plan de evolución: `.voktty/plans/activos/plan-corepines-pineui.md`.
