<?php
/**
 * gobp_pre_pdf · Documento imprimible de un presupuesto (cabecera, descomposición
 * PEM→PEC y detalle de capítulos/partidas) con la marca de la empresa.
 * Emite HTML con gob_pdf_shell y hace return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuestos.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$pre = $id > 0 ? gob_fetch('gob_presupuestos', $id) : null;
if (!$pre) { echo gob_pdf_shell('Presupuesto', '<p>Presupuesto no encontrado.</p>'); return; }

$estados = gobp_estados_presupuesto();
$tot = gobp_calc_totales((float)$pre['pem'], (float)$pre['gg_pct'], (float)$pre['bi_pct'], (float)$pre['indirectos_pct'], (float)$pre['margen_pct']);

// Cabecera (datos clave)
$kv = '<div class="kv">'
    . '<p><b>Nº</b>' . s($pre['numero']) . '</p>'
    . '<p><b>Cliente</b>' . s(gob_client_name((int)$pre['client_id'])) . '</p>'
    . '<p><b>Tipo de obra</b>' . s(gob_type_label($pre['tipo_obra'])) . '</p>'
    . '<p><b>Estado</b>' . s($estados[$pre['estado']]['label'] ?? $pre['estado']) . '</p>'
    . '<p><b>Válido hasta</b>' . s(gob_date_es($pre['valido_hasta'])) . '</p>'
    . '<p><b>Fecha</b>' . s(gob_date_es($pre['created_at'])) . '</p>'
    . '</div>';

// Detalle de capítulos/partidas
$body = '';
$stCap = $pdo->prepare('SELECT * FROM gob_presupuesto_capitulos WHERE presupuesto_id=? ORDER BY orden, id');
$stCap->execute([$id]);
foreach ($stCap->fetchAll(PDO::FETCH_ASSOC) as $cap) {
    $stPar = $pdo->prepare('SELECT * FROM gob_presupuesto_partidas WHERE capitulo_id=? ORDER BY orden, id');
    $stPar->execute([(int)$cap['id']]);
    $parts = $stPar->fetchAll(PDO::FETCH_ASSOC);
    $sub = 0.0; foreach ($parts as $p) $sub += (float)$p['importe'];
    $body .= '<div class="section-title">' . s(trim($cap['codigo'] . ' ' . $cap['nombre'])) . '</div>';
    $body .= '<table><thead><tr><th>Código</th><th>Descripción</th><th>Ud.</th><th>Cant.</th><th>Unitario</th><th>Importe</th></tr></thead><tbody>';
    foreach ($parts as $p) {
        $body .= '<tr><td>' . s($p['codigo']) . '</td><td>' . s($p['descripcion']) . '</td><td>' . s($p['unidad']) . '</td>'
              . '<td>' . number_format((float)$p['cantidad'], 2, ',', '.') . '</td>'
              . '<td>' . gob_money($p['precio_unitario']) . '</td><td>' . gob_money($p['importe']) . '</td></tr>';
    }
    $body .= '<tr class="total-row"><td colspan="5">Subtotal ' . s($cap['nombre']) . '</td><td>' . gob_money($sub) . '</td></tr>';
    $body .= '</tbody></table>';
}

// Resumen de totales
$body .= '<div class="section-title">Resumen económico</div><table><tbody>'
      . '<tr><td>Presupuesto de ejecución material (PEM)</td><td>' . gob_money($tot['pem']) . '</td></tr>'
      . '<tr><td>Gastos generales (' . gob_pct($pre['gg_pct'], 0) . ')</td><td>' . gob_money($tot['gg']) . '</td></tr>'
      . '<tr><td>Beneficio industrial (' . gob_pct($pre['bi_pct'], 0) . ')</td><td>' . gob_money($tot['bi']) . '</td></tr>'
      . '<tr><td>Costes indirectos (' . gob_pct($pre['indirectos_pct'], 0) . ')</td><td>' . gob_money($tot['indirectos']) . '</td></tr>'
      . '<tr><td>Margen (' . gob_pct($pre['margen_pct'], 0) . ')</td><td>' . gob_money($tot['margen']) . '</td></tr>'
      . '<tr class="total-row"><td>PEC (presupuesto por contrata)</td><td>' . gob_money($tot['pec']) . '</td></tr>'
      . '</tbody></table>';

if (!empty($pre['resumen_ia'])) {
    $body .= '<div class="filters" style="margin-top:12px"><b>Resumen:</b> ' . s($pre['resumen_ia']) . '</div>';
}

echo gob_pdf_shell('Presupuesto ' . $pre['numero'], $kv . $body, ['title' => 'Presupuesto ' . $pre['numero']]);
return;
