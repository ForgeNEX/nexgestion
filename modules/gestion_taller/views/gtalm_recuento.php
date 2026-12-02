<?php
/**
 * Almacén · recuento de inventario. Se anota lo contado de cada pieza (se puede
 * guardar a medias) y al cerrar se regulariza la diferencia con el teórico.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/almacen.php';

gtinv_ensure_schema($pdo);
$gtrRes = $module_action_result ?? null;
$gtrId = (int) ($_GET['id'] ?? $_POST['recuento_id'] ?? 0);
if (is_array($gtrRes) && (int) ($gtrRes['id'] ?? 0) > 0) {
    $gtrId = (int) $gtrRes['id'];
}
$gtrR = $gtrId > 0 ? gtalm_recuento($pdo, $gtrId) : null;
if ($gtrR === null) {
    // Sin salida antes: ahora vuelve al almacén (pestaña Inventario, donde están los recuentos).
    echo '<div class="space-y-4" data-module-root="gestion_taller"><div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">No se encontró el recuento.</p></div>'
        . '<a ' . gtinv_nav('gtalm_almacen', ['tab' => 'inventario']) . ' class="' . s(ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2') . '">Volver al almacén</a></div>';
    return;
}
$gtrAbierto = $gtrR['estado'] === 'abierto';
$gtrCostes = gtinv_ver_costes($pdo);
$gtrBtn = ui_button_classes('primary', 'sm') . ' inline-flex items-center gap-2';
$gtrBtn2 = ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2';
$gtrContadas = count(array_filter($gtrR['lineas'], static fn ($l) => $l['contado'] !== null));
$gtrDifs = array_filter($gtrR['lineas'], static fn ($l) => $l['contado'] !== null && abs((float) $l['contado'] - (float) $l['teorico']) > 0.0000001);
$gtrValor = array_sum(array_map(static fn ($l) => ((float) $l['contado'] - (float) $l['teorico']) * (float) $l['coste_medio'], $gtrDifs));
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtalm-recuento="<?php echo $gtrId; ?>">
    <?php echo gtinv_feedback($gtrRes); ?>
    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2">
        <?php if ($gtrAbierto): ?>
            <form <?php echo gtinv_form('gtalm_recuento', 'alm_recuento_anular', ['id' => $gtrId]); ?> data-guia="rec-anular" hx-confirm="¿Anular el recuento? No se tocará el stock.">
                <input type="hidden" name="recuento_id" value="<?php echo $gtrId; ?>">
                <button type="submit" class="<?php echo s($gtrBtn2); ?>">Anular recuento</button>
            </form>
        <?php endif; ?>
        <button type="button" onclick="window.print()" data-guia="rec-imprimir" class="<?php echo s($gtrBtn2); ?>"><i <?php echo core_icon_attrs('printer', 'h-4 w-4'); ?>></i>Imprimir hoja</button>
        <a <?php echo gtinv_nav('gtalm_almacen', ['tab' => 'inventario']); ?> class="<?php echo s($gtrBtn2); ?>">Volver</a>
    </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Recuento ' . $gtrR['codigo'];
    $moduleHeroDescription = ($gtrR['familia'] ?: 'Todo el almacén') . ' · ' . ucfirst((string) $gtrR['estado']) . ' · empezado el ' . gtinv_fecha($gtrR['created_at'], true) . ((string) ($gtrR['nota'] ?? '') !== '' ? ' · ' . $gtrR['nota'] : '');
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtalm_recuento'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3" data-guia="rec-resumen">
        <?php foreach ([['Piezas', (string) count($gtrR['lineas'])], ['Contadas', $gtrContadas . ' / ' . count($gtrR['lineas'])], ['Con diferencia', (string) count($gtrDifs)]] as [$l, $v]): ?>
            <div class="rounded-lg border border-secondary/10 bg-surface p-3"><p class="text-[11px] text-secondary"><?php echo s($l); ?></p><p class="text-xl font-bold text-primary mt-1"><?php echo s($v); ?></p></div>
        <?php endforeach; ?>
        <?php if ($gtrCostes): ?><div class="rounded-lg border border-secondary/10 bg-surface p-3"><p class="text-[11px] text-secondary">Diferencia de valor</p><p class="text-xl font-bold mt-1 <?php echo $gtrValor < 0 ? 'text-red-700' : 'text-primary'; ?>"><?php echo s(gtinv_dinero($gtrValor)); ?></p></div><?php endif; ?>
    </div>

    <form <?php echo gtinv_form('gtalm_recuento', 'alm_recuento_guardar', ['id' => $gtrId]); ?> class="bg-surface rounded-lg border border-secondary/10 p-4 space-y-3" data-guia="rec-hoja">
        <input type="hidden" name="recuento_id" value="<?php echo $gtrId; ?>">
        <?php if ($gtrAbierto): ?><p class="text-xs text-secondary">Deja vacía la casilla de lo que no hayas contado: esas piezas no se tocan al cerrar.</p><?php endif; ?>
        <div class="overflow-x-auto"><table class="w-full text-sm">
            <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-2 py-2">Ubicación</th><th class="px-2 py-2">Pieza</th><th class="px-2 py-2 text-right">Teórico</th><th class="px-2 py-2 text-right">Contado</th><th class="px-2 py-2 text-right">Diferencia</th></tr></thead>
            <tbody class="divide-y divide-secondary/10">
                <?php foreach ($gtrR['lineas'] as $l): $dif = $l['contado'] !== null ? (float) $l['contado'] - (float) $l['teorico'] : null; ?>
                    <tr>
                        <td class="px-2 py-2 text-secondary"><?php echo s((string) ($l['ubicacion'] ?? '—')); ?></td>
                        <td class="px-2 py-2"><span class="font-bold text-primary"><?php echo s((string) $l['referencia']); ?></span> <?php echo s((string) $l['nombre']); ?></td>
                        <td class="px-2 py-2 text-right"><?php echo s(gtinv_cant($l['teorico'])); ?> <?php echo s((string) $l['unidad']); ?></td>
                        <td class="px-2 py-2 text-right"><?php if ($gtrAbierto): ?><input name="contado[<?php echo (int) $l['id']; ?>]" value="<?php echo $l['contado'] !== null ? s(gtinv_cant($l['contado'])) : ''; ?>" inputmode="decimal" aria-label="Contado de <?php echo s((string) $l['nombre']); ?>" class="<?php echo s(ui_field_classes('text', 'sm')); ?> w-24 text-right"><?php else: ?><?php echo $l['contado'] !== null ? s(gtinv_cant($l['contado'])) : '—'; ?><?php endif; ?></td>
                        <td class="px-2 py-2 text-right font-bold <?php echo $dif === null || abs($dif) < 0.0000001 ? 'text-secondary' : ($dif < 0 ? 'text-red-700' : 'text-emerald-700'); ?>"><?php echo $dif === null ? '—' : (($dif > 0 ? '+' : '') . s(gtinv_cant($dif))); ?></td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($gtrR['lineas'] === []): ?><tr><td colspan="5" class="px-2 py-6 text-center text-secondary">No hay piezas con existencias en este alcance.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
        <?php if ($gtrAbierto): ?>
            <div class="flex flex-wrap justify-end gap-2" data-guia="rec-botones">
                <button type="submit" class="<?php echo s($gtrBtn2); ?>"><i <?php echo core_icon_attrs('save', 'h-4 w-4'); ?>></i>Guardar y seguir contando</button>
                <button type="submit" formaction="<?php echo s('router.php?view=gtalm_recuento&id=' . $gtrId . '&action=alm_recuento_cerrar'); ?>" hx-post="<?php echo s('router.php?view=gtalm_recuento&id=' . $gtrId . '&action=alm_recuento_cerrar'); ?>" hx-confirm="¿Cerrar el recuento y regularizar el stock con lo contado?" class="<?php echo s($gtrBtn); ?>"><i <?php echo core_icon_attrs('check', 'h-4 w-4'); ?>></i>Cerrar y regularizar</button>
            </div>
        <?php endif; ?>
    </form>
</div>
