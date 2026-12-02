<?php
/** Descarga PDF de un albarán operativo. No añade datos fiscales ni factura. */

require_once __DIR__ . '/_guard.php';

$guard = erp_logistica_envios_action_bootstrap(__FILE__, ['erp_log_env_albaranes.ver', 'erp_log_env_albaranes.gestionar'], ['GET']);
if (!$guard['ok']) {
    return $guard;
}
require_once __DIR__ . '/../lib.php';

erp_shipping_ensure_schema($pdo);
$deliveryNoteId = (int) ($_GET['delivery_note_id'] ?? 0);
$deliveryNote = erp_shipping_fetch_delivery_note_detail($pdo, $deliveryNoteId);
if (!$deliveryNote) {
    http_response_code(404);
    exit('Albarán no encontrado.');
}

require_once __DIR__ . '/../../../vendor/autoload.php';

$escape = static fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$rows = '';
foreach (($deliveryNote['lines'] ?? []) as $index => $line) {
    $rows .= '<tr><td>' . ($index + 1) . '</td><td><strong>' . $escape($line['product_name'] ?? '') . '</strong></td><td>' . $escape($line['sku'] ?? '') . '</td><td style="text-align:right">' . $escape(erp_catalog_format_quantity($line['quantity'] ?? 0, (int) ($line['quantity_precision'] ?? 2), (string) ($line['unit_symbol'] ?? ''))) . '</td></tr>';
}
$issuedAt = (string) ($deliveryNote['issued_at'] ?? '');
$carrier = (string) (($deliveryNote['carrier'] ?? '') ?: '-');
$trackingCode = (string) (($deliveryNote['tracking_code'] ?? '') ?: '-');
$html = '<!doctype html><html lang="es"><head><meta charset="utf-8"><style>'
    . 'body{font-family:DejaVu Sans,sans-serif;color:#172033;font-size:11px}h1{font-size:24px;margin:0}.head{border-bottom:3px solid #1e40af;padding-bottom:14px;margin-bottom:22px}.muted{color:#64748b}.meta{float:right;text-align:right}.clear{clear:both}.box{background:#f8fafc;border:1px solid #dbe3ef;padding:12px;margin:16px 0}table{width:100%;border-collapse:collapse;margin-top:14px}th{background:#172554;color:#fff;text-align:left;padding:9px;font-size:10px}td{padding:9px;border-bottom:1px solid #dbe3ef}footer{position:fixed;bottom:0;font-size:9px;color:#64748b}'
    . '</style></head><body><div class="head"><div class="meta"><strong>ALBARÁN OPERATIVO</strong><br>' . $escape($deliveryNote['delivery_note_number'] ?? '') . '<br><span class="muted">' . $escape($issuedAt) . '</span></div><h1>Albarán de entrega</h1><p class="muted">Documento logístico. No es factura ni documento fiscal.</p><div class="clear"></div></div>'
    . '<div class="box"><strong>Cliente:</strong> ' . $escape($deliveryNote['client_name'] ?: 'Cliente') . '<br><strong>Pedido:</strong> ' . $escape($deliveryNote['order_number'] ?? '') . '<br><strong>Expedición:</strong> ' . $escape($deliveryNote['shipment_number'] ?? '') . '<br><strong>Almacén:</strong> ' . $escape(($deliveryNote['warehouse_name'] ?? '') . ' · ' . ($deliveryNote['warehouse_code'] ?? '')) . '<br><strong>Transporte:</strong> ' . $escape($carrier) . ' · ' . $escape($trackingCode) . '</div>'
    . '<table><thead><tr><th>#</th><th>Producto</th><th>SKU</th><th style="text-align:right">Cantidad</th></tr></thead><tbody>' . $rows . '</tbody></table>'
    . '<footer>Generado por el ERP logístico · La facturación y cualquier obligación tributaria se gestionan exclusivamente desde Finanzas core.</footer></body></html>';

$dompdf = new \Dompdf\Dompdf(['defaultFont' => 'DejaVu Sans']);
$dompdf->loadHtml($html, 'UTF-8');
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $deliveryNote['delivery_note_number']) . '.pdf"');
echo $dompdf->output();
exit;
