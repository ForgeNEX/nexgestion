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

require_once __DIR__ . '/../lib/lista_espera.php';

$gtlevResultado = is_array($module_action_result ?? null) ? $module_action_result : [];
$gtlevOk = ($gtlevResultado['ok'] ?? null) === true;
$gtlevError = (string) ($gtlevResultado['error'] ?? '');
$gtlevMensaje = (string) ($gtlevResultado['message'] ?? '');

/*
 * Acciones lanzadas desde la ficha (pasar a cliente, descartar…): están declaradas
 * bajo esta vista, pero el usuario debe seguir en la ficha, con sus botones en el
 * mismo sitio y el aviso del resultado. `volver=ficha&id=N` delega en ella.
 */
if ((string) ($_GET['volver'] ?? '') === 'ficha' && (int) ($_GET['id'] ?? 0) > 0) {
    include __DIR__ . '/gtlev_ficha.php';

    return;
}

$gtlevVista = 'gtlev_lista';
$gtlevAdminUrl = 'admin.php?view=' . $gtlevVista;
$gtlevRouteUrl = 'router.php?view=' . $gtlevVista;

$gtlevAjustes = gtlev_leer_ajustes($pdo);
$gtlevTitulo = (string) ($gtlevAjustes['titulo_listado'] ?? 'Lista de espera de vehículos');

/* Saneado de la petición (CoreList v2 valida y lanza si el estado no encaja). */
$gtlevBusqueda = trim((string) ($_GET['q'] ?? ''));
$gtlevTipo = trim((string) ($_GET['tipo'] ?? ''));
if (!array_key_exists($gtlevTipo, gtlev_tipos_vehiculo())) {
    $gtlevTipo = '';
}
$gtlevPrioridad = trim((string) ($_GET['prioridad'] ?? ''));
if (!array_key_exists($gtlevPrioridad, gtlev_prioridades())) {
    $gtlevPrioridad = '';
}
$gtlevEstado = trim((string) ($_GET['estado'] ?? ''));
if (!array_key_exists($gtlevEstado, gtlev_estados())) {
    $gtlevEstado = '';
}
$gtlevOrden = trim((string) ($_GET['sort'] ?? 'prioridad_desc'));
if (!array_key_exists($gtlevOrden, gtlev_ordenes())) {
    $gtlevOrden = 'prioridad_desc';
}
$gtlevPagina = max(1, (int) ($_GET['page'] ?? 1));
$gtlevPorPagina = gtlev_tamano_pagina('per_page');

// Entradas ya convertidas en orden de trabajo (y recepciones abandonadas): su estado se pone al día antes de filtrar y contar.
gtlev_sincronizar_ordenes($pdo);
$gtlevListado = gtlev_listar_entradas(
    $pdo,
    $gtlevBusqueda,
    $gtlevTipo,
    $gtlevPrioridad,
    $gtlevEstado,
    $gtlevOrden,
    $gtlevPagina,
    $gtlevPorPagina
);
$gtlevPagina = (int) $gtlevListado['page'];

$gtlevEdicion = gtlev_obtener_entrada($pdo, (int) ($_GET['open_edit'] ?? 0));
$gtlevAlta = trim((string) ($_GET['open_create'] ?? '')) === '1';
// Tras un alta/edición correcta el formulario se cierra: dejarlo abierto reenvía.
$gtlevFormulario = !$gtlevOk && ($gtlevAlta || $gtlevEdicion !== null);
$gtlevAccion = $gtlevEdicion !== null ? 'entrada_actualizar' : 'entrada_crear';
$gtlevContexto = $gtlevEdicion !== null
    ? '&open_edit=' . (int) $gtlevEdicion['id']
    : '&open_create=1';

$gtlevUsuarios = gtlev_listar_usuarios($pdo);

$gtlevValor = static function (string $campo, string $porDefecto = '') use ($gtlevEdicion): string {
    return (string) ($gtlevEdicion[$campo] ?? $porDefecto);
};
$gtlevPrioridadDefecto = $gtlevEdicion !== null ? $gtlevValor('prioridad', 'neutra') : (string) ($gtlevAjustes['prioridad_por_defecto'] ?? 'neutra');
$gtlevOrigenDefecto = $gtlevEdicion !== null ? $gtlevValor('origen', 'mostrador') : (string) ($gtlevAjustes['origen_por_defecto'] ?? 'mostrador');
$gtlevEstadoDefecto = $gtlevEdicion !== null ? $gtlevValor('estado', 'nuevo') : 'nuevo';
$gtlevTipoDefecto = $gtlevEdicion !== null ? $gtlevValor('veh_tipo', 'coche') : 'coche';
$gtlevAsignadoDefecto = (int) ($gtlevEdicion['asignado_user_id'] ?? 0);
?>
<?php
    $moduleHeroTitle = $gtlevTitulo;
    $moduleHeroDescription = 'Bandeja previa a la recepción: registra al posible cliente y su vehículo, ponle plazo y prioridad, y pásalo a Clientes o al Taller.';
    $moduleHeroOnCanvas = true;
    $moduleHeroSectionClass = 'mb-6';
    $gtlevSectionActive = $gtlevVista;
    ob_start();
    include __DIR__ . '/partials/gtlev_section_nav.php';
    ?>
        <a href="<?php echo s($gtlevAdminUrl . '&open_create=1'); ?>"
           hx-get="<?php echo s($gtlevRouteUrl . '&open_create=1'); ?>"
           hx-target="#main-content"
           hx-swap="innerHTML"
           hx-push-url="<?php echo s($gtlevAdminUrl . '&open_create=1'); ?>"
           id="gtlev-nueva-entrada" data-testid="gtlev-nueva-entrada" data-guia="levlista-nueva"
           class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex">Nueva entrada</a>
    <?php
    $moduleHeroActionsHtml = trim((string) ob_get_clean());
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtlev_lista'); include __DIR__ . '/../../../views/partials/module_hero.php';
?>
<div class="space-y-6" data-core-select-engine="native">

    <?php if ($gtlevOk || $gtlevError !== ''): ?>
        <div data-action-feedback="1"
             data-feedback-type="<?php echo $gtlevOk ? 'success' : 'error'; ?>"
             data-feedback-message="<?php echo s($gtlevOk ? ($gtlevMensaje !== '' ? $gtlevMensaje : 'Hecho.') : $gtlevError); ?>"
             hidden></div>
    <?php endif; ?>

    <?php if ($gtlevFormulario): ?>
    <div id="gtlev-entrada-modal"
         data-core-pines-modal-root="1"
         data-core-pines-modal-variant="settings"
         data-core-pines-modal-size="wide"
         hidden
         aria-hidden="true"
         class="core-pines-modal core-pines-modal--settings core-pines-modal--wide">
        <div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div>
        <div class="core-pines-modal__viewport">
        <section role="dialog" aria-modal="true" aria-labelledby="gtlev-entrada-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
            <header class="core-pines-modal__header">
                <div>
                    <h3 id="gtlev-entrada-modal-title" class="text-xl font-display font-bold text-primary"><?php echo $gtlevEdicion !== null ? 'Editar entrada' : 'Nueva entrada'; ?></h3>
                    <p class="mt-1 text-sm text-secondary">Posible cliente, vehículo, motivo, plazo y prioridad.</p>
                </div>
                <a href="<?php echo s($gtlevAdminUrl); ?>"
                   data-core-pines-modal-close="1"
                   hx-get="<?php echo s($gtlevRouteUrl); ?>"
                   hx-target="#main-content"
                   hx-swap="innerHTML"
                   hx-push-url="<?php echo s($gtlevAdminUrl); ?>"
                   class="core-pines-modal__close"
                   aria-label="Cerrar">&times;</a>
            </header>
            <form method="post"
                  action="<?php echo s($gtlevRouteUrl . '&action=' . $gtlevAccion . $gtlevContexto); ?>"
                  hx-post="<?php echo s($gtlevRouteUrl . '&action=' . $gtlevAccion . $gtlevContexto); ?>"
                  hx-target="#main-content"
                  hx-swap="innerHTML"
                  hx-push-url="<?php echo s($gtlevAdminUrl); ?>"
                  hx-disabled-elt="find button[type=submit]"
                  data-gtlev-form="entrada"
                  id="gtlev-entrada-form" data-testid="gtlev-entrada-form"
                  class="core-pines-modal__form">
                <div class="core-pines-modal__body space-y-6">
                    <?php if ($gtlevEdicion !== null): ?>
                        <input type="hidden" name="id" value="<?php echo (int) $gtlevEdicion['id']; ?>">
                    <?php endif; ?>

                    <fieldset class="grid gap-4 md:grid-cols-2">
                        <legend class="mb-2 text-xs font-semibold uppercase tracking-wide text-secondary md:col-span-2" data-guia="levlista-form-cliente">Posible cliente</legend>
                        <div>
                            <label for="gtlev-cli-nombre" class="<?php echo s(ui_field_label_classes()); ?>">Nombre</label>
                            <input id="gtlev-cli-nombre" type="text" name="cli_nombre" required maxlength="120"
                                   value="<?php echo s($gtlevValor('cli_nombre')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="gtlev-cli-apellidos" class="<?php echo s(ui_field_label_classes()); ?>">Apellidos</label>
                            <input id="gtlev-cli-apellidos" type="text" name="cli_apellidos" maxlength="120"
                                   value="<?php echo s($gtlevValor('cli_apellidos')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="gtlev-cli-telefono" class="<?php echo s(ui_field_label_classes()); ?>">Teléfono</label>
                            <input id="gtlev-cli-telefono" type="tel" name="cli_telefono" required maxlength="40"
                                   value="<?php echo s($gtlevValor('cli_telefono')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="gtlev-cli-email" class="<?php echo s(ui_field_label_classes()); ?>">Email</label>
                            <input id="gtlev-cli-email" type="email" name="cli_email" maxlength="160"
                                   value="<?php echo s($gtlevValor('cli_email')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="gtlev-cli-nif" class="<?php echo s(ui_field_label_classes()); ?>">DNI / NIF</label>
                            <input id="gtlev-cli-nif" type="text" name="cli_nif" maxlength="40"
                                   value="<?php echo s($gtlevValor('cli_nif')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="gtlev-cli-direccion" class="<?php echo s(ui_field_label_classes()); ?>">Dirección</label>
                            <input id="gtlev-cli-direccion" type="text" name="cli_direccion" maxlength="190"
                                   value="<?php echo s($gtlevValor('cli_direccion')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                    </fieldset>

                    <fieldset class="grid gap-4 md:grid-cols-2">
                        <legend class="mb-2 text-xs font-semibold uppercase tracking-wide text-secondary md:col-span-2" data-guia="levlista-form-vehiculo">Vehículo</legend>
                        <div>
                            <label for="gtlev-veh-tipo" class="<?php echo s(ui_field_label_classes()); ?>">Tipo</label>
                            <select id="gtlev-veh-tipo" name="veh_tipo" data-core-select data-core-select-search="false"
                                    class="<?php echo s(ui_field_classes('select')); ?>">
                                <?php foreach (gtlev_tipos_vehiculo() as $gtlevClave => $gtlevEtiqueta): ?>
                                    <option value="<?php echo s($gtlevClave); ?>"<?php echo $gtlevClave === $gtlevTipoDefecto ? ' selected' : ''; ?>><?php echo s($gtlevEtiqueta); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="gtlev-veh-matricula" class="<?php echo s(ui_field_label_classes()); ?>">Matrícula</label>
                            <input id="gtlev-veh-matricula" type="text" name="veh_matricula" maxlength="20"
                                   value="<?php echo s($gtlevValor('veh_matricula')); ?>"
                                   aria-describedby="gtlev-veh-matricula-help"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                            <p id="gtlev-veh-matricula-help" class="<?php echo s(ui_field_help_classes()); ?>">Obligatoria salvo en bicis, patinetes u «otro».</p>
                        </div>
                        <div>
                            <label for="gtlev-veh-marca" class="<?php echo s(ui_field_label_classes()); ?>">Marca</label>
                            <input id="gtlev-veh-marca" type="text" name="veh_marca" maxlength="60"
                                   value="<?php echo s($gtlevValor('veh_marca')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="gtlev-veh-modelo" class="<?php echo s(ui_field_label_classes()); ?>">Modelo</label>
                            <input id="gtlev-veh-modelo" type="text" name="veh_modelo" maxlength="60"
                                   value="<?php echo s($gtlevValor('veh_modelo')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="gtlev-veh-anio" class="<?php echo s(ui_field_label_classes()); ?>">Año</label>
                            <input id="gtlev-veh-anio" type="number" name="veh_anio" min="1900" max="<?php echo (int) date('Y') + 1; ?>"
                                   value="<?php echo (int) $gtlevValor('veh_anio') > 0 ? (int) $gtlevValor('veh_anio') : ''; ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="gtlev-veh-km" class="<?php echo s(ui_field_label_classes()); ?>">Kilómetros</label>
                            <input id="gtlev-veh-km" type="number" name="veh_km" min="0" max="9999999"
                                   value="<?php echo (int) $gtlevValor('veh_km') > 0 ? (int) $gtlevValor('veh_km') : ''; ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="gtlev-veh-vin" class="<?php echo s(ui_field_label_classes()); ?>">Bastidor / VIN</label>
                            <input id="gtlev-veh-vin" type="text" name="veh_vin" maxlength="40"
                                   value="<?php echo s($gtlevValor('veh_vin')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="gtlev-veh-color" class="<?php echo s(ui_field_label_classes()); ?>">Color</label>
                            <input id="gtlev-veh-color" type="text" name="veh_color" maxlength="40"
                                   value="<?php echo s($gtlevValor('veh_color')); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                    </fieldset>

                    <fieldset class="grid gap-4 md:grid-cols-2">
                        <legend class="mb-2 text-xs font-semibold uppercase tracking-wide text-secondary md:col-span-2" data-guia="levlista-form-seguimiento">Motivo y seguimiento</legend>
                        <div class="md:col-span-2">
                            <label for="gtlev-motivo" class="<?php echo s(ui_field_label_classes()); ?>">Motivo / avería a revisar</label>
                            <textarea id="gtlev-motivo" name="motivo" rows="2" required
                                      class="<?php echo s(ui_field_classes('textarea')); ?>"><?php echo s($gtlevValor('motivo')); ?></textarea>
                        </div>
                        <div>
                            <label for="gtlev-prioridad" class="<?php echo s(ui_field_label_classes()); ?>">Prioridad</label>
                            <select id="gtlev-prioridad" name="prioridad" data-core-select data-core-select-search="false"
                                    class="<?php echo s(ui_field_classes('select')); ?>">
                                <?php foreach (gtlev_prioridades() as $gtlevClave => $gtlevEtiqueta): ?>
                                    <option value="<?php echo s($gtlevClave); ?>"<?php echo $gtlevClave === $gtlevPrioridadDefecto ? ' selected' : ''; ?>><?php echo s($gtlevEtiqueta); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="gtlev-plazo" class="<?php echo s(ui_field_label_classes()); ?>">Plazo</label>
                            <input id="gtlev-plazo" type="date" name="plazo_fecha"
                                   value="<?php echo s($gtlevEdicion !== null ? substr($gtlevValor('plazo_fecha'), 0, 10) : ((int) ($gtlevAjustes['plazo_dias_defecto'] ?? 0) > 0 ? date('Y-m-d', strtotime('+' . (int) $gtlevAjustes['plazo_dias_defecto'] . ' days')) : '')); ?>"
                                   aria-describedby="gtlev-plazo-help"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                            <p id="gtlev-plazo-help" class="<?php echo s(ui_field_help_classes()); ?>">Semáforo: verde con más de un día, rojo el día antes o vencido.</p>
                        </div>
                        <div>
                            <label for="gtlev-estado" class="<?php echo s(ui_field_label_classes()); ?>">Estado</label>
                            <select id="gtlev-estado" name="estado" data-core-select data-core-select-search="false"
                                    class="<?php echo s(ui_field_classes('select')); ?>">
                                <?php foreach (gtlev_estados() as $gtlevClave => $gtlevEtiqueta): if (in_array($gtlevClave, ['en_recepcion', 'en_taller'], true) && $gtlevEstadoDefecto !== $gtlevClave) { continue; } /* los ponen «Enviar a Taller» y el registro de la recepción, no se eligen a mano */ ?>
                                    <option value="<?php echo s($gtlevClave); ?>"<?php echo $gtlevClave === $gtlevEstadoDefecto ? ' selected' : ''; ?>><?php echo s($gtlevEtiqueta); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div>
                            <label for="gtlev-origen" class="<?php echo s(ui_field_label_classes()); ?>">Origen del contacto</label>
                            <select id="gtlev-origen" name="origen" data-core-select data-core-select-search="false"
                                    class="<?php echo s(ui_field_classes('select')); ?>">
                                <?php foreach (gtlev_origenes() as $gtlevClave => $gtlevEtiqueta): ?>
                                    <option value="<?php echo s($gtlevClave); ?>"<?php echo $gtlevClave === $gtlevOrigenDefecto ? ' selected' : ''; ?>><?php echo s($gtlevEtiqueta); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($gtlevUsuarios !== []): ?>
                        <div>
                            <label for="gtlev-asignado" class="<?php echo s(ui_field_label_classes()); ?>">Asignado a</label>
                            <select id="gtlev-asignado" name="asignado_user_id" data-core-select
                                    class="<?php echo s(ui_field_classes('select')); ?>">
                                <option value="0">Sin asignar</option>
                                <?php foreach ($gtlevUsuarios as $gtlevUid => $gtlevUnombre): ?>
                                    <option value="<?php echo (int) $gtlevUid; ?>"<?php echo (int) $gtlevUid === $gtlevAsignadoDefecto ? ' selected' : ''; ?>><?php echo s($gtlevUnombre); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div>
                            <label for="gtlev-cita" class="<?php echo s(ui_field_label_classes()); ?>">Cita (opcional)</label>
                            <input id="gtlev-cita" type="datetime-local" name="cita_fecha"
                                   value="<?php echo s(str_replace(' ', 'T', substr($gtlevValor('cita_fecha'), 0, 16))); ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div>
                            <label for="gtlev-presupuesto" class="<?php echo s(ui_field_label_classes()); ?>">Presupuesto estimado (€)</label>
                            <input id="gtlev-presupuesto" type="number" name="presupuesto_estimado" min="0" max="9999999" step="0.01"
                                   value="<?php echo $gtlevValor('presupuesto_estimado') !== '' ? s($gtlevValor('presupuesto_estimado')) : ''; ?>"
                                   class="<?php echo s(ui_field_classes('text')); ?>">
                        </div>
                        <div class="md:col-span-2">
                            <label class="inline-flex items-center gap-2 text-sm text-primary">
                                <input type="checkbox" id="gtlev-sustitucion" name="necesita_sustitucion" value="1"<?php echo $gtlevValor('necesita_sustitucion') === '1' ? ' checked' : ''; ?>>
                                Necesita coche de sustitución
                            </label>
                        </div>
                        <div class="md:col-span-2">
                            <label for="gtlev-notas" class="<?php echo s(ui_field_label_classes()); ?>">Notas internas</label>
                            <textarea id="gtlev-notas" name="notas" rows="3"
                                      class="<?php echo s(ui_field_classes('textarea')); ?>"><?php echo s($gtlevValor('notas')); ?></textarea>
                        </div>
                    </fieldset>
                </div>
                <div class="core-pines-modal__footer">
                    <a href="<?php echo s($gtlevAdminUrl); ?>"
                       data-core-pines-modal-close="1"
                       hx-get="<?php echo s($gtlevRouteUrl); ?>"
                       hx-target="#main-content"
                       hx-swap="innerHTML"
                       hx-push-url="<?php echo s($gtlevAdminUrl); ?>"
                       class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">Cancelar</a>
                    <button type="submit" id="gtlev-entrada-guardar" data-testid="gtlev-entrada-guardar" data-guia="levlista-guardar" data-gtlev-busy="Guardando…" class="<?php echo s(ui_button_classes('primary', 'md')); ?> core-pines-modal__primary-action inline-flex"><?php echo $gtlevEdicion !== null ? 'Guardar cambios' : 'Añadir a la lista'; ?></button>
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
            <label for="gtlev-filtro-tipo" class="<?php echo s(ui_field_label_classes('sm')); ?>">Tipo</label>
            <select id="gtlev-filtro-tipo" data-guia="levlista-filtros" name="tipo" data-core-select data-core-select-search="false"
                    class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                <option value="">Todos</option>
                <?php foreach (gtlev_tipos_vehiculo() as $gtlevClave => $gtlevEtiqueta): ?>
                    <option value="<?php echo s($gtlevClave); ?>"<?php echo $gtlevClave === $gtlevTipo ? ' selected' : ''; ?>><?php echo s($gtlevEtiqueta); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="gtlev-filtro-prioridad" class="<?php echo s(ui_field_label_classes('sm')); ?>">Prioridad</label>
            <select id="gtlev-filtro-prioridad" name="prioridad" data-core-select data-core-select-search="false"
                    class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                <option value="">Todas</option>
                <?php foreach (gtlev_prioridades() as $gtlevClave => $gtlevEtiqueta): ?>
                    <option value="<?php echo s($gtlevClave); ?>"<?php echo $gtlevClave === $gtlevPrioridad ? ' selected' : ''; ?>><?php echo s($gtlevEtiqueta); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="gtlev-filtro-estado" class="<?php echo s(ui_field_label_classes('sm')); ?>">Estado</label>
            <select id="gtlev-filtro-estado" name="estado" data-core-select data-core-select-search="false"
                    class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                <option value="">Todos</option>
                <?php foreach (gtlev_estados() as $gtlevClave => $gtlevEtiqueta): ?>
                    <option value="<?php echo s($gtlevClave); ?>"<?php echo $gtlevClave === $gtlevEstado ? ' selected' : ''; ?>><?php echo s($gtlevEtiqueta); ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    <?php $coreListFilterControlsHtml = trim((string) ob_get_clean()); ?>

    <?php
    $coreListDefinition = new ListDefinition(
        'gtlev-entradas',
        $gtlevTitulo,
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
            new ListFilter('tipo', 'Tipo', 'select', gtlev_tipos_vehiculo()),
            new ListFilter('prioridad', 'Prioridad', 'select', gtlev_prioridades()),
            new ListFilter('estado', 'Estado', 'select', gtlev_estados()),
        ],
        rowActions: [
            new ListAction(
                'open',
                'Abrir',
                attributes: static function (array $fila): array {
                    $id = (int) ($fila['id'] ?? 0);
                    $destino = 'admin.php?view=gtlev_ficha&id=' . $id;

                    return [
                        'href' => $destino,
                        'hx-get' => 'router.php?view=gtlev_ficha&id=' . $id,
                        'hx-target' => '#main-content',
                        'hx-swap' => 'innerHTML',
                        'hx-push-url' => $destino,
                    ];
                }
            ),
            new ListAction(
                'edit',
                'Editar',
                attributes: static function (array $fila) use ($gtlevAdminUrl, $gtlevRouteUrl): array {
                    $id = (int) ($fila['id'] ?? 0);
                    $destino = $gtlevAdminUrl . '&open_edit=' . $id;

                    return [
                        'href' => $destino,
                        'hx-get' => $gtlevRouteUrl . '&open_edit=' . $id,
                        'hx-target' => '#main-content',
                        'hx-swap' => 'innerHTML',
                        'hx-push-url' => $destino,
                    ];
                }
            ),
        ],
        search: ListSearch::server('q', 'Buscar por cliente, teléfono, matrícula o modelo', ['cli_nombre', 'cli_telefono', 'veh_matricula', 'veh_modelo']),
        sort: new ListSort(gtlev_orden_opciones(), 'prioridad_desc', 'sort'),
        pagination: ListPagination::paged(gtlev_tamanos_pagina(), gtlev_tamanos_pagina()[0], 'page', 'per_page'),
        navigation: new ListNavigation($gtlevRouteUrl, $gtlevAdminUrl),
        surface: new ListSurface('gtlev-entradas', 'gestion_taller:entradas:v1', contractVersion: 'v2')
    );
    $coreListState = new ListState(
        search: $gtlevBusqueda,
        filters: ['tipo' => $gtlevTipo, 'prioridad' => $gtlevPrioridad, 'estado' => $gtlevEstado],
        sort: $gtlevOrden,
        page: $gtlevPagina,
        perPage: $gtlevPorPagina
    );
    $coreListResult = new ListResult(
        $gtlevListado['rows'],
        (int) $gtlevListado['total'],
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
<?php include __DIR__ . '/partials/gtlev_acciones_js.php'; ?>
<script data-fragment-script="gtlev-entrada-modal">(function(){var root=document.getElementById('gtlev-entrada-modal');if(!root||!window.CorePines)return;window.CorePines.mountModals(root.parentNode||document);window.CorePines.openModal(root,{initialFocus:'[name="cli_nombre"]'});}());</script>
