<?php
declare(strict_types=1);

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
$resultado = is_array($module_action_result ?? null) ? $module_action_result : [];
$ok = ($resultado['ok'] ?? null) === true;
$error = (string) ($resultado['error'] ?? '');
$message = (string) ($resultado['message'] ?? '');
$viewId = 'mantenimientos';
$adminUrl = 'admin.php?view=' . $viewId;
$routeUrl = 'router.php?view=' . $viewId;
$search = trim((string) ($_GET['q'] ?? ''));
$estado = trim((string) ($_GET['estado'] ?? ''));
if (!array_key_exists($estado, cm_estados())) { $estado = ''; }
$sort = trim((string) ($_GET['sort'] ?? 'fecha_desc'));
if (!array_key_exists($sort, cm_ordenes())) { $sort = 'fecha_desc'; }
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = cm_tamano_pagina('per_page');
$listing = ['rows' => [], 'total' => 0, 'page' => $page];
$runtimeError = '';
$editing = null;
try {
    $listing = cm_listar_mantenimientos($pdo, $search, $estado, $sort, $page, $perPage);
    $page = (int) $listing['page'];
    $editing = cm_obtener_mantenimiento($pdo, (int) ($_GET['open_edit'] ?? 0));
} catch (Throwable) {
    $runtimeError = 'No se pudo cargar el módulo. Comprueba que la instalación de la tabla cm_mantenimientos haya finalizado correctamente.';
}
if ($runtimeError !== '' && $error === '') {
    $error = $runtimeError;
}
$formOpen = !$ok && $runtimeError === '' && ($editing !== null || trim((string) ($_GET['open_create'] ?? '')) === '1');
$action = $editing !== null ? 'update_mantenimiento' : 'create_mantenimiento';
$context = $editing !== null ? '&open_edit=' . (int) $editing['id'] : '&open_create=1';
$value = static fn (string $key, string $default = ''): string => (string) ($editing[$key] ?? $default);
$h = static fn (mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<?php
$moduleHeroTitle = 'Control de mantenimientos';
$moduleHeroDescription = 'Gestiona revisiones, reparaciones y costes de equipos.';
$moduleHeroOnCanvas = true;
$moduleHeroSectionClass = 'mb-6';
ob_start(); ?>
<a href="<?php echo s($adminUrl . '&open_create=1'); ?>" hx-get="<?php echo s($routeUrl . '&open_create=1'); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($adminUrl . '&open_create=1'); ?>" class="<?php echo s(ui_button_classes('primary', 'md')); ?> inline-flex">Nuevo mantenimiento</a>
<?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); include __DIR__ . '/../../../views/partials/module_hero.php'; ?>
<div class="space-y-6" data-core-select-engine="native">
<?php if ($ok || $error !== ''): ?><div data-action-feedback="1" data-feedback-type="<?php echo $ok ? 'success' : 'error'; ?>" data-feedback-message="<?php echo s($ok ? ($message !== '' ? $message : 'Mantenimiento guardado.') : $error); ?>" hidden></div><?php endif; ?>
<?php if ($formOpen): ?>
<div id="cm-mantenimiento-modal" data-core-pines-modal-root="1" data-core-pines-modal-variant="settings" data-core-pines-modal-size="wide" hidden aria-hidden="true" class="core-pines-modal core-pines-modal--settings core-pines-modal--wide"><div data-core-pines-modal-backdrop="1" class="core-pines-modal__backdrop"></div><div class="core-pines-modal__viewport"><section role="dialog" aria-modal="true" aria-labelledby="cm-mantenimiento-modal-title" tabindex="-1" data-core-pines-modal-dialog="1" class="core-pines-modal__dialog">
<header class="core-pines-modal__header"><div><h3 id="cm-mantenimiento-modal-title" class="text-xl font-display font-bold text-primary"><?php echo $editing !== null ? 'Editar mantenimiento' : 'Nuevo mantenimiento'; ?></h3><p class="mt-1 text-sm text-secondary">Equipo, fecha, técnico, coste y estado del trabajo.</p></div><a href="<?php echo s($adminUrl); ?>" data-core-pines-modal-close="1" hx-get="<?php echo s($routeUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($adminUrl); ?>" class="core-pines-modal__close" aria-label="Cerrar">&times;</a></header>
<form method="post" action="<?php echo s($routeUrl . '&action=' . $action . $context); ?>" hx-post="<?php echo s($routeUrl . '&action=' . $action . $context); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($adminUrl); ?>" class="core-pines-modal__form"><div class="core-pines-modal__body grid gap-4 md:grid-cols-2">
<?php if ($editing !== null): ?><input type="hidden" name="id" value="<?php echo (int) $editing['id']; ?>"><?php endif; ?>
<div><label for="cm-equipo" class="<?php echo s(ui_field_label_classes()); ?>">Equipo</label><input id="cm-equipo" type="text" name="equipo" required maxlength="160" value="<?php echo $h($value('equipo')); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
<div><label for="cm-fecha" class="<?php echo s(ui_field_label_classes()); ?>">Fecha</label><input id="cm-fecha" type="date" name="fecha" required value="<?php echo $h($value('fecha', date('Y-m-d'))); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
<div><label for="cm-tecnico" class="<?php echo s(ui_field_label_classes()); ?>">Técnico responsable</label><input id="cm-tecnico" type="text" name="tecnico" required maxlength="160" value="<?php echo $h($value('tecnico')); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
<div><label for="cm-coste" class="<?php echo s(ui_field_label_classes()); ?>">Coste</label><input id="cm-coste" type="number" name="coste" min="0" max="99999999" step="0.01" value="<?php echo $h($editing !== null ? number_format(((int) ($editing['coste_cents'] ?? 0)) / 100, 2, '.', '') : '0.00'); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
<div><label for="cm-estado" class="<?php echo s(ui_field_label_classes()); ?>">Estado</label><select id="cm-estado" name="estado" data-core-select data-core-select-search="false" class="<?php echo s(ui_field_classes('select')); ?>"><?php $currentState = $value('estado', 'programado'); foreach (cm_estados() as $key => $label): ?><option value="<?php echo s($key); ?>"<?php echo $key === $currentState ? ' selected' : ''; ?>><?php echo s($label); ?></option><?php endforeach; ?></select></div>
<div class="md:col-span-2"><label for="cm-notas" class="<?php echo s(ui_field_label_classes()); ?>">Notas</label><textarea id="cm-notas" name="notas" rows="4" class="<?php echo s(ui_field_classes('textarea')); ?>"><?php echo $h($value('notas')); ?></textarea></div>
</div><div class="core-pines-modal__footer"><a href="<?php echo s($adminUrl); ?>" data-core-pines-modal-close="1" hx-get="<?php echo s($routeUrl); ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="<?php echo s($adminUrl); ?>" class="<?php echo s(ui_button_classes('secondary', 'md')); ?> inline-flex">Cancelar</a><button type="submit" class="<?php echo s(ui_button_classes('primary', 'md')); ?> core-pines-modal__primary-action inline-flex"><?php echo $editing !== null ? 'Guardar cambios' : 'Crear mantenimiento'; ?></button></div></form>
</section></div></div>
<?php endif; ?>
<?php
$coreListFilterControlsHtml = '';
$coreListDefinition = new ListDefinition('cm-mantenimientos', 'Mantenimientos', [
    ListColumn::meta('equipo', 'Equipo', 'equipo', 'tecnico'),
    ListColumn::text('fecha', 'Fecha', 'fecha_label'),
    ListColumn::text('coste', 'Coste', 'coste_label'),
    new ListColumn('estado', 'Estado', static fn (array $row): string => ui_render_badge((string) ($row['estado_label'] ?? ''), (string) ($row['estado_tono'] ?? 'neutral'), 'soft', 'sm')),
], filters: [new ListFilter('estado', 'Estado', 'select', cm_estados())], rowActions: [new ListAction('edit', 'Editar', attributes: static function (array $row) use ($adminUrl, $routeUrl): array { $destination = $adminUrl . '&open_edit=' . (int) ($row['id'] ?? 0); return ['href'=>$destination, 'hx-get'=>$routeUrl . '&open_edit=' . (int) ($row['id'] ?? 0), 'hx-target'=>'#main-content', 'hx-swap'=>'innerHTML', 'hx-push-url'=>$destination]; })], search: ListSearch::server('q', 'Buscar por equipo, técnico o notas', ['equipo', 'tecnico', 'notas']), sort: new ListSort(cm_orden_opciones(), 'fecha_desc', 'sort'), pagination: ListPagination::paged(cm_tamanos_pagina(), cm_tamanos_pagina()[0], 'page', 'per_page'), navigation: new ListNavigation($routeUrl, $adminUrl), surface: new ListSurface('cm-mantenimientos', 'control_mantenimientos:mantenimientos:v1', contractVersion: 'v2'));
$coreListState = new ListState(search: $search, filters: ['estado'=>$estado], sort: $sort, page: $page, perPage: $perPage);
$emptyStateMessage = $runtimeError !== '' ? 'El módulo no puede consultar sus datos. Revisa la instalación de cm_mantenimientos.' : 'No hay mantenimientos que coincidan con los filtros actuales.';
$coreListResult = new ListResult($listing['rows'], (int) $listing['total'], $emptyStateMessage);
$coreListRowsMode = 'columns';
include __DIR__ . '/../../../views/partials/core_list_complete.php';
?>
</div>
<script data-fragment-script="cm-mantenimiento-modal">(function(){var root=document.getElementById('cm-mantenimiento-modal');if(!root||!window.CorePines)return;window.CorePines.mountModals(root.parentNode||document);window.CorePines.openModal(root,{initialFocus:'[name="equipo"]'});}());</script>
