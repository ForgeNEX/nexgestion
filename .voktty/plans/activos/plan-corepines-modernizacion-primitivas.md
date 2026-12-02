# Plan: modernización interna de las primitivas CorePines

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **VIGENTE**, nada iniciado, y con la premisa ya obsoleta.
> Los cuatro lotes estan a cero, verificado por ausencia:
> `assets/js/core-pines.js` tiene 0 apariciones de `aria-modal`, `role="dialog"`,
> `aria-live` y `aria-describedby`; el `<aside>` del slideover (:911) sigue sin rol;
> `assets/js/core-pines.js:128` crea la raiz del toast sin region viva; no existen
> `tests/core_pines_slideover_runtime_test.js` ni `core_pines_context_menu_runtime_test.js`.
> PREMISA CADUCADA: el plan argumenta contra "dos saltos mayores simultaneos" citando
> `"tailwindcss": "^3.4.0"`, pero `package.json:18` ya es `^4.3.3`. La migracion a
> Tailwind 4 ya ocurrio; el argumento se reduce a la mitad y conviene reescribirlo.
> Sus recuentos tampoco cuadran: decia ~57 consumidores en modulos, hoy son 90.
> SIGUIENTE PASO EXACTO: escribir `tests/core_pines_slideover_runtime_test.js` que afirme
> en rojo que hoy no hay `role="dialog"`, ni cierre por `Escape`, ni retorno de foco,
> antes de tocar `assets/js/core-pines.js:900-960`.
> TAMANO: 4 lotes, ~350 lineas de `core-pines.js` y 3 pruebas nuevas. El lote 1
> (Slideover) es el 80% del esfuerzo; el lote 2 (toast) es un atributo. Sin bloqueos.
<!-- /auditoria-planes -->

Estado: propuesto, no iniciado; inventario y análisis de origen cerrados el
2026-09-06.

## Decisión de ejecución

`CorePines` (`assets/js/core-pines.js`, `assets/css/core-pines.css`) sigue
siendo la fachada pública. No se sustituye por
[`shadcn-htmx`](https://github.com/productdevbook/shadcn-htmx) ni por ninguna
otra librería: se reescribe el **interior** de cada primitiva, una por una,
adoptando el markup y la disciplina de accesibilidad que shadcn-htmx
demuestra en sus propias primitivas equivalentes, siempre sobre tokens Theme
V2 y sin tocar la API que ya consumen 129 puntos de llamada en el core y
~57 más en módulos externos.

El criterio de éxito no es "que se vea como shadcn"; es que cada overlay
reescrito supere una lista de comprobaciones de accesibilidad concretas
(rol correcto, nombre accesible, `Escape`, trampa de foco, retorno de foco,
región viva) sin romper ninguna llamada existente. Donde el CRM ya cumple
esas comprobaciones —Modal y Tabs, verificado en el código— reescribir no
aporta y la primitiva queda fuera de este programa.

## Por qué no se migra el stack

Datos verificados directamente sobre el repositorio `productdevbook/shadcn-htmx`
(commit de referencia en `main`, consultado 2026-09-06) y sobre este
repositorio:

| Dato | shadcn-htmx | NEXGestion | Lectura |
| --- | --- | --- | --- |
| htmx | Declarado v4 en README y badge: *"shadcn-style UI components for htmx v4 + Tailwind CSS v4"*; wiring pensado para "el conjunto de atributos htmx v4" | `assets/vendor/htmx/htmx.min.js` es **1.9.10**, vendorizado localmente (sin CDN) | Salto mayor de versión sobre la columna vertebral HTMX de todo el CRM; no es un cambio de una librería aislada. |
| Tailwind | Badge y clases fuente en v4 (usa sintaxis y tokens `oklch`/`@theme` propios de v4) | `package.json` fija `"tailwindcss": "^3.4.0"`; `assets/css/theme-runtime-v2.css` es la fuente de verdad de tokens Theme V2 sobre v3 | Segundo salto mayor simultáneo; recompilar todo el CSS del CRM sobre v4 no está en alcance de esta tarea ni la pidió el usuario. |
| Sabores/backends | 5: Hono JSX (canónico), Jinja2, Go `html/template`, Phoenix, HTML crudo copy-paste | PHP 8.4 con vistas `.php` y HTMX | **No existe sabor PHP.** Adoptar el paquete exigiría portar a mano cada componente desde Jinja2/HTML crudo y perder el pipeline de generación (`registry.json` → `scripts/build-registry.ts` → CLI `shadcn-htmx add`) que es la razón de ser del proyecto. |
| Madurez | 53 estrellas, 4 forks, 54 commits, MIT, `package.json`/README fechados 2026 | — | Proyecto pequeño y reciente; válido como referencia de patrones, arriesgado como dependencia de producción para un CRM con datos de cliente. |
| Plataforma base | Los overlays HTML crudo usan `<dialog>` nativo con `closedby="any"` (WHATWG Living Standard reciente), Popover API nativa (`popover`, `popovertarget`) y **CSS Anchor Positioning** (`anchor-popover-bottom`) para el posicionamiento | CorePines posiciona sus overlays con JS propio (`getBoundingClientRect` + `requestAnimationFrame`) precisamente porque no puede depender de Anchor Positioning, de soporte reciente y desigual entre navegadores | Incluso su "sabor HTML sin JS" depende de features de plataforma muy nuevas; copiar ese runtime literal introduciría una dependencia de compatibilidad de navegador que CorePines ya evita a propósito. |

**Conclusión**: no se sube htmx, no se sube Tailwind, no se instala el
paquete ni su CLI, y no se copian sus elementos `<dialog>`/Popover API tal
cual. Lo que se traduce a mano, sin runtime nuevo, es: la separación
semántica del markup (`data-slot` → ya existe como
`core-pines-modal__header/body/footer`), los pares `aria-labelledby`/
`aria-describedby` explícitos, el patrón de región viva para toasts, y el
requisito de nombre accesible (`aria-label`/`aria-labelledby`) en todo
`role="menu"`. Esta decisión no se revisa en próximas sesiones salvo cambio
de versión de htmx o Tailwind ya aprobado en otro plan.

## Objetivo y contrato de destino

Cada primitiva pública de `CorePines` mantiene exactamente su firma actual.
Donde el análisis demuestra una brecha real de accesibilidad —foco, teclado,
`Escape`, nombre accesible, región viva—, el interior de esa primitiva se
reescribe para cerrarla, usando exclusivamente tokens Theme V2 (`component.modal`,
`component.slideover`, `component.dropdown`, `component.menu`,
`component.tabs`, `component.toast`, ya declarados en
`src/Themes/ThemeResolver.php`). Ninguna opción nueva es obligatoria para el
dominio: toda ampliación de la API es aditiva con valor por defecto igual al
comportamiento actual. `modules/**` no se edita, pero sus llamadas siguen
funcionando sin cambio de firma, endpoint, HTML devuelto ni evento emitido.

## Superficie permitida

- `assets/js/core-pines.js`, `assets/css/core-pines.css`.
- Pruebas de la primitiva: `tests/core_pines_*_runtime_test.js`,
  `tests/core_pines_*_contract_test.php` y las de sus consumidores reales
  adoptados (p. ej. `tests/tickets_view_tags_assignment_picker_contract_test.php`).
- Documentación canónica: `.voktty/architecture/CONTRATO_CORE_PINES.md`,
  `.voktty/architecture/CONTRATO_CORE_OVERLAY_MENU.md`,
  `.voktty/architecture/CATALOGO_PATRONES_UI.md` (sección overlays),
  `.voktty/plans/activos/plan-corepines-pineui.md`.
- Tokens Theme V2 en `src/Themes/*.php` si una primitiva necesita un token
  nuevo (p. ej. `component.slideover.focusRing`); no colores físicos.

Quedan fuera: cualquier vista de `views/`, `src/`, `modules/**` que sólo
*consuma* CorePines (su HTML, permisos, endpoints, payloads y fallback no
cambian); `assets/vendor/htmx/`, `package.json` y cualquier config de
Tailwind; `modules_lab/components/ui/*` (referencia React/Radix ya
documentada, no runtime del CRM).

## Inventario real de CorePines

### API pública completa (`window.CorePines`, 1328 líneas)

| Capacidad | Firma | Portal/raíz | Cierre | Foco | Apilamiento | Capa |
| --- | --- | --- | --- | --- | --- | --- |
| `toast(options)` | `{type, message, duration, actorName, avatarUrl, actorInitials}` | `#core-pines-toast-root` (creado una vez en `body`) | timeout + botón cerrar; dedup 900 ms | no gestiona foco | máx. 3 visibles, FIFO | `--nxg-z-toast: 440` |
| `openModal(target, {initialFocus})` / `closeModal` / `closeTopmostModal` / `mountModals(scope)` | root `[data-core-pines-modal-root]` | se porta a `body` (`portalModalRoot`/`restoreModalRoot`) y vuelve a su nodo original al cerrar | backdrop click (si `dismissible!=="false"`), botón `[data-core-pines-modal-close]`, `Escape` (sólo el modal superior) | trampa de `Tab` propia, foco inicial configurable, retorno de foco al disparador (`modalReturnFocus` WeakMap) | `modalOpenRoots` es un `Set`: soporta varios modales apilados y cierra el superior con `Escape` | `--nxg-z-modal: 1000`; añade `body.core-pines-modal-open` |
| `openSlideover({title, html, node, width})` / `closeSlideover()` | singleton `#core-pines-slideover-root`, panel único | fijo en `body`, no se porta desde otro nodo | sólo backdrop click y botón `[data-core-pines-slideover-close]` | **ninguna**: no hay trampa de `Tab`, no hay foco inicial, no hay retorno de foco | **no apila**: una segunda llamada reemplaza el contenido del mismo panel | añade `body.crm-overlay-active`; sin `role`/`aria-modal` en el `<aside>` |
| `openContextMenu({x, y, items})` / `closeContextMenu()` | singleton `#core-pines-context-menu-root`, modo `context` | se monta en `document.fullscreenElement` o `body` | click exterior (captura), scroll, resize, `Escape` | **no** mueve el foco al abrir; flechas/Home/End funcionan sólo si el foco ya está dentro | no apila (una apertura cierra la anterior) | posicionado por JS, sin token de capa propio (usa el stacking del root) |
| `openDropdownMenu({anchor, items, placement})` | mismo root que ContextMenu, modo `dropdown` | igual que ContextMenu | igual que ContextMenu + retorno de foco al `anchor` | **sí** mueve el foco al primer ítem tras posicionar | comparte root con ContextMenu | igual |
| `openAssignmentPicker({anchor, title, items, onToggle, closeOnToggle})` / `closeAssignmentPicker()` | singleton `#core-pines-assignment-picker-root` | igual patrón fullscreen/body que ContextMenu | click exterior, scroll exterior, resize, `Escape`, con scroll interno propio para catálogos largos | foco al primer ítem al abrir, flechas/Home/End, sin trampa de `Tab` explícita | no apila | sin token de capa propio |
| `data-core-pines-tabs`/`data-core-pines-tab-trigger`/`data-core-pines-tabs-panel`, `activateTab(trigger)`, `mountTabs(scope)` | declarativo en markup de vista | no hay portal; vive en la vista | N/A | roving `tabindex`, flechas/Home/End mueven foco (no activan), `Enter`/`Space` activa vía click nativo | N/A | ninguna (no es overlay) |
| `copyText({value, successMessage, errorMessage, sensitive})` | utilidad, sin overlay propio | usa `toast()` para feedback | N/A | preserva foco previo al usar el `textarea` de fallback | N/A | N/A |
| `openHoverCard()`/`closeHoverCard()`, `openTooltip()`/`closeTooltip()`, `mountRatings()`/`setRatingGroup()` | overlays ligeros especializados | singletons propios en `body` | hover/foco con temporizador, click exterior, scroll, resize | no gestionan `Tab` (no son modales) | N/A | sin token de capa propio |

### Usos reales por primitiva (Core vs. módulos), medidos con `rg` sobre
`views/`, `assets/js/`, `src/` (Core) y `modules/**` (externo), 2026-09-06

| Primitiva | Core (dato de partida ✓) | Módulos | Total |
| --- | --- | --- | --- |
| `toast` | 31 | 15 | 46 |
| `openModal` | 29 | 27 | 56 |
| `closeModal` | 18 | 10 | 28 |
| `openSlideover` | 24 | 8 | 32 |
| `closeSlideover` | 3 | 0 | 3 |
| `openContextMenu` | 13 | 4 | 17 |
| `openAssignmentPicker` | 3 | 0 | 3 |
| `mountModals` | 3 | 7 | 10 |
| `mountTabs` | 2 | 4 | 6 |
| `openDropdownMenu` | 1 | 0 | 1 |
| `setRatingGroup` | 1 | 0 | 1 |
| `copyText` | 1 | 3 | 4 |
| `activateTab` | 1 | 1 | 2 |

Los trece contadores Core coinciden exactamente con el dato de partida del
encargo (129 usos Core en total). `openModal + closeModal + openSlideover +
closeSlideover` suman **74 de los 129 usos Core** (57 %) y **119 de los ~207
usos totales** contando módulos.

Consumidores reales en módulos que **no se editan** pero cuyas llamadas debe
seguir resolviendo la API sin cambios: `openModal`/`closeModal`/
`openSlideover` en `modules/taller_reparaciones` (kanban, orden, activos),
`modules/energia` (contract_detail, form, comisiones, tarifas,
comercializadoras, gerencias, panel, kanban), `modules/coaching` (engagement,
panel), `modules/contracts` (panel, client_panel), `modules/escuela_natacion`
(alumnos) y `modules/hospitality_ops` (habitaciones, dashboard, bloqueos,
accesos, estancias); `toast`/`openContextMenu`/`openAssignmentPicker` en
`modules/real_estate` (followup), `modules/energia` (kanban) y
`modules/work_reports` (free_report, create, planner).

## Qué aporta shadcn-htmx a cada primitiva (verificado sobre `registry/html/*.html`)

Fuente: `registry/html/dialog.html`, `sheet.html`, `toast.html`,
`dropdown-menu.html`, `tabs.html`, `combobox.html`, `popover.html` del
repositorio `productdevbook/shadcn-htmx` (rama `main`, consultado
2026-09-06). Es material de referencia de comportamiento; no se pega código.

| Primitiva CRM | Qué hace shadcn-htmx | Qué es aprovechable sin subir stack | Qué se descarta |
| --- | --- | --- | --- |
| **Modal → Dialog** | `<dialog>` nativo con `aria-labelledby`/`aria-describedby` explícitos hacia `id`s de título y descripción; slots nombrados (`data-slot="dialog-header/title/description/body/footer"`); botones de acción con jerarquía primaria/secundaria/destructiva | El par `aria-labelledby`/`aria-describedby` explícito cuando el modal declara descripción (hoy sólo se usa `aria-labelledby`, nunca `aria-describedby`, verificado en `views/configuracion_api.php`); la nomenclatura de slots ya existe en CorePines (`core-pines-modal__header/body/footer`) | El `<dialog>` nativo y `.showModal()`: CorePines ya resuelve foco/backdrop/`Escape`/apilamiento con su propio div portalizado y un `Set` de modales abiertos; migrar a `<dialog>` obligaría a rediseñar el apilamiento y el contrato de capas sin necesidad, porque **ya funciona**. |
| **Slideover → Sheet** | Mismo `<dialog>` nativo con `closedby="any"` (cierre nativo por click exterior/`Escape`/foco) y roles `aria-labelledby`/`aria-describedby` | El patrón de **declarar explícitamente** `role="dialog"`, `aria-modal="true"`, `aria-labelledby` hacia el título, trampa de `Tab` y `Escape`: son exactamente los comportamientos que **Modal CorePines ya tiene y Slideover no** (ver hallazgo abajo) | `<dialog>`/`closedby="any"` en sí: es una feature de plataforma muy reciente; se reescribe con la misma disciplina JS que ya usa Modal, no con el elemento nativo. |
| **Toast/Alerta** | Región contenedora persistente `role="region" aria-live="polite" aria-atomic="false"` creada **una vez**; cada toast individual es `role="status" aria-atomic="true"` | El contenedor como región viva primed: hoy `#core-pines-toast-root` no declara `aria-live`/`role="region"`, sólo cada toast individual lleva `role="status"`. Según la propia nota de shadcn (y la spec ARIA de live regions), un `role="status"` inyectado en un contenedor sin región viva previa **no se anuncia de forma fiable** | Nada de su HTML de plataforma; es sólo un atributo a añadir una vez al contenedor existente. |
| **Menú desplegable (Dropdown)** | Trigger con `aria-haspopup="menu" aria-controls aria-expanded`; panel `role="menu" aria-labelledby="<id-del-trigger>"` (la spec exige nombre accesible en todo `role="menu"`); ítems `role="menuitem" tabindex="-1"`, foco al primer ítem al abrir | `aria-labelledby` del panel hacia el `id` del `anchor`: CorePines ya pone `aria-haspopup`/`aria-expanded` en el trigger pero el panel (`renderActionMenuItems`) **nunca recibe nombre accesible** | Nada del wiring por `popovertarget`/Popover API nativa. |
| **Menú contextual (Context Menu)** | Mismo esquema de menú, pero sin trigger fijo (se abre en coordenadas); igualmente exige `aria-label` en el panel | `aria-label` fijo o parametrizable (p. ej. "Menú contextual") en el panel al no existir un trigger que lo nombre; además, `openContextMenu` **no mueve el foco al primer ítem** al abrir (a diferencia de `openDropdownMenu`, que sí lo hace) — esto no viene de shadcn, es una inconsistencia interna que el mismo lote debe cerrar | — |
| **Pestañas (Tabs)** | `role="tablist"` con `aria-label`/`aria-labelledby`, `role="tab"` con `aria-selected`/`tabindex` roving, activación manual (flechas mueven foco, `Enter`/`Espacio` activa) | Nada nuevo: verificado en `views/configuracion_agentes.php`, el markup real ya declara `role="tablist"`, `role="tab"`, `aria-selected`, `aria-controls`, `tabindex` roving y el JS ya implementa exactamente el patrón "manual" de la APG (flechas mueven foco sin activar). | — (ver "fuera de alcance") |
| **Combobox** | `<input list>` + `<datalist>` nativos, o versión con `hx-get` filtrando el `<datalist>` en servidor | No aplica a `CorePines`: el equivalente del CRM es `CoreSelect` (`data-core-select-engine="pines"`), gobernado por `CONTRATO_CATALOGO_PATRONES_UI.md#contrato-coreselect`, con su propio ciclo de vida (`mount`/`setOptions`/`sync`). Este plan no lo toca. | Reemplazar `CoreSelect` por `<input list>` nativo: perdería `FormData`/validación/reset ya resueltos y el motor de búsqueda usado en catálogos largos. |

### Conflictos con contratos existentes y quién gana

1. **Capas y `crm-overlay-active`** (`CONTRATO_CORE_OVERLAY_MENU.md`,
   `crm-compact-base.css`): shadcn-htmx resuelve el apilamiento con el
   *top layer* nativo de `<dialog>`/Popover API, que ignora por diseño el
   `z-index` de CSS. El contrato de capas del CRM (`--nxg-z-shell`,
   `--nxg-z-toast`, `--nxg-z-modal`, `body.crm-overlay-active` neutralizando
   topbar/rail) es explícito y ya cubre `Escape`, apilamiento de varios
   modales y neutralización del shell. **Gana el contrato del CRM**: ninguna
   primitiva reescrita cambia a `<dialog>`/Popover API nativos ni al
   *top layer* del navegador.
2. **Toast global como fuente única de feedback** (`CONTRATO_CORE_PINES.md`
   regla 6, `.voktty/INIT.md`): shadcn-htmx no tiene un equivalente al
   parser HTMX de `data-action-feedback`; su patrón sirve sólo para el
   `CorePines.toast()` local. **Gana el contrato existente sin cambios**: la
   mejora de región viva se aplica sólo al contenedor de `CorePines.toast()`,
   nunca sustituye ni duplica el feedback servidor.
3. **Portal único vs. `<dialog>` nativo**: el modelo de apilamiento de
   CorePines (`modalOpenRoots` como `Set`, `closeTopmostModal`) no tiene
   equivalente directo en el patrón de un solo `<dialog>` a la vez de
   shadcn-htmx. **Gana el modelo CorePines**: es más permisivo (soporta
   modales anidados reales, usados hoy) y no se reduce su capacidad.
4. **Nombre accesible en overlays sin trigger** (Context Menu): la spec ARIA
   que cita shadcn-htmx exige nombre accesible en todo `role="menu"`; el
   Context Menu del CRM se abre por coordenadas de ratón sin trigger visible
   que lo nombre. **Se adopta la regla de shadcn** (nombre accesible
   obligatorio) resolviéndola con un `title`/`ariaLabel` opcional en
   `openContextMenu()` con valor por defecto ("Menú contextual") para no
   romper los 17 consumidores actuales.

## Qué gana el usuario, en concreto

- **Slideover (32 usos, la primitiva con más brecha real)**: hoy no atrapa
  foco, no cierra con `Escape`, no devuelve el foco al disparador y su
  `<aside>` no declara `role="dialog"`/`aria-modal`/`aria-labelledby`.
  Reescribirlo iguala su accesibilidad a la que Modal ya tiene, verificada
  en código: esto es una mejora real de accesibilidad, no cosmética.
- **Toast (46 usos)**: el contenedor no es una región viva primed; añadir
  `role="region" aria-live="polite"` una sola vez mejora el anuncio a
  lectores de pantalla sin tocar el HTML de cada aviso ni su temporizador.
- **Context Menu (17 usos)**: hoy no tiene nombre accesible y no mueve el
  foco al abrir (a diferencia de Dropdown, que sí). Cerrar ambas brechas es
  una mejora real de teclado y lectores de pantalla.
- **Dropdown Menu (1 uso hoy, candidato a crecer)**: ya mueve el foco al
  primer ítem; gana nombre accesible explícito vía `aria-labelledby` hacia el
  `anchor`, formalizando lo que hoy es implícito.
- **Modal (56 + 28 usos)**: ya tiene `role="dialog"`, `aria-modal`,
  `aria-labelledby`, trampa de `Tab`, `Escape`, backdrop y retorno de foco.
  La única ganancia disponible es `aria-describedby` opcional cuando exista
  descripción; no hay ganancia de accesibilidad de fondo, así que su
  reescritura es la de menor prioridad real pese a ser la de mayor uso.
- **Tabs**: no gana nada. Verificado en `views/configuracion_agentes.php`:
  `role="tablist"`, `role="tab"`, `aria-selected`, `aria-controls` y
  activación manual por teclado ya están implementados exactamente como
  recomienda la APG y como lo modela shadcn-htmx. **Queda fuera de este
  programa.**
- **AssignmentPicker, HoverCard, Tooltip, Copy, Rating**: no estaban en el
  alcance pedido (diálogo/panel lateral/toast/menús/pestañas/combobox) y no
  muestran una brecha equivalente a la de Slideover o Toast; se dejan fuera
  salvo que un lote posterior lo justifique con consumidor real.

## Criterios medibles

- Cada overlay reescrito declara `role` correcto y nombre accesible
  (`aria-label` o `aria-labelledby`) verificable por `rg` sobre
  `assets/js/core-pines.js`.
- Cada overlay modal (Modal, Slideover) cierra con `Escape`, atrapa `Tab` y
  devuelve el foco al disparador; verificable con una prueba JSDOM que abra,
  pulse `Tab` en el último nodo focable y compruebe que vuelve al primero.
- El contenedor de toasts es una región viva primed una sola vez; verificable
  con una aserción de que `#core-pines-toast-root` existe con
  `aria-live="polite"` antes de insertar el primer nodo.
- Ningún cambio modifica la firma pública: `rg -n "CorePines\.<primitiva>\("`
  sobre `modules/**` antes y después del lote produce el mismo listado de
  llamadas con los mismos argumentos.
- `--nxg-z-*`, `body.crm-overlay-active` y `body.core-pines-modal-open` no
  cambian de nombre ni de valor.
- Cero literales de color: `rg -n "#[0-9a-fA-F]{3,6}"` sobre el CSS tocado no
  devuelve coincidencias fuera de `var(--color-*, #fallback)` ya existentes.

## Lotes ejecutables

Orden por impacto visible primero, con reversión primitiva a primitiva (cada
lote es un commit aislado que puede revertirse sin afectar a los demás).

### Lote 1 — `openSlideover`/`closeSlideover` (24 Core + 8 módulos = 32 usos)

- **Caracterizar antes de tocar**: prueba JSDOM que abra el slideover, mida
  que hoy no hay `role`/`aria-modal`, que `Escape` no lo cierra y que el foco
  no vuelve al disparador. Esta prueba debe **fallar** contra el código
  actual (documenta el estado real) y pasar tras el lote.
- **Qué se actualiza**: `CONTRATO_CORE_OVERLAY_MENU.md` y
  `CONTRATO_CORE_PINES.md` (tabla de API) para documentar `role="dialog"`,
  `aria-modal`, trampa de `Tab` y retorno de foco como parte del contrato,
  no como comportamiento implícito.
- **Riesgo**: es la primitiva sin apilamiento (singleton); añadir trampa de
  foco no debe interferir con overlays hijos que un consumidor abra dentro
  del slideover (p. ej. un Modal CorePines lanzado desde dentro). Verificar
  con el consumidor más complejo conocido antes de generalizar.
- **Qué podría perderse**: ninguno de los 32 consumidores depende hoy de que
  `Tab` escape del panel; verificar igualmente con `rg` que ninguno usa
  `document.activeElement` fuera del slideover mientras está abierto.
- **Verificación sin navegador**: `node tests/core_pines_slideover_runtime_test.js`
  (nuevo, mismo patrón que `core_pines_modal_runtime_test.js`), `git diff --check`.

### Lote 2 — `toast` (31 Core + 15 módulos = 46 usos)

- **Caracterizar antes de tocar**: prueba que confirme que
  `#core-pines-toast-root` no tiene hoy `aria-live`/`role="region"`.
- **Qué se actualiza**: `CONTRATO_CORE_PINES.md`, fila de Toast.
- **Riesgo**: mínimo; es un atributo en un nodo contenedor creado una sola
  vez, no cambia estructura de cada toast individual ni su temporizador.
- **Qué podría perderse**: nada funcional; verificar que
  `tests/core_pines_toast_runtime_test.js` (existente, límite de 3 toasts)
  sigue en verde sin modificarlo.
- **Verificación sin navegador**: `node tests/core_pines_toast_runtime_test.js`,
  nueva aserción de región viva, `git diff --check`.

### Lote 3 — `openContextMenu`/`openDropdownMenu` (13+1 Core, 4 módulos = 18 usos)

- **Caracterizar antes de tocar**: confirmar con `rg` que ningún consumidor
  pasa ya un `title`/`ariaLabel` a `openContextMenu()` (la opción es nueva).
  Confirmar que `openContextMenu` no mueve foco al primer ítem hoy
  (inconsistencia frente a `openDropdownMenu`).
- **Qué se actualiza**: `CONTRATO_CORE_OVERLAY_MENU.md`, tabla "API mínima
  candidata"; añade `ariaLabel` opcional (default `"Menú contextual"`) a
  `openContextMenu()` y `aria-labelledby` automático hacia el `anchor` en
  `openDropdownMenu()`. Ambas opciones son aditivas.
- **Riesgo**: mover el foco al abrir `openContextMenu()` puede sorprender en
  flujos donde el usuario hace click derecho y espera que el foco del ratón
  no salte; verificar contra los 17 consumidores reales que ninguno depende
  de que el foco permanezca fuera del menú.
- **Qué podría perderse**: si algún consumidor construye sus propios `items`
  esperando que el panel no tenga nombre accesible (poco probable, pero a
  verificar con `rg -n "openContextMenu(" modules/ views/`).
- **Verificación sin navegador**: `composer test:core-pines:dropdown` (existente),
  nuevo `node tests/core_pines_context_menu_runtime_test.js`, `git diff --check`.

### Lote 4 — `openModal`/`closeModal` (29+18 Core, 27+10 módulos = 84 usos)

- **Caracterizar antes de tocar**: inventariar con `rg` cuántos de los
  modales reales (`data-core-pines-modal-root`) ya declaran
  `aria-describedby`; hoy la muestra revisada (`views/configuracion_api.php`)
  no usa ninguno.
- **Qué se actualiza**: `CONTRATO_CORE_PINES.md` documenta
  `aria-describedby` como opcional, ligado a un nodo de descripción si
  existe; no se fuerza en modales sin descripción.
- **Riesgo**: es el mayor volumen de consumidores (84 llamadas); por eso va
  al final pese a ser la primitiva visualmente más repetida. No hay brecha
  de accesibilidad de fondo que justifique adelantarlo.
- **Qué podría perderse**: nada de comportamiento; el cambio es
  exclusivamente de documentación/opción aditiva salvo que se decida además
  alinear visualmente el markup interno con `data-slot` de shadcn (fuera de
  alcance funcional, sólo si el usuario lo pide explícitamente en una
  iteración visual separada).
- **Verificación sin navegador**: `composer test:core-pines:modal` (existente),
  `git diff --check`.

### Fuera de este programa

- **Tabs**: sin brecha real detectada; no se abre lote salvo nuevo
  consumidor que lo justifique.
- **AssignmentPicker, HoverCard, Tooltip, Copy, Rating**: fuera del alcance
  pedido (diálogo/panel lateral/toast/menús/pestañas/combobox); no se tocan
  en este plan.
- **Combobox**: no es una primitiva CorePines; su contrato vive en
  `CoreSelect` y no cambia.

## Terminado cuando

- Los cuatro lotes están cerrados o explícitamente descartados con
  justificación, cada uno con su prueba focal en verde y su documentación
  canónica actualizada (`CONTRATO_CORE_PINES.md`,
  `CONTRATO_CORE_OVERLAY_MENU.md`).
- `rg -n "CorePines\."` sobre `modules/**` produce exactamente los mismos
  79 puntos de llamada con los mismos argumentos que al inicio del plan.
- Ningún color, radio, sombra o tipografía literal aparece en
  `assets/css/core-pines.css`; todo pasa por Theme V2.
- `--nxg-z-*` y `body.crm-overlay-active`/`body.core-pines-modal-open`
  conservan nombre y valor.
- `git diff --check` limpio y `graphify update .` ejecutado tras cada lote de
  código.
