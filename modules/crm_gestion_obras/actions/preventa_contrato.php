<?php
/**
 * CORECONS · D2 CRM — Genera el CONTRATO PRELIMINAR de reserva (PDF imprimible)
 * de una preventa con los datos de empresa de go_settings (go_empresa_nombre,
 * CIF, dirección, condiciones comerciales y textos legales). Marca
 * contrato_generado=1 y emite el documento con go_pdf_shell (return; no-array).
 */
require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_preventas.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/export.php';

$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$pv = $id > 0 ? go_fetch('go_preventas', $id) : null;
if (!$pv) return ['ok' => false, 'msg' => 'La preventa no existe.', 'type' => 'error'];

$cli = go_fetch('clients', (int)$pv['client_id']) ?? [];
$opp = !empty($pv['oportunidad_id']) ? go_fetch('go_oportunidades', (int)$pv['oportunidad_id']) : null;

// Datos de empresa (go_settings del módulo)
$empNombre = (string)go_setting_get('go_empresa_nombre', 'Empresa');
$empCif    = (string)go_setting_get('go_empresa_cif', '');
$empDir    = (string)go_setting_get('go_empresa_direccion', '');
$empTel    = (string)go_setting_get('go_empresa_telefono', '');
$empEmail  = (string)go_setting_get('go_empresa_email', '');
$condCom   = (string)go_setting_get('go_condiciones_comerciales', '');
$legal     = (string)go_setting_get('go_textos_legales', '');

// go_pdf_shell toma la marca de brand_*: inyectamos la identidad de la empresa
// del módulo en la caché de ajustes SOLO para esta petición (no persiste).
$GLOBALS['__go_settings_cache']['brand_name']     = $empNombre;
$GLOBALS['__go_settings_cache']['brand_address']  = trim($empDir . ($empCif !== '' ? ' · CIF ' . $empCif : ''));
$GLOBALS['__go_settings_cache']['brand_logo_url'] = (string)go_setting_get('go_empresa_logo_url', '');

$body  = '<div class="kv">';
$body .= '<p><b>Cliente</b> ' . s((string)($cli['name'] ?? '—')) . '</p>';
$body .= '<p><b>NIF</b> ' . s((string)($cli['nif'] ?? '—')) . '</p>';
$body .= '<p><b>Dirección</b> ' . s((string)($cli['address'] ?? '—')) . '</p>';
$body .= '<p><b>Contacto</b> ' . s(trim((string)($cli['phone'] ?? '') . ' · ' . (string)($cli['email'] ?? ''), ' ·')) . '</p>';
$body .= '<p><b>Fecha de reserva</b> ' . s(go_date_es($pv['fecha'])) . '</p>';
$body .= '<p><b>Estado</b> ' . s(go_estados_preventa()[$pv['estado']]['label'] ?? $pv['estado']) . '</p>';
if ($opp) {
    $body .= '<p><b>Proyecto</b> ' . s((string)$opp['nombre']) . '</p>';
    $body .= '<p><b>Importe estimado</b> ' . s(go_money($opp['importe_estimado'])) . '</p>';
}
$body .= '</div>';

$body .= '<div class="section-title">1 · Objeto de la reserva</div>';
$body .= '<p>' . s((string)($cli['name'] ?? 'El cliente')) . ' entrega a ' . s($empNombre) . ' la cantidad indicada en concepto de <b>señal de reserva</b>'
       . ($opp ? ' para el proyecto «' . s((string)$opp['nombre']) . '» (' . s(go_type_label($opp['tipo_obra'])) . ')' : '')
       . ', a cuenta del importe final que resulte del presupuesto definitivo aceptado.</p>';

$body .= '<div class="section-title">2 · Señal y forma de pago</div>';
$body .= '<table><thead><tr><th>Concepto</th><th>Forma de pago</th><th>Fecha</th><th style="text-align:right">Importe</th></tr></thead><tbody>'
       . '<tr><td>Señal de reserva</td><td>' . s(go_formas_pago()[$pv['forma_pago']]['label'] ?? $pv['forma_pago']) . '</td>'
       . '<td>' . s(go_date_es($pv['fecha'])) . '</td><td style="text-align:right"><b>' . s(go_money($pv['importe_senal'])) . '</b></td></tr>'
       . '</tbody></table>';

$body .= '<div class="section-title">3 · Condiciones particulares</div>';
$body .= '<p>' . nl2br(s((string)($pv['condiciones'] ?: 'Sin condiciones particulares registradas.'))) . '</p>';

if ($condCom !== '') {
    $body .= '<div class="section-title">4 · Condiciones comerciales generales</div><p>' . nl2br(s($condCom)) . '</p>';
}
if ($legal !== '') {
    $body .= '<div class="section-title">Aviso legal</div><p style="color:#64748b;font-size:9.5px">' . nl2br(s($legal)) . '</p>';
}

$body .= '<div style="display:grid;grid-template-columns:1fr 1fr;gap:32px;margin-top:44px">'
       . '<div style="border-top:1px solid #0f172a;padding-top:6px">Fdo.: ' . s($empNombre) . '<br><span style="color:#64748b;font-size:9.5px">' . s($empTel . ($empEmail !== '' ? ' · ' . $empEmail : '')) . '</span></div>'
       . '<div style="border-top:1px solid #0f172a;padding-top:6px">Fdo.: ' . s((string)($cli['name'] ?? 'El cliente')) . '</div>'
       . '</div>';

try {
    $pdo->prepare("UPDATE go_preventas SET contrato_generado=1 WHERE id=?")->execute([$id]);
    go_audit('crm', 'go_preventas', $id, 'contrato');
} catch (Throwable $e) { /* la emisión del documento no debe romperse por el flag */ }

header('Content-Type: text/html; charset=utf-8');
echo go_pdf_shell('Contrato preliminar de reserva · PV-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT), $body, ['orientation' => 'portrait']);
return;
