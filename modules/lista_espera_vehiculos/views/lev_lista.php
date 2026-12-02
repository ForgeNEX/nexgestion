<?php
/**
 * Superficie principal: la bandeja de espera. Listado (CoreList v2) + formulario
 * de alta/edición en modal.
 *
 * Igual que el esqueleto del core:
 *   - La vista COMPONE; no consulta ni valida (eso vive en `lib.php`).
 *   - No comprueba permisos: el router ya resolvió `views[].permissions`.
 *   - El aviso de éxito/error es el toast global (portador `data-action-feedback`);
 *     esta vista no pinta su propio recuadro.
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

$levResultado = is_array($module_action_result ?? null) ? $module_action_result : [];
$levOk = ($levResultado['ok'] ?? null) === true;
$levError = (string) ($levResultado['error'] ?? '');
$levMensaje = (string) ($levResultado['message'] ?? '');

$levVista = 'lev_lista';
$levAdminUrl = 'admin.php?view=' . $levVista;
$levRouteUrl = 'router.php?view=' . $levVista;

$levAjustes = lev_leer_ajustes($pdo);
$levTitulo = (string) ($levAjustes['titulo_listado'] ?? 'Lista de espera de vehículos');

/* Saneado de la petición (CoreList v2 valida y lanza si el estado no encaja). */
$levBusqueda = trim((string) ($_GET['q'] ?? ''));
$levTipo = trim((string) ($_GET['tipo'] ?? ''));
if (!array_key_exists($levTipo, lev_tipos_vehiculo())) {
    $levTipo = '';
}
$levPrioridad = trim((string) ($_GET['prioridad'] ?? ''));
if (!array_key_exists($levPrioridad, lev_prioridades())) {
    $levPrioridad = '';
}
$levEstado = trim((string) ($_GET['estado'] ?? ''));
if (!array_key_exists($levEstado, lev_estados())) {
    $levEstado = '';
}
$levOrden = trim((string) ($_GET['sort'] ?? 'prioridad_desc'));
if (!array_key_exists($levOrden, lev_ordenes())) {
    $levOrden = 'prioridad_desc';
}
$levPagina = max(1, (int) ($_GET['page'] ?? 1));
$levPorPagina = lev_tamano_pagina('per_page');

$levListado = lev_listar_entradas(
    $pdo,
    $levBusqueda,
    $levTipo,
    $levPrioridad,
    $levEstado,
    $levOrden,
    $levPagina,
    $levPorPagina
);
$levPagina = (int) $levListado['page'];

$levEdicion = lev_obtener_entrada($pdo, (int) ($_GET['open_edit'] ?? 0));
$levAlta = trim((string) ($_GET['open_create'] ?? '')) === '1';
// Tras un alta/edición correcta el formulario se cierra: dejarlo abierto reenvía.
$levFormulario = !$levOk && ($levAlta || $levEdicion !== null);
$levAccion = $levEdicion !== null ? 'entrada_actualizar' : 'entrada_crear';
$levContexto = $levEdicion !== null
    ? '&open_edit=' . (int) $levEdicion['id']
    : '&open_create=1';

$levUsuarios = lev_listar_usuarios($pdo);

$levValor = static function (string $campo, string $porDefecto = '') use ($levEdicion): string {
    return (string) ($levEdicion[$campo] ?? $porDefecto);
};
$levPrioridadDefecto = $levEdicion !== null ? $levValor('prioridad', 'neutra') : (string) ($levAjustes['prioridad_por_defecto'] ?? 'neutra');
$levOrigenDefecto = $levEdicion !== null ? $levValor('origen', 'mostrador') : (string) ($levAjustes['origen_por_defecto'] ?? 'mostrador');
$levEstadoDefecto = $levEdicion !== null ? $levValor('estado', 'nuevo') : 'nuevo';
$levTipoDefecto = $levEdicion !== null ? $levValor('veh_tipo', 'coche') : 'coche';
$levAsignadoDefecto = (int) ($levEdicion['asignado_user_id'] ?? 0);
?>
<?php
    $moduleHeroTitle = $levTitulo;
    $moduleHeroDescription = 'Bandeja previa a la recepción: registra al posible cliente y su vehículo, ponle plazo y prioridad, y pásalo a Clientes o al Taller.';
    $moduleHeroOnCanvas = true;
    $moduleHeroSectionClass = 'mb-6';
    $levSectionActive = $levVista;
    ob_start();
    include __DIR__ . '/partials/section_nav.php';
    ?>
        <a href="<?php echo s($levAdminUrl . '&open_create=1'); ?>"
           hx-get="<?php echo s($levRouteUrl . '&open_create=1'); ?>"
           hx-target="#main-content"
           hx-swap="innerHTML"
           hx-push-url="<?php echo s($levAdminUrl . '&open_create=1'); ?>"
           class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex">Nueva entrada</a>
    <?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6" data-core-select-engine="native">

    <?php if ($levOk || $levError !== ''): ?>
        <div data-action-feedback="1"
             data-feedback-type="<?php echo $levOk ? 'success' : 'error'; ?>"
             data-feedback-message="<?php echo s($levOk ? ($levMensaje !== '' ? $levMensaje : 'Hecho.') : $levError); ?>"
             hidden></div>
    <?php endif; ?>

    <?php if ($levFormulario): ?>
    <div id="lev-entrada-modal"
         data-core-pines-modal-root="1"
         data-core-pines-modal-variant="settings"
         data-core-pines-modal-size="wide"
         hidden
         aria-hidden="true"
         class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="lev-entrada-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <h3 id="lev-entrada-modal-title" class="text-xl font-display font-bold text-primary"><?php echo $levEdicion !== null ? 'Editar entrada' : 'Nueva entrada'; ?></h3>
                    <p class="mt-1 text-sm text-secondary">Posible cliente, vehículo, motivo, plazo y prioridad.</p>
                </div>
                <a href="<?php echo s($levAdminUrl); ?>"
                   data-core-pines-modal-close="1"
                   hx-get="<?php echo s($levRouteUrl); ?>"
                   hx-target="#main-content"
                   hx-swap="innerHTML"
                   hx-push-url="<?php echo s($levAdminUrl); ?>"
                   class="core-pines-modal__close"
                   aria-label="Cerrar">&times;</a>
            </header>
            <form method="post"
                  action="<?php echo s($levRouteUrl . '&action=' . $levAccion . $levContexto); ?>"
                  hx-post="<?php echo s($levRouteUrl . '&action=' . $levAccion . $levContexto); ?>"
                  hx-target="#main-content"
                  hx-swap="innerHTML"
                  hx-push-url="<?php echo s($levAdminUrl); ?>"
                  class="core-pines-modal__form">
                <div class="core-pines-modal__body space-y-6">
                    <?php if ($levEdicion !== null): ?>
                        <input type="hidden" name="id" value="<?php echo (int) $levEdicion['id']; ?>">
                    <?php endif; ?>

                    <fieldset class="grid gap-4 md:grid-cols-2">
                        <legend class="mb-2 text-xs font-semibold uppercase tracking-wide text-secondary md:col-span-2">Posible cliente</legend>
                        <div>
                            <label for="lev-cli-nombre" class="<?php echo s(ui_field_label_classes()); ?>">Nombre</label>
                            <input id="lev-cli-nombre" type="text" name="cli_nombre" required maxlength="120"
                                   value="<?php echo s($levValor('cli_nombre')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="lev-cli-apellidos" class="<?php echo s(ui_field_label_classes()); ?>">Apellidos</label>
                            <input id="lev-cli-apellidos" type="text" name="cli_apellidos" maxlength="120"
                                   value="<?php echo s($levValor('cli_apellidos')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="lev-cli-telefono" class="<?php echo s(ui_field_label_classes()); ?>">Teléfono</label>
                            <input id="lev-cli-telefono" type="tel" name="cli_telefono" required maxlength="40"
                                   value="<?php echo s($levValor('cli_telefono')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="lev-cli-email" class="<?php echo s(ui_field_label_classes()); ?>">Email</label>
                            <input id="lev-cli-email" type="email" name="cli_email" maxlength="160"
                                   value="<?php echo s($levValor('cli_email')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="lev-cli-nif" class="<?php echo s(ui_field_label_classes()); ?>">DNI / NIF</label>
                            <input id="lev-cli-nif" type="text" name="cli_nif" maxlength="40"
                                   value="<?php echo s($levValor('cli_nif')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="lev-cli-direccion" class="<?php echo s(ui_field_label_classes()); ?>">Dirección</label>
                            <input id="lev-cli-direccion" type="text" name="cli_direccion" maxlength="190"
                                   value="<?php echo s($levValor('cli_direccion')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                    </fieldset>

                    <fieldset class="grid gap-4 md:grid-cols-2">
                        <legend class="mb-2 text-xs font-semibold uppercase tracking-wide text-secondary md:col-span-2">Vehículo</legend>
                        <div>
                            <label for="lev-veh-tipo" class="<?php echo s(ui_field_label_classes()); ?>">Tipo</label>
                            <select id="lev-veh-tipo" name="veh_tipo" data-core-select data-core-select-search="false"
                                    class="<?php echo s(ui_field_classes('select')); ?>">
                                <?php foreach (lev_tipos_vehiculo() as $levClave => $levEtiqueta): ?>
                                    <option value="<?php echo s($levClave); ?>"<?php echo $levClave === $levTipoDefecto ? ' selected' : ''; ?>><?php echo s($levEtiqueta); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="lev-veh-matricula" class="<?php echo s(ui_field_label_classes()); ?>">Matrícula</label>
                            <input id="lev-veh-matricula" type="text" name="veh_matricula" maxlength="20"
                                   value="<?php echo s($levValor('veh_matricula')); ?>"
                                   aria-describedby="lev-veh-matricula-help"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                            <p id="lev-veh-matricula-help" class="<?php echo s(ui_field_help_classes()); ?>">Obligatoria salvo en bicis, patinetes u «otro».</p>
                        </div>
                        <div>
                            <label for="lev-veh-marca" class="<?php echo s(ui_field_label_classes()); ?>">Marca</label>
                            <input id="lev-veh-marca" type="text" name="veh_marca" maxlength="60"
                                   value="<?php echo s($levValor('veh_marca')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="lev-veh-modelo" class="<?php echo s(ui_field_label_classes()); ?>">Modelo</label>
                            <input id="lev-veh-modelo" type="text" name="veh_modelo" maxlength="60"
                                   value="<?php echo s($levValor('veh_modelo')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="lev-veh-anio" class="<?php echo s(ui_field_label_classes()); ?>">Año</label>
                            <input id="lev-veh-anio" type="number" name="veh_anio" min="1900" max="<?php echo (int) date('Y') + 1; ?>"
                                   value="<?php echo (int) $levValor('veh_anio') > 0 ? (int) $levValor('veh_anio') : ''; ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="lev-veh-km" class="<?php echo s(ui_field_label_classes()); ?>">Kilómetros</label>
                            <input id="lev-veh-km" type="number" name="veh_km" min="0" max="9999999"
                                   value="<?php echo (int) $levValor('veh_km') > 0 ? (int) $levValor('veh_km') : ''; ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="lev-veh-vin" class="<?php echo s(ui_field_label_classes()); ?>">Bastidor / VIN</label>
                            <input id="lev-veh-vin" type="text" name="veh_vin" maxlength="40"
                                   value="<?php echo s($levValor('veh_vin')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="lev-veh-color" class="<?php echo s(ui_field_label_classes()); ?>">Color</label>
                            <input id="lev-veh-color" type="text" name="veh_color" maxlength="40"
                                   value="<?php echo s($levValor('veh_color')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                    </fieldset>

                    <fieldset class="grid gap-4 md:grid-cols-2">
                        <legend class="mb-2 text-xs font-semibold uppercase tracking-wide text-secondary md:col-span-2">Motivo y seguimiento</legend>
                        <div class="md:col-span-2">
                            <label for="lev-motivo" class="<?php echo s(ui_field_label_classes()); ?>">Motivo / avería a revisar</label>
                            <textarea id="lev-motivo" name="motivo" rows="2" required
                                      class="<?php echo s(ui_field_classes('textarea')); ?>"><?php echo s($levValor('motivo')); ?></textarea>
                        </div>
                        <div>
                            <label for="lev-prioridad" class="<?php echo s(ui_field_label_classes()); ?>">Prioridad</label>
                            <select id="lev-prioridad" name="prioridad" data-core-select data-core-select-search="false"
                                    class="<?php echo s(ui_field_classes('select')); ?>">
                                <?php foreach (lev_prioridades() as $levClave => $levEtiqueta): ?>
                                    <option value="<?php echo s($levClave); ?>"<?php echo $levClave === $levPrioridadDefecto ? ' selected' : ''; ?>><?php echo s($levEtiqueta); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="lev-plazo" class="<?php echo s(ui_field_label_classes()); ?>">Plazo</label>
                            <input id="lev-plazo" type="date" name="plazo_fecha"
                                   value="<?php echo s(substr($levValor('plazo_fecha'), 0, 10)); ?>"
                                   aria-describedby="lev-plazo-help"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                            <p id="lev-plazo-help" class="<?php echo s(ui_field_help_classes()); ?>">Semáforo: verde con más de un día, rojo el día antes o vencido.</p>
                        </div>
                        <div>
                            <label for="lev-estado" class="<?php echo s(ui_field_label_classes()); ?>">Estado</label>
                            <select id="lev-estado" name="estado" data-core-select data-core-select-search="false"
                                    class="<?php echo s(ui_field_classes('select')); ?>">
                                <?php foreach (lev_estados() as $levClave => $levEtiqueta): ?>
                                    <option value="<?php echo s($levClave); ?>"<?php echo $levClave === $levEstadoDefecto ? ' selected' : ''; ?>><?php echo s($levEtiqueta); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="lev-origen" class="<?php echo s(ui_field_label_classes()); ?>">Origen del contacto</label>
                            <select id="lev-origen" name="origen" data-core-select data-core-select-search="false"
                                    class="<?php echo s(ui_field_classes('select')); ?>">
                                <?php foreach (lev_origenes() as $levClave => $levEtiqueta): ?>
                                    <option value="<?php echo s($levClave); ?>"<?php echo $levClave === $levOrigenDefecto ? ' selected' : ''; ?>><?php echo s($levEtiqueta); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($levUsuarios !== []): ?>
                        <div>
                            <label for="lev-asignado" class="<?php echo s(ui_field_label_classes()); ?>">Asignado a</label>
                            <select id="lev-asignado" name="asignado_user_id" data-core-select
                                    class="<?php echo s(ui_field_classes('select')); ?>">
                                <option value="0">Sin asignar</option>
                                <?php foreach ($levUsuarios as $levUid => $levUnombre): ?>
                                    <option value="<?php echo (int) $levUid; ?>"<?php echo (int) $levUid === $levAsignadoDefecto ? ' selected' : ''; ?>><?php echo s($levUnombre); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div>
                            <label for="lev-cita" class="<?php echo s(ui_field_label_classes()); ?>">Cita (opcional)</label>
                            <input id="lev-cita" type="datetime-local" name="cita_fecha"
                                   value="<?php echo s(str_replace(' ', 'T', substr($levValor('cita_fecha'), 0, 16))); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="lev-presupuesto" class="<?php echo s(ui_field_label_classes()); ?>">Presupuesto estimado (€)</label>
                            <input id="lev-presupuesto" type="number" name="presupuesto_estimado" min="0" max="9999999" step="0.01"
                                   value="<?php echo $levValor('presupuesto_estimado') !== '' ? s($levValor('presupuesto_estimado')) : ''; ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div class="md:col-span-2">
                            <label for="lev-notas" class="<?php echo s(ui_field_label_classes()); ?>">Notas internas</label>
                            <textarea id="lev-notas" name="notas" rows="3"
                                      class="<?php echo s(ui_field_classes('textarea')); ?>"><?php echo s($levValor('notas')); ?></textarea>
                        </div>
                    </fieldset>
                </div>
                <div class="core-pines-modal__footer">
                    <a href="<?php echo s($levAdminUrl); ?>"
                       data-core-pines-modal-close="1"
                       hx-get="<?php echo s($levRouteUrl); ?>"
                       hx-target="#main-content"
                       hx-swap="innerHTML"
                       hx-push-url="<?php echo s($levAdminUrl); ?>"
                       class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">Cancelar</a>
                    <button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?> core-pines-modal__primary-action inline-flex"><?php echo $levEdicion !== null ? 'Guardar cambios' : 'Añadir a la lista'; ?></button>
                </div>
            </form>
        </section>
        </div>
    </div>
    <?php endif; ?>

    <?php
    /* Controles de filtro: CoreList es dueño del panel; el módulo entrega solo los controles. */
    ob_start(); ?>
        <div>
            <label for="lev-filtro-tipo" class="<?php echo s(ui_field_label_classes('sm')); ?>">Tipo</label>
            <select id="lev-filtro-tipo" name="tipo" data-core-select data-core-select-search="false"
                    class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                <option value="">Todos</option>
                <?php foreach (lev_tipos_vehiculo() as $levClave => $levEtiqueta): ?>
                    <option value="<?php echo s($levClave); ?>"<?php echo $levClave === $levTipo ? ' selected' : ''; ?>><?php echo s($levEtiqueta); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="lev-filtro-prioridad" class="<?php echo s(ui_field_label_classes('sm')); ?>">Prioridad</label>
            <select id="lev-filtro-prioridad" name="prioridad" data-core-select data-core-select-search="false"
                    class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                <option value="">Todas</option>
                <?php foreach (lev_prioridades() as $levClave => $levEtiqueta): ?>
                    <option value="<?php echo s($levClave); ?>"<?php echo $levClave === $levPrioridad ? ' selected' : ''; ?>><?php echo s($levEtiqueta); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="lev-filtro-estado" class="<?php echo s(ui_field_label_classes('sm')); ?>">Estado</label>
            <select id="lev-filtro-estado" name="estado" data-core-select data-core-select-search="false"
                    class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                <option value="">Todos</option>
                <?php foreach (lev_estados() as $levClave => $levEtiqueta): ?>
                    <option value="<?php echo s($levClave); ?>"<?php echo $levClave === $levEstado ? ' selected' : ''; ?>><?php echo s($levEtiqueta); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>

    <?php
    $coreListDefinition = new ListDefinition(
        'lev-entradas',
        $levTitulo,
        [
            ListColumn::meta('cliente', 'Posible cliente', 'cli_label', 'cli_telefono'),
            ListColumn::meta('vehiculo', 'Vehículo', 'veh_ident', 'veh_desc'),
            new ListColumn(
                'tipo',
                'Tipo',
                static fn (array $fila): string => ui_render_badge(
                    (string) ($fila['tipo_label'] ?? ''),
                    'info'
                ),
                false
            ),
            new ListColumn(
                'prioridad',
                'Prioridad',
                static fn (array $fila): string => ui_render_badge(
                    (string) ($fila['prioridad_label'] ?? ''),
                    (string) ($fila['prioridad_tono'] ?? 'neutral')
                )
            ),
            new ListColumn(
                'plazo',
                'Plazo',
                static fn (array $fila): string => ui_render_badge(
                    (string) ($fila['plazo_label'] ?? ''),
                    (string) ($fila['plazo_tono'] ?? 'neutral')
                )
            ),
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
            new ListFilter('tipo', 'Tipo', 'select', lev_tipos_vehiculo()),
            new ListFilter('prioridad', 'Prioridad', 'select', lev_prioridades()),
            new ListFilter('estado', 'Estado', 'select', lev_estados()),
        ],
        rowActions: [
            new ListAction(
                'open',
                'Abrir',
                attributes: static function (array $fila): array {
                    $id = (int) ($fila['id'] ?? 0);
                    $destino = 'admin.php?view=lev_ficha&id=' . $id;

                    return [
                        'href' => $destino,
                        'hx-get' => 'router.php?view=lev_ficha&id=' . $id,
                        'hx-target' => '#main-content',
                        'hx-swap' => 'innerHTML',
                        'hx-push-url' => $destino,
                    ];
                }
            ),
            new ListAction(
                'edit',
                'Editar',
                attributes: static function (array $fila) use ($levAdminUrl, $levRouteUrl): array {
                    $id = (int) ($fila['id'] ?? 0);
                    $destino = $levAdminUrl . '&open_edit=' . $id;

                    return [
                        'href' => $destino,
                        'hx-get' => $levRouteUrl . '&open_edit=' . $id,
                        'hx-target' => '#main-content',
                        'hx-swap' => 'innerHTML',
                        'hx-push-url' => $destino,
                    ];
                }
            ),
        ],
        search: ListSearch::server('q', 'Buscar por cliente, teléfono, matrícula o modelo', ['cli_nombre', 'cli_telefono', 'veh_matricula', 'veh_modelo']),
        sort: new ListSort(lev_orden_opciones(), 'prioridad_desc', 'sort'),
        pagination: ListPagination::paged(lev_tamanos_pagina(), lev_tamanos_pagina()[0], 'page', 'per_page'),
        navigation: new ListNavigation($levRouteUrl, $levAdminUrl),
        surface: new ListSurface('lev-entradas', 'lista_espera_vehiculos:entradas:v1', contractVersion: 'v2')
    );
    $coreListState = new ListState(
        search: $levBusqueda,
        filters: ['tipo' => $levTipo, 'prioridad' => $levPrioridad, 'estado' => $levEstado],
        sort: $levOrden,
        page: $levPagina,
        perPage: $levPorPagina
    );
    $coreListResult = new ListResult(
        $levListado['rows'],
        (int) $levListado['total'],
        'No hay entradas en la lista de espera que coincidan con la vista actual.'
    );
    $coreListRowsMode = 'columns';
    include __DIR__ . '/../../../views/partials/core_list_complete.php';
    ?>
</div>
<?php
/*
 * JAVASCRIPT DE FRAGMENTO: acotado a su raíz, seguro de reejecutar tras un swap
 * de HTMX y sin llamadas a primitivas PHP sin imprimir (matarían el bloque con
 * un ReferenceError).
 */
?>
<script data-fragment-script="lev-entrada-modal">(function(){var root=document.getElementById('lev-entrada-modal');if(!root||!window.CorePines)return;window.CorePines.mountModals(root.parentNode||document);window.CorePines.openModal(root,{initialFocus:'[name="cli_nombre"]'});}());</script>
