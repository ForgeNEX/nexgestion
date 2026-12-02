# CoreList: contrato completo de vistas tabulares

<!-- auditoria-planes:2026-09-08 -->
> **AUDITORIA DE PLANES - 2026-09-08**
>
> ESTADO AUDITADO 2026-09-08: **CUMPLIDO EN PARTE**. CL-100 a CL-400 cerrados,
> CL-600 al 87%, CL-700 y CL-800 sin empezar.
> Evidencia: `src/UI/List/` contiene las 13 clases prometidas y existe
> `views/partials/core_list_complete.php` con sus 12 partials; 13 de las 15 superficies
> declaran `contractVersion: 'v2'`; el runtime de seleccion masiva (CL-750) es real en
> `assets/js/core-list.js:233-288`, con `scope === 'filtered'` frente a `'page'`;
> hay 20 ficheros de prueba `*core_list*` en `tests/`.
> FALTA:
> - Las dos superficies que el plan ya reconoce: `views/partials/clientes/lista.php` y
>   `views/prospectos.php` (182 KB y 385 KB, los dos ficheros mas grandes del core).
> - CL-700 y CL-800 no tienen NINGUNA huella fuera de este documento.
> - `guard:core-list:v2-pilots` solo exige v2 sobre 6 vistas; las otras 7 superficies
>   ya migradas (presupuestos, facturacion, gastos, formularios x2, knowledge, whiteboards)
>   no estan cubiertas por el guard estricto y pueden degradarse sin que nadie lo note.
> - `views/configuracion_seguridad.php` declara v2 y no aparece en la matriz CL-100/CL-600.
> - Smokes autenticados de Pizarras, Notas, Conocimiento, Formularios y Gastos:
>   NO EVALUABLES sin arrancar la aplicacion.
> SIGUIENTE PASO EXACTO: ampliar `guard:core-list:v2-pilots` en `composer.json` a las
> siete superficies v2 ya migradas ANTES de tocar Clientes y Prospectos, para que la
> migracion pendiente no pueda degradar lo ya cerrado.
> TAMANO: grande. Dos lotes de migracion pesada mas dos lotes transversales sin arrancar.
<!-- /auditoria-planes -->

## Objetivo

Convertir CoreList en el único contrato para vistas tabulares del core: el dominio declara datos, estado, permisos y capacidades, mientras CoreList compone búsqueda en vivo, filtros, orden, columnas, tabla, feedback y paginación sin copiar estructuras locales.

## Alcance

- Superficies: Clientes, Prospectos, Agenda, Tickets, Tareas/lista, Notas/lista, Presupuestos, Facturación/lista, Gastos/lista, Usuarios, Formularios, Respuestas, Conocimiento, Pizarras y Extracciones.
- Contrato compartido: `src/UI/List/`, `views/partials/core_list_*`, `views/partials/core_table_*`, `assets/js/core-list.js`, tests, guardrails y documentación canónica.
- Excluido: `modules/`, colecciones sin tabla, dashboards, Kanban/Plan, cuadrículas, modales y rutas/acciones de negocio salvo ajustes imprescindibles para preservar el estado del listado.
- Diferido: `BOOKING-LEAD-100` enlazará reservas públicas con clientes/prospectos y habilitará su Hover Card después de `CL-500`; no forma parte de la estandarización tabular.
- Invariantes: no mover SQL, permisos, endpoints, mutaciones ni renderizadores complejos al framework; conservar URLs, parámetros, targets HTMX, acciones y preferencias existentes durante cada migración.

## Decisión

- Una vista CoreList completa declara definición, búsqueda —o excepción explícita—, filtros, orden, estado, paginación, resultado y acciones autorizadas.
- CoreList aporta una única composición: buscador persistente en la región inicial de la toolbar; utilidades autorizadas del dominio y después `Filtros -> Orden -> Columnas -> Restablecer` en la región de acciones; datos en card propia; footer exterior. Los filtros secundarios se aplican en vivo y conservan abierto su popover tras el swap HTMX. Las etiquetas vivas usan badges, editor y gestión del dominio; CoreList ofrece el slot opcional `$coreListUtilityActionsHtml`, no una mutación universal.
- Las tablas paginadas buscan en servidor antes de paginar; el filtrado local solo se admite cuando el conjunto completo está cargado.
- `CoreSelect` sigue siendo el contrato de select enriquecido; orden y paginación permanecen nativos compactos.
- `Extracciones` adopta raíz, estado, superficie, tests y guard oficiales; deja de ser un consumidor parcial.
- Los paneles de Filtros y Columnas son popovers del toolbar, responsivos y mutuamente excluyentes; no pueden insertar superficies intermedias ni desplazar la tabla.

## Trabajo

- [x] **CL-100 — Baseline e inventario contractual:** fijar matriz de las 15 superficies, capacidades, parámetros, estrategia de búsqueda y pruebas actuales. Verificar: inventario enlazado desde este plan y suite base verde.
- [x] **CL-200 — Modelo completo:** añadir estado, búsqueda, orden, paginación y resultado a `src/UI/List/`, con compatibilidad temporal de v1 y validación estricta de v2. Verificar: tests unitarios de invariantes, whitelists y estados inválidos.
- [x] **CL-300 — Composición canónica:** incorporar búsqueda reusable y un renderer/fachada que componga surface, toolbar, popover, columnas, tabla y footer. Verificar: fixture renderizado sin markup local de chrome.
- [x] **CL-400 — Runtime y guardrails:** centralizar búsqueda/debounce/reset/HTMX, preservar estado y ampliar guard/tests para rechazar paneles antiguos, paginación duplicada y contratos incompletos. Verificar: montaje repetido y swaps sin listeners duplicados.
- [x] **CL-500 — Pilotos:** migrar Agenda, Tickets y Extracciones conservando rutas, filtros, acciones y permisos. Verificar: búsqueda global, filtros, orden, columnas, paginación y navegación HTMX en cada vista. **Los tres pilotos quedaron completados y aceptados visualmente tras compactar Extracciones.**
- [ ] **CL-600 — Migración del core:** migrar las superficies v1 restantes por lotes, limitando cada cambio al modo tabla. Verificar: matriz funcional por vista y guard CoreList completo. **En curso: Tareas/lista, Presupuestos y Facturación están aceptadas; Notas/lista, Conocimiento/lista, Formularios/Gestión, Formularios/Respuestas, Gastos y Pizarras quedan en validación visual/HTMX. Clientes y Prospectos permanecen al final.**
- [ ] **CL-700 — Barrido CoreSelect:** clasificar selects de las vistas anfitrionas, corregir referencias nativas obsoletas y documentar excepciones compactas/especializadas. Verificar: crear/editar/reset/FormData/HTMX y catálogos dependientes.
- [x] **CL-750 — Acciones masivas declarativas:** Tickets pilota selección de página y de resultados filtrados, con autorización y mutación server-side del dominio para cerrar, reabrir, borrar y lectura. CoreList extrae el lifecycle de selección mediante atributos declarativos y regresión de contador, alcance, limpieza y recarga. Verificar: ningún endpoint acepta una selección global sin reconstruir filtros autorizados.
- [ ] **CL-800 — Cierre transversal:** actualizar contratos, mapa/capacidades, guía de módulos, Graphify y continuidad. Verificar: suites focales, lint PHP/JS, `git diff --check` y smoke visual autenticado registrado.

## Estado

- Estado: activo; `CL-100` a `CL-500` cerrados; `CL-600` tiene Presupuestos y Facturación aceptados, y Gastos y Pizarras implementados en v2 pendientes de smoke autenticado; Clientes y Prospectos conservan v1.
- Rama: `feature/corelist-complete-contract`.
- Baseline inicial: contratos CoreList, guard de vistas y regresiones CoreSelect verdes el 2026-08-10.
- Siguiente paso exacto: smoke autenticado de Pizarras/lista —buscar por título, cliente y lead; cambiar ambos filtros CoreSelect confirmando que Filtros permanece abierto; ordenar, paginar, ocultar/restablecer columnas y ejecutar abrir, editar metadatos, crear/revocar enlace y eliminar según permisos—. Después cerrar los smokes pendientes de CL-600 antes de migrar Clientes y Prospectos.

## Inventario CL-100

| Superficie | Búsqueda actual | Filtros | Paginación | Brecha principal |
| --- | --- | --- | --- | --- |
| Clientes | servidor/HTMX en vivo | popover | servidor | búsqueda alojada en hero y chrome local |
| Prospectos | servidor/HTMX en vivo | popover | servidor | chrome local fuera de una fachada completa |
| Agenda | servidor por submit | panel grande | servidor | búsqueda no viva, panel antiguo y tamaño duplicado |
| Tickets | servidor con debounce local | panel grande | servidor | búsqueda dentro del panel y composición manual |
| Tareas/lista | servidor/HTMX en vivo | panel grande | servidor | migrar filtros al popover canónico |
| Notas/lista | backend admite `search`, sin control visible | popover | servidor/cursor | exponer búsqueda y sacar tamaño de filtros |
| Presupuestos | sin búsqueda principal | panel grande | cliente | declarar búsqueda sobre conjunto completo |
| Facturación/lista | sin búsqueda principal | panel grande | cliente | declarar búsqueda sobre conjunto completo |
| Gastos/lista | cliente sobre página cargada | panel local | servidor | mover búsqueda/filtros al servidor antes de paginar |
| Usuarios | servidor en vivo CoreList v2 | excepción declarada: sin filtros | servidor | primera superficie de CL-600; smoke visual pendiente |
| Formularios | cliente sobre conjunto completo | panel grande | cliente | separar búsqueda persistente y popover |
| Respuestas | servidor CoreList v2 en validación | popover canónico | servidor | smoke funcional de filtros y acciones masivas de página |
| Conocimiento | servidor por submit | panel grande | servidor | búsqueda viva, popover y eliminar tamaño duplicado |
| Pizarras | servidor en vivo CoreList v2 | popover canónico | servidor | implementación cerrada; smoke autenticado pendiente |
| Extracciones | servidor en vivo CoreList v2 | popover canónico | servidor | tercer piloto completo; smoke autenticado pendiente |

La matriz distingue búsqueda local válida de búsqueda parcial: sólo se mantiene estrategia cliente cuando todas las filas del conjunto están cargadas. Pizarras usa servidor para que búsqueda, filtros y orden se apliquen antes de `LIMIT/OFFSET`.

## Inventario progresivo CL-600 (2026-08-12)

Este inventario sustituye el conteo pendiente anterior: Agenda, Tickets, Tareas, Extracciones, Usuarios, Presupuestos y Facturación están aceptadas en CoreList v2; Conocimiento, Notas, Formularios/Gestión, Formularios/Respuestas, Gastos y Pizarras tienen el contrato implementado pero no cuentan como completas hasta pasar su smoke visual/HTMX. Clientes y Prospectos conservan contrato v1; que ya usen toggles, preferencias, cursor o un panel de filtros no equivale a v2. Cada migración es una entrega aislada: conserva rutas, parámetros, permisos, HTMX y mutaciones del dominio; solamente sustituye el chrome y el lifecycle declarado.

Una superficie cuenta como **v2 completa** únicamente si declara `ListDefinition`/`ListState`/`ListResult`, usa `core_list_complete.php` y muestra el buscador persistente fuera de Filtros. La selección y las acciones masivas son capacidades opcionales: sólo se consideran completas cuando el dominio las necesita y las ha declarado de forma autorizada. Tickets es la referencia visual y contractual para ese caso.

| Ola | Superficie y archivo | Estado actual comprobado | Capacidades a declarar/preservar | Condición antes de abrir acciones masivas |
| --- | --- | --- | --- | --- |
| Base | Agenda (`views/booking_panel.php`), Tickets (`views/tickets.php`), Extracciones (`views/extracciones.php`), Usuarios (`views/usuarios.php`) | v2 | Referencias de composición; Tickets es el piloto de selección y alcance filtrado. | Mantenimiento, no re-migración. |
| Base | Tareas/lista (`views/tareas.php`) | **v2 completa para navegación**: búsqueda persistente, filtros vivos, orden servidor, columnas, cursor, Etiquetas y Hover Cards pasan por el compositor. | Mantener Kanban/Plan, edición y acciones por fila fuera del contrato de chrome. | La selección sigue pendiente: sólo se añadirá tras declarar un endpoint de lote para cambios de estado y su autorización por cada tarea. |
| Base | Notas/lista (`views/notas.php`) | **v2 en validación**: búsqueda persistente, filtros vivos, orden servidor, columnas y cursor pasan por el compositor; las filas ricas se entregan por partial de dominio. Falta smoke autenticado tras corregir el destino HTMX de Espacios. | Mantener Dashboard, Cuadrícula, Categorías y acciones por fila fuera del chrome de lista. | Las mutaciones masivas heredadas aceptan IDs directos y no reconstruyen filtros/autorización por fila: no se activa selección hasta endurecerlas. |
| 2 | Clientes (`views/partials/clientes/lista.php`) | v1; búsqueda HTMX, filtros por tipo/etiqueta y gestor de etiquetas. | Utilidad Etiquetas, badges vivos, relaciones y preferencias de columnas. | Inventariar primero las acciones de cliente permitidas; no añadir una barra vacía. |
| 2 | Prospectos (`views/prospectos.php`) | v1; lista comercial con filtros, etiquetas, dashboard y chrome local. | Mantener navegación de modos/dashboard, búsqueda servidor y etiquetas del dominio. | Separar las acciones de lista de los flujos de conversión o de dashboard antes de declararlas masivas. |
| 3 | Formularios · Gestión (`views/formularios/manage.php`) | **v2 en validación**: búsqueda persistente, filtros vivos de estado/responsable/enlace, orden, columnas y paginación pasan al compositor. Las filas conservan asignación/estado inline, constructor, enlace público, correo, snippets y archivado. | Mantener constructor, publicación y acciones del dominio fuera del chrome. | No adoptar selección: no existe una operación de lote de Formularios que reconstruya un alcance autorizado. |
| 3 | Respuestas (`views/formularios/submissions.php`) | **v2 en validación**: búsqueda persistente por remitente, correo, formulario y procedencia; filtros vivos, orden, columnas y paginación pasan al compositor. Conserva detalle, asignación inline, estado, PDF, archivado y acciones masivas de página. | Mantener edición inline de responsable/estado, detalle rápido, acciones de PDF y endpoints del dominio fuera del chrome. | La selección se limita a página: el endpoint heredado recibe IDs y no reconstruye un alcance filtrado autorizado. |
| 3 | Conocimiento (`views/partials/knowledge/_books_table.php`) | **v2 en validación**: búsqueda de libros/artículos/contenido en toolbar, filtros vivos en popover, orden, columnas y paginación pasan al compositor; filas y enlaces HTMX siguen en el dominio. Los estados y visibilidades se presentan en español; el estado del libro se puede cambiar en la fila con la acción acotada `update_book_status`. | Mantener lector, editor, modales y permisos de Knowledge fuera del chrome. | No adoptar selección sin una mutación de lote existente y autorizada; queda pendiente smoke visual autenticado de los cambios editoriales. |
| 4 | Pizarras (`views/whiteboards.php`) | **v2 en validación**: búsqueda servidor por título/cliente/lead, filtros vivos CoreSelect, orden, columnas y paginación pasan al compositor; se retiró el lifecycle local. | Mantener dashboard, editor, metadatos, equipo, enlaces públicos y acciones por fila fuera del chrome. | No adoptar selección: no existe una mutación de lote autorizada para Pizarras. |
| 4 | Propuestas y presupuestos (`views/propuestas_presupuestos.php`) | **v2 aceptada visualmente**: búsqueda persistente de servidor por título/cliente/prospecto; filtro vivo de estado, orden, columnas y paginación pasan al compositor. Líneas y chat se cargan sólo para la página visible. | Conservar pestañas de Gestión, modal de alta, vista previa, PDF, envío, estado y edición inline bajo ownership del dominio. | No adoptar selección: no existe una mutación de lote autorizada. |
| 5 | Facturación (`views/partials/gestion_facturacion.php`) | **v2 aceptada visualmente**: búsqueda persistente de servidor por serie, número y cliente; filtros vivos documental/fiscal, orden, columnas y paginación pasan al compositor. El dashboard conserva sus últimos documentos sin heredar el estado de la lista. | Se preservan documentos, estados, vista previa, PDF y todas las acciones de borrador/AEAT; se retiró únicamente el lifecycle local que filtraba un máximo de 12 filas. | No adoptar selección ni acciones masivas: las operaciones fiscales tienen efectos contables y no existe endpoint de lote autorizado. |
| 5 | Gastos (`views/partials/gestion_gastos.php`) | **v2 en validación**: búsqueda persistente por concepto, detalle, categoría, etiqueta y relación; filtros vivos de categoría, relación, etiqueta y fechas; orden, columnas y paginación pasan al compositor. | Preserva dashboard, categorías, etiquetas clicables, Hover Cards, archivos, PDF, edición, alta por líneas y relaciones; se retiró únicamente el filtrado local sobre la página visible. | Ninguna acción de lote hasta que el servicio de Gastos exponga una mutación transaccional y autorizada. |

### Orden y gates de cada entrega

1. Caracterizar en el archivo real el estado, parámetros, endpoint HTMX, permisos, paginación y pruebas de la superficie.
2. Declarar `ListDefinition`, `ListState`, `ListResult` y el compositor v2, manteniendo los datos y renderizadores en el dominio.
3. Preservar búsqueda fuera de Filtros; los filtros secundarios actualizan en vivo y el popover permanece abierto tras el swap.
4. Declarar Etiquetas, Hover Cards y acciones masivas únicamente cuando esa capacidad ya tiene dueño, permiso y endpoint de dominio. La selección global exige reconstrucción server-side de filtros autorizados; de lo contrario queda limitada a página.
5. Cerrar con test de contrato de vista, regresión de dominio, lint PHP/JS, `git diff --check`, smoke visual autenticado y actualización de este inventario.

## Hecho cuando

- “Crear una vista CoreList” produce una superficie completa y homogénea mediante un contrato validable, sin ensamblar partials a elección.
- Las 15 vistas tabulares del core, incluida Extracciones, cumplen el mismo chrome y ciclo de estado.
- Una omisión de búsqueda, orden, paginación, resultado o lifecycle falla en pruebas salvo excepción explícita permitida por el contrato.
- SQL, permisos, endpoints y acciones continúan bajo ownership del dominio.
