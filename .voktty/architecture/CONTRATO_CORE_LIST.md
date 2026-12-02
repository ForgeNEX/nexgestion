# CoreList

## Objetivo

`CoreList` es el contrato interno para componer listados CRM sin trasladar SQL, permisos ni acciones de negocio al framework. El dominio prepara filas, autoriza operaciones y conserva sus rutas; el core solo estandariza estructura, escape, columnas y ciclo de vida del fragmento.

`v1` permanece como compatibilidad durante la migración y solo garantiza raíz, paneles, columnas y lifecycle. `v2` es el contrato completo para nuevas vistas tabulares: exige declarar búsqueda —o excepción justificada—, orden, paginación, navegación y estado antes de componer el chrome común.

## Piezas

- `App\UI\List\ListDefinition`: identidad, columnas, filtros declarativos, acciones y clave de preferencias.
- `ListColumn`: etiqueta, visibilidad por defecto, alineacion, renderizador de celda y, opcionalmente, valores de orden declarados por dirección.
- `ListFilter`: metadatos de filtro para el formulario de dominio. No ejecuta consultas.
- `ListAction`: visibilidad por fila y atributos HTMX/HTML resueltos por el dominio.
- `ListSearch`: estrategia servidor/cliente, parámetro, campos y debounce; deshabilitarla requiere justificación explícita.
- `ListSort`: whitelist y valor predeterminado de orden; no ejecuta SQL.
- `ListPagination`: estrategia por página/cursor, tamaños permitidos y nombre declarado para el sentido del cursor cuando aplica.
- `ListNavigation`: endpoint, URL canónica, target y swap HTMX.
- `ListState`: búsqueda, filtros, orden y posición normalizados de la petición; el cursor declara estrictamente `next` o `prev`.
- `ListResult`: filas ya autorizadas, total, estado vacío y continuidad por cursor.
- `ListSurface`: identidad, version, claves de preferencias y atributos de raiz, panel y columna reutilizables.
- `CoreListRenderer`: renderiza una tabla segura a partir de filas ya preparadas.
- `CoreListUrlBuilder`: reconstruye endpoint y URL canónica desde estado validado, sin arrastrar parámetros ajenos al contrato.
- `core_list_complete.php`: compositor obligatorio de v2; posee buscador, toolbar, popovers de filtros/columnas, orden, tabla y footer.
- `core_table_filters_popover.php` y `core_table_columns_popover.php`: overlays del toolbar; su ancho se adapta al número de controles, queda limitado por el viewport y nunca introduce una fila entre toolbar y tabla. Los paneles superpuestos declaran `data-core-list-floating-panel="1"` para que `core-list.js` los ancle al viewport y no al ancho residual de la región de acciones.
- `core_table.php` y `core_table_empty_state.php`: composición estructural para tablas nuevas que aún necesitan renderizadores de fila de dominio.
- `assets/js/core-list.js`: persiste columnas, abre paneles declarados, aplica filtros vivos y monta controles dentro de fragmentos HTMX.

## Contrato PHP

### Contrato completo v2

```php
$definition = new ListDefinition(
    'orders',
    'Pedidos',
    $columns,
    $filters,
    $rowActions,
    search: ListSearch::server('q', 'Buscar pedidos...', ['reference', 'customer']),
    sort: new ListSort(['created_desc' => 'Recientes'], 'created_desc'),
    pagination: ListPagination::paged([10, 25, 50], 25),
    navigation: new ListNavigation(
        'router.php?view=orders',
        'admin.php?view=orders'
    ),
    surface: new ListSurface('orders', contractVersion: 'v2')
);

$state = new ListState(
    search: $search,
    filters: $activeFilters,
    sort: $sort,
    page: $page,
    perPage: $perPage
);
$definition->assertState($state);
$result = new ListResult($authorizedRows, $total, 'No hay pedidos.');

$coreListDefinition = $definition;
$coreListState = $state;
$coreListResult = $result;
$coreListFilterControlsHtml = $filterControlsHtml; // controles, nunca <form>
include __DIR__ . '/partials/core_list_complete.php';
```

> Las rutas de `include` de este documento son las de una vista del core (`views/`). Desde un módulo externo (`modules/<slug>/views/`) el mismo partial es `__DIR__ . '/../../../views/partials/core_list_complete.php'`. La constante `APP_ROOT` que usaban estos ejemplos NO existe en el repositorio; ver `CONTRATO_CORE_LIST_MODULOS.md`.

El dominio transforma `$_GET` en `ListState`, aplica únicamente whitelists declaradas y prepara `ListResult`. CoreList valida y presenta; no concatena columnas SQL ni decide permisos.

Para celdas complejas existentes, el dominio puede entregar `$coreListRowsHtml` con elementos `<tr>` ya autorizados y escapados. No puede entregar `<table>`, `<thead>`, `<tbody>`, toolbar, formularios de filtros ni paginación: ese armazón pertenece al compositor. Cada fila y celda debe declarar `data-core-list-row` y `data-core-list-column`.

El buscador `server` envía una sola petición después del debounce y reinicia la posición de página; `client` solo se admite con el conjunto completo cargado y filtra las filas presentes. Ambos se remontan de forma idempotente tras HTMX. Los formularios generados incluyen los parámetros base de ruta, por lo que también funcionan sin JavaScript.

La paginación cursor conserva además su sentido como parte del estado declarado (`cursor_dir` por defecto). CoreList fija `prev` en Anterior y `next` en Siguiente, lo excluye al reiniciar búsqueda/filtros/orden/tamaño y no lo admite para paginación por página. Su footer informa las filas cargadas (`N` o `N+ resultados`) y no presenta un total parcial como total autorizado. El dominio sigue siendo responsable de codificar, validar y consultar el token opaco.

Las preferencias de columnas de `ListSurface` se almacenan localmente por su clave estable. Si un dominio necesita persistir orden, columnas u otra preferencia en `user_settings`, declara y autoriza su endpoint propio; CoreList no publica una escritura genérica ni introduce una allowlist de claves de negocio.

### Orden por cabecera

El selector de orden de la toolbar sigue siendo el fallback completo. Una columna puede añadir ordenación directa sólo de forma explícita, vinculando cada dirección a un valor ya permitido por `ListSort`; CoreList no deriva nombres de campo, SQL ni una dirección inversa:

```php
new ListColumn(
    'reference',
    'Referencia',
    static fn(array $row): string => CoreListRenderer::escape((string) $row['reference']),
    sortValues: ['asc' => 'reference_asc']
)
```

Al pulsar una cabecera, el compositor conserva búsqueda y filtros, reinicia la página o cursor y navega por el endpoint/target HTMX ya declarados. El valor seleccionado se persiste en `localStorage` como `"<preferencesKey>:sort"`; se recupera únicamente si la URL no aporta el parámetro de `ListSort`, de modo que un enlace compartido siempre tiene prioridad. `Restablecer` borra tanto preferencias de columnas como la de orden. Una columna con un solo sentido permitido no inventa el contrario y no vuelve a pedir la misma orden.

Una tabla legacy que aún conserva su comparador local puede adoptar el mismo trigger sin simular una URL: declara `data-core-list-sort-mode="client"`, la clave y los valores permitidos en sus cabeceras. El runtime persiste y emite `corelist:sort` con `{ value }`; el dominio escucha ese único evento y reutiliza su comparador ya existente. Es una transición explícita hacia CoreList, no una API para introducir un segundo algoritmo de orden.

Una excepción se declara, nunca se omite:

```php
search: ListSearch::disabled('Catálogo fijo sin campos buscables.'),
sort: ListSort::disabled('Orden de dominio inmutable.'),
pagination: ListPagination::disabled('El conjunto completo siempre se renderiza.'),
```

### Compatibilidad v1

```php
use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;

$definition = new ListDefinition(
    'tickets',
    'Tickets',
    [
        ListColumn::text('subject', 'Asunto', 'subject'),
        new ListColumn('status', 'Estado', static fn(array $row): string => render_ticket_status($row)),
    ],
    preferencesKey: 'tickets-grid-v1'
);

echo (new CoreListRenderer())->renderTable($definition, $rows);
```

Los renderizadores complejos deben ser callbacks o partials de dominio. Deben devolver HTML seguro; `ListColumn::text()` escapa el valor de forma predeterminada.

Las acciones declarativas pueden usar icono Lucide sin introducir SVG ni estilos locales:

```php
new ListAction(
    'open',
    'Abrir pedido',
    attributes: static fn(array $row): array => ['hx-get' => 'router.php?view=orders&id=' . (int) $row['id']],
    icon: 'external-link'
)
```

El renderer genera botón accesible, tooltip, agrupación `data-core-list-actions` y variantes `primary`, `secondary` o `danger`. En superficies `columns` estándar, Theme V2 aporta estados hover y focus-visible contrastables para `.core-list-action`; el dominio no debe recrear esos estados con CSS local. Las acciones complejas existentes pueden seguir usando el markup del dominio hasta una migración explícita.

### Acciones y capacidades de dominio

CoreList v2 normaliza **dónde y cómo se presentan** las acciones del listado, pero no define **qué mutación de negocio ejecutan**:

- `ListAction` cubre acciones simples por fila: etiqueta accesible, visibilidad ya autorizada por el dominio, icono, variante visual y atributos HTML/HTMX. Si los atributos declaran `href`, el renderer produce un enlace para conservar el fallback documental; sin `href`, produce un botón.
- `ListAction::post()` cubre una mutación ya autorizada: el dominio declara `action`, atributos HTMX y campos ocultos; CoreList compone un `<form method="post">` y botón consistente. No infiere ruta, permiso, payload ni confirmación y conserva el fallback HTTP sin JavaScript.
- Toda acción con icono conserva `title` y `aria-label`. Si necesita un tooltip visual CorePines, el dominio puede aportar los atributos canónicos `data-core-pines-tooltip`, `data-tooltip-content` y `data-tooltip-placement` desde `ListAction::attributes`.
- Etiquetas, categorías, estados editables, asignaciones y menús contextuales se renderizan en la celda del dominio. CoreList conserva la columna, su visibilidad y el ciclo HTMX, pero no crea ni persiste esas entidades.
- Los selectores de filtros para etiquetas o categorías deben consumir `CoreSelect`. Una previsualización de entidad se declara en el renderer de celda autorizado con `data-core-hover-card="1"`, `data-hover-entity-type` y `data-hover-entity-id`; CorePines hace el montaje idempotente tras HTMX. CoreList no duplica listeners ni consultas de Hover Card.
- Gestionar categorías, crear etiquetas, acciones masivas o flujos con confirmación requiere una capacidad declarada del dominio y su endpoint autorizado. No se presupone por el mero hecho de usar CoreList v2.

Así, una vista nueva obtiene el chrome completo y acciones homogéneas sin trasladar permisos, rutas ni reglas de etiquetas/categorías al framework de listados.

### Etiquetas interactivas (capacidad opcional)

Un dominio que ya tenga autorización, endpoints y su propio modal/popover puede habilitar etiquetas vivas en una lista v2 con estas piezas, todas opcionales:

1. Una columna del dominio con badges escapados y un botón por fila que abre su editor. Al completar la mutación, el dominio actualiza sólo esos badges o solicita la recarga HTMX de la lista.
2. Una utilidad global de gestión mediante `$coreListUtilityActionsHtml`. El compositor la sitúa antes de `Filtros → Orden → Columnas → Restablecer`; debe ser un botón o enlace accesible con `title`/`aria-label`, nunca un formulario anidado. Su ID, modal, endpoint, permisos y feedback pertenecen al dominio.
3. Si una celda representa otra entidad, el renderer puede añadir el contrato de Hover Card anterior. No se activa por el texto del badge ni por un ID no autorizado.

El patrón de referencia es `views/tickets.php`: badges y edición inmediata por ticket, más `Gestionar etiquetas` como utilidad del dominio. Esto permite que Tareas reutilice el comportamiento al migrar sin convertir `tag_id`, endpoints de asignación o permisos en una API ficticiamente universal de CoreList.

### Acciones masivas

CoreList separará la mecánica reutilizable de selección de la mutación de negocio. Una capacidad de acciones masivas declarada por el dominio tendrá dos alcances explícitos:

- `page`: IDs de las filas visibles seleccionadas por el usuario.
- `filtered`: todos los resultados de la consulta filtrada actual. No viaja una lista de IDs desde el navegador: el endpoint del dominio reconstruye y autoriza el estado normalizado de búsqueda/filtros y ejecuta la operación en servidor.

El runtime común gestiona checkbox de fila, `Seleccionar página`, contador, estado indeterminado y barra de acciones mediante estos atributos: `data-core-list-bulk-select`, `data-core-list-bulk-select-all`, `data-core-list-bulk-select-filtered`, `data-core-list-bulk-bar`, `data-core-list-bulk-count` y `data-core-list-bulk-scope`. El total autorizado se declara en la raíz con `data-core-list-bulk-total`, que el dominio entrega con `$coreListSurfaceExtraAttributes`. `CoreList.getBulkSelection(root)`, `clearBulkSelection(root)` y `syncBulkSelection(root)` exponen sólo ese lifecycle.

Los botones del dominio declaran qué alcance admiten; al elegir `filtered`, la interfaz debe mostrar el total autorizado y pedir confirmación inequívoca, especialmente para borrar. Borrar, reasignar, cambiar estado, etiquetar o exportar son operaciones distintas: cada una conserva su endpoint, permiso, validación, auditoría, confirmación y respuesta parcial/HTMX del dominio.

`views/tickets.php` es el piloto de referencia: añade el alcance `filtered` mediante una reconstrucción server-side validada de sus filtros, y consume los atributos/lifecycle anteriores. No se acepta un `ids=...` ilimitado ni una acción global genérica dentro de `src/UI/List/`.

`views/tareas.php` consume el mismo lifecycle sólo con alcance `page`: su
paginación por cursor no declara un total filtrado reconstruible. Su acción de
cambio de estado conserva endpoint, permiso `tareas.editar` y la comprobación
de miembro por cada tarea en `TaskService`; CoreList no recibe reglas de
Tareas.

## Contrato de fragmento

```html
<section data-core-list="tickets" data-core-list-preferences="tickets-grid-v1">
  <button data-core-list-toggle="filters" aria-expanded="false">Filtros</button>
  <div data-core-list-panel="filters" data-core-list-panel-preferences="tickets_filters_expanded_v1" class="hidden">...</div>
  <input type="checkbox" data-core-list-column-toggle="status" checked>
  <th data-core-list-sort-column="reference" data-core-list-sort-asc-value="reference_asc">Referencia</th>
  <th data-core-list-column="status">Estado</th>
  <td data-core-list-column="status">...</td>
</section>
```

- La clave de preferencias debe ser estable por superficie y usuario del navegador.
- `data-core-list-target` y `data-core-list-swap` gobiernan también Restablecer; una superficie embebida nunca puede caer por defecto en `#main-content` si declaró otro destino.
- Las columnas configurables se persisten en `localStorage` solo cuando existen toggles declarados. Una columna estructural (`ListColumn::$configurable === false`) no se publica en el selector ni puede quedar oculta por preferencias antiguas; selección y acciones masivas deben usar esta propiedad.
- Una cabecera ordenable declara `data-core-list-sort-<asc|desc>-value`, `-url` y `-push-url` construidos por el compositor desde valores autorizados. El runtime no acepta valores introducidos en DOM ni concatena parámetros propios.
- Los paneles pueden persistir su estado con `data-core-list-panel-preferences`; si no declaran clave, solo se alternan en la vista actual. En v2, Filtros y Columnas son popovers mutuamente excluyentes: abrir uno cierra el otro y ninguno desplaza los datos.
- La búsqueda declarada por `ListSearch` ocupa siempre la región inicial persistente de la toolbar; no se renderiza dentro del popover de filtros. Los controles declarados por `ListFilter` viven exclusivamente en ese popover.
- En v2 los filtros se aplican en vivo: `select`, checkbox/radio y fechas envían el formulario al cambiar; los campos de texto usan el debounce publicado por `data-core-list-filter-debounce`. No se añade botón Aplicar. Si una petición parte del popover —incluido Limpiar—, el runtime lo reabre al completar el swap HTMX; Restablecer devuelve la vista base sin conservarlo abierto.
- Los popovers flotantes se mantienen dentro de la ventana al abrirse y al redimensionar; el runtime los coloca debajo o encima del trigger según el espacio disponible, conservando cierre fuera y remount HTMX.
- El runtime es idempotente: el mismo fragmento puede llegar varias veces por HTMX sin registrar listeners adicionales.
- Los `select` dentro del listado se montan mediante `CoreSelect` cuando exista el atributo contractual `data-core-select`.

## Limites

- No incluir SQL, `PDO`, permisos, mutaciones ni URLs canonicas en `src/UI/List/`.
- No migrar una vista reemplazando sus atributos HTMX, IDs o endpoints sin baseline funcional previo.
- No serializar HTML de negocio en arrays de configuracion; usar callbacks o partials.
- El renderer es un armazon. Las tarjetas, filtros complejos, acciones masivas y celdas con estado inline se incorporan al contrato solo despues de un piloto validado.
- Las búsquedas SQL del dominio deben usar un marcador PDO distinto por cada aparición cuando las preparaciones nativas estén activas; CoreList solo transporta el término validado y no construye la consulta.
- `v1` no se admite para vistas tabulares nuevas. Se conserva únicamente mientras las superficies existentes migran a `v2`.

## Verificación

```powershell
composer test:core-list:render
composer test:core-list:complete
composer test:core-list:runtime
composer test:core-list:guard-v2
composer test:core-list:views
composer test:core-list:density
composer guard:core-list
composer guard:core-list:columns-pilots
```

`core_list_view_contract_test.php` es un smoke estático de las vistas registradas y del ciclo HTMX declarado por el runtime. No reemplaza la comprobación manual de permisos, URLs, mutaciones, paginación ni renderizado de datos reales.

`core_list_density_contract_test.php` fija con aserciones medibles la
geometría de la sección "Medidas de densidad (CRMUI-040)" anterior: no
renderiza una vista en un navegador, así que no sustituye la comprobación
visual a 1600/1280/1024/390px en claro y oscuro.

## Adopcion

Una vista con modos no tabulares puede conservar chrome local exclusivamente en esos modos. La lista v2 debe delegar íntegramente en `core_list_complete.php`; la excepción se marca junto al bloque con `// core-list-v1-chrome: non-list-modes`, y el guard sólo la acepta si el comentario queda inmediatamente acotado a `if ($modo !== 'lista')`.

1. Declarar la definicion junto al modo de lista del dominio.
2. Mantener la query y permisos actuales fuera de `src/UI/List/`.
3. Sustituir solo el armazon de tabla y conservar los renderizadores de celda existentes.
4. Validar URL, filtros, columnas, paginacion, CTA, acciones HTMX y recarga de fragmento.

`views/booking_panel.php`, `views/tickets.php`, `views/extracciones.php`, `views/usuarios.php`, `views/propuestas_presupuestos.php` y `views/whiteboards.php` consumen ya el compositor completo v2. Usuarios conserva sus dos shells (`#main-content` y `#config-seccion`), permisos, modales y transferencias bajo ownership del dominio. Tickets y Extracciones mantienen selección, acciones masivas, etiquetas, menús y Hover Card bajo ese mismo límite. Presupuestos conserva estado inline, Hover Card, vista previa, PDF, edición de líneas y borrado; Pizarras conserva dashboard, editor, metadatos y enlaces públicos. CoreList gobierna en estas listas búsqueda servidor, filtros, orden, columnas, paginación, URL y remount HTMX. El modo lista de `views/prospectos.php` continúa temporalmente en compatibilidad v1 hasta su lote de migración.

## Chrome de tabla

### Geometría visual v2

La tabla v2 es una superficie CoreList completa: el dominio entrega datos,
semántica y contenido de celda autorizado, pero no decide su densidad ni el
padding de `th`/`td`. Theme V2 fija una única geometría para todas las tablas
marcadas con `data-core-list-contract="v2"`: cabecera compacta y celda de
lectura. Las clases históricas del dominio se conservan durante migración, pero
no prevalecen sobre esta geometría.

El patrón se valida inicialmente en Notas (texto, estado, vínculo y acciones)
y Pizarras (identidad, chips, avatares y acciones). Un caso que requiera una
densidad distinta debe declararse como variante del contrato y justificarse;
no puede ajustar celdas aisladas.

#### Medidas de densidad (CRMUI-040) y su dueño

Cada medida vive en un único sitio; una vista no redeclara su propia
densidad. `tests/core_list_density_contract_test.php` fija estas medidas con
aserciones sobre el CSS y el schema, no sobre el renderizado real:

| Medida | Valor | Dueño |
| --- | --- | --- |
| Alto de fila | 48px | `src/Themes/ThemeSchema.php` → `component.table.rowHeight`, expuesto como `--ds-component-table-rowheight` y aplicado como `min-height` en `#main-content tbody tr` (`assets/css/theme-runtime-v2.css`). Una celda compuesta (`meta` con primary+secondary) crece por encima de ese mínimo a propósito. |
| Alto de cabecera | 40px (`padding: 0.75rem 1rem`) | `assets/css/theme-runtime-v2.css`, bloque "SaaS Operations Table", selector `[data-core-list-contract="v2"] [data-ds-component="core-table"] th`. |
| Padding de celda | `padding: 0.875rem 1rem` (py-3.5 px-4) | Mismo bloque, selector `...core-table"] td`. |
| Tipografía de cabecera | 11px, versalitas, `tracking-wider` (0.05em), peso 600 | `assets/css/theme-runtime-v2.css`, regla general `th` fuera del bloque v2 (compartida con tablas no-CoreList). |
| Cuerpo de celda | 12px (0.75rem) | Mismo bloque v2, regla del `td`. |
| Título de fila (celda compuesta) | 14px, peso 600 | `[data-core-list-cell="primary"]`, ámbito `[data-core-list-contract="v2"]`. |
| Descripción de fila (celda compuesta) | 12px, opacidad 0.72 | `[data-core-list-cell="secondary"]`, mismo ámbito. |
| Identificador aislado | Monoespaciada (`var(--font-label)`), numérico tabular | `[data-core-list-cell="identifier"]`. |
| Fecha + hora (celda compuesta) | Fecha 12px peso 500, hora 11px, ambas monoespaciadas | `[data-core-list-cell="meta"][data-core-list-cell-variant="datetime"]`. |
| Chips de estado en tabla | `px-2 py-0.5`, 11px, versalitas, peso 700, sin min-width forzado | Selector por firma de clases de `ui_badge_classes()` (`.font-semibold.label-mono.uppercase`) y `.pp-status-pill`, ámbito `[data-core-list-contract="v2"] [data-ds-component="core-table"] td`. El color sigue siendo dato de negocio del dominio. |
| Pie de tabla | 12px, versalitas | `views/partials/core_table_footer.php` (clases del párrafo de resumen y de la etiqueta "por página"). |
| Controles de toolbar/pie en escritorio | 32px (disparadores/reset/orden/paginación), 34px (buscador) | `assets/css/theme-runtime-v2.css`, bloque `@media (min-width: 1024px)` inmediatamente después de la geometría de tabla; no toca el tamaño táctil por debajo de 1024px ni los controles internos del popover de filtros (siguen siendo del dominio). |

La receta de celda compuesta (`data-core-list-cell="meta|primary|secondary|
badges|identifier"` y la variante `data-core-list-cell-variant="datetime"`)
está disponible en **cualquier** tabla `[data-core-list-contract="v2"]`, tanto
en modo `columns` como en `legacy_rows` compuesto a mano por el dominio: un
dominio con filas propias (Tickets, Notas, Tareas, Extracciones, Pizarras,
Facturación, Gastos, Presupuestos, Conocimiento) puede envolver su HTML con
estos atributos sin migrar de modo. Un dominio nunca fabrica un segundo dato
que no exista (una lista sin descripción no inventa una).

#### Anchura: sin scroll horizontal forzado antes de 1280px

Una tabla v2 no declara un `min-w-[Npx]` de tabla o de columna salvo que,
tras aplicar la celda compuesta y la densidad de esta sección, la suma de
anchos de columna siga sin caber en el presupuesto conservador de 1180px a
1280px de viewport (rail 56px + padding de lienzo 32px×2, ver
`CONTRATO_CORE_SHELL.md`). Cuando una tabla no cabe, el `min-w` que
sobrevive se documenta con un comentario `CRMUI-040` inmediatamente anterior
que explica por qué (columnas irrenunciables, no falta de trabajo de
compactación). Extracciones → Registros (11 columnas de curación de leads
con imagen, tres badges de estado y notas/etiquetas) es la única excepción
declarada hoy; Pizarras usa el patrón alternativo `min-w-[Npx] lg:min-w-0`
(el mínimo sólo aplica por debajo de 1024px). `tests/
core_list_density_contract_test.php` audita mecánicamente este presupuesto
en las vistas migradas y falla si aparece un `min-w` por encima del
presupuesto sin su comentario de excepción.

### Estrategia de filas

`core_list_complete.php` conserva `legacy_rows` como valor predeterminado para
las superficies existentes: el dominio puede entregar filas completas durante
la migración. `columns` es opt-in y no acepta `$coreListRowsHtml`; CoreList
genera `tr` y `td` exclusivamente con los renderizadores de `ListColumn` y
conserva toolbar, tabla, pie, columnas visibles y estado vacío canónicos.

Una vista nueva debe usar `columns`. Las vistas existentes no cambian de modo
sin una necesidad funcional y una prueba de adopción. El modo no mueve reglas,
permisos, URLs, HTMX ni acciones de dominio al core.

Los primeros renderizadores declarativos son `ListColumn::text()`,
`ListColumn::meta()`, `ListColumn::badge()` y `ListColumn::entity()`. `meta`
publica primary/secondary sin que la vista defina jerarquía visual; `badge`
reutiliza `ui_render_badge()`. `entity` reutiliza exclusivamente el contrato
de Hover Card (`data-core-hover-card`, tipo e id): el dominio aporta los
atributos HTMX/enlace ya autorizados por fila o lo deja como texto sin vínculo;
CoreList no infiere rutas ni permisos. Las acciones de fila continúan en
`ListAction` y CoreIcons. Tipos adicionales solo se extraen después de
aparecer en más de un consumidor.

`columns` recibe además la receta declarativa `standard` en Theme V2 mediante
`data-core-list-presentation="standard"`: la columna de acciones mantiene
ancho, alineación y no salto. Desde CRMUI-040, la tipografía de `meta`
(primary/secondary), `badges` e `identifier` ya no depende de esa receta:
vive en el ámbito `[data-core-list-contract="v2"]` para que `legacy_rows`
también pueda componer la misma celda "dos datos en una celda" sin adoptar
`columns`. Si hay `ListAction`, CoreList
emite conjuntamente la cabecera `Acciones`, su celda y el fallback `href`
autorizado por el dominio. Esa columna es estructural y no aparece en el
selector de columnas. `legacy_rows` no adopta esta receta de manera implícita:
solo cambia tras su migración explícita a `columns`. Habitaciones y Estancias
de Hospitalidad son las dos adopciones funcionalmente distintas que estabilizan
este contrato; su validación no convierte automáticamente las listas legacy.
`guard:core-list:columns-pilots` fija esa adopción inicial por superficie
declarada (`hospitality-units` y `hospitality-stays`) sin inspeccionar otros
listados v2 que convivan en el mismo archivo.

Las acciones de fila son controles operativos persistentes: Theme V2 mantiene
visible en reposo el wrapper y los enlaces/botones activos de toda columna de
acciones CoreList. `actions` es la clave canónica; `acciones` queda cubierta
como compatibilidad mientras existan listas v1. El hover y `:focus-visible`
sólo aumentan el contraste y la respuesta del control; nunca son condición
para descubrirlo ni deben dejar una columna `Acciones` vacía. Un control HTML
`disabled` conserva su atenuación semántica. Un dominio no puede recuperar el
patrón de ocultar acciones con `opacity`, `visibility` o `pointer-events`
locales.

El runtime aplica preferencias exclusivamente a IDs que tengan un
`data-core-list-column-toggle` declarado. Las columnas estructurales sin
control —como `actions`— permanecen visibles aunque exista una preferencia
guardada anterior. El shell versiona `core-list.js` por archivo para que una
corrección de este contrato no dependa de vaciar Cache Storage o del ciclo del
Service Worker.

## Superficie de listado

`core_list_surface.php` fija la estructura comun de una vista de listado sin absorber el dominio. Sus slots preservan las piezas existentes y el orden visual: modos, toolbar, filtros, columnas, feedback, datos y paginacion. El modulo mantiene consultas, permisos, HTML de celdas, HTMX e IDs.

```php
$coreListSurfaceAttributes = ['data-core-list' => 'inventario', 'data-core-list-contract' => 'v1'];
$coreListSurfaceToolbarHtml = $toolbarHtml;
$coreListSurfaceFiltersHtml = $filtersHtml;
$coreListSurfaceDataHtml = $tableHtml;
$coreListSurfaceFooterHtml = $footerHtml;
include __DIR__ . '/partials/core_list_surface.php';
```

Usar `coreListSurfaceDataMode = 'collection'` para una coleccion editorial o tarjetas. No crear wrappers locales equivalentes: la superficie es el contrato de separacion entre controles, contenido y pie.

`core_table_toolbar.php` y `core_table_footer.php` son contratos de composición y no solo envoltorios CSS. Admiten ID, atributos semánticos y regiones sin forzar las acciones del dominio:

```php
$tableToolbarId = 'inventory-toolbar';
$tableToolbarLeadingHtml = '<span>Inventario</span>';
$tableToolbarContentHtml = $domainControlsHtml;
$tableToolbarTrailingHtml = $createButtonHtml;
$tableToolbarAttributes = ['data-core-list-toolbar' => 'inventory'];
include __DIR__ . '/partials/core_table_toolbar.php';

$tableFooterId = 'inventory-footer';
$tableFooterAttributes = ['data-core-list-footer-scope' => 'inventory'];
$tableFooterSummaryAttributes = ['aria-live' => 'polite'];
include __DIR__ . '/partials/core_table_footer.php';
```

El core conserva estructura, accesibilidad y regiones; el módulo proporciona botones, HTMX, contenido, consulta y permisos.

## Tabla y estado vacío

Para una tabla nueva que no necesite un renderer completo, el módulo puede preparar sus filas y usar el armazón compartido:

```php
$tableId = 'inventory-table';
$tableColumns = [
    ['id' => 'sku', 'label' => 'SKU'],
    ['id' => 'stock', 'label' => 'Stock', 'align' => 'right'],
    ['id' => 'actions', 'label' => 'Acciones', 'align' => 'right'],
];
$tableRowsHtml = $rowsHtml; // Renderizado seguro por el dominio.
$tableBodyAttributes = ['data-core-list-body' => 'inventory'];
$tableEmptyMessage = 'No hay productos con los filtros actuales.';
include __DIR__ . '/partials/core_table.php';
```

El partial genera encabezados escapados y marcados con `data-core-list-column`. El HTML de filas sigue perteneciendo al dominio: debe llegar ya escapado y autorizado. Si no hay filas, se compone un estado vacío con `data-core-list-empty` y el `colspan` correcto.
