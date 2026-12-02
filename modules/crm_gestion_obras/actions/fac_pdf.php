<?php
/**
 * fac_pdf · Factura imprimible (go_pdf_shell) con la marca de la empresa
 * (go_settings go_empresa_*): datos fiscales, cliente o proveedor, obra,
 * desglose base + IVA + total (negativos si es rectificativa), forma y
 * condición de pago, vencimiento y textos legales. Emite HTML y return;.
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_facturas.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/engine.php';

$id  = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$fac = $id > 0 ? go_fetch('go_facturas', $id) : null;
if (!$fac) { echo go_pdf_shell('Factura', '<p>Factura no encontrada.</p>'); return; }

$esEmitida = $fac['direccion'] === 'emitida';
$prov      = !$esEmitida && $fac['proveedor_id'] ? go_fetch('go_proveedores', (int)$fac['proveedor_id']) : null;
$cliente   = $esEmitida ? go_fetch('clients', (int)$fac['client_id']) : null;
$pedido    = !empty($fac['pedido_id']) ? go_fetch('go_pedidos', (int)$fac['pedido_id']) : null;
$cert      = !empty($fac['certificacion_id']) ? go_fetch('go_certificaciones', (int)$fac['certificacion_id']) : null;
$original  = !empty($fac['rectifica_id']) ? go_fetch('go_facturas', (int)$fac['rectifica_id']) : null;

// Identidad de la empresa (go_settings del módulo)
$empNombre = (string)go_setting_get('go_empresa_nombre', 'Empresa constructora');
$empCif    = (string)go_setting_get('go_empresa_cif', '');
$empDir    = (string)go_setting_get('go_empresa_direccion', '');
$empTel    = (string)go_setting_get('go_empresa_telefono', '');
$empEmail  = (string)go_setting_get('go_empresa_email', '');
$legales   = (string)go_setting_get('go_textos_legales', '');

$body = '<div class="filters"><b>' . s($empNombre) . '</b>'
      . ($empCif !== '' ? ' · CIF ' . s($empCif) : '')
      . ($empDir !== '' ? ' · ' . s($empDir) : '')
      . (($empTel !== '' || $empEmail !== '') ? ' · ' . s(trim($empTel . ' ' . $empEmail)) : '')
      . '</div>';

$contraparte = $esEmitida
    ? ('Cliente</b>' . s($cliente['name'] ?? '—') . (!empty($cliente['nif']) ? ' · ' . s($cliente['nif']) : ''))
    : ('Proveedor</b>' . s($prov['nombre'] ?? '—'));

$body .= '<div class="kv">'
    . '<p><b>Nº factura</b>' . s($fac['numero']) . '</p>'
    . '<p><b>Fecha</b>' . s(go_date_es($fac['fecha'])) . '</p>'
    . '<p><b>Tipo</b>' . s(go_direcciones_factura()[$fac['direccion']]['label'] ?? $fac['direccion'])
        . ($original ? ' · rectifica a ' . s($original['numero']) : '') . '</p>'
    . '<p><b>Estado</b>' . s(go_estados_factura()[$fac['estado']]['label'] ?? $fac['estado'])
        . ($fac['pagada_at'] ? ' (' . s(go_datetime_es($fac['pagada_at'])) . ')' : '') . '</p>'
    . '<p><b>' . $contraparte . '</p>'
    . '<p><b>Obra</b>' . s($fac['obra_id'] ? go_obra_label((int)$fac['obra_id']) : '—') . '</p>'
    . '<p><b>Forma de pago</b>' . s(go_formas_pago()[$fac['forma_pago']]['label'] ?? $fac['forma_pago']) . '</p>'
    . '<p><b>Vencimiento</b>' . s($fac['vencimiento'] ? go_date_es($fac['vencimiento']) : '—')
        . ($fac['condicion_pago'] ? ' · ' . s(go_condiciones_pago()[$fac['condicion_pago']]['label'] ?? $fac['condicion_pago']) : '') . '</p>'
    . ($cert ? '<p><b>Certificación</b>' . s($cert['numero'] . ' · ' . $cert['fase']) . '</p>' : '')
    . ($pedido ? '<p><b>Pedido ligado</b>' . s($pedido['numero']) . '</p>' : '')
    . '</div>';

$body .= '<div class="section-title">Detalle</div>'
    . '<table><thead><tr><th>Concepto</th><th>Base imponible</th><th>IVA (' . go_pct($fac['iva_pct'], 0) . ')</th><th>Total</th></tr></thead><tbody>'
    . '<tr><td>' . s((string)($fac['concepto'] ?: 'Servicios de construcción y reforma')) . '</td>'
    . '<td>' . go_money($fac['base']) . '</td><td>' . go_money($fac['iva']) . '</td><td>' . go_money($fac['total']) . '</td></tr>'
    . '<tr class="total-row"><td colspan="3">Total factura</td><td>' . go_money($fac['total']) . '</td></tr>'
    . '</tbody></table>';

if ($original) {
    $body .= '<p style="margin-top:10px;font-size:10.5px;color:#b91c1c"><b>Factura rectificativa</b>: '
           . 'anula los importes de ' . s($original['numero']) . ' (' . go_money($original['total']) . ') emitida el '
           . s(go_date_es($original['fecha'])) . '.</p>';
}

if ($legales !== '') {
    $body .= '<div class="section-title">Información legal</div><p style="font-size:9.5px;color:#64748b">' . s($legales) . '</p>';
}

echo go_pdf_shell('Factura ' . $fac['numero'], $body, ['title' => 'Factura ' . $fac['numero']]);
return;
