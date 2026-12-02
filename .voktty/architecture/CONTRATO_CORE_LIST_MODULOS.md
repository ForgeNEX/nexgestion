# CoreList para Módulos Externos

## Regla de ownership

El módulo conserva consulta, permisos, endpoints, mutaciones, renderizadores complejos y sus IDs. `CoreList` solo controla paneles declarados, columnas y montaje idempotente tras HTMX. No copiar `assets/js/core-list.js` ni registrar listeners propios para abrir filtros/columnas.

## Un listado nuevo usa el COMPOSITOR v2, no las piezas sueltas

> **`APP_ROOT` no existe.** Este documento la usaba en todos sus ejemplos y no está definida en ninguna parte del repositorio: una vista de módulo que copiara ese `include` moría con `Undefined constant "APP_ROOT"`. Desde una vista en `modules/<slug>/views/`, la ruta real al core es `__DIR__ . '/../../../views/partials/...'`. `tests/escuela_natacion_integration_test.php` ya afirma expresamente que las vistas de un módulo no pueden depender de esa constante.


Ésta es la corrección más importante de este documento. Todo lo que viene después de esta sección —`core_table_filters_panel.php`, `core_table_toolbar.php`, `core_table_footer.php`, `core_table.php` y el atributo `data-core-list-contract="v1"`— es **composición manual**: sirve para acotar una superficie que ya existe y no puede pasar por el compositor, no para escribir una tabla nueva.

Un listado nuevo declara CoreList v2 completo e incluye UN partial: `views/partials/core_list_complete.php`. El compositor es dueño de la barra, la búsqueda, el panel de filtros, el de columnas, la tabla, el estado vacío y el pie; el módulo entrega definición, estado, resultado y —si declara filtros— sólo los controles de dentro.

`ListDefinition` **lanza una excepción** si el contrato v2 no declara las cuatro capacidades (búsqueda, orden, paginación y navegación). No es burocracia: son las cuatro cosas que cada listado reimplementaba a mano de forma distinta.

### Ejemplo mínimo completo (copiable)

```php
<?php
use App\UI\List\ListAction;
use App\UI\List\ListColumn;
use App\UI\List\ListDefinition;
use App\UI\List\ListFilter;
use App\UI\List\ListNavigation;
use App\UI\List\ListPagination;
use App\UI\List\ListResult;
use App\UI\List\ListSearch;
use App\UI\List\ListSort;
use App\UI\List\ListState;
use App\UI\List\ListSurface;

require_once __DIR__ . '/../lib.php';

$adminUrl = 'admin.php?view=mi_modulo_items';
$routeUrl = 'router.php?view=mi_modulo_items';

/*
 * SANEADO OBLIGATORIO. CoreList v2 valida el estado contra el contrato: un
 * `?sort=` o un `?per_page=` fuera de la lista blanca no dan un listado raro,
 * tumban la vista con una excepción.
 */
$ordenes  = ['nombre_asc' => 'Nombre', 'precio_desc' => 'Precio mayor'];
$busqueda = trim((string) ($_GET['q'] ?? ''));
$estado   = in_array(($_GET['estado'] ?? ''), ['1', '0'], true) ? (string) $_GET['estado'] : '';
$orden    = array_key_exists((string) ($_GET['sort'] ?? ''), $ordenes) ? (string) $_GET['sort'] : 'nombre_asc';
$pagina   = max(1, (int) ($_GET['page'] ?? 1));
$porPagina = in_array((int) ($_GET['per_page'] ?? 0), [10, 25, 50], true) ? (int) $_GET['per_page'] : 10;

$datos = mm_listar_items($pdo, $busqueda, $estado, $orden, $pagina, $porPagina); // {rows, total, page}

// Controles internos del panel de filtros. NUNCA un <form>: iría anidado.
ob_start(); ?>
    <div>
        <label for="mm-filtro-estado" class="<?php echo s(ui_field_label_classes('sm')); ?>">Estado</label>
        <select id="mm-filtro-estado" name="estado" data-core-select data-core-select-search="false"
                class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
            <option value="">Todos</option>
            <option value="1"<?php echo $estado === '1' ? ' selected' : ''; ?>>Activos</option>
            <option value="0"<?php echo $estado === '0' ? ' selected' : ''; ?>>Inactivos</option>
        </select>
    </div>
<?php $coreListFilterControlsHtml = trim((string) ob_get_clean());

$coreListDefinition = new ListDefinition(
    'mi-modulo-items',                       // slug estable: /^[a-z][a-z0-9_-]*$/
    'Items',
    [
        ListColumn::meta('item', 'Item', 'nombre', 'codigo'),
        ListColumn::badge('categoria', 'Categoría', 'categoria_label', 'info'),
        ListColumn::text('precio', 'Precio', 'precio_label'),
        ListColumn::text('duracion', 'Duración', 'duracion_label', false), // oculta por defecto
        new ListColumn('estado', 'Estado', static fn (array $f): string => ui_render_badge(
            (string) $f['estado_label'],
            (string) $f['estado_tono']
        )),
    ],
    filters: [
        new ListFilter('estado', 'Estado', 'select', ['1' => 'Activos', '0' => 'Inactivos']),
    ],
    rowActions: [
        new ListAction('edit', 'Editar', attributes: static function (array $f) use ($adminUrl, $routeUrl): array {
            $destino = $adminUrl . '&open_edit=' . (int) $f['id'];
            return [
                'href' => $destino,
                'hx-get' => $routeUrl . '&open_edit=' . (int) $f['id'],
                'hx-target' => '#main-content',
                'hx-swap' => 'innerHTML',
                'hx-push-url' => $destino,
            ];
        }),
    ],
    search: ListSearch::server('q', 'Buscar por nombre o código', ['nombre', 'codigo']),
    sort: new ListSort($ordenes, 'nombre_asc', 'sort'),
    pagination: ListPagination::paged([10, 25, 50], 10, 'page', 'per_page'),
    navigation: new ListNavigation($routeUrl, $adminUrl),
    surface: new ListSurface('mi-modulo-items', 'mi_modulo:items:v1', contractVersion: 'v2')
);

$coreListState = new ListState(
    search: $busqueda,
    filters: ['estado' => $estado],
    sort: $orden,
    page: (int) $datos['page'],
    perPage: $porPagina
);

$coreListResult = new ListResult($datos['rows'], (int) $datos['total'], 'No hay items que coincidan con la vista actual.');
$coreListRowsMode = 'columns';   // el compositor pinta las filas desde las columnas
include __DIR__ . '/../../../views/partials/core_list_complete.php';
```

### Reglas que el compositor impone y conviene conocer antes

- Los cuatro parámetros de capacidad son **obligatorios** en v2; para renunciar a uno se declara explícitamente (`ListSearch::disabled('motivo')`, `ListSort::disabled(...)`, `ListPagination::disabled(...)`), no se omite.
- El `id` de `ListDefinition` y el de `ListSurface` deben ser el MISMO y cumplir `/^[a-z][a-z0-9_-]*$/`.
- Si se declaran filtros, `$coreListFilterControlsHtml` no puede venir vacío; si no se declaran, no puede venir lleno. Las dos situaciones lanzan.
- `$coreListFilterControlsHtml` y `$coreListUtilityActionsHtml` **no pueden contener un `<form>`**: el compositor ya envuelve el suyo.
- `$coreListRowsMode = 'columns'` no admite `$coreListRowsHtml`. El modo `legacy_rows` existe para migrar una tabla que ya trae su HTML; una tabla nueva no lo usa.
- Un id de filtro debe cumplir `/^[a-z][a-z0-9_-]*$/` y su valor debe pertenecer a las opciones declaradas (`''` siempre vale, y significa «sin filtrar»).
- Las columnas se preparan en el dominio, no en la columna: añadir `nombre_label`, `precio_label` o `estado_tono` a cada fila deja las columnas en una línea. `ListColumn::badge()` y `ui_render_badge()` emiten la piel de `ui_badge_classes()`; el TONO semántico lo decide el dominio, el COLOR no lo escribe nadie.

### Referencia viva

- **`modules/_plantilla/views/servicios.php`** — el ejemplo de arriba, completo, funcionando y con prueba de render (`php modules/_plantilla/tools/plantilla_render_test.php`).
- `modules/hospitality_ops/views/habitaciones.php` — el mismo contrato sobre un dominio real, con `composer guard:core-list:columns-pilots` vigilándolo.

### Lo que NO hay que hacer

1. **Copiar el armazón de la tabla.** Si el módulo escribe `<table>`, `<thead>`, la barra de búsqueda o el pie de paginación, ha reimplementado el compositor y su listado divergirá en el primer cambio de densidad.
2. **Pintar la insignia de estado a mano.** `bg-emerald-100 text-emerald-700` no responde al tema. La celda de estado devuelve `ui_render_badge($texto, $tono)`.
3. **Escribir los controles del filtro con clases propias.** Un `<select>` del panel es un campo: `ui_field_classes('select', 'sm')`, con `data-core-select`.
4. **Interpolar el nombre de una clase** (`'bg-' . $tono`): Tailwind no la extrae y la celda sale sin piel, sin ningún error.
5. **Confiar en `$_GET` sin lista blanca.** El estado se valida contra el contrato y una excepción de CoreList deja la pantalla en blanco, no un listado desordenado.
6. **Registrar listeners propios** para abrir filtros o columnas, o llamar a una primitiva PHP dentro de un `<script>` sin imprimirla: el bloque entero muere con un `ReferenceError` y con él el montaje del listado.

## Composición manual (superficies que no pasan por el compositor)

Lo que sigue es el contrato v1. Se conserva para superficies existentes y para casos que necesiten componer piezas sueltas; **una tabla nueva no empieza aquí**.

### Plantilla mínima

```php
<section data-core-list="inventario" data-core-list-contract="v1">
  <div class="flex justify-end gap-2">
    <button type="button" data-core-list-toggle="filters" aria-expanded="false">Filtros</button>
    <button type="button" data-core-list-toggle="columns" aria-expanded="false">Columnas</button>
  </div>

  <?php
  $tableFiltersId = 'inventario-filters';
  $tableFiltersClass = 'hidden bg-surface rounded-lg p-3';
  $tableFiltersAttributes = ['data-core-list-panel' => 'filters'];
  $tableFiltersContentHtml = '<!-- formulario y atributos HTMX del módulo -->';
  include __DIR__ . '/../../../views/partials/core_table_filters_panel.php';
  ?>

  <div data-core-list-panel="columns" class="hidden">
    <label><input type="checkbox" data-core-list-column-toggle="sku" checked> SKU</label>
  </div>

  <table>
    <thead><tr><th data-core-list-column="sku">SKU</th></tr></thead>
    <tbody><tr><td data-core-list-column="sku">A-100</td></tr></tbody>
  </table>
</section>
```

Si se reutiliza `core_table_columns_panel.php`, pasar `$tableColumnsAttributes = ['data-core-list-panel' => 'columns'];`. Los atributos deben ser mapa PHP, no HTML sin escapar.

### Toolbar y paginación

No copiar contenedores de botones o pie de tabla. Usar los partials compartidos y entregar solo los controles del módulo:

```php
$tableToolbarId = 'inventario-toolbar';
$tableToolbarContentHtml = $moduleControlsHtml;
$tableToolbarTrailingHtml = $createButtonHtml;
$tableToolbarAttributes = ['data-core-list-toolbar' => 'inventario'];
include __DIR__ . '/../../../views/partials/core_table_toolbar.php';

$tableFooterId = 'inventario-footer';
$tableFooterSummary = 'Mostrando 1-25 de 120 productos';
$tableFooterPerPageControl = $perPageSelectHtml;
$tableFooterNav = $paginationButtonsHtml;
$tableFooterAttributes = ['data-core-list-footer-scope' => 'inventario'];
$tableFooterSummaryAttributes = ['aria-live' => 'polite'];
include __DIR__ . '/../../../views/partials/core_table_footer.php';
```

Los partials generan regiones semánticas para resumen, tamaño de página y paginación. El módulo conserva el cálculo de total, cursor, URLs y eventos HTMX.

### Tabla compuesta a mano

Cuando una superficie no puede pasar por `core_list_complete.php`, `core_table.php` evita al menos copiar encabezados, contenedor responsive y estado vacío:

```php
$tableId = 'inventario-table';
$tableColumns = [
    ['id' => 'sku', 'label' => 'SKU'],
    ['id' => 'name', 'label' => 'Producto'],
    ['id' => 'actions', 'label' => 'Acciones', 'align' => 'right'],
];
$tableRowsHtml = $moduleRowsHtml; // HTML seguro generado por el módulo.
$tableBodyAttributes = ['data-core-list-body' => 'inventario'];
$tableEmptyMessage = 'No hay productos.';
include __DIR__ . '/../../../views/partials/core_table.php';
```

El partial no interpreta datos, permisos ni URLs. Sus columnas se escapan y se marcan automáticamente; las filas y acciones quedan bajo responsabilidad del módulo.

## IDs y preferencias

- `data-core-list` debe ser un slug estable y único dentro del fragmento.
- Prefijar IDs del módulo: `inventario-grid-filter`, `inventario-columns`, etc.
- Si se persisten columnas en navegador, declarar `data-core-list-preferences="module:inventario:grid:v1"`.
- Si el módulo ya persiste preferencias en servidor, no declarar esa clave: conservar su fuente de verdad y usar CoreList solo para DOM.
- Para recordar un panel, usar `data-core-list-panel-preferences="module:inventario:filters:v1"`.

## Controles y HTMX

- Los `select` del módulo deben usar `data-core-select`; CoreList llama a `CoreSelect.mount()` al cargar o intercambiar el fragmento.
- Mantener `hx-get`, `hx-post`, `hx-target`, `hx-include`, URLs y payloads en el módulo.
- Las celdas de estado, Tagify, acciones masivas y formularios complejos se quedan en el módulo hasta que exista un adaptador específico.

Para una acción simple por fila de una tabla declarativa, usar `ListAction` con `icon` opcional. El core renderiza un botón accesible o, si los atributos declaran `href`, un enlace con fallback HTML; CoreIcons monta el icono tras HTMX. El módulo conserva URL, payload y autorización dentro del callback de atributos.

## Validación

```powershell
# v2 completo: exige raíz, contrato y superficie de columnas.
php tools/refactor-audit/core-list-guard.php --require-v2 --require-columns-surface=mi-modulo-items --files=modules/mi_modulo/views/items.php

# Composición manual (v1).
php tools/refactor-audit/core-list-guard.php --files=modules/mi_modulo/views/list.php
php tools/refactor-audit/audit.php --files=modules/mi_modulo/views/list.php --ui-contract --out=storage/reports/mi-modulo-list
```

Para el esqueleto, la verificación equivalente es `php modules/_plantilla/tools/plantilla_render_test.php`, que monta el listado sobre SQLite en memoria y comprueba filas, búsqueda, filtros, orden y estado fuera de contrato.

El guardrail valida raíz, correspondencia panel-toggle y marcas de columna. No sustituye la prueba manual de URL, permisos, HTMX, paginación y acciones del módulo.
