<?php
/**
 * Compras · ficha del pedido: líneas (editables en borrador), envío al
 * proveedor (email y hoja imprimible/PDF), recepción total o parcial con
 * albarán, factura del proveedor, cancelación y trazabilidad.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/compras.php';

gtinv_ensure_schema($pdo);
$gtpRes = $module_action_result ?? null;
$gtpId = (int) ($_GET['id'] ?? $_POST['pedido_id'] ?? 0);
if (is_array($gtpRes) && (int) ($gtpRes['id'] ?? 0) > 0) {
    $gtpId = (int) $gtpRes['id'];
}
if (is_array($gtpRes) && !empty($gtpRes['eliminado'])) {
    $_GET = ['view' => 'gtcmp_pedidos'];
    include __DIR__ . '/gtcmp_pedidos.php';
    return;
}
$gtpP = $gtpId > 0 ? gtcmp_pedido($pdo, $gtpId) : null;
if ($gtpP === null) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">No se encontró el pedido.</p></div>';
    return;
}
$gtpEstado = (string) $gtpP['status'];
[$gtpEt, $gtpEton] = gtcmp_estado($gtpEstado);
$gtpBorrador = $gtpEstado === 'draft';
$gtpRecibible = in_array($gtpEstado, ['draft', 'sent', 'partial'], true) && $gtpP['pendiente'] > 0;
$gtpCostes = gtinv_ver_costes($pdo);
$gtpQ = ['id' => $gtpId];
$gtpHidden = '<input type="hidden" name="pedido_id" value="' . $gtpId . '">';
$gtpLabel = 'block ' . ui_field_label_classes('sm');
$gtpIn = ui_field_classes('text');
$gtpBtn = ui_button_classes('primary', 'sm') . ' inline-flex items-center gap-2';
$gtpBtn2 = ui_button_classes('secondary', 'sm') . ' inline-flex items-center gap-2';
$gtpCard = 'bg-surface rounded-lg border border-secondary/10 p-5 space-y-4';
$gtpTitulo = static fn (string $eyebrow, string $titulo, string $sub = ''): string => '<div><p class="label-mono text-[10px] text-secondary">' . s($eyebrow) . '</p><h3 class="font-display font-bold text-primary uppercase tracking-tight">' . s($titulo) . '</h3>' . ($sub !== '' ? '<p class="text-xs text-secondary mt-1">' . s($sub) . '</p>' : '') . '</div>';
?>
<div class="space-y-5" data-module-root="gestion_taller" data-gtcmp-pedido="<?php echo $gtpId; ?>">
    <?php $gtpaSectionActive = 'gtcmp_pedidos'; include __DIR__ . '/partials/gtpa_section_nav.php'; ?>
    <?php echo gtinv_feedback($gtpRes); ?>
    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2">
        <button type="button" data-gtcmp-imprimir="1" data-guia="pc-imprimir" class="<?php echo s($gtpBtn2); ?>"><i <?php echo core_icon_attrs('printer', 'h-4 w-4'); ?>></i>Imprimir / PDF</button>
        <?php if (in_array($gtpEstado, ['sent', 'partial'], true)): ?>
            <form <?php echo gtinv_form('gtcmp_pedido', 'cmp_email', $gtpQ); ?> data-guia="pc-email"><?php echo $gtpHidden; ?><button type="submit" class="<?php echo s($gtpBtn2); ?>"><i <?php echo core_icon_attrs('mail', 'h-4 w-4'); ?>></i><?php echo $gtpP['email_enviado_at'] ? 'Reenviar email' : 'Enviar por email'; ?></button></form>
        <?php endif; ?>
        <?php if (in_array($gtpEstado, ['draft', 'sent'], true) && $gtpP['recepciones'] === []): ?>
            <form <?php echo gtinv_form('gtcmp_pedido', 'cmp_cancelar', $gtpQ); ?> data-guia="pc-cancelar" hx-confirm="¿Cancelar el pedido? Las piezas de órdenes volverán a «Pendiente de pedir»."><?php echo $gtpHidden; ?><button type="submit" class="<?php echo s($gtpBtn2); ?>">Cancelar pedido</button></form>
        <?php endif; ?>
        <?php if ($gtpBorrador && $gtpP['recepciones'] === []): ?>
            <form <?php echo gtinv_form('gtcmp_pedido', 'cmp_eliminar', $gtpQ); ?> data-guia="pc-borrar" hx-confirm="¿Borrar el borrador?"><?php echo $gtpHidden; ?><button type="submit" class="<?php echo s($gtpBtn2); ?>"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i>Borrar</button></form>
        <?php endif; ?>
        <a <?php echo gtinv_nav('gtcmp_pedidos'); ?> class="<?php echo s($gtpBtn2); ?>">Volver</a>
    </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Pedido ' . $gtpP['public_code'];
    $moduleHeroDescription = (string) $gtpP['supplier_name'] . ' · ' . $gtpEt . ' · ' . (($gtpP['origen'] ?? 'ot') === 'reposicion' ? 'Reposición de almacén' : 'Piezas de órdenes') . ($gtpCostes ? ' · ' . gtinv_dinero((float) $gtpP['total_cost']) : '');
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtcmp_pedido'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3" data-guia="pc-resumen">
        <div class="rounded-lg border p-3 <?php echo s(gtinv_tono($gtpEton)); ?>"><p class="text-[11px]">Estado</p><p class="text-lg font-bold mt-1"><?php echo s($gtpEt); ?></p></div>
        <div class="rounded-lg border border-secondary/10 bg-surface p-3"><p class="text-[11px] text-secondary">Proveedor</p><p class="text-sm font-bold text-primary mt-1"><?php if ((int) $gtpP['supplier_id'] > 0): ?><a <?php echo gtinv_nav('gtcmp_proveedor', ['id' => (int) $gtpP['supplier_id']]); ?> class="hover:underline"><?php echo s((string) $gtpP['supplier_name']); ?></a><?php else: ?><?php echo s((string) $gtpP['supplier_name']); ?><?php endif; ?></p><p class="text-xs text-secondary"><?php echo s((string) ($gtpP['proveedor_email'] ?: 'sin email')); ?></p></div>
        <div class="rounded-lg border border-secondary/10 bg-surface p-3"><p class="text-[11px] text-secondary">Enviado</p><p class="text-sm font-bold text-primary mt-1"><?php echo s(gtinv_fecha($gtpP['sent_at'] ?? null, true)); ?></p><p class="text-xs text-secondary"><?php echo $gtpP['email_enviado_at'] ? 'Email el ' . s(gtinv_fecha($gtpP['email_enviado_at'], true)) : 'Sin email'; ?></p></div>
        <div class="rounded-lg border border-secondary/10 bg-surface p-3"><p class="text-[11px] text-secondary">Pendiente de recibir</p><p class="text-lg font-bold text-primary mt-1"><?php echo s(gtinv_cant($gtpP['pendiente'])); ?> ud.</p></div>
        <div class="rounded-lg border border-secondary/10 bg-surface p-3"><p class="text-[11px] text-secondary">Factura del proveedor</p><p class="text-sm font-bold text-primary mt-1"><?php echo s((string) ($gtpP['factura_numero'] ?: 'Pendiente')); ?></p><?php if ($gtpCostes && $gtpP['factura_importe'] !== null): $dif = (float) $gtpP['factura_importe'] - (float) $gtpP['total_cost']; ?><p class="text-xs <?php echo abs($dif) >= 0.01 ? 'text-amber-700' : 'text-emerald-700'; ?>"><?php echo s(gtinv_dinero((float) $gtpP['factura_importe'])); ?><?php echo abs($dif) >= 0.01 ? ' · dif. ' . s(gtinv_dinero($dif)) : ' · cuadra'; ?></p><?php endif; ?></div>
    </div>

    <?php if ($gtpBorrador): ?>
        <div class="rounded-md border px-4 py-3 flex flex-wrap items-center justify-between gap-3 <?php echo s(gtinv_tono('info')); ?>">
            <p class="text-sm">Borrador: revisa las líneas y envíalo al proveedor. Al enviarlo, las piezas de órdenes pasan a «Pedida».</p>
            <form <?php echo gtinv_form('gtcmp_pedido', 'cmp_enviar', $gtpQ); ?> class="flex items-center gap-3" data-guia="pc-enviar">
                <?php echo $gtpHidden; ?>
                <label class="inline-flex items-center gap-2 text-sm"><input type="checkbox" name="email" value="1" <?php echo (string) ($gtpP['proveedor_email'] ?? '') !== '' ? 'checked' : 'disabled'; ?> class="<?php echo s(ui_field_classes('choice')); ?>"> Enviar por email</label>
                <button type="submit" class="<?php echo s($gtpBtn); ?>"><i <?php echo core_icon_attrs('check', 'h-4 w-4'); ?>></i>Marcar como enviado</button>
            </form>
        </div>
    <?php endif; ?>

    <div class="<?php echo s($gtpCard); ?>" data-guia="pc-lineas">
        <?php echo $gtpTitulo('Contenido', 'Líneas del pedido'); ?>
        <div class="overflow-x-auto"><table class="w-full text-sm">
            <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-2 py-2">Pieza</th><th class="px-2 py-2">Ref. proveedor</th><th class="px-2 py-2">Para</th><th class="px-2 py-2 text-right">Pedido</th><th class="px-2 py-2 text-right">Recibido</th><?php if ($gtpCostes): ?><th class="px-2 py-2 text-right">Coste ud.</th><th class="px-2 py-2 text-right">Importe</th><?php endif; ?><th class="px-2 py-2"></th></tr></thead>
            <tbody class="divide-y divide-secondary/10">
                <?php foreach ($gtpP['lineas'] as $l): $rec = (float) $l['cantidad_recibida']; $lleno = $rec + 0.0000001 >= (float) $l['quantity']; ?>
                    <tr>
                        <td class="px-2 py-2"><?php if ((int) ($l['cat_pieza_id'] ?? 0) > 0): ?><a <?php echo gtinv_nav('gtcat_ficha', ['id' => (int) $l['cat_pieza_id']]); ?> class="text-tertiary hover:underline"><?php echo s((string) $l['referencia']); ?></a> <?php endif; ?><span class="text-primary"><?php echo s((string) $l['part_name']); ?></span></td>
                        <td class="px-2 py-2 text-secondary"><?php echo s((string) ($l['supplier_reference'] ?: '—')); ?></td>
                        <td class="px-2 py-2"><?php if ((int) $l['part_id'] > 0 && (int) $l['work_order_id'] > 0): ?><a <?php echo gtinv_nav('gtot_orden', ['id' => (int) $l['work_order_id'], 'tab' => 'materiales']); ?> class="text-tertiary hover:underline">OT <?php echo s((string) ($l['orden_codigo'] ?: '#' . $l['work_order_id'])); ?></a><?php if ((string) ($l['orden_matricula'] ?? '') !== ''): ?> <span class="text-xs text-secondary">· <?php echo s((string) $l['orden_matricula']); ?></span><?php endif; ?><?php if ($l['pieza_estado']): ?> <span class="text-xs text-secondary">· <?php echo s(gt_part_supply_status_label((string) $l['pieza_estado'])); ?></span><?php endif; ?><?php else: ?><span class="text-secondary">Almacén</span><?php endif; ?></td>
                        <td class="px-2 py-2 text-right"><?php echo s(gtinv_cant($l['quantity'])); ?></td>
                        <td class="px-2 py-2 text-right <?php echo $lleno ? 'text-emerald-700 font-bold' : ($rec > 0 ? 'text-amber-700' : 'text-secondary'); ?>"><?php echo s(gtinv_cant($rec)); ?></td>
                        <?php if ($gtpCostes): ?><td class="px-2 py-2 text-right"><?php echo s(gtinv_dinero((float) $l['unit_cost'])); ?></td><td class="px-2 py-2 text-right font-bold"><?php echo s(gtinv_dinero((float) $l['line_total'])); ?></td><?php endif; ?>
                        <td class="px-2 py-2 text-right whitespace-nowrap">
                            <?php if ($gtpBorrador): ?>
                                <details class="inline-block text-left"><summary class="cursor-pointer label-mono text-[10px] text-tertiary">Editar</summary>
                                    <form <?php echo gtinv_form('gtcmp_pedido', 'cmp_linea_guardar', $gtpQ); ?> class="mt-2 flex flex-wrap items-end gap-2">
                                        <?php echo $gtpHidden; ?><input type="hidden" name="item_id" value="<?php echo (int) $l['id']; ?>">
                                        <input name="cantidad" value="<?php echo s(gtinv_cant($l['quantity'])); ?>" inputmode="decimal" aria-label="Cantidad" class="<?php echo s(ui_field_classes('text', 'sm')); ?> w-20">
                                        <?php if ($gtpCostes): ?><input name="coste" value="<?php echo s(rtrim(rtrim(number_format((float) $l['unit_cost'], 4, '.', ''), '0'), '.')); ?>" inputmode="decimal" aria-label="Coste" class="<?php echo s(ui_field_classes('text', 'sm')); ?> w-24"><?php endif; ?>
                                        <input name="supplier_reference" value="<?php echo s((string) ($l['supplier_reference'] ?? '')); ?>" placeholder="Ref. proveedor" aria-label="Referencia del proveedor" class="<?php echo s(ui_field_classes('text', 'sm')); ?> w-32">
                                        <button type="submit" class="<?php echo s($gtpBtn2); ?>">Guardar</button>
                                    </form>
                                </details>
                                <form <?php echo gtinv_form('gtcmp_pedido', 'cmp_linea_eliminar', $gtpQ); ?> class="inline"><?php echo $gtpHidden; ?><input type="hidden" name="item_id" value="<?php echo (int) $l['id']; ?>"><button type="submit" class="ml-2 text-secondary hover:text-red-600" aria-label="Quitar línea"><i <?php echo core_icon_attrs('trash-2', 'h-4 w-4'); ?>></i></button></form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($gtpP['lineas'] === []): ?><tr><td colspan="8" class="px-2 py-6 text-center text-secondary">El pedido no tiene líneas todavía.</td></tr><?php endif; ?>
            </tbody>
            <?php if ($gtpCostes && $gtpP['lineas'] !== []): ?><tfoot><tr><th colspan="6" class="px-2 py-2 text-right label-mono text-[10px] text-secondary">Total sin IVA</th><th class="px-2 py-2 text-right"><?php echo s(gtinv_dinero((float) $gtpP['total_cost'])); ?></th><th></th></tr></tfoot><?php endif; ?>
        </table></div>
        <?php if ($gtpBorrador): $gtpOpc = array_values(array_filter(gtcat_opciones($pdo), static fn ($o) => (int) $o['es_servicio'] === 0)); ?>
            <form <?php echo gtinv_form('gtcmp_pedido', 'cmp_linea_guardar', $gtpQ); ?> data-guia="pc-anadir" class="grid grid-cols-1 md:grid-cols-6 gap-3 items-end border-t border-secondary/10 pt-4">
                <?php echo $gtpHidden; ?>
                <div class="md:col-span-2"><label class="<?php echo s($gtpLabel); ?>" for="gtp-lp">Pieza del catálogo</label><select id="gtp-lp" name="pieza_id" data-core-select class="<?php echo s(ui_field_classes('select')); ?>"><option value="0">— o escribe la descripción —</option><?php foreach ($gtpOpc as $o): ?><option value="<?php echo (int) $o['id']; ?>"><?php echo s($o['referencia'] . ' · ' . $o['nombre'] . ' (stock ' . gtinv_cant($o['stock_actual']) . ')'); ?></option><?php endforeach; ?></select></div>
                <div><label class="<?php echo s($gtpLabel); ?>" for="gtp-ld">Descripción libre</label><input id="gtp-ld" name="descripcion" maxlength="190" class="<?php echo s($gtpIn); ?>"></div>
                <div><label class="<?php echo s($gtpLabel); ?>" for="gtp-lq">Cantidad</label><input id="gtp-lq" name="cantidad" inputmode="decimal" required class="<?php echo s($gtpIn); ?>"></div>
                <?php if ($gtpCostes): ?><div><label class="<?php echo s($gtpLabel); ?>" for="gtp-lc">Coste ud. (vacío = tarifa)</label><input id="gtp-lc" name="coste" inputmode="decimal" class="<?php echo s($gtpIn); ?>"></div><?php endif; ?>
                <button type="submit" class="<?php echo s($gtpBtn); ?>"><i <?php echo core_icon_attrs('plus', 'h-4 w-4'); ?>></i>Añadir línea</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if ($gtpRecibible && $gtpP['lineas'] !== []): ?>
        <form <?php echo gtinv_form('gtcmp_pedido', 'cmp_recibir', $gtpQ); ?> class="<?php echo s($gtpCard); ?>" data-guia="pc-recibir">
            <?php echo $gtpHidden; ?>
            <?php echo $gtpTitulo('Recepción', 'Recibir mercancía', 'Pon lo que ha llegado (por defecto, todo lo pendiente). La reposición entra al almacén; las piezas de órdenes quedan «Recibida» en su orden y se avisa al cliente.'); ?>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div><label class="<?php echo s($gtpLabel); ?>" for="gtp-ra">Nº de albarán</label><input id="gtp-ra" name="albaran" maxlength="80" class="<?php echo s($gtpIn); ?>"></div>
                <div><label class="<?php echo s($gtpLabel); ?>" for="gtp-rf">Fecha</label><input id="gtp-rf" name="fecha" type="date" value="<?php echo s(date('Y-m-d')); ?>" class="<?php echo s($gtpIn); ?>"></div>
                <div><label class="<?php echo s($gtpLabel); ?>" for="gtp-rn">Nota</label><input id="gtp-rn" name="nota" maxlength="255" class="<?php echo s($gtpIn); ?>"></div>
            </div>
            <div class="overflow-x-auto"><table class="w-full text-sm">
                <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-2 py-2">Pieza</th><th class="px-2 py-2">Destino</th><th class="px-2 py-2 text-right">Pendiente</th><th class="px-2 py-2 text-right">Recibo ahora</th></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php foreach ($gtpP['lineas'] as $l): $pend = max(0.0, (float) $l['quantity'] - (float) $l['cantidad_recibida']); if ($pend <= 0) { continue; } ?>
                        <tr>
                            <td class="px-2 py-2 text-primary"><?php echo s((string) $l['part_name']); ?></td>
                            <td class="px-2 py-2 text-secondary"><?php echo (int) $l['part_id'] > 0 ? 'OT ' . s((string) ($l['orden_codigo'] ?: '#' . $l['work_order_id'])) . ((string) ($l['orden_matricula'] ?? '') !== '' ? ' · ' . s((string) $l['orden_matricula']) : '') : ((int) ($l['cat_pieza_id'] ?? 0) > 0 ? 'Entrada al almacén' : 'Sin catálogo (no entra al stock)'); ?></td>
                            <td class="px-2 py-2 text-right"><?php echo s(gtinv_cant($pend)); ?></td>
                            <td class="px-2 py-2 text-right"><input name="recibir[<?php echo (int) $l['id']; ?>]" value="<?php echo s(gtinv_cant($pend)); ?>" inputmode="decimal" aria-label="Recibido de <?php echo s((string) $l['part_name']); ?>" class="<?php echo s(ui_field_classes('text', 'sm')); ?> w-24 text-right"></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
            <div class="flex justify-end"><button type="submit" class="<?php echo s($gtpBtn); ?>"><i <?php echo core_icon_attrs('check', 'h-4 w-4'); ?>></i>Registrar recepción</button></div>
        </form>
    <?php endif; ?>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <?php if (in_array($gtpEstado, ['draft', 'sent', 'partial'], true)): ?>
            <form <?php echo gtinv_form('gtcmp_pedido', 'cmp_pedido_guardar', $gtpQ); ?> class="<?php echo s($gtpCard); ?>" data-guia="pc-entrega">
                <?php echo $gtpHidden; ?>
                <?php echo $gtpTitulo('Datos', 'Entrega y observaciones'); ?>
                <div><label class="<?php echo s($gtpLabel); ?>" for="gtp-pe">Entrega prevista</label><input id="gtp-pe" name="expected_at" type="date" value="<?php echo s($gtpP['expected_at'] ? date('Y-m-d', strtotime((string) $gtpP['expected_at'])) : ''); ?>" class="<?php echo s($gtpIn); ?>"></div>
                <div><label class="<?php echo s($gtpLabel); ?>" for="gtp-pn">Observaciones para el proveedor</label><textarea id="gtp-pn" name="notas" rows="3" class="<?php echo s(ui_field_classes('textarea')); ?>"><?php echo s((string) ($gtpP['notes'] ?? '')); ?></textarea></div>
                <div class="flex justify-end"><button type="submit" class="<?php echo s($gtpBtn2); ?>">Guardar</button></div>
            </form>
        <?php endif; ?>
        <?php if ($gtpEstado !== 'cancelled' && $gtpCostes): ?>
            <form <?php echo gtinv_form('gtcmp_pedido', 'cmp_factura', $gtpQ); ?> class="<?php echo s($gtpCard); ?>" data-guia="pc-factura">
                <?php echo $gtpHidden; ?>
                <?php echo $gtpTitulo('Facturación', 'Factura del proveedor', 'Anota su factura para comparar el coste real con el del pedido (' . gtinv_dinero((float) $gtpP['total_cost']) . ').'); ?>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div><label class="<?php echo s($gtpLabel); ?>" for="gtp-fn">Nº de factura</label><input id="gtp-fn" name="factura_numero" value="<?php echo s((string) ($gtpP['factura_numero'] ?? '')); ?>" maxlength="80" class="<?php echo s($gtpIn); ?>"></div>
                    <div><label class="<?php echo s($gtpLabel); ?>" for="gtp-ff">Fecha</label><input id="gtp-ff" name="factura_fecha" type="date" value="<?php echo s((string) ($gtpP['factura_fecha'] ?? '')); ?>" class="<?php echo s($gtpIn); ?>"></div>
                    <div><label class="<?php echo s($gtpLabel); ?>" for="gtp-fi">Importe sin IVA (€)</label><input id="gtp-fi" name="factura_importe" inputmode="decimal" value="<?php echo $gtpP['factura_importe'] !== null ? s((string) $gtpP['factura_importe']) : ''; ?>" class="<?php echo s($gtpIn); ?>"></div>
                </div>
                <div><label class="<?php echo s($gtpLabel); ?>" for="gtp-fx">Notas</label><input id="gtp-fx" name="factura_notas" value="<?php echo s((string) ($gtpP['factura_notas'] ?? '')); ?>" class="<?php echo s($gtpIn); ?>"></div>
                <div class="flex justify-end"><button type="submit" class="<?php echo s($gtpBtn2); ?>">Guardar factura</button></div>
            </form>
        <?php endif; ?>
    </div>

    <?php
    // La factura lleva precios: solo la ve (y la sube) quien puede ver costes.
    $gtpTiposDoc = array_filter(gtcmp_documento_tipos(), static fn ($k) => $k !== 'factura' || $gtpCostes, ARRAY_FILTER_USE_KEY);
    $gtpDocs = array_values(array_filter((array) ($gtpP['documentos'] ?? []), static fn ($d) => isset($gtpTiposDoc[(string) $d['tipo']])));
    ?>
    <div class="<?php echo s($gtpCard); ?>" data-guia="pc-documentos" data-gtcmp-documentos="1">
        <?php echo $gtpTitulo('Documentos', 'Factura y albaranes del proveedor', 'Adjunta el PDF (o una foto) que te manda el proveedor para tenerlo junto al pedido.'); ?>
        <?php if ($gtpDocs !== []): ?>
            <ul class="divide-y divide-secondary/10 text-sm">
                <?php foreach ($gtpDocs as $d): ?>
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2">
                        <span class="min-w-0 flex items-center gap-2">
                            <span class="<?php echo s(ui_badge_classes('neutral')); ?> inline-flex"><?php echo s(gtcmp_documento_tipos()[(string) $d['tipo']] ?? (string) $d['tipo']); ?></span>
                            <a href="<?php echo s(app_path((string) $d['ruta'])); ?>" target="_blank" rel="noopener" hx-boost="false" class="truncate font-semibold text-tertiary hover:underline"><?php echo s((string) $d['nombre']); ?></a>
                            <span class="text-[11px] text-secondary"><?php echo s(gtinv_fecha((string) $d['created_at'])); ?></span>
                        </span>
                        <form <?php echo gtinv_form('gtcmp_pedido', 'cmp_documento_eliminar', $gtpQ); ?> hx-confirm="¿Quitar este documento del pedido?"><?php echo $gtpHidden; ?><input type="hidden" name="documento_id" value="<?php echo (int) $d['id']; ?>"><button type="submit" class="label-mono text-[10px] text-red-700 hover:underline">Quitar</button></form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="text-sm text-secondary">Aún no hay documentos adjuntos.</p>
        <?php endif; ?>
        <form <?php echo gtinv_form('gtcmp_pedido', 'cmp_documento_subir', $gtpQ, true); ?> class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end border-t border-secondary/10 pt-4">
            <?php echo $gtpHidden; ?>
            <div><label class="<?php echo s($gtpLabel); ?>" for="gtp-dt">Tipo</label><select id="gtp-dt" name="tipo" class="<?php echo s(ui_field_classes('select')); ?>"><?php foreach ($gtpTiposDoc as $k => $l): ?><option value="<?php echo s($k); ?>"><?php echo s($l); ?></option><?php endforeach; ?></select></div>
            <div class="md:col-span-2"><label class="<?php echo s($gtpLabel); ?>" for="gtp-df">PDF o foto</label><input id="gtp-df" name="documento" type="file" required accept="application/pdf,.pdf,image/*" class="block w-full text-sm text-secondary"></div>
            <div class="flex justify-end"><button type="submit" class="<?php echo s($gtpBtn2); ?>"><i <?php echo core_icon_attrs('upload', 'h-4 w-4'); ?>></i>Adjuntar</button></div>
        </form>
    </div>

    <?php if ($gtpP['recepciones'] !== []): ?>
        <div class="<?php echo s($gtpCard); ?>" data-guia="pc-recepciones">
            <?php echo $gtpTitulo('Trazabilidad', 'Recepciones'); ?>
            <table class="w-full text-sm">
                <thead><tr class="label-mono text-[9px] text-secondary text-left border-b border-secondary/10"><th class="px-2 py-2">Fecha</th><th class="px-2 py-2">Albarán</th><th class="px-2 py-2 text-right">Unidades</th><th class="px-2 py-2">Nota</th></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php foreach ($gtpP['recepciones'] as $r): ?><tr><td class="px-2 py-2"><?php echo s(gtinv_fecha($r['fecha'])); ?></td><td class="px-2 py-2"><?php echo s((string) ($r['albaran'] ?: '—')); ?></td><td class="px-2 py-2 text-right"><?php echo s(gtinv_cant($r['unidades'])); ?></td><td class="px-2 py-2 text-secondary"><?php echo s((string) ($r['nota'] ?? '')); ?></td></tr><?php endforeach; ?>
                </tbody>
            </table>
            <?php if ((int) $gtpP['supplier_id'] > 0): ?><p class="text-xs text-secondary">¿Algo llegó mal? <a <?php echo gtinv_nav('gtcmp_devoluciones', ['supplier_id' => (int) $gtpP['supplier_id'], 'pedido_id' => $gtpId]); ?> class="text-tertiary hover:underline">Registrar una devolución</a>.</p><?php endif; ?>
        </div>
    <?php endif; ?>

    <template data-gtcmp-hoja="1"><?php echo gtcmp_pedido_html($pdo, $gtpP, $gtpCostes); ?></template>
</div>
<script data-fragment-script="gtcmp-pedido-imprimir">
(() => {
    const root = document.querySelector('[data-gtcmp-pedido="<?php echo $gtpId; ?>"]');
    if (!root || root.dataset.gtcmpBound === '1') return;
    root.dataset.gtcmpBound = '1';
    root.addEventListener('click', (ev) => {
        const b = ev.target instanceof Element ? ev.target.closest('[data-gtcmp-imprimir]') : null;
        if (!b) return;
        const tpl = root.querySelector('template[data-gtcmp-hoja]');
        const w = window.open('', '_blank');
        if (!tpl || !w) return;
        const css = 'body{font:12px/1.45 system-ui,sans-serif;color:#111;margin:24px}h1{font-size:20px;margin:0}h2{font-size:14px;margin:18px 0 6px;border-bottom:1px solid #ccc;padding-bottom:3px}.sub{color:#555;font-size:11px}table{border-collapse:collapse;width:100%;margin-top:6px}th,td{border:1px solid #ddd;padding:4px 6px;text-align:left;vertical-align:top}th{background:#f3f3f3}p{margin:2px 0}';
        w.document.write('<!doctype html><html lang="es"><head><meta charset="utf-8"><style>' + css + '</style></head><body>' + tpl.innerHTML + '</body></html>');
        w.document.close();
        w.document.title = <?php echo json_encode('Pedido ' . (string) $gtpP['public_code'], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        w.focus();
        setTimeout(() => w.print(), 300);
    });
})();
</script>
<?php echo gtinv_select_script(); ?>
