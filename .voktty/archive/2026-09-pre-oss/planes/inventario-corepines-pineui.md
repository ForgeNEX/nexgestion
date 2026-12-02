# Inventario propuesto de adopción PineUI en CorePines

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **SUPERADO**. Cerrado y archivado.
> El inventario ya no guia: sus P0 estan resueltos y con trinquete.
> Evidencia: `data-core-pines-tooltip-message` tiene 0 apariciones en codigo y solo
> sobrevive como asercion negativa en `tests/core_pines_modal_contract_test.php:53-54`;
> los modales P0 estan migrados (`configuracion_api.php` x4, `usuarios.php` x4,
> `grupos.php`, `configuracion_agentes.php`, `prospectos_etiquetas.php`); los tres
> modales secundarios de Usuarios (:406, :455, :528) ya llevan `role="dialog"`;
> Copy y Dropdown se entregaron como `UIX-R100`/`UIX-R200` con prueba propia;
> Popover se descarto con razon en `UIX-R210`.
> El propio documento se contradice: su tabla de senales (linea 27) da el alias de
> tooltip por normalizado mientras su matriz (linea 151) lo sigue listando como P0.
> RESIDUO VIVO, trasladado a `plan-uix-universalizacion-core.md` (UIX-900):
> `views/spotlight.php:16-165` implementa Command/Spotlight en PHP puro, sin CorePines;
> y `modules/gestor_rrss/views/post_form.php:222` conserva tabs vanilla.
<!-- /auditoria-planes -->

Estado: familia Modal de API/Webhooks, `Grupos y Permisos` y modal principal de `Usuarios` implementados en Configuración; piloto Agentes IA implementado con Modal, CoreSelect y Tabs; arnés técnico conservado en Etiquetas; pendiente de validación visual, 2026-08-09.

Este documento es el inventario de decisión previo a cualquier migración masiva. Su objetivo es localizar UI vanilla o wrappers equivalentes, justificar dónde aporta PineUI/CorePines y evitar que una apariencia atractiva se convierta en otro fork local.

## Criterio de lectura

- **Migrar:** existe o se diseñará una capacidad contractual CorePines y el patrón actual es un consumidor claro.
- **Componer:** usar markup, tokens y partials core sin añadir runtime PineUI.
- **Mantener:** el patrón actual ya es correcto, especializado o está cubierto por otro contrato core.
- **Excepción justificada:** el editor, canvas, multimedia o dependencia externa necesita conservar su implementación; se documenta la frontera y no se replica como primitive global.
- **Prioridad P0:** piloto o corrección que desbloquea el barrido. **P1:** primera ola operativa. **P2:** segunda ola. **P3:** sólo si aparece un consumidor real.

## Señales del barrido estático

La búsqueda inicial se hizo sobre `views/` y `modules/`, excluyendo `modules/MIGRACION_OFTA/`. Son señales para ordenar la inspección, no el número de migraciones:

| Señal | Resultado | Lectura |
| --- | ---: | --- |
| Marcadores/IDs de modal | 331 | Hay mucha superficie vanilla, pero incluye referencias repetidas y modales especializados. |
| Archivos con modales | 103 | Conviene empezar por un modal autocontenido y después por familias. |
| Selects HTML | 2.056 | No se debe migrar a PineUI raw: primero se decide entre `CoreSelect` y select nativo. |
| Inputs de archivo | 98 | Inspeccionar `CoreFilePond`, media picker y elfinder antes de crear Image Gallery. |
| Tablas HTML | 627 | El camino es `CoreList`/`core_table_*`, no copiar la tabla de demostración. |
| Triggers de tooltip CorePines | 15 | El contrato ya se usa, pero hay que corregir los consumidores antiguos. |
| Alias antiguo de tooltip | 0 | Los dos consumidores legacy fueron normalizados a `data-tooltip-content`. |
| Tabs CorePines | 3 | Hay una base reutilizable; faltan localizar y priorizar tabs vanilla. |

## Cobertura nominal del catálogo visible

La siguiente matriz deja constancia de cada elemento visible pedido. El contrato detallado contiene la descripción y la dependencia de cada elemento; esta tabla añade su destino de barrido para que la propuesta no pierda ningún nombre al pasar a implementación.

| Elemento | Destino de inventario | Decisión inicial |
| --- | --- | --- |
| Accordion | FAQs de Store Builder y secciones colapsables | Componer; primitive si se repite |
| Alert | feedback persistente y estados de formulario | Componer |
| Badge | estados, etiquetas y clasificación | Componer |
| Banner | avisos globales dismissible | Diseñar P2 |
| Breadcrumbs | Informes y superficies con jerarquía | Componer |
| Button | acciones del piloto y superficies CRM | Componer |
| Card | bloques, paneles y agrupación visual | Componer |
| Checkbox | preferencias, filtros y permisos | Mantener nativo/componer |
| Command | `views/spotlight.php` | Migrar/adaptar P1 |
| Context Menu | acciones contextuales existentes | Mantener CorePines |
| Copy to Clipboard | IDs, enlaces y valores copiables | Diseñar utilidad P1 |
| Date Picker | filtros y fechas de propuestas | Mantener `CoreDatepicker` |
| Dropdown Menu | toolbar de tareas/tickets/topbar | Diseñar P1 |
| Full Screen Modal | previews y detalle inmersivo | Evaluar después de Modal |
| Hover Card | entidades CRM | Mantener CorePines |
| Image Gallery | media picker y compositor RRSS | Evaluar P2 |
| Marquee | bloques públicos con movimiento | Excepción P3 |
| Menu Bar | superficies públicas o de aplicación concretas | Mantener shell |
| Modal | `views/configuracion_api.php` — `#modal-new-key`; arnés `#label-modal` | Migrar P0 |
| Monaco Editor | JSON/código/configuración avanzada | Excepción P3 |
| Navigation Menu | landing pública; sidebar autenticado | Componer por ownership |
| Pagination | listas y tablas CoreList | Mantener CoreList |
| Popover | filtros compactos y tags | Diseñar P1 |
| Progress | importaciones, cargas y procesos | Componer |
| Quotes | contenido editorial autorizado | Excepción P3 |
| Radio Group | opciones únicas en formularios | Mantener nativo/componer |
| Range Slider | filtros realmente continuos | Mantener nativo |
| Rating | valoraciones de entidades | Mantener CorePines |
| Retro Grid | branding o landing pública | Excepción P3 |
| Select | catálogos del CRM | Mantener `CoreSelect` |
| Slide-over | detalle lateral existente | Mantener CorePines |
| Switch | preferencias booleanas | Componer con input accesible |
| Table | listados CRM | Mantener/migrar `CoreList` |
| Tabs | RRSS, Blog y tabs vanilla | Migrar P1 |
| Text Animation | landing/onboarding opt-in | Excepción P3 |
| Text Input | formulario del piloto y formularios core | Componer |
| Textarea | notas y formularios | Componer |
| Textarea (auto-resize) | campos multilinea repetidos | Diseñar si se repite |
| Toast Notification | feedback local | Mantener `CorePines.toast()` |
| Tooltip | dos alias legacy + triggers actuales | Corregir P0 |
| Typing Effect | landing pública | Excepción P3 |
| Video | previews multimedia reales | Excepción P3 |
| Headers | landing y superficies públicas | Componer por módulo |
| Navigations | landing y portales públicos | Componer por módulo |
| Heros | `landing_builder`, bloque `Hero Pro` | Componer por editor |
| Coming Soon | estados públicos de landing | Especializado |
| Titles | jerarquía de páginas públicas | Componer Theme V2 |
| Logos | bloque `Logos` y marcas autorizadas | Componer datos reales |
| Content | bloques JSON/editoriales | Componer schema |
| Features | bloque `Features 3` | Componer Card/tokens |
| Integrations | catálogo de integraciones real | Especializado |
| Teams | perfiles/equipos autorizados | Especializado |
| Blog | módulo Blog y previews | Ownership del módulo |
| Forms | captación y contacto públicos | Componer contrato de formulario |
| Call to Actions | landing y `Hero Pro` | Componer Button/enlace |
| Testimonials | bloque `Testimonials` | Excepción de contenido |
| FAQs | bloque `FAQs` | Componer con Accordion |
| Pricing | bloque `Pricing` y billing | Especializado con contrato billing |
| Footers | bloque `Footer` y landing | Componer por superficie |

## Piloto operativo implementado: Configuración > API & Webhooks > API Keys

**Superficie:** [`views/configuracion_api.php`](../../../views/configuracion_api.php), modales `#modal-new-key`, `#modal-edit-key`, `#modal-new-webhook` y `#modal-edit-webhook`, accesibles desde `Configuración` → `API & Webhooks`.

**Estado anterior vanilla:** los cuatro modales abrían y cerraban con `classList`, `fixed`, `z-50`, handlers inline o listeners locales; contenían formularios HTMX sensibles de credenciales y endpoints webhook.

**Objetivo del piloto:** sustituir sólo la carcasa visual/interactiva por el contrato CorePines `Modal`, sin cambiar scopes, eventos, `key_id`, endpoints, permisos ni persistencia.

**Por qué es el piloto correcto:** se alcanza desde el flujo normal de Configuración, está dentro de una zona con alto uso vanilla, tiene un botón visible, formulario HTMX y suficiente complejidad para demostrar foco, scroll, responsive y consistencia visual sin migrar todavía los cuatro modales de Usuarios ni los formularios grandes de Automatizaciones.

**Implementación realizada:**

1. `CorePines.openModal()`/`closeModal()` expone `aria-modal`, `role=dialog`, foco inicial, retorno de foco, `Escape`, backdrop y bloqueo de scroll.
2. El modal se monta de forma idempotente después de carga inicial y swaps HTMX.
3. Se mantienen intactos los formularios de `#modal-new-key`, `#modal-edit-key`, `#modal-new-webhook` y `#modal-edit-webhook`, `hx-post`, `hx-target`, scopes, eventos, `key_id`, `wh_id`, permisos y feedback.
4. La carcasa usa la variante visual centralizada `settings` con tokens/variables Theme V2 y clases core; no copia CDN, z-index ni runtime Alpine de la demo upstream.
5. El rellenado de edición desde `data-api-key-*` y `data-wh-*` sigue siendo lógica de dominio, pero abrir/cerrar, foco, Escape, backdrop y scroll quedan en CorePines.
6. `#label-modal` queda como arnés técnico de bajo riesgo; el smoke visual prioritario se hace ahora desde la familia API/Webhooks.

**Criterios de salida:** cero listeners duplicados tras 5 aperturas y un swap HTMX; foco dentro del diálogo; `Escape` y backdrop cierran sin perder el foco original; no hay scroll del body mientras está abierto; errores del servidor siguen siendo la única fuente de feedback; `node --check`, prueba contractual y `git diff --check` pasan.

## Piloto operativo implementado: Configuración > Agentes de IA

**Superficie:** [`views/configuracion_agentes.php`](../../../views/configuracion_agentes.php), alta de perfil `#agent-profile-modal`, selector de enlace API Key y selector de preview.

**Bug corregido:** el catálogo `$availableApiKeys` incluía filas de `api_keys` fuera del usuario actual, además de credenciales revocadas o caducadas. Los enlaces visibles también podían resolver una referencia histórica de otro usuario y `upsert_agent_profile_key` aceptaba por POST una key que ya no era enlazable.

**Implementación realizada:**

1. El catálogo de enlace/preview filtra `is_active = 1` y fecha de expiración vigente.
2. El servidor valida de nuevo estado y caducidad antes de insertar o actualizar `agent_profile_api_keys`.
3. Los selectores usan `CoreSelect` con placeholder explícito de credencial activa.
4. El alta de perfil abandona el bottom-sheet vanilla y usa Modal CorePines `settings/wide`, con foco, Escape, backdrop, scroll-lock, HTMX y footer de acciones.
5. La navegación de la superficie usa Tabs CorePines con presentación de botones estándar: cinco paneles con `aria-controls`/`aria-labelledby`, teclado y activo azul; el estado de sesión se conserva sin duplicar el runtime.
6. Se conservan intactos `create_agent_profile`, los campos de memoria/policy, permisos y `hx-target`.

**Criterios de salida:** sólo aparecen keys del usuario actual, activas y no caducadas en enlace ni preview; los enlaces cruzados no se renderizan y un POST manual con una key no enlazable se rechaza; el alta de perfil abre centrada, atrapa foco, Tabs conserva teclado/panel activo y el formulario HTMX permanece intacto; regresión contractual, PHP lint y `git diff --check` pasan.

## Matriz priorizada de superficies reales

| Familia PineUI | Consumidor vanilla o equivalente | Propuesta | Por qué / riesgo | Prioridad |
| --- | --- | --- | --- | ---: |
| Modal | `views/configuracion_api.php` — `#modal-new-key`, `#modal-edit-key`, `#modal-new-webhook`, `#modal-edit-webhook` | **Familia piloto operativa implementada** | Se alcanza desde Configuración, cubre creación/edición de credenciales y endpoints webhook HTMX y demuestra la sustitución de `fixed/z-50/onclick` y listeners locales vanilla. | P0 |
| Modal | `views/configuracion_agentes.php` — `#agent-profile-modal` | **Piloto operativo implementado** | Alta real de perfiles IA con formulario largo; sustituye bottom-sheet vanilla por Modal `settings/wide` sin cambiar `create_agent_profile`. | P0 |
| Tabs | `views/configuracion_agentes.php` — navegación de Agentes IA | **Piloto operativo implementado** | Sustituye el estado local de cinco pestañas y su ocultado vanilla por el contrato declarativo CorePines, manteniendo la pestaña recordada en sesión y los saltos desde tarjetas/hero. | P0 |
| Modal | `views/grupos.php` — `#group-modal` | **Siguiente consumidor implementado** | CRUD real de grupos con modos crear/editar/consulta; sustituye `fixed/z-50`, backdrop y ciclo de vida local sin cambiar permisos, base de permisos, `action=create/update` ni HTMX. | P0 |
| Modal | `views/usuarios.php` — `#user-modal` | **Piloto Usuarios implementado** | Modal principal de crear/editar/consulta con formulario largo; centraliza foco, portal, responsive, CoreSelect y ciclo HTMX sin alterar acciones, validación DNI/NIE ni sugerencias de dirección. | P0 |
| Modal | `views/prospectos_etiquetas.php` — `#label-modal` | **Arnés técnico implementado** | Caso mínimo con HTMX y CRUD; sirve para regresión del primitive, pero no es la entrada principal del piloto visual. | P1 |
| Modal | `views/usuarios.php` — `#user-invite-modal`, `#user-profile-modal`, `#user-delete-modal` | **Migrar después de validar `#user-modal`** | Comparten capa vanilla, pero invitación, perfil con heatmap y borrado con transferencia tienen estados y datos propios; mantenerlos separados hasta validar el modal principal. | P1 |
| Modal | `views/configuracion_api.php`, `views/notas.php`, `views/calendario_fullcalendar.php`, `views/tickets_view.php` | **Migrar por familia** | Alto valor visual; riesgo de formularios ricos, calendarios, confirmaciones y múltiples raíces superpuestas. | P1/P2 |
| Full Screen Modal | `views/calendario_fullcalendar.php`, previews y superficies de detalle inmersivo | **Evaluar tras Modal** | Puede solaparse con `CoreFloatingView`/slideover; crear otro root sin cerrar esa frontera duplicaría estados. | P2 |
| Command | `views/spotlight.php` | **Migrar/adaptar** | Ya existe una superficie de búsqueda/comandos con permisos y navegación HTMX; es el consumidor natural de Command. | P1 |
| Dropdown Menu | acciones de toolbar en `views/tareas.php`, `views/tickets_view.php` y topbar | **Diseñar y migrar selectivamente** | El menú accionable necesita teclado, click externo y permisos; no debe confundirse con `CoreSelect` ni Context Menu. | P1 |
| Popover | filtros/acciones compactas en `views/tareas.php` y tags en `views/tickets_view.php` | **Diseñar y migrar** | Reduce modales pequeños, pero exige posicionamiento, foco y cierre consistente en viewport móvil. | P1 |
| Context Menu | acciones contextuales existentes | **Mantener CorePines y ampliar sólo con gap real** | Ya existe API central; primero documentar submenú, iconos y disabled antes de copiar Pines raw. | P1 |
| Tooltip | `modules/work_reports/views/list.php:192`; `modules/modulo-prueba/views/panel.php:135` | **Corregir/migrar alias** | Usan `data-core-pines-tooltip-message`, que el runtime actual no lee; es un defecto de contrato, no una nueva UI. | P0 |
| Hover Card | triggers de entidades CRM | **Mantener CorePines** | Ya existe adaptación segura para entidades permitidas; no abrir HTML arbitrario. | P1 |
| Tabs | `modules/gestor_rrss/views/post_form.php` — `#gr-tabs`; `modules/blog/views/plantillas.php` — `.bg-tabs` | **Migrar después de validar dinámicos** | Hay estados `aria-selected` y contenido dinámico; Tabs CorePines ya cubre teclado/HTMX y tiene piloto validable en Agentes IA, pero hay que conservar previews y plataformas. | P1 |
| Accordion | FAQs de `modules/store_builder` y secciones colapsables documentadas | **Componer primero; primitive si se repite** | `details/summary` puede ser suficiente; el runtime sólo aporta valor si hay patrón repetido, animación y estados consistentes. | P2 |
| Banner | avisos globales y mensajes persistentes | **Diseñar** | Requiere política de dismiss, persistencia, audiencia y z-index del shell; no es un Alert temporal. | P2 |
| Copy to Clipboard | campos de IDs, enlaces o tokens visibles del CRM | **Diseñar como utilidad** | Debe centralizar Clipboard API, fallback y toast; nunca copiar secretos sin confirmación del dominio. | P1 |
| Select | 2.056 selects HTML; `views/configuracion_agentes.php` — enlace/preview de API Key; `views/partials/grupo_permisos.php` — selector de módulo; reportes y catálogos | **Mantener/migrar a `CoreSelect`** | El wrapper core ya resuelve catálogo y búsqueda; Agentes IA excluye keys revocadas/caducadas antes de renderizar y Permisos reutiliza el selector central sin cambiar el filtro HTMX. | P1 |
| Date Picker | `views/propuestas_presupuestos.php` y filtros de fechas | **Mantener `CoreDatepicker`** | Flatpickr/localización y formato ya son responsabilidad core; no reemplazar por calendario Pine sin ventaja demostrada. | P1 |
| Table | `views/prospectos.php`, `views/tareas.php`, `views/propuestas_presupuestos.php`, `views/tickets.php` | **Mantener/migrar a `CoreList`** | La tabla CRM incluye filtros, acciones, paginación, HTMX y permisos; el snippet Pines no cubre ese contrato. | P1 |
| Pagination | pies de listas CoreList y tablas vanilla | **Componer/migrar con CoreList** | Debe conservar query string, filtros, permisos y navegación parcial; no introducir paginación aislada. | P1 |
| Image Gallery | `modules/gestor_rrss/views/post_form.php` y media picker | **Mantener wrappers de medios; evaluar galería** | FilePond/media picker resuelven carga; Gallery sólo si existe navegación/preview real reutilizable. | P2 |
| Video | previews multimedia de RRSS/landing | **Excepción especializada** | Requiere captions, poster, política de autoplay y origen seguro; no es una mejora global de CRM. | P3 |
| Monaco Editor | configuración avanzada, código o JSON | **Excepción especializada** | Necesita loader local, CSP, tamaño y validación; no usar el CDN de la demo. | P3 |
| Menu Bar / Navigation Menu | `views/sidebar_clickup.php`, `views/partials/core_workspace_context_nav.php` y topbar | **Mantener shell; evaluar sólo páginas públicas** | La navegación autenticada ya tiene contrato propio y permisos; sustituirla por una demo sería regresivo. | P2 |
| Switch / Checkbox / Radio Group | formularios de preferencias, permisos y filtros | **Componer con inputs nativos; primitive sólo por repetición** | La semántica del dato es más importante que el aspecto; revisar etiquetas, indeterminate y payload antes. | P1/P2 |
| Range Slider | filtros o configuraciones con rango continuo | **Mantener nativo/componer** | Sólo aporta valor con una necesidad de rango real y valor visible; no inventar un control para sustituir un input exacto. | P3 |
| Progress | procesos de importación, carga o estado | **Componer con Theme V2** | Separar progreso real de animación; incluir porcentaje textual y `aria-valuenow`. | P2 |
| Rating | valoraciones de entidades CRM | **Mantener `CorePines`** | Ya existe escala 0–5 y persistencia opcional; no crear otra estrella vanilla. | P1 |
| Toast Notification | feedback local fuera del parser HTMX | **Mantener `CorePines.toast()`** | El contrato ya existe; el feedback servidor sigue en el parser global. | P1 |
| Alert / Badge / Card / Button | todo el CRM, empezando por las superficies P0/P1 | **Componer y normalizar tokens** | Son piezas visuales, no motivos para un runtime nuevo; revisar contraste, estados y jerarquía. | P1 |
| Text Input / Textarea / auto-resize | formularios del piloto, usuarios, notas y configuraciones | **Componer; centralizar micro-primitive si se repite** | Preservar validación, nombres, errores y rich editor; evitar listeners por vista. | P1/P2 |
| Quotes | contenido editorial/marketing | **Mantener fuera del core operativo** | No hay evidencia de una necesidad CRM transversal; usar sólo con contenido real autorizado. | P3 |
| Marquee / Retro Grid | posibles bloques públicos o branding | **Excepción especializada** | Decoración y movimiento; exigir `prefers-reduced-motion` y consumidor público real. | P3 |
| Text Animation / Typing Effect | landing/onboarding público | **Excepción especializada** | Puede ocultar información y añadir dependencia/timers; no usar en labels ni datos operativos. | P3 |

## Inventario de Marketing

| Grupo visible | Consumidor candidato | Propuesta | Motivo |
| --- | --- | --- | --- |
| Headers / Navigations | `modules/landing_builder/` y páginas públicas | **Componer por módulo** | El shell autenticado no debe heredar una navegación de marketing; el builder necesita bloques configurables. |
| Heros / Titles / Call to Actions | `modules/landing_builder/`, `modules/store_builder/views/editor.php` (`Hero Pro`) | **Migrar visualmente por tokens, no runtime** | Es la mayor oportunidad de mejora visual, pero el contenido pertenece al editor y al tenant. |
| Logos / Integrations / Teams | `store_builder` (`Logos`) y catálogos públicos | **Componer con datos autorizados** | Evita datos demo y permite controlar assets, consentimiento y enlaces. |
| Content / Features | `store_builder` (`Features 3`) y bloques JSON de landing | **Componer con schema de bloque** | Centralizar variante, tipografía y spacing sin romper contenido ya guardado. |
| Blog | `modules/blog/views/plantillas.php` y vistas públicas Blog | **Mantener ownership del módulo; adoptar Tabs/Card donde proceda** | Las rutas, previews e iframe no deben depender de un bloque global. |
| Forms | landing pública, contacto y captación | **Componer sobre contratos de formulario core** | CSRF, validación, rate limit, honeypot y feedback tienen prioridad sobre el snippet visual. |
| Testimonials | `store_builder` (`Testimonials`) | **Excepción controlada del editor** | Requiere contenido aprobado, no una API global ni datos ficticios. |
| FAQs | `store_builder` (`FAQs`) y páginas públicas | **Componer con Accordion** | Buen caso para una variante accesible y reutilizable si el schema de preguntas es común. |
| Pricing | `store_builder` (`Pricing`) y billing público | **Especializado** | El precio debe salir del contrato billing/tenant; nunca copiar valores del ejemplo Pines. |
| Footers / Coming Soon | `store_builder` (`Footer`) y estados públicos de landing | **Componer por superficie** | Dependen de marca, enlaces legales, estado de publicación y configuración del tenant. |

## Orden de ejecución propuesto

1. **P0 — contrato:** normalizar tooltip y añadir regresión; aprobar API de Modal.
2. **P0 — piloto:** migrar la familia de API Keys y comparar creación/edición en Configuración.
3. **P1 — overlays:** Modal en grupos/usuarios, Dropdown, Popover y Command en Spotlight.
4. **P1 — primitives existentes:** barrido de `CoreSelect`, `CoreDatepicker`, `CoreList`, Tooltip, Tabs, Toast y Rating para retirar forks vanilla evidentes.
5. **P2 — módulos:** RRSS, Blog, Landing y Store Builder, respetando ownership y contenido persistido.
6. **P3 — especializados:** Monaco, Video, Gallery, motion, Marquee, Retro Grid y Marketing sin consumidor operativo demostrado.

## No-go del barrido

- No reemplazar todos los elementos con snippets PineUI por coincidencia de nombre.
- No cargar Alpine, GSAP, Monaco o CDN de Pines desde cada vista.
- No migrar un modal antes de resolver foco, Escape, scroll, z-index, HTMX y retorno de foco.
- No sustituir `CoreSelect`, `CoreDatepicker`, `CoreList` o `CoreFilePond` por equivalentes raw.
- No aplicar bloques Marketing del editor sobre contenido de tenant sin una migración de schema reversible.

## Evidencia y siguiente decisión

La siguiente decisión es validar visualmente `Configuración > Agentes de IA`. Si sus criterios de salida se cumplen, el contrato de Modal y el uso de `CoreSelect` quedan listos para la siguiente superficie; si no, se corrige el primitive antes de ampliar el alcance.
