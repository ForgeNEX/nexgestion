<?php
/**
 * NEX Obras · gob_reservas — Genera el CONTRATO PRELIMINAR de reserva (PDF imprimible)
 * de una preventa con los datos de empresa de gob_settings (gob_empresa_nombre,
 * CIF, dirección, condiciones comerciales y textos legales). Marca
 * contrato_generado=1 y emite el documento con gob_pdf_shell (return; no-array).
 *
 * DECISIÓN: esta acción SOLO genera el documento; NUNCA cambia `estado`. La
 * confirmación de la reserva (pendiente → confirmada) es una acción aparte
 * y explícita (gobr_preventa_estado.php / botón "Confirmar" en el listado),
 * a petición del usuario para tener control independiente de cada paso. La
 * numeración del contrato (PV-000X) usa el id de la reserva, no un contador
 * ligado al estado, así que no hay numeración que reasignar al separar ambos
 * pasos.
 */
require_once __DIR__ . '/_guard.php';
$__guard = gob_reservas_action_bootstrap(__FILE__, ['gobr_preventas.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$pv = $id > 0 ? gob_fetch('gob_preventas', $id) : null;
if (!$pv) return ['ok' => false, 'msg' => 'La preventa no existe.', 'type' => 'error'];

$cli = gob_fetch('clients', (int)$pv['client_id']) ?? [];
// gob_oportunidades es de gob_seguimientos: sin el hermano, contrato sin bloque de proyecto
$opp = (!empty($pv['oportunidad_id']) && gob_table_exists($pdo, 'gob_oportunidades'))
    ? gob_fetch('gob_oportunidades', (int)$pv['oportunidad_id']) : null;

// Datos de empresa (gob_settings del módulo). Un contrato es un documento que
// va al CLIENTE: sin razón social configurada se generaba igualmente con el
// hueco «Empresa sin configurar» y era fácil no darse cuenta hasta abrir el
// PDF. Se bloquea aquí, con un mensaje accionable en el propio flujo.
$empNombre = trim((string)gob_setting_get('gob_empresa_nombre', ''));
if ($empNombre === '') {
    return ['ok' => false, 'type' => 'error',
            'msg' => 'Antes de generar el contrato, rellena la razón social en Configuración → Datos de empresa: '
                   . 'el documento va al cliente y saldría sin los datos de tu empresa.'];
}
$empCif    = (string)gob_setting_get('gob_empresa_cif', '');
$empDir    = (string)gob_setting_get('gob_empresa_direccion', '');
$empTel    = (string)gob_setting_get('gob_empresa_telefono', '');
$empEmail  = (string)gob_setting_get('gob_empresa_email', '');
$condCom   = (string)gob_setting_get('gob_condiciones_comerciales', '');
$legal     = (string)gob_setting_get('gob_textos_legales', '');

// gob_pdf_shell (gob_base/includes/export.php) lee la marca gob_empresa_*
// directamente de gob_settings (sembrada por gob_base): no hace falta inyectar
// brand_* en caché como hacía el monolito. El CIF va en el bloque de firmas.

$body  = '<div class="kv">';
$body .= '<p><b>Cliente</b> ' . s((string)($cli['name'] ?? '—')) . '</p>';
$body .= '<p><b>NIF</b> ' . s((string)($cli['nif'] ?? '—')) . '</p>';
$body .= '<p><b>Dirección</b> ' . s((string)($cli['address'] ?? '—')) . '</p>';
$body .= '<p><b>Contacto</b> ' . s(trim((string)($cli['phone'] ?? '') . ' · ' . (string)($cli['email'] ?? ''), ' ·')) . '</p>';
$body .= '<p><b>Fecha de reserva</b> ' . s(gob_date_es($pv['fecha'])) . '</p>';
$body .= '<p><b>Estado</b> ' . s(gobr_estados_preventa()[$pv['estado']]['label'] ?? $pv['estado']) . '</p>';
if ($opp) {
    $body .= '<p><b>Proyecto</b> ' . s((string)$opp['nombre']) . '</p>';
    $body .= '<p><b>Importe estimado</b> ' . s(gob_money($opp['importe_estimado'])) . '</p>';
}
$body .= '</div>';

// Bloque 1: plantilla editable (gob_plantilla_contrato_preventa) con placeholders
// sustituidos por datos REALES de la reserva (nunca texto de ejemplo).
$proyectoTxt = $opp ? ' para el proyecto «' . (string)$opp['nombre'] . '» (' . gob_type_label($opp['tipo_obra']) . ')' : '';
$objeto = gobr_plantilla_contrato_render(gobr_plantilla_contrato_get(), [
    'cliente'  => (string)($cli['name'] ?? 'El cliente'),
    'empresa'  => $empNombre,
    'importe'  => gob_money($pv['importe_senal']),
    'fecha'    => gob_date_es($pv['fecha']),
    'proyecto' => $proyectoTxt,
]);
$body .= '<div class="section-title">1 · Objeto de la reserva</div>';
$body .= '<p>' . nl2br(s($objeto)) . '</p>';

$body .= '<div class="section-title">2 · Señal y forma de pago</div>';
$body .= '<table><thead><tr><th>Concepto</th><th>Forma de pago</th><th>Fecha</th><th style="text-align:right">Importe</th></tr></thead><tbody>'
       . '<tr><td>Señal de reserva</td><td>' . s(gob_formas_pago()[$pv['forma_pago']]['label'] ?? $pv['forma_pago']) . '</td>'
       . '<td>' . s(gob_date_es($pv['fecha'])) . '</td><td style="text-align:right"><b>' . s(gob_money($pv['importe_senal'])) . '</b></td></tr>'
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
       . '<div style="border-top:1px solid #0f172a;padding-top:6px">Fdo.: ' . s($empNombre) . ($empCif !== '' ? ' · CIF ' . s($empCif) : '') . '<br><span style="color:#64748b;font-size:9.5px">' . s($empTel . ($empEmail !== '' ? ' · ' . $empEmail : '')) . '</span></div>'
       . '<div style="border-top:1px solid #0f172a;padding-top:6px">Fdo.: ' . s((string)($cli['name'] ?? 'El cliente')) . '</div>'
       . '</div>';

try {
    $pdo->prepare("UPDATE gob_preventas SET contrato_generado=1 WHERE id=?")->execute([$id]);
    gob_audit('crm', 'gob_preventas', $id, 'contrato');
} catch (Throwable $e) { /* la emisión del documento no debe romperse por el flag */ }

header('Content-Type: text/html; charset=utf-8');
echo gob_pdf_shell('Contrato preliminar de reserva · PV-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT), $body, ['orientation' => 'portrait']);
return;
