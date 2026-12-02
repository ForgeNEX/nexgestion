<?php
/**
 * gobf_cert_pdf · Certificado de obra imprimible (gob_pdf_shell) con los datos de la
 * empresa (gob_settings: gob_empresa_*), la obra, la fase certificada, el % de
 * avance, el valor y las evidencias. Emite HTML y hace return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_finanzas_action_bootstrap(__FILE__, ['gobf_certificaciones.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
// El core incluye las acciones en su propio ámbito: $pdo NO se hereda. Sin esta
// línea, la sección "Situación de la obra" (que consulta $pdo) reventaba con
// "Undefined variable $pdo" al generar el certificado desde producción.
$pdo = $GLOBALS['pdo'];
gobf_ensure_schema($pdo);

$id   = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$cert = $id > 0 ? gob_fetch('gob_certificaciones', $id) : null;
if (!$cert) { echo gob_pdf_shell('Certificación de obra', '<p>Certificación no encontrada.</p>'); return; }

$obra    = gob_fetch('gob_obras', (int)$cert['obra_id']) ?? [];
$cliente = gob_client_name((int)($obra['client_id'] ?? 0));
$factura = !empty($cert['factura_id']) ? gob_fetch('gob_facturas', (int)$cert['factura_id']) : null;
$estados = gobf_estados_certificacion();

// Identidad de la empresa (gob_settings del módulo)
$empNombre = (string)gob_setting_get('gob_empresa_nombre', 'Empresa constructora');
$empCif    = (string)gob_setting_get('gob_empresa_cif', '');
$empDir    = (string)gob_setting_get('gob_empresa_direccion', '');
$empTel    = (string)gob_setting_get('gob_empresa_telefono', '');
$empEmail  = (string)gob_setting_get('gob_empresa_email', '');

$body = '<div class="filters"><b>' . s($empNombre) . '</b>'
      . ($empCif !== '' ? ' · CIF ' . s($empCif) : '')
      . ($empDir !== '' ? ' · ' . s($empDir) : '')
      . (($empTel !== '' || $empEmail !== '') ? ' · ' . s(trim($empTel . ' ' . $empEmail)) : '')
      . '</div>';

$body .= '<div class="kv">'
    . '<p><b>Nº certificación</b>' . s($cert['numero']) . '</p>'
    . '<p><b>Fecha</b>' . s(gob_date_es($cert['fecha'])) . '</p>'
    . '<p><b>Obra</b>' . s(gob_obra_label((int)$cert['obra_id'])) . '</p>'
    . '<p><b>Cliente</b>' . s($cliente) . '</p>'
    . '<p><b>Estado</b>' . s($estados[$cert['estado']]['label'] ?? $cert['estado']) . '</p>'
    . '<p><b>Factura ligada</b>' . s($factura ? $factura['numero'] : '—') . '</p>'
    . '</div>';

$body .= '<div class="section-title">Detalle de la certificación</div>'
    . '<table><thead><tr><th>Fase / hito</th><th>% completado</th><th>Valor certificado</th></tr></thead><tbody>'
    . '<tr><td>' . s($cert['fase']) . '</td><td>' . gob_pct($cert['pct_completado'], 0) . '</td><td>' . gob_money($cert['importe']) . '</td></tr>'
    . '<tr class="total-row"><td colspan="2">Total certificado</td><td>' . gob_money($cert['importe']) . '</td></tr>'
    . '</tbody></table>';

// Histórico de la doble aprobación interna: quién aprobó y cuándo.
$aprobs = gobf_cert_aprobaciones_map($pdo, [$id])[$id] ?? [];
$body .= '<div class="section-title">Aprobaciones internas (' . count($aprobs) . '/' . GOBF_CERT_APROBACIONES_REQUERIDAS . ')</div>';
if (!$aprobs) {
    $body .= '<p style="font-size:10.5px;color:#b45309">Sin aprobaciones registradas: la certificación aún no puede facturarse.</p>';
} else {
    $body .= '<table><thead><tr><th>Aprobada por</th><th>Fecha y hora</th></tr></thead><tbody>';
    foreach ($aprobs as $ap) {
        $body .= '<tr><td>' . s($ap['nombre']) . '</td><td>' . s(gob_datetime_es($ap['fecha'])) . '</td></tr>';
    }
    $body .= '</tbody></table>';
}

if (!empty($cert['evidencias'])) {
    $body .= '<div class="section-title">Evidencias</div><p style="font-size:10.5px;color:#475569">' . s($cert['evidencias']) . '</p>';
}

// Contexto financiero de la obra: certificado acumulado vs contratado
if ($obra) {
    $stAc = $pdo->prepare('SELECT COALESCE(SUM(importe),0) FROM gob_certificaciones WHERE obra_id=?');
    $stAc->execute([(int)$cert['obra_id']]);
    $acum = (float)$stAc->fetchColumn();
    $body .= '<div class="section-title">Situación de la obra</div><table><tbody>'
        . '<tr><td>Importe contratado (baseline)</td><td>' . gob_money($obra['importe_contratado']) . '</td></tr>'
        . '<tr><td>Certificado acumulado</td><td>' . gob_money($acum) . '</td></tr>'
        . '<tr class="total-row"><td>Pendiente de certificar</td><td>' . gob_money(max(0, (float)$obra['importe_contratado'] - $acum)) . '</td></tr>'
        . '</tbody></table>';
}

$body .= '<p style="margin-top:24px;font-size:10px;color:#64748b">Certificación emitida por '
       . s($empNombre) . ' conforme al avance real de la obra validado en campo.</p>';

echo gob_pdf_shell('Certificación ' . $cert['numero'], $body, ['title' => 'Certificación ' . $cert['numero']]);
return;
