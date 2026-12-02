<?php
/**
 * Compras · ficha del proveedor: datos fiscales y condiciones, tarifas de sus
 * piezas, pedidos y devoluciones.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/compras.php';

gtinv_ensure_schema($pdo);
$gtsRes = $module_action_result ?? null;
$gtsId = (int) ($_GET['id'] ?? $_POST['id'] ?? 0);
if (is_array($gtsRes) && (int) ($gtsRes['id'] ?? 0) > 0) {
    $gtsId = (int) $gtsRes['id'];
}
$gtsP = $gtsId > 0 ? gtcmp_proveedor($pdo, $gtsId) : null;
if ($gtsId > 0 && $gtsP === null) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">No se encontró el proveedor.</p></div>';
    return;
}
$gtsNuevo = $gtsP === null;
if ($gtsNuevo) {
    $gtsP = is_array($gtsRes) && ($gtsRes['ok'] ?? true) === false ? $_POST : ['is_active' => 1];
}
$gtsCostes = gtinv_ver_costes($pdo);
$gtsV = static fn (string $k): string => s((string) ($gtsP[$k] ?? ''));
$gtsLabel = 'block ' . ui_field_label_classes('sm');
$gtsIn = ui_field_classes('text');
$gtsBtn = ui_button_classes('primary', 'sm') . ' inline-flex items-center gap-2';
$gtsBtn2 = ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2';
$gtsCard = 'bg-surface rounded-lg border border-secondary/10 p-5 space-y-4';
$gtsTitulo = static fn (string $eyebrow, string $titulo, string $sub = ''): string => '<div><p class="label-mono text-[10px] text-secondary">' . s($eyebrow) . '</p><h3 class="font-display font-bold text-primary uppercase tracking-tight">' . s($titulo) . '</h3>' . ($sub !== '' ? '<p class="text-xs text-secondary mt-1">' . s($sub) . '</p>' : '') . '</div>';
$gtsPedidos = [];
$gtsTarifas = [];
$gtsDev = [];
$gtsK = ['abiertos' => 0, 'anio' => 0.0, 'pedidos' => 0];
if (!$gtsNuevo) {
    $gtsPedidos = gtcmp_listado($pdo, ['supplier_id' => $gtsId], 1, 30)['filas'];
    $st = $pdo->prepare('SELECT c.*, p.referencia, p.nombre, p.stock_actual, p.unidad FROM mod_gt_cat_precios c INNER JOIN mod_gt_cat_piezas p ON p.id = c.pieza_id WHERE c.supplier_id = ? ORDER BY p.nombre');
    $st->execute([$gtsId]);
    $gtsTarifas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $gtsDev = gtcmp_devoluciones($pdo, ['supplier_id' => $gtsId]);
    $k = $pdo->prepare("SELECT COUNT(*) AS pedidos, SUM(CASE WHEN status IN ('draft', 'sent', 'partial') THEN 1 ELSE 0 END) AS abiertos,
            SUM(CASE WHEN status IN ('partial', 'received') AND created_at >= ? THEN COALESCE(factura_importe, total_cost) ELSE 0 END) AS anio
        FROM mod_gt_supplier_orders WHERE supplier_id = ?");
    $k->execute([date('Y-01-01 00:00:00'), $gtsId]);
    $gtsK = $k->fetch(PDO::FETCH_ASSOC) ?: $gtsK;
}
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtcmp-proveedor="<?php echo $gtsId; ?>">
    <?php $gtpaSectionActive = 'gtcmp_pedidos'; include __DIR__ . '/partials/gtpa_section_nav.php'; ?>
    <?php echo gtinv_feedback($gtsRes); ?>
    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2">
        <?php if (!$gtsNuevo && (int) $gtsP['is_active'] === 1): ?>
            <form <?php echo gtinv_form('gtcmp_proveedor', 'cmp_pedido_nuevo', ['id' => $gtsId]); ?> data-guia="provf-pedido"><input type="hidden" name="supplier_id" value="<?php echo $gtsId; ?>"><button type="submit" class="<?php echo s($gtsBtn); ?>"><i <?php echo core_icon_attrs('plus', 'h-4 w-4'); ?>></i>Nuevo pedido</button></form>
        <?php endif; ?>
        <a <?php echo gtinv_nav('gtcmp_proveedores'); ?> data-guia="provf-volver" class="<?php echo s($gtsBtn2); ?>">Volver</a>
    </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = $gtsNuevo ? 'Nuevo proveedor' : (string) $gtsP['name'];
    $moduleHeroDescription = $gtsNuevo ? 'Alta de proveedor del taller.' : trim(implode(' · ', array_filter([(string) ($gtsP['cif'] ?? ''), (string) ($gtsP['ciudad'] ?? ''), (int) $gtsP['is_active'] === 1 ? '' : 'Inactivo'])));
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtcmp_proveedor'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>
    <?php if (!$gtsNuevo): ?>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3" data-guia="provf-kpis">
            <a <?php echo gtinv_nav('gtcmp_pedidos', ['supplier_id' => $gtsId, 'estado' => 'todos']); ?> class="rounded-lg border border-secondary/10 bg-surface p-3 hover:border-tertiary/30"><p class="text-[11px] text-secondary">Pedidos</p><p class="text-xl font-bold text-primary mt-1"><?php echo (int) $gtsK['pedidos']; ?></p></a>
            <a <?php echo gtinv_nav('gtcmp_pedidos', ['supplier_id' => $gtsId, 'estado' => 'abiertos']); ?> class="rounded-lg border border-secondary/10 bg-surface p-3 hover:border-tertiary/30"><p class="text-[11px] text-secondary">Abiertos</p><p class="text-xl font-bold text-primary mt-1"><?php echo (int) $gtsK['abiertos']; ?></p></a>
            <?php if ($gtsCostes): ?><div class="rounded-lg border border-secondary/10 bg-surface p-3"><p class="text-[11px] text-secondary">Comprado en <?php echo date('Y'); ?></p><p class="text-xl font-bold text-primary mt-1"><?php echo s(gtinv_dinero((float) $gtsK['anio'])); ?></p></div><?php endif; ?>
            <a <?php echo gtinv_nav('gtcmp_devoluciones', ['supplier_id' => $gtsId]); ?> class="rounded-lg border border-secondary/10 bg-surface p-3 hover:border-tertiary/30"><p class="text-[11px] text-secondary">Devoluciones</p><p class="text-xl font-bold text-primary mt-1"><?php echo count($gtsDev); ?></p></a>
        </div>
    <?php endif; ?>

    <form <?php echo gtinv_form('gtcmp_proveedor', 'cmp_proveedor_guardar', $gtsNuevo ? [] : ['id' => $gtsId]); ?> class="<?php echo s($gtsCard); ?>" data-guia="provf-datos">
        <input type="hidden" name="id" value="<?php echo $gtsId; ?>">
        <?php echo $gtsTitulo('Proveedor', 'Datos y condiciones'); ?>
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div class="md:col-span-2"><label class="<?php echo s($gtsLabel); ?>" for="gts-n">Nombre o razón social *</label><input id="gts-n" name="name" value="<?php echo $gtsV('name'); ?>" required maxlength="180" class="<?php echo s($gtsIn); ?>"></div>
            <div><label class="<?php echo s($gtsLabel); ?>" for="gts-cif">CIF / NIF</label><input id="gts-cif" name="cif" value="<?php echo $gtsV('cif'); ?>" maxlength="40" class="<?php echo s($gtsIn); ?> uppercase"></div>
            <div><label class="<?php echo s($gtsLabel); ?>" for="gts-web">Web</label><input id="gts-web" name="web" value="<?php echo $gtsV('web'); ?>" maxlength="190" class="<?php echo s($gtsIn); ?>"></div>
            <div class="md:col-span-2"><label class="<?php echo s($gtsLabel); ?>" for="gts-dir">Dirección</label><input id="gts-dir" name="direccion" value="<?php echo $gtsV('direccion'); ?>" maxlength="190" class="<?php echo s($gtsIn); ?>"></div>
            <div><label class="<?php echo s($gtsLabel); ?>" for="gts-cp">Código postal</label><input id="gts-cp" name="cp" value="<?php echo $gtsV('cp'); ?>" maxlength="12" class="<?php echo s($gtsIn); ?>"></div>
            <div><label class="<?php echo s($gtsLabel); ?>" for="gts-ci">Ciudad</label><input id="gts-ci" name="ciudad" value="<?php echo $gtsV('ciudad'); ?>" maxlength="120" class="<?php echo s($gtsIn); ?>"></div>
            <div><label class="<?php echo s($gtsLabel); ?>" for="gts-pr">Provincia</label><input id="gts-pr" name="provincia" value="<?php echo $gtsV('provincia'); ?>" maxlength="120" class="<?php echo s($gtsIn); ?>"></div>
            <div><label class="<?php echo s($gtsLabel); ?>" for="gts-co">Persona de contacto</label><input id="gts-co" name="contact_name" value="<?php echo $gtsV('contact_name'); ?>" maxlength="120" class="<?php echo s($gtsIn); ?>"></div>
            <div><label class="<?php echo s($gtsLabel); ?>" for="gts-te">Teléfono</label><input id="gts-te" name="phone" value="<?php echo $gtsV('phone'); ?>" maxlength="60" class="<?php echo s($gtsIn); ?>"></div>
            <div data-guia="provf-email"><label class="<?php echo s($gtsLabel); ?>" for="gts-em">Email para pedidos</label><input id="gts-em" name="email" type="email" value="<?php echo $gtsV('email'); ?>" maxlength="190" class="<?php echo s($gtsIn); ?>"></div>
            <div class="md:col-span-2"><label class="<?php echo s($gtsLabel); ?>" for="gts-cp2">Condiciones de pago</label><input id="gts-cp2" name="condiciones_pago" value="<?php echo $gtsV('condiciones_pago'); ?>" maxlength="190" placeholder="Transferencia a 30 días, recibo…" class="<?php echo s($gtsIn); ?>"></div>
            <div><label class="<?php echo s($gtsLabel); ?>" for="gts-pl">Plazo de entrega (días)</label><input id="gts-pl" name="plazo_entrega_dias" inputmode="numeric" value="<?php echo $gtsV('plazo_entrega_dias'); ?>" class="<?php echo s($gtsIn); ?>"></div>
            <label class="inline-flex items-center gap-2 text-sm text-primary self-end" data-guia="provf-activo"><input type="checkbox" name="is_active" value="1" <?php echo (int) ($gtsP['is_active'] ?? 1) === 1 ? 'checked' : ''; ?> class="<?php echo s(ui_field_classes('choice')); ?>"> Activo</label>
            <div class="md:col-span-4"><label class="<?php echo s($gtsLabel); ?>" for="gts-no">Notas</label><textarea id="gts-no" name="notes" rows="2" class="<?php echo s(ui_field_classes('textarea')); ?>"><?php echo $gtsV('notes'); ?></textarea></div>
        </div>
        <div class="flex justify-end"><button type="submit" class="<?php echo s($gtsBtn); ?>"><i <?php echo core_icon_attrs('save', 'h-4 w-4'); ?>></i><?php echo $gtsNuevo ? 'Crear proveedor' : 'Guardar'; ?></button></div>
    </form>

    <?php if (!$gtsNuevo): ?>
        <div class="<?php echo s($gtsCard); ?>" data-guia="provf-pedidos">
            <?php echo $gtsTitulo('Compras', 'Últimos pedidos'); ?>
            <?php if ($gtsPedidos === []): ?><p class="text-sm text-secondary">Sin pedidos todavía.</p><?php else: ?>
                <div class="overflow-x-auto"><table class="w-full text-sm">
                    <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-2 py-2">Pedido</th><th class="px-2 py-2">Estado</th><th class="px-2 py-2">Fecha</th><?php if ($gtsCostes): ?><th class="px-2 py-2 text-right">Importe</th><?php endif; ?><th class="px-2 py-2">Factura</th></tr></thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php foreach ($gtsPedidos as $r): [$et, $eton] = gtcmp_estado((string) $r['status']); ?>
                            <tr><td class="px-2 py-2"><a <?php echo gtinv_nav('gtcmp_pedido', ['id' => (int) $r['id']]); ?> class="text-tertiary hover:underline"><?php echo s((string) $r['public_code']); ?></a></td><td class="px-2 py-2"><span class="inline-flex rounded border px-1.5 py-0.5 label-mono text-[9px] <?php echo s(gtinv_tono($eton)); ?>"><?php echo s($et); ?></span></td><td class="px-2 py-2 text-secondary"><?php echo s(gtinv_fecha((string) ($r['sent_at'] ?: $r['created_at']))); ?></td><?php if ($gtsCostes): ?><td class="px-2 py-2 text-right"><?php echo s(gtinv_dinero((float) $r['total_cost'])); ?></td><?php endif; ?><td class="px-2 py-2 text-secondary"><?php echo s((string) ($r['factura_numero'] ?: '—')); ?></td></tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </div>
        <div class="<?php echo s($gtsCard); ?>" data-guia="provf-tarifas">
            <?php echo $gtsTitulo('Tarifas', 'Piezas que suministra', 'Se rellenan al recibir pedidos o desde la ficha de cada pieza.'); ?>
            <?php if ($gtsTarifas === []): ?><p class="text-sm text-secondary">Sin tarifas registradas.</p><?php else: ?>
                <div class="overflow-x-auto"><table class="w-full text-sm">
                    <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-2 py-2">Pieza</th><th class="px-2 py-2">Ref. proveedor</th><?php if ($gtsCostes): ?><th class="px-2 py-2 text-right">Coste</th><?php endif; ?><th class="px-2 py-2 text-right">Stock</th><th class="px-2 py-2">Actualizada</th></tr></thead>
                    <tbody class="divide-y divide-secondary/10">
                        <?php foreach ($gtsTarifas as $t): ?><tr><td class="px-2 py-2"><a <?php echo gtinv_nav('gtcat_ficha', ['id' => (int) $t['pieza_id'], 'tab' => 'proveedores']); ?> class="text-tertiary hover:underline"><?php echo s((string) $t['referencia']); ?></a> <?php echo s((string) $t['nombre']); ?></td><td class="px-2 py-2 text-secondary"><?php echo s((string) ($t['ref_proveedor'] ?: '—')); ?></td><?php if ($gtsCostes): ?><td class="px-2 py-2 text-right"><?php echo s(gtinv_dinero((float) $t['coste'])); ?></td><?php endif; ?><td class="px-2 py-2 text-right"><?php echo s(gtinv_cant($t['stock_actual'])); ?> <?php echo s((string) $t['unidad']); ?></td><td class="px-2 py-2 text-secondary"><?php echo s(gtinv_fecha($t['updated_at'])); ?></td></tr><?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
