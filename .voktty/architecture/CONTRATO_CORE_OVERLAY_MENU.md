# CoreOverlayMenu / overlays avanzados y menús

Estado: contrato de frontera en observacion; Copy implementado en UIX-R100,
Dropdown anclado implementado en UIX-R200 y adopciones AssignmentPicker
extendidas hasta UIX-R230, 2026-08-17.

## Objetivo

`CoreOverlayMenu` nombra la familia de overlays ligeros, menús anclados y
utilidades de interacción que viven entre un botón simple y un modal completo.
El contrato decide qué debe entrar en `CorePines`, qué debe quedarse como
composición HTML/CSS, y qué requiere una primitive especializada fuera de un
menú genérico.

UIX-900 no crea runtime, partial ni guarda. Fija la frontera para que Dropdown,
Popover, Accordion, Command, Banner, Switch y Copy to Clipboard no se
implementen como listeners locales incompatibles entre vistas. UIX-R100 y
UIX-R200 materializan los dos primeros lotes runtime acotados: Copy y Dropdown
anclado.

## Evidencia existente

- `CorePines` ya publica Modal, Slideover, ContextMenu, AssignmentPicker,
  Tooltip, Hover Card, Tabs, Rating y Toast. Su contrato canónico es
  `CONTRATO_CORE_PINES.md`.
- `openAssignmentPicker()` demuestra el patrón reutilizable de panel anclado:
  portal único, posicionamiento, `Escape`, click exterior, foco, flechas,
  espera del callback y ownership de dominio para catálogo, endpoint, permiso,
  feedback y recarga. En Tickets detalle y listado también cubre alternancia
  múltiple con `closeOnToggle: false`; Tareas listado reutiliza la misma
  primitive para etiquetas por fila conservando `assign_label`/`unassign_label`.
  Por tanto, un "popover de etiquetas" no justifica por sí solo
  `openPopover()`.
- `openContextMenu()` ya resuelve acciones contextuales en Calendario, Notas y
  otros consumidores. Comparte renderer con Dropdown para separadores, danger,
  disabled y teclado básico; submenús e iconos siguen fuera del primer corte.
- `openDropdownMenu()` resuelve acciones ancladas a un trigger visible y queda
  adoptado por `views/tickets_view.php#ticket-detail-more-btn` para `Más
  acciones`, sin modificar las tres acciones de dominio ni sus rutas/fallback.
- Tickets detalle/listado y Tareas listado usan AssignmentPicker para
  etiquetas. Calendario, Tickets y Blog tienen lógica local de copiar al
  portapapeles; Blog y otros módulos conservan switches visuales locales. Son
  consumidores candidatos, no superficies migradas.
- `modules_lab/components/ui/*` contiene variantes React/Radix de Popover,
  Dropdown, Accordion, Command y Switch. Sirven como referencia conceptual de
  accesibilidad y composición, no como runtime del CRM staff PHP/HTMX.
- Theme V2 ya define tokens para `component.menu`, `component.dropdown`,
  `component.hoverCard`, `component.tooltip`, `component.tabs`,
  `component.modal`, `component.slideover` y adaptadores de librerías.

## Frontera de ownership

- CorePines gobierna portal, raíz global, z-index contractual, posicionamiento,
  colisión de viewport, cierre por `Escape`, click exterior, scroll/resize,
  foco, teclado, `aria-*`, reducción de movimiento, tema y montaje idempotente
  tras HTMX.
- Theme V2 gobierna superficie, borde, sombra, radio, foco, hover, danger,
  separadores y densidad mediante `component.menu` y tokens especializados.
- El dominio conserva visibilidad del trigger, permisos, lista de acciones,
  labels, iconos funcionales, endpoints, payloads, fallback HTML/HTMX,
  confirmaciones de negocio, contenido cargado y decisión de refresco.
- Los adaptadores de librerías conservan sus popups internos cuando dependen de
  su propio lifecycle: FullCalendar, EditorJS/CoreRichEditor, Tagify,
  Tabulator, FilePond, Flatpickr y similares no se reescriben por apariencia.
- Un overlay no debe resolver problemas de datos, permisos, rutas, filtros o
  persistencia. Sólo presenta y coordina interacción.

## Decisión por candidato UIX-900

| Candidato | Decisión | Regla |
| --- | --- | --- |
| Dropdown Menu | Implementado en CorePines UIX-R200. | `CorePines.openDropdownMenu({ anchor, items, placement })` abre un menú de acciones anclado a un trigger visible, comparte esquema de items con ContextMenu, conserva foco de retorno y no sustituye `CoreSelect`, filtros CoreList ni navegación principal. |
| Popover genérico | Candidato CorePines P1 con alcance estrecho. | Panel anclado para controles compactos o contenido breve ya confiable. No acepta HTML arbitrario remoto ni reemplaza Modal, Slideover, Hover Card o AssignmentPicker cuando alguno cubre el caso; asignar etiquetas pertenece a AssignmentPicker. |
| Command | Primitive especializada del shell, no menú genérico. | Debe integrarse con Spotlight, permisos, navegación HTMX, catálogo autorizado y búsqueda. Puede reutilizar capa/portal CorePines, pero su contrato pertenece a comandos del CRM. |
| Accordion | Composición primero. | Preferir HTML semántico o un partial declarativo para FAQ/secciones. Sólo entra en CorePines si dos consumidores operativos requieren teclado, animación, estado single/multiple e inicialización HTMX común. |
| Banner | Primitive especializada de estado/aviso. | Requiere audiencia, persistencia de dismiss, prioridad, z-index del shell y relación con CoreStates/Notificaciones. No es un toast ni un alert local. |
| Switch | CoreChoice/native input por defecto. | Un switch visual sólo es válido si conserva checkbox/radio como fuente de verdad, label, payload, validación y accesibilidad. No sustituye permisos o matrices con lógica propia. |
| Copy to Clipboard | Utilidad CorePines implementada. | `CorePines.copyText()` centraliza Clipboard API, fallback `textarea`, feedback único y mensajes escapados. No copia secretos, tokens o datos sensibles salvo opt-in explícito del dominio. |

## API mínima candidata

### Menú accionable

La API compartida para Dropdown y ContextMenu acepta en el primer corte:

| Campo | Regla |
| --- | --- |
| `anchor` / `x,y` | Dropdown usa trigger; ContextMenu usa coordenadas. |
| `items` | Lista de acciones ya autorizadas por el dominio. |
| `label` | Texto visible obligatorio para cada acción. |
| `icon` | Pendiente. Nombre semántico opcional; el core sólo podrá renderizar iconos permitidos cuando exista consumidor real. |
| `danger` | Intención destructiva visual; no sustituye confirmación ni permiso. |
| `disabled` | Estado visible no accionable con motivo opcional. |
| `separator` | Separación visual sin interacción. |
| `onClick` / `href` / `hx` | En el primer corte runtime sólo `onClick`. `href`/`hx` quedan documentados para una ampliación con fallback real. |
| `placement` | Preferencia de ubicación; el core resuelve colisión de viewport. |

Submenús y selección marcada quedan fuera del primer corte salvo consumidor real
que demuestre necesidad. Añadirlos sin evidencia complicaría foco y móvil.

### Popover acotado

Un futuro popover debe declarar `anchor`, `title`, `content`, `actions`,
`placement`, `trapFocus` y `dismissible`. Si el contenido contiene formulario,
mutación, carga remota o HTML de usuario, debe justificarse frente a Modal,
Slideover o un wrapper especializado.

### Copy

La utilidad publicada es `CorePines.copyText({ value, successMessage,
errorMessage, sensitive })`. `value` llega desde el dominio; el core no lee
campos por selector salvo que una primitive declarativa lo autorice. El runtime
devuelve `Promise<boolean>`, usa `navigator.clipboard.writeText()` y degrada a
`textarea` + `execCommand("copy")`. `sensitive=true` obliga al consumidor a
presentar intención explícita antes de copiar.

## Reglas de adopción

1. Reutilizar Modal, Slideover, ContextMenu, AssignmentPicker, Tooltip, Hover
   Card o Tabs si ya cubren la interacción.
2. No usar Dropdown para seleccionar datos persistentes; eso pertenece a
   CoreSelect, CoreTagify, CoreChoice o un formulario.
3. No usar Popover para edición compleja, confirmaciones destructivas o detalle
   largo; usar Modal o Slideover.
4. No cargar Pines, Alpine plugins, Radix, cmdk ni CDN en el shell PHP/HTMX para
   resolver un candidato. La referencia se traduce a wrappers locales.
5. Todo contenido insertado como HTML debe ser confiable y generado por servidor
   o plantilla controlada. Texto de usuario se inserta como texto escapado.
6. El feedback de mutaciones HTMX sigue usando `data-action-feedback`; Copy y
   acciones locales pueden usar `CorePines.toast()` sin duplicar el parser.
7. Una guarda sólo puede activarse sobre superficies adoptadas explícitamente.
   No se permite una búsqueda global que bloquee legacy o módulos externos.

## Primeros candidatos seguros

- Copy to Clipboard: runtime mínimo cerrado en UIX-R100 con reutilización en
  Hover Card y Tickets. Calendario, Blog, Whiteboards y módulos quedan como
  candidatos de adopción por lote, no migración global.
- Dropdown Menu: runtime mínimo cerrado en UIX-R200 con `Más acciones` de
  Tickets. Topbar y otros menús de acciones quedan como candidatos de adopción
  por lote, no migración global.
- Popover: filtros compactos o ayuda contextual de Tickets/Tareas si la
  interacción no requiere edición compleja, modal, DropdownMenu ni
  AssignmentPicker.
- Command: Spotlight, porque ya existe superficie de búsqueda/comandos con
  permisos y navegación del shell.

Accordion, Banner y Switch quedan documentados, pero no son el primer runtime
seguro: necesitan consumidor y reglas de estado/persistencia más precisas.

## Verificacion

Para cambios documentales de este contrato basta con verificar referencias y
consistencia de diff. Para runtime UIX-R100/UIX-R200 se exige prueba focal,
consumidor real y graph actualizado:

```bash
composer test:core-pines:copy
composer test:core-pines:dropdown
composer test:core-pines:assignment-picker:tareas
rg -n "CONTRATO_CORE_OVERLAY_MENU|CoreOverlayMenu|UIX-900|UIX-R100|UIX-R200|UIX-R230|Dropdown Menu|Copy to Clipboard|AssignmentPicker" PROMPTS
git diff --check
graphify update .
```

Una futura implementacion runtime debera añadir prueba JS/PHP focal, consumidor
real migrado, regresion de HTMX/foco/teclado/móvil/tema, y `graphify update .`.
# Frontera de duración

CorePines abre trabajo breve y contextual, no sustituye una pantalla de
composición. La decisión de modal, vista previa, choice o composer in-page se
define en `CONTRATO_CORE_DECISION_SURFACE.md`. Un modal no se usa para crear o
editar documentos con líneas, adjuntos o revisión deliberada.
