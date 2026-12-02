<?php
/**
 * Compras · devoluciones y garantías a proveedor: alta (descontando del
 * almacén si procede), envío, abono o rechazo (la pieza vuelve al almacén).
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/compras.php';

gtinv_ensure_schema($pdo);
$gtdF = [
    'estado' => isset(gtcmp_estados_devolucion()[$_GET['estado'] ?? '']) ? (string) $_GET['estado'] : '',
    'supplier_id' => (int) ($_GET['supplier_id'] ?? 0),
];
$gtdLista = gtcmp_devoluciones($pdo, $gtdF);
$gtdProv = gtcmp_proveedores($pdo);
$gtdPedido = (int) ($_GET['pedido_id'] ?? 0);
$gtdOpc = gtcat_opciones($pdo);
$gtdCostes = gtinv_ver_costes($pdo);
$gtdLabel = 'block ' . ui_field_label_classes('sm');
$gtdIn = ui_field_classes('text');
$gtdSel = ui_field_classes('select');
$gtdBtn = ui_button_classes('primary', 'sm') . ' inline-flex items-center gap-2';
$gtdBtn2 = ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2';
$gtdChip = static fn (bool $on): string => 'inline-flex items-center gap-1 rounded-full border px-3 py-1 text-xs ' . ($on ? 'border-tertiary/40 bg-tertiary/10 text-tertiary' : 'border-secondary/15 text-secondary hover:text-primary');
$gtdQ = array_filter(['estado' => $gtdF['estado'], 'supplier_id' => $gtdF['supplier_id']]);
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtcmp-devoluciones="1">
    <?php $gtpaSectionActive = 'gtcmp_pedidos'; include __DIR__ . '/partials/gtpa_section_nav.php'; ?>
    <?php echo gtinv_feedback($module_action_result ?? null); ?>
    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2"><a <?php echo gtinv_nav('gtcmp_pedidos'); ?> class="<?php echo s($gtdBtn2); ?>">Compras</a></div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Devoluciones a proveedor';
    $moduleHeroDescription = 'Garantías, piezas defectuosas, errores de pedido, sobrantes y cascos: qué se devuelve, a quién y si ya está abonado.';
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtcmp_devoluciones'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <form <?php echo gtinv_form('gtcmp_devoluciones', 'cmp_devolucion_guardar', $gtdQ); ?> data-guia="dev-nueva" class="bg-surface rounded-lg border border-secondary/10 p-5 space-y-4">
        <div><p class="label-mono text-[10px] text-secondary">Nueva</p><h3 class="font-display font-bold text-primary uppercase tracking-tight">Registrar devolución</h3></div>
        <?php if ($gtdPedido > 0): ?><input type="hidden" name="pedido_id" value="<?php echo $gtdPedido; ?>"><?php endif; ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div><label class="<?php echo s($gtdLabel); ?>" for="gtd-s">Proveedor *</label><select id="gtd-s" name="supplier_id" required data-core-select class="<?php echo s($gtdSel); ?>"><option value="">Elige…</option><?php foreach ($gtdProv as $pv): ?><option value="<?php echo (int) $pv['id']; ?>" <?php echo $gtdF['supplier_id'] === (int) $pv['id'] ? 'selected' : ''; ?>><?php echo s((string) $pv['name']); ?></option><?php endforeach; ?></select></div>
            <div class="md:col-span-2"><label class="<?php echo s($gtdLabel); ?>" for="gtd-p">Pieza del catálogo</label><select id="gtd-p" name="pieza_id" data-core-select class="<?php echo s($gtdSel); ?>"><option value="0">— o describe abajo —</option><?php foreach ($gtdOpc as $o): if ((int) $o['es_servicio'] === 1) { continue; } ?><option value="<?php echo (int) $o['id']; ?>"><?php echo s($o['referencia'] . ' · ' . $o['nombre'] . ' (stock ' . gtinv_cant($o['stock_actual']) . ')'); ?></option><?php endforeach; ?></select></div>
            <div><label class="<?php echo s($gtdLabel); ?>" for="gtd-q">Cantidad *</label><input id="gtd-q" name="cantidad" inputmode="decimal" value="1" required class="<?php echo s($gtdIn); ?>"></div>
            <div class="md:col-span-2"><label class="<?php echo s($gtdLabel); ?>" for="gtd-d">Descripción (si no está en el catálogo)</label><input id="gtd-d" name="descripcion" maxlength="190" class="<?php echo s($gtdIn); ?>"></div>
            <div data-guia="dev-motivo"><label class="<?php echo s($gtdLabel); ?>" for="gtd-m">Motivo</label><select id="gtd-m" name="motivo" data-core-select data-core-select-search="false" data-core-select-engine="native" class="<?php echo s($gtdSel); ?>"><?php foreach (gtcmp_motivos() as $k => $t): ?><option value="<?php echo s($k); ?>"><?php echo s($t); ?></option><?php endforeach; ?></select></div>
            <label class="inline-flex items-center gap-2 text-sm text-primary self-end" data-guia="dev-descontar"><input type="checkbox" name="descontar" value="1" checked class="<?php echo s(ui_field_classes('choice')); ?>"> Sacarla del almacén</label>
            <div class="md:col-span-4"><label class="<?php echo s($gtdLabel); ?>" for="gtd-n">Nota (nº de RMA, defecto observado…)</label><input id="gtd-n" name="nota" maxlength="2000" class="<?php echo s($gtdIn); ?>"></div>
        </div>
        <p class="text-xs text-secondary">«Sacarla del almacén» descuenta la pieza del stock mientras está devuelta; si el proveedor la rechaza, vuelve sola al almacén. Desmárcalo si la pieza ya estaba montada o no se contaba en el stock.</p>
        <div class="flex justify-end"><button type="submit" class="<?php echo s($gtdBtn); ?>">Registrar devolución</button></div>
    </form>

    <div class="flex flex-wrap items-center gap-1.5" data-guia="dev-estados">
        <a <?php echo gtinv_nav('gtcmp_devoluciones', ['supplier_id' => $gtdF['supplier_id']]); ?> class="<?php echo s($gtdChip($gtdF['estado'] === '')); ?>">Todas</a>
        <?php foreach (gtcmp_estados_devolucion() as $k => [$t]): ?><a <?php echo gtinv_nav('gtcmp_devoluciones', ['estado' => $k, 'supplier_id' => $gtdF['supplier_id']]); ?> class="<?php echo s($gtdChip($gtdF['estado'] === $k)); ?>"><?php echo s($t); ?></a><?php endforeach; ?>
    </div>

    <div class="bg-surface rounded-lg border border-secondary/10 overflow-x-auto" data-guia="dev-lista">
        <?php if ($gtdLista === []): ?><p class="p-6 text-sm text-secondary">No hay devoluciones con estos filtros.</p><?php else: ?>
        <table class="w-full text-sm">
            <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-2 py-2">Devolución</th><th class="px-2 py-2">Proveedor</th><th class="px-2 py-2">Pieza</th><th class="px-2 py-2 text-right">Cant.</th><th class="px-2 py-2">Motivo</th><th class="px-2 py-2">Estado</th><?php if ($gtdCostes): ?><th class="px-2 py-2 text-right">Abono</th><?php endif; ?><th class="px-2 py-2">Acción</th></tr></thead>
            <tbody class="divide-y divide-secondary/10">
                <?php foreach ($gtdLista as $d): [$et, $eton] = gtcmp_estados_devolucion()[$d['estado']] ?? [$d['estado'], 'neutral']; $abierta = in_array($d['estado'], ['pendiente', 'enviada'], true); ?>
                    <tr>
                        <td class="px-2 py-2"><span class="font-bold text-primary"><?php echo s((string) $d['codigo']); ?></span><span class="block text-xs text-secondary"><?php echo s(gtinv_fecha($d['created_at'])); ?><?php if ($d['pedido_codigo']): ?> · <a <?php echo gtinv_nav('gtcmp_pedido', ['id' => (int) $d['pedido_id']]); ?> class="text-tertiary hover:underline"><?php echo s((string) $d['pedido_codigo']); ?></a><?php endif; ?></span></td>
                        <td class="px-2 py-2"><a <?php echo gtinv_nav('gtcmp_proveedor', ['id' => (int) $d['supplier_id']]); ?> class="text-primary hover:underline"><?php echo s((string) $d['proveedor']); ?></a></td>
                        <td class="px-2 py-2"><?php if ((int) $d['pieza_id'] > 0): ?><a <?php echo gtinv_nav('gtcat_ficha', ['id' => (int) $d['pieza_id']]); ?> class="text-tertiary hover:underline"><?php echo s((string) $d['referencia']); ?></a> <?php endif; ?><?php echo s((string) $d['descripcion']); ?><?php echo (float) $d['descontado'] > 0 ? '<span class="block text-xs text-secondary">fuera del almacén</span>' : ''; ?><?php echo (string) ($d['nota'] ?? '') !== '' ? '<span class="block text-xs text-secondary">' . s((string) $d['nota']) . '</span>' : ''; ?></td>
                        <td class="px-2 py-2 text-right"><?php echo s(gtinv_cant($d['cantidad'])); ?></td>
                        <td class="px-2 py-2 text-secondary"><?php echo s(gtcmp_motivos()[$d['motivo']] ?? (string) $d['motivo']); ?></td>
                        <td class="px-2 py-2"><span class="inline-flex rounded border px-1.5 py-0.5 label-mono text-[9px] <?php echo s(gtinv_tono($eton)); ?>"><?php echo s($et); ?></span></td>
                        <?php if ($gtdCostes): ?><td class="px-2 py-2 text-right"><?php echo $d['importe_abono'] !== null ? s(gtinv_dinero((float) $d['importe_abono'])) : '—'; ?></td><?php endif; ?>
                        <td class="px-2 py-2">
                            <?php if ($abierta): ?>
                                <form <?php echo gtinv_form('gtcmp_devoluciones', 'cmp_devolucion_estado', $gtdQ); ?> data-guia="dev-cambiar" class="flex flex-wrap items-center gap-1.5">
                                    <input type="hidden" name="devolucion_id" value="<?php echo (int) $d['id']; ?>">
                                    <select name="estado" aria-label="Nuevo estado" class="<?php echo s(ui_field_classes('select', 'sm')); ?>">
                                        <?php if ($d['estado'] === 'pendiente'): ?><option value="enviada">Enviada</option><?php endif; ?>
                                        <option value="abonada">Abonada</option><option value="rechazada">Rechazada</option>
                                    </select>
                                    <?php if ($gtdCostes): ?><input name="importe_abono" inputmode="decimal" placeholder="Abono €" aria-label="Importe abonado" class="<?php echo s(ui_field_classes('text', 'sm')); ?> w-24"><?php endif; ?>
                                    <button type="submit" class="<?php echo s($gtdBtn2); ?>">Cambiar</button>
                                </form>
                                <?php if ($d['estado'] === 'pendiente'): ?><form <?php echo gtinv_form('gtcmp_devoluciones', 'cmp_devolucion_eliminar', $gtdQ); ?> hx-confirm="¿Borrar la devolución?" class="mt-1"><input type="hidden" name="devolucion_id" value="<?php echo (int) $d['id']; ?>"><button type="submit" class="label-mono text-[10px] text-red-700 hover:underline">Borrar</button></form><?php endif; ?>
                            <?php else: ?><span class="text-xs text-secondary"><?php echo s(gtinv_fecha($d['resuelta_at'])); ?></span><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>
<?php echo gtinv_select_script(); ?>
