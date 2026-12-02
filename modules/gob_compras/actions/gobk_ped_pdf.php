<?php
/** ped_pdf · Orden de compra imprimible (gob_pdf_shell): identidad de empresa,
 *  proveedor, obra, líneas con totales y estado del flujo. Emite y return;. */

require_once __DIR__ . '/_guard.php';
$__guard = gob_compras_action_bootstrap(__FILE__, ['gobk_pedidos.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$ped = $id > 0 ? gob_fetch('gob_pedidos', $id) : null;
if (!$ped) { echo gob_pdf_shell('Orden de compra', '<p>Pedido no encontrado.</p>'); return; }

$prov = gob_fetch('gob_proveedores', (int)$ped['proveedor_id']);
$stl  = $pdo->prepare('SELECT l.*, m.codigo AS mat_codigo FROM gob_pedido_lineas l LEFT JOIN gob_materiales m ON m.id = l.material_id WHERE l.pedido_id = ? ORDER BY l.id');
$stl->execute([$id]);
$lineas = $stl->fetchAll();

$empNombre = (string)gob_setting_get('gob_empresa_nombre', 'Empresa constructora');
$empCif    = (string)gob_setting_get('gob_empresa_cif', '');
$empDir    = (string)gob_setting_get('gob_empresa_direccion', '');

$body = '<div class="filters"><b>' . s($empNombre) . '</b>'
      . ($empCif !== '' ? ' · CIF ' . s($empCif) : '')
      . ($empDir !== '' ? ' · ' . s($empDir) : '') . '</div>';

$body .= '<div class="kv">'
    . '<p><b>Nº pedido</b>' . s($ped['numero']) . '</p>'
    . '<p><b>Fecha</b>' . s(gob_date_es($ped['fecha'])) . '</p>'
    . '<p><b>Proveedor</b>' . s($prov['nombre'] ?? '—') . ($prov && $prov['nif'] ? ' (' . s($prov['nif']) . ')' : '') . '</p>'
    . '<p><b>Condiciones</b>' . s((string)($prov['condiciones_pago'] ?? '') ?: '—') . '</p>'
    . '<p><b>Obra destino</b>' . s(gob_obra_label((int)$ped['obra_id']) ?: 'Sin obra') . '</p>'
    . '<p><b>Estado</b>' . s(gobk_estados_pedido()[$ped['estado']]['label'] ?? $ped['estado'])
    . ($ped['recibido_at'] ? ' · recibido ' . s(gob_date_es(substr((string)$ped['recibido_at'], 0, 10))) : '') . '</p>'
    . '</div>';

$body .= '<div class="section-title">Líneas del pedido</div>'
    . '<table><thead><tr><th>Código</th><th>Descripción</th><th style="text-align:right">Cantidad</th><th style="text-align:right">Precio</th><th style="text-align:right">Importe</th></tr></thead><tbody>';
$total = 0.0;
foreach ($lineas as $l) {
    $total += (float)$l['importe'];
    $body .= '<tr><td>' . s((string)($l['mat_codigo'] ?: '—')) . '</td><td>' . s((string)$l['descripcion']) . '</td>'
           . '<td style="text-align:right">' . number_format((float)$l['cantidad'], 2, ',', '.') . '</td>'
           . '<td style="text-align:right">' . gob_money((float)$l['precio']) . '</td>'
           . '<td style="text-align:right">' . gob_money((float)$l['importe']) . '</td></tr>';
}
if (!$lineas) $body .= '<tr><td colspan="5" style="text-align:center;color:#94a3b8">Sin líneas</td></tr>';
$body .= '<tr class="total-row"><td colspan="4" style="text-align:right">Total pedido</td><td style="text-align:right">' . gob_money($total) . '</td></tr>'
       . '</tbody></table>';

$body .= '<p style="margin-top:24px;font-size:10px;color:#64748b">Orden de compra emitida por ' . s($empNombre)
       . '. Los materiales recibidos imputan coste real a la obra en el libro mayor de costes.</p>';

echo gob_pdf_shell('Orden de compra ' . $ped['numero'], $body, ['title' => 'Orden de compra ' . $ped['numero']]);
return;
