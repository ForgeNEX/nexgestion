<?php
/**
 * gobf_fac_pdf · Factura imprimible (gob_pdf_shell) con la marca de la empresa
 * (gob_settings gob_empresa_*): datos fiscales, cliente o proveedor, obra,
 * desglose base + IVA + total (negativos si es rectificativa), forma y
 * condición de pago, vencimiento y textos legales. Emite HTML y return;.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_facturas.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$id  = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$fac = $id > 0 ? gob_fetch('gob_facturas', $id) : null;
if (!$fac) { echo gob_pdf_shell('Factura', '<p>Factura no encontrada.</p>'); return; }

$esEmitida = $fac['direccion'] === 'emitida';
$prov      = !$esEmitida && $fac['proveedor_id'] ? gob_fetch('gob_proveedores', (int)$fac['proveedor_id']) : null;
$cliente   = $esEmitida ? gob_fetch('clients', (int)$fac['client_id']) : null;
$pedido    = !empty($fac['pedido_id']) ? gob_fetch('gob_pedidos', (int)$fac['pedido_id']) : null;
$cert      = !empty($fac['certificacion_id']) ? gob_fetch('gob_certificaciones', (int)$fac['certificacion_id']) : null;
$original  = !empty($fac['rectifica_id']) ? gob_fetch('gob_facturas', (int)$fac['rectifica_id']) : null;

// Identidad de la empresa (gob_settings del módulo)
$empNombre = (string)gob_setting_get('gob_empresa_nombre', 'Empresa constructora');
$empCif    = (string)gob_setting_get('gob_empresa_cif', '');
$empDir    = (string)gob_setting_get('gob_empresa_direccion', '');
$empTel    = (string)gob_setting_get('gob_empresa_telefono', '');
$empEmail  = (string)gob_setting_get('gob_empresa_email', '');
$legales   = (string)gob_setting_get('gob_textos_legales', '');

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
    . '<p><b>Fecha</b>' . s(gob_date_es($fac['fecha'])) . '</p>'
    . '<p><b>Tipo</b>' . s(gobf_direcciones_factura()[$fac['direccion']]['label'] ?? $fac['direccion'])
        . ($original ? ' · rectifica a ' . s($original['numero']) : '') . '</p>'
    . '<p><b>Estado</b>' . s(gobf_estados_factura()[$fac['estado']]['label'] ?? $fac['estado'])
        . ($fac['pagada_at'] ? ' (' . s(gob_datetime_es($fac['pagada_at'])) . ')' : '') . '</p>'
    . '<p><b>' . $contraparte . '</p>'
    . '<p><b>Obra</b>' . s($fac['obra_id'] ? gob_obra_label((int)$fac['obra_id']) : '—') . '</p>'
    . '<p><b>Forma de pago</b>' . s(gob_formas_pago()[$fac['forma_pago']]['label'] ?? $fac['forma_pago']) . '</p>'
    . '<p><b>Vencimiento</b>' . s($fac['vencimiento'] ? gob_date_es($fac['vencimiento']) : '—')
        . ($fac['condicion_pago'] ? ' · ' . s(gobf_condiciones_pago()[$fac['condicion_pago']]['label'] ?? $fac['condicion_pago']) : '') . '</p>'
    . ($cert ? '<p><b>Certificación</b>' . s($cert['numero'] . ' · ' . $cert['fase']) . '</p>' : '')
    . ($pedido ? '<p><b>Pedido ligado</b>' . s($pedido['numero']) . '</p>' : '')
    . '</div>';

$body .= '<div class="section-title">Detalle</div>'
    . '<table><thead><tr><th>Concepto</th><th>Base imponible</th><th>IVA (' . gob_pct($fac['iva_pct'], 0) . ')</th><th>Total</th></tr></thead><tbody>'
    . '<tr><td>' . s((string)($fac['concepto'] ?: 'Servicios de construcción y reforma')) . '</td>'
    . '<td>' . gob_money($fac['base']) . '</td><td>' . gob_money($fac['iva']) . '</td><td>' . gob_money($fac['total']) . '</td></tr>'
    . '<tr class="total-row"><td colspan="3">Total factura</td><td>' . gob_money($fac['total']) . '</td></tr>'
    . '</tbody></table>';

if ($original) {
    $body .= '<p style="margin-top:10px;font-size:10.5px;color:#b91c1c"><b>Factura rectificativa</b>: '
           . 'anula los importes de ' . s($original['numero']) . ' (' . gob_money($original['total']) . ') emitida el '
           . s(gob_date_es($original['fecha'])) . '.</p>';
}

if ($legales !== '') {
    $body .= '<div class="section-title">Información legal</div><p style="font-size:9.5px;color:#64748b">' . s($legales) . '</p>';
}

echo gob_pdf_shell('Factura ' . $fac['numero'], $body, ['title' => 'Factura ' . $fac['numero']]);
return;
