<?php
/**
 * Superficie principal del esqueleto: listado, alta y edicion de una entidad.
 *
 * ---------------------------------------------------------------------------
 * QUE DEMUESTRA ESTE FICHERO, EN ORDEN DE APARICION
 * ---------------------------------------------------------------------------
 *   1. Bootstrap de vista de modulo: `lib.php`, `$module_action_result` y el
 *      saneado de TODO lo que llega por `$_GET`.
 *   2. Cabecera con `views/partials/module_hero.php` y su barra de seccion.
 *   3. Formulario compuesto con las primitivas: `ui_field_classes()`,
 *      `ui_field_label_classes()`, `ui_field_help_classes()` y
 *      `ui_button_classes()`.
 *   4. Listado con CoreList v2 completo: busqueda, filtros, orden, paginacion,
 *      columnas configurables, insignias por `ui_badge_classes()` y accion de
 *      fila con `ListAction`.
 *
 * ---------------------------------------------------------------------------
 * LO QUE ESTA VISTA NO HACE, Y ES DELIBERADO
 * ---------------------------------------------------------------------------
 *   - No comprueba permisos. El router ya resolvio `views[].permissions` del
 *     manifiesto ANTES de incluir este fichero (`tienePermisoVista()`), y
 *     repetir la comprobacion aqui crea una segunda fuente de verdad que se
 *     olvida de actualizar. Las ACCIONES si comprueban: ver `actions/_guard.php`.
 *   - No consulta la base de datos: eso vive en `lib.php`.
 *   - No pinta el aviso de exito o error con un recuadro propio. El toast
 *     global del core es la fuente de verdad; esta vista solo emite el
 *     portador `data-action-feedback`.
 */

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

/**
 * El router incluye la vista con `$module_action_result` ya resuelto cuando
 * la peticion traia `&action=`. Es un ARRAY o no existe: por eso la doble
 * comprobacion.
 */
$plantillaResultado = is_array($module_action_result ?? null) ? $module_action_result : [];
$plantillaOk = ($plantillaResultado['ok'] ?? null) === true;
$plantillaError = (string) ($plantillaResultado['error'] ?? '');
$plantillaMensaje = (string) ($plantillaResultado['message'] ?? '');

$plantillaVista = 'plantilla_servicios';
$plantillaAdminUrl = 'admin.php?view=' . $plantillaVista;
$plantillaRouteUrl = 'router.php?view=' . $plantillaVista;

/*
 * Saneado de la peticion. CoreList v2 VALIDA el estado contra el contrato y
 * lanza una excepcion si no encaja: un `?sort=;DROP` sin lista blanca no da un
 * listado raro, tumba la vista entera.
 */
$plantillaBusqueda = trim((string) ($_GET['q'] ?? ''));
$plantillaCategoria = trim((string) ($_GET['categoria'] ?? ''));
if (!array_key_exists($plantillaCategoria, plt_categorias())) {
    $plantillaCategoria = '';
}
$plantillaActividad = trim((string) ($_GET['actividad'] ?? ''));
if (!in_array($plantillaActividad, ['0', '1'], true)) {
    $plantillaActividad = '';
}
$plantillaOrden = trim((string) ($_GET['sort'] ?? 'nombre_asc'));
if (!array_key_exists($plantillaOrden, plt_ordenes())) {
    $plantillaOrden = 'nombre_asc';
}
$plantillaPagina = max(1, (int) ($_GET['page'] ?? 1));
$plantillaPorPagina = plt_tamano_pagina('per_page');

$plantillaListado = plt_listar_servicios(
    $pdo,
    $plantillaBusqueda,
    $plantillaCategoria,
    $plantillaActividad,
    $plantillaOrden,
    $plantillaPagina,
    $plantillaPorPagina
);
$plantillaPagina = (int) $plantillaListado['page'];

$plantillaEdicion = plt_obtener_servicio($pdo, (int) ($_GET['open_edit'] ?? 0));
$plantillaAlta = trim((string) ($_GET['open_create'] ?? '')) === '1';
// Tras un alta correcta el formulario se cierra: dejarlo abierto reenvia.
$plantillaFormulario = !$plantillaOk && ($plantillaAlta || $plantillaEdicion !== null);
$plantillaAccion = $plantillaEdicion !== null ? 'update_servicio' : 'create_servicio';
$plantillaContexto = $plantillaEdicion !== null
    ? '&open_edit=' . (int) $plantillaEdicion['id']
    : '&open_create=1';

$plantillaValor = static function (string $campo, string $porDefecto = '') use ($plantillaEdicion): string {
    return (string) ($plantillaEdicion[$campo] ?? $porDefecto);
};
?>
<?php
    $moduleHeroTitle = 'Servicios';
    $moduleHeroDescription = 'Catalogo de servicios del modulo de plantilla.';
    $moduleHeroOnCanvas = true;
    $moduleHeroSectionClass = 'mb-6';
    $plantillaSectionActive = $plantillaVista;
    ob_start();
    include __DIR__ . '/partials/section_nav.php';
    ?>
        <a href="<?php echo s($plantillaAdminUrl . '&open_create=1'); ?>"
           hx-get="<?php echo s($plantillaRouteUrl . '&open_create=1'); ?>"
           hx-target="#main-content"
           hx-swap="innerHTML"
           hx-push-url="<?php echo s($plantillaAdminUrl . '&open_create=1'); ?>"
           class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex">Nuevo servicio</a>
    <?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6" data-core-select-engine="native">

    <?php if ($plantillaOk || $plantillaError !== ''): ?>
        <?php
        /*
         * PORTADOR DE FEEDBACK, no un recuadro. El runtime global de
         * `admin.php` lee estos tres atributos de la respuesta HTMX y saca el
         * toast unico del CRM. Pintar aqui una caja propia duplica el aviso.
         */
        ?>
        <div data-action-feedback="1"
             data-feedback-type="<?php echo $plantillaOk ? 'success' : 'error'; ?>"
             data-feedback-message="<?php echo s($plantillaOk ? ($plantillaMensaje !== '' ? $plantillaMensaje : 'Servicio guardado.') : $plantillaError); ?>"
             hidden></div>
    <?php endif; ?>

    <?php if ($plantillaFormulario): ?>
    <div id="plantilla-servicio-modal"
         data-core-pines-modal-root="1"
         data-core-pines-modal-variant="settings"
         data-core-pines-modal-size="wide"
         hidden
         aria-hidden="true"
         class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="plantilla-servicio-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <h3 id="plantilla-servicio-modal-title" class="text-xl font-display font-bold text-primary"><?php echo $plantillaEdicion !== null ? 'Editar servicio' : 'Nuevo servicio'; ?></h3>
                    <p class="mt-1 text-sm text-secondary">Codigo, nombre, categoria y tarifa del servicio.</p>
                </div>
                <a href="<?php echo s($plantillaAdminUrl); ?>"
                   data-core-pines-modal-close="1"
                   hx-get="<?php echo s($plantillaRouteUrl); ?>"
                   hx-target="#main-content"
                   hx-swap="innerHTML"
                   hx-push-url="<?php echo s($plantillaAdminUrl); ?>"
                   class="core-pines-modal__close"
                   aria-label="Cerrar">&times;</a>
            </header>
            <form method="post"
                  action="<?php echo s($plantillaRouteUrl . '&action=' . $plantillaAccion . $plantillaContexto); ?>"
                  hx-post="<?php echo s($plantillaRouteUrl . '&action=' . $plantillaAccion . $plantillaContexto); ?>"
                  hx-target="#main-content"
                  hx-swap="innerHTML"
                  hx-push-url="<?php echo s($plantillaAdminUrl); ?>"
                  class="core-pines-modal__form">
                <div class="core-pines-modal__body grid gap-4 md:grid-cols-2">
                    <?php if ($plantillaEdicion !== null): ?>
                        <input type="hidden" name="id" value="<?php echo (int) $plantillaEdicion['id']; ?>">
                    <?php endif; ?>

                    <?php
                    /*
                     * EL BLOQUE DE CAMPO CANONICO son tres llamadas y nada mas:
                     * etiqueta, control y nota. Ni un matiz de Tailwind, ni un
                     * `--ds-component-input-*`, ni un alto propio. Si un campo
                     * necesita algo que la primitiva no da, se amplia la
                     * primitiva; no se escribe aqui.
                     */
                    ?>
                    <div>
                        <label for="plantilla-codigo" class="<?php echo s(ui_field_label_classes()); ?>">Codigo</label>
                        <input id="plantilla-codigo"
                               type="text"
                               name="codigo"
                               required
                               maxlength="32"
                               value="<?php echo s($plantillaValor('codigo')); ?>"
                               aria-describedby="plantilla-codigo-help"
                               class="<?php echo s(ui_field_classes('text')); ?>">
                        <p id="plantilla-codigo-help" class="<?php echo s(ui_field_help_classes()); ?>">Identificador unico: letras, digitos, guion y guion bajo.</p>
                    </div>

                    <div>
                        <label for="plantilla-nombre" class="<?php echo s(ui_field_label_classes()); ?>">Nombre</label>
                        <input id="plantilla-nombre"
                               type="text"
                               name="nombre"
                               required
                               maxlength="160"
                               value="<?php echo s($plantillaValor('nombre')); ?>"
                               class="<?php echo s(ui_field_classes('text')); ?>">
                    </div>

                    <div>
                        <label for="plantilla-categoria" class="<?php echo s(ui_field_label_classes()); ?>">Categoria</label>
                        <?php
                        /*
                         * `data-core-select` es el canal por el que el core monta
                         * su selector. La primitiva no lo toca: devuelve SOLO la
                         * cadena de clases, asi que atributos, `name`, `id` y el
                         * orden del DOM siguen siendo del modulo.
                         */
                        $plantillaCategoriaActual = $plantillaValor('categoria', 'general');
                        ?>
                        <select id="plantilla-categoria"
                                name="categoria"
                                data-core-select
                                data-core-select-search="false"
                                class="<?php echo s(ui_field_classes('select')); ?>">
                            <?php foreach (plt_categorias() as $plantillaClave => $plantillaEtiqueta): ?>
                                <option value="<?php echo s($plantillaClave); ?>"<?php echo $plantillaClave === $plantillaCategoriaActual ? ' selected' : ''; ?>><?php echo s($plantillaEtiqueta); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div>
                        <label for="plantilla-precio" class="<?php echo s(ui_field_label_classes()); ?>">Precio</label>
                        <input id="plantilla-precio"
                               type="number"
                               name="precio"
                               min="0"
                               max="99999"
                               step="0.01"
                               value="<?php echo s(number_format(((int) $plantillaValor('precio_cents', '0')) / 100, 2, '.', '')); ?>"
                               aria-describedby="plantilla-precio-help"
                               class="<?php echo s(ui_field_classes('text')); ?>">
                        <p id="plantilla-precio-help" class="<?php echo s(ui_field_help_classes()); ?>">En euros. El modulo lo guarda en centimos.</p>
                    </div>

                    <div>
                        <label for="plantilla-duracion" class="<?php echo s(ui_field_label_classes()); ?>">Duracion (min)</label>
                        <input id="plantilla-duracion"
                               type="number"
                               name="duracion_min"
                               min="5"
                               max="480"
                               step="5"
                               value="<?php echo (int) $plantillaValor('duracion_min', '30'); ?>"
                               class="<?php echo s(ui_field_classes('text')); ?>">
                    </div>

                    <label class="flex items-center gap-2 text-sm text-primary md:col-span-2">
                        <?php
                        /*
                         * La casilla usa la variante `choice`: no es una caja de
                         * texto y la primitiva lo sabe. Se pinta con
                         * `accent-color`, que es lo unico que colorea un control
                         * nativo sin quitarle la marca.
                         *
                         * EL ORDEN DE LOS ATRIBUTOS IMPORTA, y no por estilo:
                         * `class` va ANTES de la isla PHP suelta. El detector de
                         * la guarda corta la etiqueta en el primer `>` que no
                         * este dentro de comillas, y el `?>` de una isla suelta
                         * es uno de ellos. Con la isla delante, el `class` queda
                         * fuera del trozo leido y el campo se cuenta como
                         * escrito a mano aunque llame a la primitiva -y tampoco
                         * lo encuentra un `rg` que busque la etiqueta entera-.
                         */
                        $plantillaActivo = $plantillaEdicion === null || !empty($plantillaEdicion['activo']);
                        ?>
                        <input type="checkbox"
                               name="activo"
                               value="1"
                               class="<?php echo s(ui_field_classes('choice')); ?>"
                               <?php echo $plantillaActivo ? 'checked' : ''; ?>>
                        <span>Servicio activo y disponible para nuevas ordenes</span>
                    </label>

                    <div class="md:col-span-2">
                        <label for="plantilla-notas" class="<?php echo s(ui_field_label_classes()); ?>">Notas internas</label>
                        <textarea id="plantilla-notas"
                                  name="notas"
                                  rows="3"
                                  class="<?php echo s(ui_field_classes('textarea')); ?>"><?php echo s($plantillaValor('notas')); ?></textarea>
                    </div>
                </div>
                <div class="core-pines-modal__footer">
                    <a href="<?php echo s($plantillaAdminUrl); ?>"
                       data-core-pines-modal-close="1"
                       hx-get="<?php echo s($plantillaRouteUrl); ?>"
                       hx-target="#main-content"
                       hx-swap="innerHTML"
                       hx-push-url="<?php echo s($plantillaAdminUrl); ?>"
                       class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">Cancelar</a>
                    <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?> core-pines-modal__primary-action inline-flex"><?php echo $plantillaEdicion !== null ? 'Guardar cambios' : 'Crear servicio'; ?></button>
                </div>
            </form>
        </section>
        </div>
    </div>
    <?php endif; ?>

    <?php
    /*
     * CONTROLES DE FILTRO. CoreList es dueno del panel, del boton que lo abre,
     * del formulario y de los parametros que viajan; el modulo entrega SOLO
     * los controles de dentro. Un `<form>` aqui lo rechaza el compositor: seria
     * un formulario anidado.
     */
    ob_start(); ?>
        <div>
            <label for="plantilla-filtro-categoria" class="<?php echo s(ui_field_label_classes('sm')); ?>">Categoria</label>
            <select id="plantilla-filtro-categoria"
                    name="categoria"
                    data-core-select
                    data-core-select-search="false"
                    class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                <option value="">Todas</option>
                <?php foreach (plt_categorias() as $plantillaClave => $plantillaEtiqueta): ?>
                    <option value="<?php echo s($plantillaClave); ?>"<?php echo $plantillaClave === $plantillaCategoria ? ' selected' : ''; ?>><?php echo s($plantillaEtiqueta); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="plantilla-filtro-actividad" class="<?php echo s(ui_field_label_classes('sm')); ?>">Actividad</label>
            <select id="plantilla-filtro-actividad"
                    name="actividad"
                    data-core-select
                    data-core-select-search="false"
                    class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                <option value="">Activos e inactivos</option>
                <option value="1"<?php echo $plantillaActividad === '1' ? ' selected' : ''; ?>>Solo activos</option>
                <option value="0"<?php echo $plantillaActividad === '0' ? ' selected' : ''; ?>>Solo inactivos</option>
            </select>
        </div>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>

    <?php
    /*
     * CORELIST v2. El contrato COMPLETO exige declarar busqueda, orden,
     * paginacion y navegacion; `ListDefinition` lanza si falta cualquiera de
     * las cuatro. No es burocracia: son las cuatro cosas que cada listado
     * reimplementaba a mano de forma distinta.
     *
     * `$coreListRowsMode = 'columns'` deja que el compositor pinte las filas
     * desde las columnas declaradas. El modo `legacy_rows` existe para migrar
     * tablas que ya traen su HTML; una tabla nueva no lo usa.
     */
    $coreListDefinition = new ListDefinition(
        'plantilla-servicios',
        'Servicios',
        [
            ListColumn::meta('servicio', 'Servicio', 'nombre', 'codigo'),
            ListColumn::badge('categoria', 'Categoria', 'categoria_label', 'info'),
            ListColumn::text('precio', 'Precio', 'precio_label'),
            ListColumn::text('duracion', 'Duracion', 'duracion_label', false),
            new ListColumn(
                'estado',
                'Estado',
                static fn (array $fila): string => ui_render_badge(
                    (string) ($fila['estado_label'] ?? ''),
                    (string) ($fila['estado_tono'] ?? 'neutral')
                )
            ),
        ],
        filters: [
            new ListFilter('categoria', 'Categoria', 'select', plt_categorias()),
            new ListFilter('actividad', 'Actividad', 'select', ['1' => 'Solo activos', '0' => 'Solo inactivos']),
        ],
        rowActions: [
            new ListAction(
                'edit',
                'Editar',
                attributes: static function (array $fila) use ($plantillaAdminUrl, $plantillaRouteUrl): array {
                    $destino = $plantillaAdminUrl . '&open_edit=' . (int) ($fila['id'] ?? 0);

                    return [
                        'href' => $destino,
                        'hx-get' => $plantillaRouteUrl . '&open_edit=' . (int) ($fila['id'] ?? 0),
                        'hx-target' => '#main-content',
                        'hx-swap' => 'innerHTML',
                        'hx-push-url' => $destino,
                    ];
                }
            ),
        ],
        search: ListSearch::server('q', 'Buscar por nombre o codigo', ['nombre', 'codigo']),
        sort: new ListSort(plt_orden_opciones(), 'nombre_asc', 'sort'),
        pagination: ListPagination::paged(plt_tamanos_pagina(), plt_tamanos_pagina()[0], 'page', 'per_page'),
        navigation: new ListNavigation($plantillaRouteUrl, $plantillaAdminUrl),
        surface: new ListSurface('plantilla-servicios', 'control_mantenimientos:servicios:v1', contractVersion: 'v2')
    );
    $coreListState = new ListState(
        search: $plantillaBusqueda,
        filters: ['categoria' => $plantillaCategoria, 'actividad' => $plantillaActividad],
        sort: $plantillaOrden,
        page: $plantillaPagina,
        perPage: $plantillaPorPagina
    );
    $coreListResult = new ListResult(
        $plantillaListado['rows'],
        (int) $plantillaListado['total'],
        'No hay servicios que coincidan con la vista actual.'
    );
    $coreListRowsMode = 'columns';
    include __DIR__ . '/../../../views/partials/core_list_complete.php';
    ?>
</div>
<?php
/*
 * JAVASCRIPT DE FRAGMENTO. Tres reglas, y las tres tienen victima conocida:
 *   1. Acotado a su raiz y seguro de reejecutar tras un swap de HTMX. Sin
 *      esto, cada swap anade otro listener y el modal se abre dos veces.
 *   2. Sin listeners globales de `document`/`window`.
 *   3. NINGUNA llamada a una primitiva de PHP aqui dentro sin imprimirla: si
 *      dentro de un `<script>` aparece `ui_button_classes('primary')` en vez de
 *      `<?php echo ui_button_classes('primary'); ?>`, el navegador lo lee como
 *      una funcion de JavaScript que no existe y el bloque ENTERO muere con un
 *      `ReferenceError`. No hay error de PHP, no hay pagina en blanco: solo
 *      deja de funcionar todo lo que venia despues.
 */
?>
<script data-fragment-script="plantilla-servicio-modal">(function(){var root=document.getElementById('plantilla-servicio-modal');if(!root||!window.CorePines)return;window.CorePines.mountModals(root.parentNode||document);window.CorePines.openModal(root,{initialFocus:'[name="codigo"]'});}());</script>
