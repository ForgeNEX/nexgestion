<?php
require_once __DIR__ . '/_guard.php';
$guard = correduria_seguros_action_bootstrap(__FILE__, ['correduria_facturacion.ver'], ['POST', 'GET']);
if (!$guard['ok']) {
    return $guard;
}
/**
 * FACTURACIÓN · factura formal imprimible (cs_pdf_shell).
 * POST/GET id. Emisor desde Ajustes (brand_*), datos fiscales del cliente,
 * tabla base/IVA/total, plan de pagos si está fraccionada y sello
 * PAGADA / ANULADA en diagonal. Emite el body y termina (no-array).
 */
require_once __DIR__ . '/../includes/export.php';

cs_require('ver');
$id  = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$fac = cs_fetch('cs_facturas', $id);
if (!$fac) { http_response_code(404); echo 'Factura no encontrada.'; return; }

$client = !empty($fac['client_id']) ? cs_fetch('cs_clients', (int)$fac['client_id'], true) : null;
$agente = !empty($fac['agent_id'])  ? cs_fetch('cs_agents', (int)$fac['agent_id'], true)   : null;
$stp = $pdo->prepare('SELECT * FROM cs_factura_pagos WHERE factura_id = ? ORDER BY installment_number');
$stp->execute([$id]);
$plazos = $stp->fetchAll();

$typeL   = cs_invoice_types()[$fac['invoice_type']]['label'] ?? $fac['invoice_type'];
$statusL = cs_invoice_statuses()[$fac['status']]['label'] ?? $fac['status'];
$methodL = $fac['payment_method'] ? (cs_payment_methods()[$fac['payment_method']] ?? $fac['payment_method']) : '—';

// ── Sello diagonal según estado ─────────────────────────────────────────────
$stamp = '';
if ($fac['status'] === 'pagada') {
    $stamp = ['PAGADA', '#059669', $fac['paid_at'] ? 'el ' . cs_date_es($fac['paid_at']) : ''];
} elseif ($fac['status'] === 'anulada') {
    $stamp = ['ANULADA', '#dc2626', ''];
} elseif ($fac['status'] === 'vencida') {
    $stamp = ['VENCIDA', '#ea580c', 'desde el ' . cs_date_es($fac['due_date'])];
}
$stampHtml = '';
if ($stamp) {
    $stampHtml = '<div style="position:absolute;top:120px;right:30px;transform:rotate(-14deg);border:3px solid ' . $stamp[1] . ';color:' . $stamp[1] . ';
                    border-radius:10px;padding:6px 18px;text-align:center;opacity:.85">
                    <div style="font-size:22px;font-weight:800;letter-spacing:.14em">' . s($stamp[0]) . '</div>'
                . ($stamp[2] !== '' ? '<div style="font-size:9px;font-weight:600">' . s($stamp[2]) . '</div>' : '')
                . '</div>';
}

// ── Emisor (Ajustes) y datos fiscales del cliente ───────────────────────────
$brand = cs_setting_get('brand_name', 'NEXGestión Correduría');
$addr  = cs_setting_get('brand_address', '');
$cliDir = $client ? trim(implode(', ', array_filter([
    (string)($client['address'] ?? ''),
    trim(((string)($client['postal_code'] ?? '')) . ' ' . ((string)($client['city'] ?? ''))),
    (string)($client['province'] ?? ''),
])), " ,\t") : '';

$box = fn(string $title, string $inner) =>
    '<div style="flex:1;border:1px solid #e2e8f0;border-radius:8px;padding:10px 12px">
       <div style="font-size:9px;font-weight:700;text-transform:uppercase;letter-spacing:.08em;color:#94a3b8;margin-bottom:5px">' . s($title) . '</div>'
    . $inner . '</div>';

$emisorHtml = '<div style="font-weight:700;font-size:12px">' . s($brand) . '</div>'
            . '<div style="color:#475569;font-size:10px;margin-top:2px">' . s($addr) . '</div>';
$clienteHtml = $client
    ? '<div style="font-weight:700;font-size:12px">' . s(cs_client_name($client)) . '</div>'
      . '<div style="color:#475569;font-size:10px;margin-top:2px">NIF: ' . s((string)($client['nif'] ?: '—')) . '</div>'
      . ($cliDir !== '' ? '<div style="color:#475569;font-size:10px">' . s($cliDir) . '</div>' : '')
      . (!empty($client['email']) ? '<div style="color:#475569;font-size:10px">' . s((string)$client['email']) . '</div>' : '')
    : '<div style="font-weight:700;font-size:12px">' . s((string)($fac['client_name_cache'] ?: '—')) . '</div>';

$body = '<div style="position:relative">' . $stampHtml
      . '<div style="display:flex;gap:14px;margin:6px 0 14px">'
      . $box('Emisor', $emisorHtml)
      . $box('Cliente', $clienteHtml)
      . '</div>';

// ── Datos de la factura ──────────────────────────────────────────────────────
$body .= '<div class="kv">'
      . '<p><b>Nº de factura</b> ' . s((string)$fac['invoice_number']) . ' <span class="badge">' . s($statusL) . '</span></p>'
      . '<p><b>Tipo</b> ' . s($typeL) . '</p>'
      . '<p><b>Fecha de emisión</b> ' . s(cs_date_es($fac['issue_date'])) . '</p>'
      . '<p><b>Vencimiento</b> ' . s(cs_date_es($fac['due_date'])) . '</p>'
      . '<p><b>Póliza asociada</b> ' . s((string)($fac['policy_number_cache'] ?: '—')) . '</p>'
      . '<p><b>Agente</b> ' . s($agente ? cs_agent_name($agente) : '—') . '</p>'
      . '<p><b>Método de pago</b> ' . s($methodL) . '</p>'
      . '<p><b>Fecha de cobro</b> ' . s(cs_date_es($fac['paid_at'])) . '</p>'
      . '</div>';

// ── Detalle económico ────────────────────────────────────────────────────────
$body .= '<div class="section-title">Detalle</div>'
      . '<table><thead><tr><th>Concepto</th><th style="width:90px;text-align:right">Base imponible</th>'
      . '<th style="width:60px;text-align:right">% IVA</th><th style="width:80px;text-align:right">Cuota IVA</th>'
      . '<th style="width:90px;text-align:right">Total</th></tr></thead><tbody>'
      . '<tr><td>' . s((string)$fac['concept']) . '</td>'
      . '<td style="text-align:right">' . s(cs_money($fac['subtotal'])) . '</td>'
      . '<td style="text-align:right">' . s(rtrim(rtrim(number_format((float)$fac['tax_rate'], 2, ',', '.'), '0'), ',')) . ' %</td>'
      . '<td style="text-align:right">' . s(cs_money($fac['tax_amount'])) . '</td>'
      . '<td style="text-align:right">' . s(cs_money($fac['total'])) . '</td></tr>'
      . '<tr class="total-row"><td colspan="4" style="text-align:right">TOTAL FACTURA</td>'
      . '<td style="text-align:right;font-size:12px">' . s(cs_money($fac['total'])) . '</td></tr>'
      . '</tbody></table>';

// ── Plan de pagos (fraccionamiento) ─────────────────────────────────────────
if ($plazos) {
    $plazoL = ['pendiente' => 'Pendiente', 'pagado' => 'Pagado', 'vencido' => 'Vencido'];
    $pag = count(array_filter($plazos, fn($p) => $p['status'] === 'pagado'));
    $body .= '<div class="section-title">Plan de pagos · ' . $pag . '/' . count($plazos) . ' plazos cobrados</div>'
          . '<table><thead><tr><th style="width:50px">Plazo</th><th style="width:90px">Vencimiento</th>'
          . '<th style="width:90px;text-align:right">Importe</th><th style="width:80px">Estado</th><th style="width:90px">Cobrado el</th></tr></thead><tbody>';
    foreach ($plazos as $p) {
        $body .= '<tr><td>' . (int)$p['installment_number'] . ' / ' . count($plazos) . '</td>'
              . '<td>' . s(cs_date_es($p['due_date'])) . '</td>'
              . '<td style="text-align:right">' . s(cs_money($p['amount'])) . '</td>'
              . '<td>' . s($plazoL[$p['status']] ?? $p['status']) . '</td>'
              . '<td>' . s(cs_date_es($p['paid_at'])) . '</td></tr>';
    }
    $body .= '</tbody></table>';
}

if (!empty($fac['notes'])) {
    $body .= '<div class="section-title">Observaciones</div>'
          . '<p style="font-size:10.5px;color:#475569;white-space:pre-line">' . s((string)$fac['notes']) . '</p>';
}
$body .= '<p style="margin-top:14px;font-size:9px;color:#94a3b8">Documento emitido por ' . s($brand)
      . ' en su condición de correduría de seguros. IVA no aplicable a primas de seguro (art. 20.Uno.16º LIVA) salvo indicación en el detalle.</p>'
      . '</div>';

echo cs_pdf_shell('Factura ' . $fac['invoice_number'], $body, ['orientation' => 'portrait']);
return;
