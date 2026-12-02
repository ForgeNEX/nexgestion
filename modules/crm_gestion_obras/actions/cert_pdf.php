<?php
/**
 * cert_pdf · Certificado de obra imprimible (go_pdf_shell) con los datos de la
 * empresa (go_settings: go_empresa_*), la obra, la fase certificada, el % de
 * avance, el valor y las evidencias. Emite HTML y hace return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_certificaciones.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/engine.php';

$id   = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$cert = $id > 0 ? go_fetch('go_certificaciones', $id) : null;
if (!$cert) { echo go_pdf_shell('Certificación de obra', '<p>Certificación no encontrada.</p>'); return; }

$obra    = go_fetch('go_obras', (int)$cert['obra_id']) ?? [];
$cliente = go_client_name((int)($obra['client_id'] ?? 0));
$factura = !empty($cert['factura_id']) ? go_fetch('go_facturas', (int)$cert['factura_id']) : null;
$estados = go_estados_certificacion();

// Identidad de la empresa (go_settings del módulo)
$empNombre = (string)go_setting_get('go_empresa_nombre', 'Empresa constructora');
$empCif    = (string)go_setting_get('go_empresa_cif', '');
$empDir    = (string)go_setting_get('go_empresa_direccion', '');
$empTel    = (string)go_setting_get('go_empresa_telefono', '');
$empEmail  = (string)go_setting_get('go_empresa_email', '');

$body = '<div class="filters"><b>' . s($empNombre) . '</b>'
      . ($empCif !== '' ? ' · CIF ' . s($empCif) : '')
      . ($empDir !== '' ? ' · ' . s($empDir) : '')
      . (($empTel !== '' || $empEmail !== '') ? ' · ' . s(trim($empTel . ' ' . $empEmail)) : '')
      . '</div>';

$body .= '<div class="kv">'
    . '<p><b>Nº certificación</b>' . s($cert['numero']) . '</p>'
    . '<p><b>Fecha</b>' . s(go_date_es($cert['fecha'])) . '</p>'
    . '<p><b>Obra</b>' . s(go_obra_label((int)$cert['obra_id'])) . '</p>'
    . '<p><b>Cliente</b>' . s($cliente) . '</p>'
    . '<p><b>Estado</b>' . s($estados[$cert['estado']]['label'] ?? $cert['estado']) . '</p>'
    . '<p><b>Factura ligada</b>' . s($factura ? $factura['numero'] : '—') . '</p>'
    . '</div>';

$body .= '<div class="section-title">Detalle de la certificación</div>'
    . '<table><thead><tr><th>Fase / hito</th><th>% completado</th><th>Valor certificado</th></tr></thead><tbody>'
    . '<tr><td>' . s($cert['fase']) . '</td><td>' . go_pct($cert['pct_completado'], 0) . '</td><td>' . go_money($cert['importe']) . '</td></tr>'
    . '<tr class="total-row"><td colspan="2">Total certificado</td><td>' . go_money($cert['importe']) . '</td></tr>'
    . '</tbody></table>';

if (!empty($cert['evidencias'])) {
    $body .= '<div class="section-title">Evidencias</div><p style="font-size:10.5px;color:#475569">' . s($cert['evidencias']) . '</p>';
}

// Contexto financiero de la obra: certificado acumulado vs contratado
if ($obra) {
    $stAc = $pdo->prepare('SELECT COALESCE(SUM(importe),0) FROM go_certificaciones WHERE obra_id=?');
    $stAc->execute([(int)$cert['obra_id']]);
    $acum = (float)$stAc->fetchColumn();
    $body .= '<div class="section-title">Situación de la obra</div><table><tbody>'
        . '<tr><td>Importe contratado (baseline)</td><td>' . go_money($obra['importe_contratado']) . '</td></tr>'
        . '<tr><td>Certificado acumulado</td><td>' . go_money($acum) . '</td></tr>'
        . '<tr class="total-row"><td>Pendiente de certificar</td><td>' . go_money(max(0, (float)$obra['importe_contratado'] - $acum)) . '</td></tr>'
        . '</tbody></table>';
}

$body .= '<p style="margin-top:24px;font-size:10px;color:#64748b">Certificación emitida por '
       . s($empNombre) . ' conforme al avance real de la obra validado en campo.</p>';

echo go_pdf_shell('Certificación ' . $cert['numero'], $body, ['title' => 'Certificación ' . $cert['numero']]);
return;
