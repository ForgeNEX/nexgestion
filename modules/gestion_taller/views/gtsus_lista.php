<?php
/**
 * Sustitución coche · cesiones del coche de sustitución: las que están fuera
 * primero, con los coches disponibles arriba para ver de un vistazo qué hay libre.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/sustitucion.php';

gtsus_ensure_schema($pdo);
$gtsusOk = null;
$gtsusError = null;
$gtsusMensaje = '';
if (isset($module_action_result) && is_array($module_action_result)) {
    $gtsusOk = ($module_action_result['ok'] ?? false) === true;
    $gtsusError = $module_action_result['error'] ?? null;
    $gtsusMensaje = (string) ($module_action_result['message'] ?? '');
}
$gtsusEstado = (string) ($_GET['estado'] ?? 'abiertas');
if (!in_array($gtsusEstado, ['abiertas', 'devueltas', 'todas'], true)) {
    $gtsusEstado = 'abiertas';
}
$gtsusQ = trim((string) ($_GET['q'] ?? ''));
$gtsusFilas = gtsus_lista($pdo, $gtsusEstado, $gtsusQ);
$gtsusFlota = gtsus_vehiculos($pdo);
$gtsusLibres = array_values(array_filter($gtsusFlota, static fn ($v) => (int) $v['cedido'] === 0));
$gtsusFlotaIds = array_map('intval', array_column($gtsusFlota, 'id'));
$gtsusCandidatos = array_values(array_filter(gtsus_vehiculos($pdo, true), static fn ($v) => !in_array((int) $v['id'], $gtsusFlotaIds, true) && (int) ($v['ordenes'] ?? 0) === 0));
$gtsusFlotaUrl = s('router.php?view=gtsus_lista&action=sus_flota');
$gtsusNav = static fn (string $q): string => 'href="admin.php?' . s($q) . '" hx-get="router.php?' . s($q) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?' . s($q) . '"';
$gtsusCard = 'bg-surface rounded-lg border border-secondary/10 p-5 space-y-4';
?>
<div class="space-y-5 min-w-0" data-module-root="gestion_taller" data-gtsus-lista="1">
    <?php if ($gtsusOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($gtsusMensaje); ?>"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($gtsusMensaje); ?></p></div>
    <?php elseif ($gtsusError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $gtsusError); ?>"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $gtsusError); ?></p></div>
    <?php endif; ?>

    <?php ob_start(); ?>
    <a <?php echo $gtsusNav('view=gtsus_ajustes'); ?> data-guia="sus-ajustes" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex items-center gap-2"><i <?php echo core_icon_attrs('settings', 'h-4 w-4'); ?>></i>Ajustes</a>
    <a <?php echo $gtsusNav('view=gtsus_ficha'); ?> data-guia="sus-nueva" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex items-center gap-2"><i <?php echo core_icon_attrs('plus', 'h-4 w-4'); ?>></i>Nueva cesión</a>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Sustitución coche';
    $moduleHeroDescription = 'Coches de sustitución prestados a clientes mientras se repara el suyo: entrega, firma de las condiciones y devolución.';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtsus_lista'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <section class="<?php echo s($gtsusCard); ?>" data-guia="sus-flota">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <p class="label-mono text-[10px] text-secondary">Coches de sustitución · <?php echo count($gtsusLibres); ?> libre<?php echo count($gtsusLibres) === 1 ? '' : 's'; ?> de <?php echo count($gtsusFlota); ?></p>
            <a <?php echo $gtsusNav('view=gtv_vehiculos'); ?> class="label-mono text-[10px] text-tertiary hover:underline">Ver en Vehículos</a>
        </div>
        <?php if ($gtsusFlota === []): ?>
            <p class="text-sm text-secondary">Aún no hay coches de sustitución. Añade aquí abajo los coches del taller que prestas a los clientes.</p>
        <?php else: ?>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($gtsusFlota as $v): $fuera = (int) $v['cedido'] > 0; ?>
                    <?php if ($fuera): ?>
                        <a <?php echo $gtsusNav('view=gtsus_ficha&id=' . (int) $v['cedido']); ?> class="inline-flex items-center gap-2 rounded-md border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-sm text-amber-800"><i <?php echo core_icon_attrs('car', 'h-4 w-4'); ?>></i><b><?php echo s((string) $v['plate']); ?></b> <span class="text-xs"><?php echo s(trim((string) $v['brand'] . ' ' . (string) $v['model'])); ?> · fuera</span></a>
                    <?php else: ?>
                        <span class="inline-flex items-center gap-2 rounded-md border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-800"><i <?php echo core_icon_attrs('car', 'h-4 w-4'); ?>></i><b><?php echo s((string) $v['plate']); ?></b> <span class="text-xs"><?php echo s(trim((string) $v['brand'] . ' ' . (string) $v['model'])); ?> · libre</span>
                            <form method="post" action="<?php echo $gtsusFlotaUrl; ?>" hx-post="<?php echo $gtsusFlotaUrl; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Quitar el <?php echo s((string) $v['plate']); ?> de los coches de sustitución?" class="inline"><input type="hidden" name="vehicle_id" value="<?php echo (int) $v['id']; ?>"><button type="submit" class="ml-1 text-xs underline hover:text-red-700" title="Quitar de los coches de sustitución">Quitar</button></form>
                        </span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <form method="post" action="<?php echo $gtsusFlotaUrl; ?>" hx-post="<?php echo $gtsusFlotaUrl; ?>" hx-target="#main-content" hx-swap="innerHTML" class="flex flex-wrap items-end gap-2 border-t border-secondary/10 pt-3" data-gtsus-flota-alta="1">
            <input type="hidden" name="si" value="1">
            <div class="min-w-[16rem] flex-1">
                <label for="gtsus-flota-veh" class="block <?php echo s(ui_field_label_classes('sm')); ?>">Añadir un coche de sustitución</label>
                <select id="gtsus-flota-veh" name="vehicle_id" required data-core-select data-core-select-search="true" class="<?php echo s(ui_field_classes('select')); ?>">
                    <option value="">Elegir un vehículo ya dado de alta…</option>
                    <?php foreach ($gtsusCandidatos as $v): ?><option value="<?php echo (int) $v['id']; ?>"><?php echo s(trim((string) $v['plate'] . ' · ' . (string) $v['brand'] . ' ' . (string) $v['model'])); ?></option><?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex items-center gap-2"><i <?php echo core_icon_attrs('plus', 'h-4 w-4'); ?>></i>Añadir</button>
            <a <?php echo $gtsusNav('view=gtv_form'); ?> class="label-mono text-[10px] text-tertiary hover:underline">o dar de alta un coche nuevo</a>
            <p class="basis-full text-[11px] text-secondary">Solo aparecen los coches sin órdenes de trabajo: los coches de clientes no se ofrecen.</p>
        </form>
    </section>

    <section class="<?php echo s($gtsusCard); ?>">
        <div class="flex flex-wrap items-center justify-between gap-3" data-guia="sus-filtros">
            <div class="flex flex-wrap gap-2 ui-selectable-track">
                <?php foreach (['abiertas' => 'Fuera ahora', 'devueltas' => 'Devueltas', 'todas' => 'Todas'] as $k => $l): ?>
                    <a <?php echo $gtsusNav('view=gtsus_lista&estado=' . $k . ($gtsusQ !== '' ? '&q=' . rawurlencode($gtsusQ) : '')); ?> <?php echo ui_selected_attribute($gtsusEstado === $k, 'current'); ?> class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> <?php echo s(ui_selectable_classes('segment')); ?>"><?php echo s($l); ?></a>
                <?php endforeach; ?>
            </div>
            <form method="get" action="router.php" hx-get="router.php" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="true" class="flex flex-wrap gap-2 min-w-0">
                <input type="hidden" name="view" value="gtsus_lista"><input type="hidden" name="estado" value="<?php echo s($gtsusEstado); ?>">
                <input type="search" name="q" value="<?php echo s($gtsusQ); ?>" placeholder="Nº, cliente o matrícula" class="<?php echo s(ui_field_classes('text')); ?>">
                <button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Buscar</button>
            </form>
        </div>

        <?php if ($gtsusFilas === []): ?>
            <p class="text-sm text-secondary"><?php echo $gtsusEstado === 'abiertas' ? 'No hay ningún coche de sustitución fuera ahora mismo.' : 'No hay cesiones que mostrar.'; ?></p>
        <?php else: ?>
            <div class="overflow-x-auto max-w-full" style="contain:inline-size" data-guia="sus-tabla">
                <table class="w-full min-w-[40rem] text-sm">
                    <thead><tr class="text-left label-mono text-[10px] text-secondary border-b border-secondary/10">
                        <th class="py-2 pr-3">Nº</th><th class="py-2 pr-3">Cliente</th><th class="py-2 pr-3">Coche</th><th class="py-2 pr-3">Orden</th><th class="py-2 pr-3">Entrega</th><th class="py-2 pr-3">Estado</th><th class="py-2"></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($gtsusFilas as $f): $dev = (int) $f['devuelto'] === 1; ?>
                        <tr class="border-b border-secondary/5">
                            <td class="py-2 pr-3 font-mono text-xs"><a <?php echo $gtsusNav('view=gtsus_ficha&id=' . (int) $f['id']); ?> class="text-tertiary hover:underline"><?php echo s((string) $f['numero']); ?></a></td>
                            <td class="py-2 pr-3 text-primary"><?php echo s((string) ($f['client_name'] ?? '—')); ?></td>
                            <td class="py-2 pr-3"><b class="text-primary"><?php echo s((string) $f['plate']); ?></b> <span class="text-xs text-secondary"><?php echo s(trim((string) $f['brand'] . ' ' . (string) $f['model'])); ?></span></td>
                            <td class="py-2 pr-3"><?php if ((int) ($f['work_order_id'] ?? 0) > 0): ?><a <?php echo $gtsusNav('view=gtot_orden&id=' . (int) $f['work_order_id']); ?> class="text-tertiary hover:underline font-mono text-xs"><?php echo s(function_exists('gtf_numero') ? gtf_numero($pdo, (int) $f['work_order_id']) : '#' . (int) $f['work_order_id']); ?></a><?php else: ?><span class="text-secondary">—</span><?php endif; ?></td>
                            <td class="py-2 pr-3 text-secondary"><?php echo s(date('d/m/Y H:i', strtotime((string) $f['entrega_at']))); ?><?php echo $f['km_entrega'] !== null ? ' · ' . s(gtv_km($f['km_entrega'])) : ''; ?></td>
                            <td class="py-2 pr-3">
                                <span class="<?php echo s(ui_badge_classes($dev ? 'success' : 'warning')); ?> inline-flex"><?php echo $dev ? 'Devuelto ' . s(date('d/m', strtotime((string) $f['devuelto_at']))) : 'Fuera'; ?></span>
                                <?php if (!(int) $f['firmada']): ?><span class="<?php echo s(ui_badge_classes('neutral')); ?> inline-flex">Sin firma digital</span><?php endif; ?>
                            </td>
                            <td class="py-2 text-right whitespace-nowrap">
                                <a <?php echo $gtsusNav('view=gtsus_ficha&id=' . (int) $f['id']); ?> class="label-mono text-[10px] text-tertiary hover:underline">Abrir</a>
                                <form method="post" action="router.php?view=gtsus_lista&amp;action=sus_eliminar" hx-post="router.php?view=gtsus_lista&amp;action=sus_eliminar" hx-target="#main-content" hx-swap="innerHTML" hx-confirm="¿Eliminar la cesión <?php echo s((string) $f['numero']); ?>?" class="inline ml-3">
                                    <input type="hidden" name="cesion_id" value="<?php echo (int) $f['id']; ?>">
                                    <button type="submit" class="label-mono text-[10px] text-secondary hover:text-red-600">Eliminar</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
