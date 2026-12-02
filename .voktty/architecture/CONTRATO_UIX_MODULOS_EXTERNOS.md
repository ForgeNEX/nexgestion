# UIX para módulos externos / contrato de adopción

Estado: activo, 2026-08-16.

## Propósito

Un módulo externo que se renderiza dentro del shell staff de NEXGestion debe
parecer parte del framework sin mover su lógica vertical al core. Este contrato
define qué piezas UIX debe reutilizar, qué puede conservar local y cómo declarar
excepciones o deuda técnica.

No sustituye la documentación distribuible de `modules/`. La guía pública para
desarrolladores externos vive en `modules/STACK_CORE_UI.md` y se enlaza desde
`modules/README.md`, `modules/INICIAR_IA.md` y `modules/EXTERNAL_DEV_GUIDE.md`.
Este documento es la fuente interna para coordinar arquitectura, planes y
guardas.

## Ownership

| Responsabilidad | Dueño |
| --- | --- |
| Manifest, vistas, acciones, permisos, SQL, migraciones, endpoints públicos, hooks, mounts, textos y cálculos de negocio | `modules/<slug>/` |
| Rutas staff, despacho HTMX, filtrado por módulo activo/grupo/permiso y menú shell | Core modular (`GestorModulos`, `router.php`, shell) |
| Markup canónico, foco, teclado, portal, cierre, geometría, estados, tokens, vendors compartidos y lifecycle HTMX de primitives repetibles | Core UIX |
| Evidencia de adopción, excepciones, deuda local y siguiente paso del módulo | `modules/<slug>/README.md`, `CHANGELOG.md` y `BITACORA.md` |
| Regla transversal o nueva capacidad reutilizable | `.voktty/architecture/*` y `.voktty/domains/*` |

El core no debe incorporar ramas por slug para resolver una necesidad visual de
un módulo. Si la necesidad puede repetirse, se extrae como primitive o contrato;
si es exclusiva de la vertical, queda local y documentada.

## Nivel de adopción por familia

Cada módulo con interfaz staff debe declarar en su README, cuando aplique, una
sección `UIX` o `UIX v2` con una tabla o lista equivalente:

| Familia | Estado permitido | Evidencia mínima |
| --- | --- | --- |
| `adopted` | La vista consume la primitive o compositor oficial. | Archivo consumidor y prueba/render/smoke aplicable. |
| `compatible` | La vista mantiene markup local pero respeta Theme V2, HTMX, foco y wrappers públicos; no duplica runtime. | Motivo y frontera de migración. |
| `legacy` | Patrón anterior tolerado temporalmente. | Riesgo, alcance y siguiente lote candidato. |
| `exception` | Motor o layout especializado que no debe forzarse a una primitive común. | Justificación funcional, contrato de vendor/wrapper y validación. |

No se acepta `adopted` por apariencia. Debe existir consumo real de la API,
partial, atributo o wrapper oficial.

## Primitives obligatorias antes de crear alternativas

- Cabeceras de vistas staff convencionales: `views/partials/module_hero.php`
  bajo `CONTRATO_CORE_HERO.md`.
- Listas y tablas nuevas: CoreList v2 y, para módulos, además
  `CONTRATO_CORE_LIST_MODULOS.md`.
- Formularios, campos, elecciones y acciones cubiertas:
  CoreForm/CoreChoice/CoreAction bajo `CONTRATO_CORE_FORM.md`.
- Selectores, tags, edición rica, fecha, máscaras y uploads:
  `CoreSelect`, `CoreTagify`, `CoreRichEditor`, `CoreDatepicker`, `CoreMask` y
  `CoreFilePond`.
- Overlays: CorePines Modal, Slideover, ContextMenu, DropdownMenu, Tabs,
  AssignmentPicker, Tooltip, Hover Card y Copy; Popover acotado se rige por
  `CONTRATO_CORE_OVERLAY_MENU.md` y no sustituye AssignmentPicker para
  etiquetas/asignaciones.
- Estados, badges, indicadores, progreso, empty, loading y error:
  `CONTRATO_CORE_STATES.md`, CoreList empty tabular, feedback HTMX global y
  acentos semánticos de Theme V2.
- KPI/cards y dashboards mixtos: `CONTRATO_CORE_KPI_CARD.md`,
  CoreDashboardGrid cuando haya layout editable/persistente y Theme V2 para la
  piel.
- Gráficas, calendarios, tablas densas, mapas y vendors compartidos: wrappers
  públicos (`CRMECharts`, FullCalendar bajo contrato de módulo, Tabulator,
  Leaflet vía `CRMAssetLoader.load('geo')`, Three.js vía
  `CRMAssetLoader.load('three')` + `CoreThree.load()`) y tokens Theme V2. El
  vendor 3D es propiedad del core; el módulo solo conserva su renderer de
  dominio.

## Runtime compartido: lo que un módulo nunca toca

Añadido 2026-09, tras una cadena de averías que el core sufrió por
mitigaciones bienintencionadas escritas dentro de módulos. Las tres primeras
filas son globales: un módulo las hereda, no las decide.

| Responsabilidad | Dueño | Nunca en un módulo |
| --- | --- | --- |
| Configuración de HTMX (`htmx.config.*`) | `admin.php`, junto al resto de la configuración | Cuatro módulos pusieron cada uno su `refreshOnHistoryMiss = true`; el core acabó con la misma decisión repetida cuatro veces y sin dueño. |
| Desmontaje de Alpine antes de un swap | `assets/js/core-alpine-swap-teardown.js` | Dos copias destruían además **el objetivo** del swap. En un swap `innerHTML` el objetivo sobrevive: destruirlo mata un componente que nadie va a volver a montar. Así se quedó el shell del lateral sin su `x-data`, colapsado y sin poder reabrirse. |
| Reparación de `x-data="miUI()"` cuya fábrica llega en el `<script>` del fragmento | `assets/js/core-alpine-fragment-components.js` | La carrera es real -el shell ejecuta los `<script>` después de insertar el HTML- pero la resuelve el core tras cada swap. Un módulo que la necesite antes de tiempo llama a `window.crmAlpineFactory(nombre, fábrica)`; no necesita `x-ignore` ni reparación propia. |
| Declaraciones de ámbito global en un `<script>` del layout | Core, con `window.x = window.x \|\| …` | Una `const` de nivel superior revienta con «already been declared» si HTMX reinyecta el layout, y ese `SyntaxError` aborta el swap entero. Fue justo lo que los módulos intentaban esquivar. |

Dos reglas más de la misma familia, que no son globales pero rompen igual:

- **Ninguna comilla doble dentro de un atributo Alpine**, ni siquiera en un
  comentario alojado en `x-data="{ … }"`: la primera cierra el atributo y
  Alpine recibe un trozo suelto. Usa `«»` o comillas simples.
- **Ningún listener global en `document`/`window`** para algo propio de una
  vista. El fragmento se remonta en cada swap: ámbito a su raíz e idempotente.

Guardas:

- `tests/module_global_hooks_ratchet_test.php` (en `composer guard:modulos`):
  trinquete sobre `htmx.config` y sobre el desmontaje propio. Inventaría la
  deuda existente y falla si crece —o si un pendiente se limpia y no sale de
  la lista—.
- `tests/module_fragment_javascript_guard_test.js`: compila de verdad, con un
  parser de JavaScript, todo el JS y todas las expresiones Alpine que emiten
  los módulos (449 scripts y 3828 expresiones hoy, todos verdes). Un `php -l`
  limpio no dice nada sobre el JavaScript que el fichero publica: dos averías
  de esta sesión -un comentario partido que mataba un IIFE entero, y unas
  comillas que cerraban un `x-data`- sólo eran visibles así.
- `tests/alpine_attribute_expression_test.js`: lo mismo para el shell.

La guía pública equivalente, la que lee quien escribe el módulo, vive en
`modules/STACK_CORE_UI.md`, sección «8) Alpine.js».

## Excepciones válidas

Una excepción es válida cuando conserva rutas, permisos, payloads, fallback y
HTMX del módulo y además evita duplicar una responsabilidad core existente.

Ejemplos válidos:

- FullCalendar para una agenda operativa.
- Tabulator o un data grid especializado para edición densa no equivalente a
  CoreList.
- Drag and drop, canvas, editores visuales o shells de pantalla completa donde
  el hero estándar rompe el viewport.
- Catálogos o colores propietarios cuando el color es dato de negocio, no piel
  de interfaz.
- Un wrapper local que delega en una primitive core sin cambiar su API.
- Un renderer de dominio para canvas/3D que delega el runtime en `CoreThree` y
  no distribuye una copia del vendor.

Ejemplos no válidos:

- Copiar un hero, toolbar, tabla, modal, dropdown, selector o toast porque
  “queda parecido”.
- Añadir listeners globales de `document`/`window` para foco, cierre, portal,
  pestañas, copia o feedback cuando CorePines/CoreSelect ya cubren el caso.
- Cargar CDNs o bundles equivalentes a vendors ya publicados por el shell.
- Cambiar rutas, permisos, parámetros, targets HTMX o respuestas para encajar
  una primitive visual.

## Plantilla mínima en `modules/<slug>/README.md`

```md
### UIX v2

- CoreHero: adopted en `views/panel.php`; acciones autorizadas en
  `$moduleHeroActionsHtml`.
- CoreList: adopted en `views/items.php`; contrato v2 con columns y prueba
  `tools/uix_v2_contract_test.php`.
- Selectores: adopted con `data-core-select`; catálogos cortos usan native.
- Overlays: adopted con CorePines Modal/ContextMenu; sin `window.confirm()`.
- Estados: compatible con Theme V2; empty tabular delegado a CoreList.
- Excepciones: FullCalendar se mantiene como motor especializado; se inicializa
  tras HTMX y no carga CDN propia.
- KPI: `gastos_balance` está adoptado en `modules/gastos/views/panel.php` con
  `CoreKpiCard`; otras métricas locales requieren un lote explícito.
```

El README del módulo debe ser autosuficiente para un desarrollador que solo
recibe `modules/`. No puede exigir leer `PROMPTS/` para entender la adopción.

## Evidencia contrastada

`modules/escuela_natacion/README.md` declara una adopción UIX v2 útil como
referencia:

- sus vistas declaradas componen CoreHero y Theme V2;
- `Alumnos` y `Grupos y sesiones` usan CoreList v2;
- los selects staff adoptan CoreSelect nativo;
- Agenda, Alumnos, Credenciales, Cribado y Pool Tetris usan CorePines para
  overlays y confirmaciones;
- FullCalendar, Tabulator y tableros drag-and-drop quedan como motores
  especializados dentro del shell semántico;
- `tools/uix_v2_contract_test.php` y `tools/uix_v2_render_test.php` son la
  regresión focal del módulo.

Esta evidencia no autoriza copiar la lógica de Escuela Natación al core. Sólo
demuestra el formato de adopción.

## Verificación proporcional

Para documentación de adopción:

```bash
rg -n "CONTRATO_UIX_MODULOS_EXTERNOS|UIX-1000|adopci[oó]n UIX|STACK_CORE_UI" PROMPTS modules
git diff --check
```

Para una migración real de módulo:

```bash
php scripts/validate_module_manifests.php
php tools/refactor-audit/core-list-guard.php --files=modules/<slug>/views/<vista>.php
php modules/<slug>/tools/uix_v2_contract_test.php
php modules/<slug>/tools/uix_v2_render_test.php
git diff --check
graphify update .
```

Ejecutar sólo las pruebas que existan y declarar las no disponibles. Si se toca
código, la actualización de Graphify es obligatoria.
