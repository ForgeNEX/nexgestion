<?php
/**
 * Preparar la factura de una orden (§9.1): datos fiscales, líneas reales
 * (mano de obra con horas, tarifa y técnico; piezas usadas con referencia;
 * servicios externos; descuentos; impuestos), descripción facturable separada
 * del historial técnico, trabajos recomendados fuera de la factura, cobro, y
 * envío a Finanzas del core para emitir la factura.
 */
require_once __DIR__ . '/../../../db.php';
require_once __DIR__ . '/../lib/facturacion.php';

$gtfId = (int) ($_GET['id'] ?? $_POST['work_order_id'] ?? 0);
$gtfOk = null;
$gtfError = null;
$gtfMensaje = '';
$gtfBorrador = null;
if (isset($module_action_result) && is_array($module_action_result)) {
    $gtfOk = ($module_action_result['ok'] ?? false) === true;
    $gtfError = $module_action_result['error'] ?? null;
    $gtfMensaje = (string) ($module_action_result['message'] ?? '');
    $gtfBorrador = $module_action_result['borrador'] ?? null;
}
$o = $pdo->prepare('SELECT o.*, v.plate, v.brand, v.model, v.vin, v.mileage FROM mod_gt_work_orders o INNER JOIN mod_gt_vehicles v ON v.id = o.vehicle_id WHERE o.id = ?');
$o->execute([$gtfId]);
$gtfOrden = $o->fetch(PDO::FETCH_ASSOC);
if (!is_array($gtfOrden)) {
    echo '<div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3"><p class="label-mono text-[10px] text-red-700">No se encontró la orden.</p></div>';
    return;
}
if (is_file(__DIR__ . '/../lib/permisos.php')) {
    require_once __DIR__ . '/../lib/permisos.php';
    if (!gt_perm_puede_orden($pdo, $gtfId)) {
        echo gt_perm_aviso_orden();
        return;
    }
}
$gtfReg = gtf_registro($pdo, $gtfId);
$gtfNumero = gtf_numero($pdo, $gtfId);
$gtfCliente = gtf_cliente_fiscal($pdo, (int) $gtfOrden['client_id']);
$gtfLineas = ['lineas' => [], 'totales' => ['base' => 0, 'iva' => 0, 'total' => 0, 'iva_pct' => 21, 'descuentos' => 0]];
try {
    $gtfLineas = gtf_lineas($pdo, $gtfId);
} catch (Throwable $e) {
    error_log('[gestion_taller] gtf_orden lineas: ' . $e->getMessage());
}
$gtfFlujo = gtf_factura_flujo($pdo, $gtfId);
$gtfFactura = trim((string) ($gtfReg['factura_num'] ?? '')) !== '' ? (string) $gtfReg['factura_num'] : trim((string) ($gtfFlujo['cierre_factura_num'] ?? ''));
$gtfSinFactura = trim((string) ($gtfReg['sin_factura_motivo'] ?? '')) !== '' ? (string) $gtfReg['sin_factura_motivo'] : trim((string) ($gtfFlujo['cierre_sin_factura_motivo'] ?? ''));
$gtfEstado = $gtfFactura !== '' ? 'facturada' : ($gtfSinFactura !== '' ? 'sin_factura' : (string) ($gtfReg['estado'] ?? 'pendiente'));
$gtfAj = gtf_ajustes($pdo);
$gtfSettings = gt_settings_get($pdo);
$gtfDesc = $gtfBorrador !== null ? (string) $gtfBorrador : (string) ($gtfReg['descripcion'] ?? '');
$gtfAutorizacion = null;
if (is_file(__DIR__ . '/../lib/orden_flujo.php')) {
    require_once __DIR__ . '/../lib/orden_flujo.php';
    try {
        $fl = gtot_en_uso($pdo, $gtfId);
        if ($fl !== null) {
            $gtfAutorizacion = gtot_autorizada($pdo, $gtfId, $fl);
        }
    } catch (Throwable $e) {
    }
}
$gtfRecos = [];
try {
    $r = $pdo->prepare("SELECT descripcion, urgencia, plazo_fecha, plazo_km FROM mod_gt_veh_recomendaciones WHERE vehicle_id = ? AND estado = 'pendiente' ORDER BY id");
    $r->execute([(int) $gtfOrden['vehicle_id']]);
    $gtfRecos = $r->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (Throwable $e) {
}
$gtfRecoTexto = '';
try {
    $r = $pdo->prepare('SELECT cierre_recomendaciones FROM mod_gt_ot_ordenes WHERE work_order_id = ?');
    $r->execute([$gtfId]);
    $gtfRecoTexto = trim((string) ($r->fetchColumn() ?: ''));
} catch (Throwable $e) {
}
$gtfUrl = static fn (string $op): string => s('router.php?view=gtf_orden&id=' . $gtfId . '&action=' . $op);
$gtfForm = static fn (string $op): string => 'method="post" action="' . $gtfUrl($op) . '" hx-post="' . $gtfUrl($op) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=gtf_orden&amp;id=' . $gtfId . '"';
$gtfHidden = '<input type="hidden" name="work_order_id" value="' . $gtfId . '">';
$gtfNav = static fn (string $r, string $a): string => 'href="' . s($a) . '" hx-get="' . s($r) . '" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="' . s($a) . '"';
$gtfCard = 'bg-surface rounded-lg border border-secondary/10 p-5 space-y-3';
$gtfLabel = 'block ' . ui_field_label_classes('sm');
$gtfDin = static fn ($v): string => number_format((float) $v, 2, ',', '.') . ' €';
$gtfEditable = $gtfEstado !== 'facturada';
?>
<div class="space-y-5" data-module-root="gestion_taller">
    <?php if ($gtfOk === true): ?>
        <div class="bg-emerald-500/10 border border-emerald-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="success" data-feedback-message="<?php echo s($gtfMensaje); ?>"><p class="label-mono text-[10px] text-emerald-700" data-feedback-text="1"><?php echo s($gtfMensaje); ?></p></div>
    <?php elseif ($gtfError): ?>
        <div class="bg-red-500/10 border border-red-500/30 rounded-md px-4 py-3" data-action-feedback="1" data-feedback-type="error" data-feedback-message="<?php echo s((string) $gtfError); ?>"><p class="label-mono text-[10px] text-red-700" data-feedback-text="1"><?php echo s((string) $gtfError); ?></p></div>
    <?php endif; ?>
    <?php $gtfCmp = gtf_presupuesto_vs_orden($pdo, $gtfId); if ($gtfCmp['difiere']): ?>
        <div class="rounded-md border border-amber-500/30 bg-amber-500/10 px-4 py-3 flex flex-wrap items-center justify-between gap-2" data-gtf-presupuesto-difiere="1">
            <p class="text-sm text-primary"><b>La orden ha cambiado desde el presupuesto aprobado:</b> el cliente aprobó <?php echo s(number_format((float) $gtfCmp['aprobado'], 2, ',', '.')); ?> € y ahora suma <?php echo s(number_format($gtfCmp['actual'], 2, ',', '.')); ?> €. Envía una nueva versión del presupuesto (o confírmalo con el cliente) antes de facturar.</p>
            <a <?php echo $gtfNav('router.php?view=gtot_orden&id=' . $gtfId . '&tab=presupuesto', 'admin.php?view=gtot_orden&id=' . $gtfId . '&tab=presupuesto'); ?> class="label-mono text-[10px] text-tertiary hover:underline">Ir al presupuesto</a>
        </div>
    <?php endif; ?>

    <?php ob_start(); ?>
    <div class="flex flex-wrap items-center gap-2" data-guia="gtf-o-acciones">
        <a <?php echo $gtfNav('router.php?view=gtot_orden&id=' . $gtfId, 'admin.php?view=gtot_orden&id=' . $gtfId); ?> class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Abrir orden</a>
        <a <?php echo $gtfNav('router.php?view=gtot_orden&id=' . $gtfId . '&tab=cobro', 'admin.php?view=gtot_orden&id=' . $gtfId . '&tab=cobro'); ?> class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Cobro</a>
        <a <?php echo $gtfNav('router.php?view=gtf_facturacion', 'admin.php?view=gtf_facturacion'); ?> class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Volver</a>
    </div>
    <?php $moduleHeroActionsHtml = trim((string) ob_get_clean()); ?>
    <?php
    $moduleHeroKey = 'default';
    $moduleHeroTitle = 'Facturar ' . $gtfNumero . ' · ' . (string) $gtfOrden['plate'];
    // Un solo vocabulario: la FASE del flujo (sin flujo operativo, el estado del taller).
    require_once __DIR__ . '/../lib/panel_indicadores.php';
    $moduleHeroDescription = (gtf_estados()[$gtfEstado] ?? $gtfEstado) . (gtpi_fases($pdo) !== null ? ' · Fase: ' : ' · Estado del taller: ') . gtpi_etiqueta_orden($pdo, $gtfId, (string) $gtfOrden['status'], $gtfSettings);
    require_once __DIR__ . '/../lib/guia.php'; $moduleHeroActionsHtml = gt_guia_hero($moduleHeroActionsHtml ?? '', 'gtf_orden'); include __DIR__ . '/../../../views/partials/module_hero.php';
    ?>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <section class="<?php echo s($gtfCard); ?>" data-guia="gtf-o-cliente">
            <p class="label-mono text-[10px] text-secondary">Cliente (datos de facturación)</p>
            <p class="font-bold text-primary"><?php echo s($gtfCliente['razon'] !== '' ? $gtfCliente['razon'] : (string) ($gtfCliente['name'] ?? '')); ?></p>
            <p class="text-sm text-primary">NIF/CIF: <?php echo $gtfCliente['nif'] !== '' ? s($gtfCliente['nif']) : '<span class="text-red-700">sin informar</span>'; ?></p>
            <p class="text-sm text-secondary"><?php echo s(trim($gtfCliente['direccion'] . ' ' . $gtfCliente['cp'] . ' ' . $gtfCliente['poblacion']) ?: 'Sin dirección fiscal'); ?></p>
            <?php if ($gtfCliente['nif'] === ''): ?><p class="text-xs text-amber-700">Completa el NIF/CIF en la ficha del cliente antes de emitir la factura.</p><?php endif; ?>
            <a href="admin.php?view=clientes&amp;modo=detalle&amp;id=<?php echo (int) $gtfOrden['client_id']; ?>" hx-get="router.php?view=clientes&amp;modo=detalle&amp;id=<?php echo (int) $gtfOrden['client_id']; ?>" hx-target="#main-content" hx-swap="innerHTML" hx-push-url="admin.php?view=clientes&amp;modo=detalle&amp;id=<?php echo (int) $gtfOrden['client_id']; ?>" class="label-mono text-[10px] text-tertiary hover:underline">Ficha del cliente</a>
        </section>
        <section class="<?php echo s($gtfCard); ?>" data-guia="gtf-o-vehiculo">
            <p class="label-mono text-[10px] text-secondary">Vehículo y autorización</p>
            <p class="font-bold text-primary"><?php echo s(trim((string) $gtfOrden['plate'] . ' · ' . (string) $gtfOrden['brand'] . ' ' . (string) $gtfOrden['model'])); ?></p>
            <p class="text-sm text-secondary">Bastidor: <?php echo s((string) ($gtfOrden['vin'] ?: '—')); ?> · Km: <?php echo s($gtfOrden['mileage'] !== null ? number_format((int) $gtfOrden['mileage'], 0, ',', '.') : '—'); ?></p>
            <?php if ($gtfAutorizacion !== null): ?><p class="text-sm <?php echo $gtfAutorizacion['ok'] ? 'text-emerald-700' : 'text-amber-700'; ?>"><?php echo $gtfAutorizacion['ok'] ? '✓' : '✗'; ?> <?php echo s($gtfAutorizacion['motivo']); ?></p><?php endif; ?>
            <p class="text-sm text-secondary">Cobro: <?php echo s(gt_payment_status_options()[(string) ($gtfOrden['payment_status'] ?? 'pending')] ?? '—'); ?><?php echo (string) ($gtfOrden['payment_method'] ?? '') !== '' ? ' · ' . s(gt_payment_method_options()[(string) $gtfOrden['payment_method']] ?? (string) $gtfOrden['payment_method']) : ''; ?><?php echo $gtfOrden['paid_amount'] !== null ? ' · ' . s($gtfDin($gtfOrden['paid_amount'])) : ''; ?></p>
        </section>
    </div>

    <section class="<?php echo s($gtfCard); ?>" data-guia="gtf-o-lineas">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div><p class="label-mono text-[10px] text-secondary">Líneas de la factura</p><p class="text-xs text-secondary">Salen de la orden: mano de obra y piezas públicas (las canceladas no se cobran), servicios externos y descuentos.</p></div>
            <a <?php echo $gtfNav('router.php?view=gtot_orden&id=' . $gtfId . '&tab=materiales', 'admin.php?view=gtot_orden&id=' . $gtfId . '&tab=materiales'); ?> class="label-mono text-[10px] text-tertiary hover:underline">Corregir en la orden</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead><tr class="label-mono text-[9px] text-secondary text-left"><th class="py-1 pr-3">Tipo</th><th class="py-1 pr-3">Concepto</th><th class="py-1 pr-3">Técnico / ref.</th><th class="py-1 pr-3 text-right">Cant. / horas</th><th class="py-1 pr-3 text-right">Precio / tarifa</th><th class="py-1 pr-3 text-right">Dto.</th><th class="py-1 text-right">Importe</th></tr></thead>
                <tbody class="divide-y divide-secondary/10">
                    <?php if ($gtfLineas['lineas'] === []): ?><tr><td colspan="7" class="py-3 text-secondary text-xs">La orden aún no tiene líneas facturables.</td></tr><?php endif; ?>
                    <?php foreach ($gtfLineas['lineas'] as $l): ?>
                        <tr>
                            <td class="py-1.5 pr-3 label-mono text-[9px] text-secondary"><?php echo s($l['tipo']); ?></td>
                            <td class="py-1.5 pr-3 text-primary"><?php echo s(preg_replace('/^(Mano de obra|Pieza|Servicio externo) · /', '', $l['concepto'])); ?></td>
                            <td class="py-1.5 pr-3 text-xs text-secondary"><?php echo s(trim($l['tecnico'] . ($l['tecnico'] !== '' && $l['referencia'] !== '' ? ' · ' : '') . $l['referencia']) ?: '—'); ?></td>
                            <td class="py-1.5 pr-3 text-right"><?php echo s(rtrim(rtrim(number_format($l['cantidad'], 2, ',', ''), '0'), ',')); ?><?php echo $l['tipo'] === 'Mano de obra' ? ' h' : ''; ?></td>
                            <td class="py-1.5 pr-3 text-right"><?php echo s($gtfDin($l['precio'])); ?></td>
                            <td class="py-1.5 pr-3 text-right"><?php echo $l['descuento_pct'] > 0 ? s(rtrim(rtrim(number_format($l['descuento_pct'], 2, ',', ''), '0'), ',')) . ' %' : '—'; ?></td>
                            <td class="py-1.5 text-right font-semibold"><?php echo s($gtfDin($l['importe'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="flex justify-end">
            <div class="text-sm text-primary text-right space-y-0.5">
                <?php if ((float) $gtfLineas['totales']['descuentos'] > 0): ?><p>Descuentos: −<?php echo s($gtfDin($gtfLineas['totales']['descuentos'])); ?></p><?php endif; ?>
                <p>Base imponible: <strong><?php echo s($gtfDin($gtfLineas['totales']['base'])); ?></strong></p>
                <p>Impuestos (<?php echo s(rtrim(rtrim(number_format((float) $gtfLineas['totales']['iva_pct'], 2, ',', ''), '0'), ',')); ?> %): <strong><?php echo s($gtfDin($gtfLineas['totales']['iva'])); ?></strong></p>
                <p class="text-base">Total: <strong><?php echo s($gtfDin($gtfLineas['totales']['total'])); ?></strong></p>
            </div>
        </div>
    </section>

    <section class="<?php echo s($gtfCard); ?>" data-guia="gtf-o-descripcion">
        <div><p class="label-mono text-[10px] text-secondary">Descripción facturable</p><p class="text-xs text-secondary">Texto profesional que irá en la factura. Es independiente de las notas técnicas: editarlo no cambia el historial del mecánico.</p></div>
        <form <?php echo $gtfForm('fact_descripcion_guardar'); ?> class="space-y-3">
            <?php echo $gtfHidden; ?>
            <textarea name="descripcion" rows="6" <?php echo $gtfEditable ? '' : 'readonly'; ?> placeholder="Sustitución de pastillas de freno delanteras y comprobación del sistema de frenado…" class="<?php echo s(ui_field_classes('textarea')); ?>"><?php echo s($gtfDesc); ?></textarea>
            <?php if ($gtfBorrador !== null): ?><p class="text-xs text-amber-700">Borrador sin guardar.</p><?php endif; ?>
            <?php if (($gtfReg['descripcion_at'] ?? null) && $gtfBorrador === null): ?><p class="label-mono text-[9px] text-secondary">Última edición: <?php echo s((string) $gtfReg['descripcion_at']); ?> · <?php echo s((string) ($gtfReg['editor_nombre'] ?? '')); ?></p><?php endif; ?>
            <?php if ($gtfEditable): ?>
                <div class="flex flex-wrap gap-2">
                    <button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex">Guardar descripción</button>
                    <button type="submit" formaction="<?php echo $gtfUrl('fact_descripcion_generar'); ?>" hx-post="<?php echo $gtfUrl('fact_descripcion_generar'); ?>" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Generar borrador desde tareas y mano de obra</button>
                </div>
            <?php endif; ?>
        </form>
    </section>

    <?php if ($gtfRecos !== [] || $gtfRecoTexto !== ''): ?>
        <section class="<?php echo s($gtfCard); ?>" data-guia="gtf-o-recos">
            <p class="label-mono text-[10px] text-secondary">Trabajos recomendados no ejecutados (no se facturan)</p>
            <?php if ($gtfRecoTexto !== ''): ?><p class="text-sm text-primary whitespace-pre-line"><?php echo s($gtfRecoTexto); ?></p><?php endif; ?>
            <ul class="text-sm text-primary list-disc ml-5"><?php foreach ($gtfRecos as $r): ?><li><?php echo s((string) $r['descripcion']); ?><?php echo $r['plazo_fecha'] ? ' · antes del ' . s(date('d/m/Y', strtotime((string) $r['plazo_fecha']))) : ''; ?><?php echo $r['plazo_km'] ? ' · a los ' . s(number_format((int) $r['plazo_km'], 0, ',', '.')) . ' km' : ''; ?></li><?php endforeach; ?></ul>
        </section>
    <?php endif; ?>

    <section class="<?php echo s($gtfCard); ?>" data-guia="gtf-o-emitir">
        <p class="label-mono text-[10px] text-secondary">Emitir la factura</p>
        <?php if ($gtfEstado === 'facturada'): ?>
            <p class="text-sm text-emerald-700">✓ Facturada: <?php echo s($gtfFactura); ?><?php echo ($gtfReg['factura_fecha'] ?? '') ? ' · ' . s(date('d/m/Y', strtotime((string) $gtfReg['factura_fecha']))) : ''; ?></p>
        <?php elseif ($gtfEstado === 'sin_factura'): ?>
            <p class="text-sm text-secondary">Cerrada sin factura: <?php echo s($gtfSinFactura); ?></p>
        <?php endif; ?>
        <?php if ($gtfEditable): ?>
            <ol class="text-sm text-primary space-y-3 list-decimal ml-5">
                <li data-guia="gtf-o-enviar">
                    <form <?php echo $gtfForm('fact_enviar'); ?> class="inline"><?php echo $gtfHidden; ?><button type="submit" class="<?php echo s(ui_button_classes('primary', 'sm')); ?> inline-flex"><?php echo $gtfEstado === 'preparada' ? 'Volver a enviar a Finanzas' : 'Enviar a Finanzas'; ?></button></form>
                    <span class="text-xs text-secondary">Crea o actualiza el documento del CRM con estas líneas y la descripción, y lo marca como aceptado.</span>
                    <?php if ((int) ($gtfReg['crm_budget_id'] ?? 0) > 0): ?><span class="label-mono text-[10px] text-secondary">Documento CRM #<?php echo (int) $gtfReg['crm_budget_id']; ?></span><?php endif; ?>
                </li>
                <li data-guia="gtf-o-finanzas">
                    Emite la factura en Finanzas:
                    <a <?php echo $gtfNav('router.php?view=' . $gtfAj['vista_presupuestos'], 'admin.php?view=' . $gtfAj['vista_presupuestos']); ?> class="text-tertiary hover:underline">Presupuestos del CRM</a> ·
                    <a <?php echo $gtfNav('router.php?view=' . $gtfAj['vista_facturas'], 'admin.php?view=' . $gtfAj['vista_facturas']); ?> class="text-tertiary hover:underline">Facturas</a>
                </li>
                <li data-guia="gtf-o-registrar">
                    <form <?php echo $gtfForm('fact_registrar'); ?> class="inline-flex flex-wrap items-end gap-2"><?php echo $gtfHidden; ?>
                        <div><label for="gtf-num" class="<?php echo s($gtfLabel); ?>">Nº de factura emitida</label><input id="gtf-num" name="factura_num" required class="<?php echo s(ui_field_classes('text')); ?>"></div>
                        <div><label for="gtf-fec" class="<?php echo s($gtfLabel); ?>">Fecha</label><input id="gtf-fec" type="date" name="factura_fecha" value="<?php echo s(date('Y-m-d')); ?>" class="<?php echo s(ui_field_classes('text')); ?>"></div>
                        <button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Registrar factura</button>
                    </form>
                </li>
            </ol>
            <details class="border-t border-secondary/10 pt-3" data-guia="gtf-o-sin-factura"><summary class="cursor-pointer label-mono text-[10px] text-secondary">Cerrar sin factura</summary>
                <form <?php echo $gtfForm('fact_sin_factura'); ?> class="mt-2 flex flex-wrap items-end gap-2"><?php echo $gtfHidden; ?><div class="grow"><label for="gtf-sf" class="<?php echo s($gtfLabel); ?>">Motivo</label><input id="gtf-sf" name="motivo" required placeholder="Garantía, cortesía, presupuesto rechazado…" class="<?php echo s(ui_field_classes('text')); ?>"></div><button type="submit" class="<?php echo s(ui_button_classes('secondary', 'sm')); ?> inline-flex">Guardar</button></form>
            </details>
        <?php endif; ?>
    </section>
</div>
