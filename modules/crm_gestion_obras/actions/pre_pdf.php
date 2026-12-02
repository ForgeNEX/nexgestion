<?php
/**
 * pre_pdf · Documento imprimible de un presupuesto (cabecera, descomposición
 * PEM→PEC y detalle de capítulos/partidas) con la marca de la empresa.
 * Emite HTML con go_pdf_shell y hace return; (no array).
 */

require_once __DIR__ . '/_guard.php';
$__guard = crm_gestion_obras_action_bootstrap(__FILE__, ['obras_presupuestos.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
// El core puede incluir esta accion en su propio ambito: $pdo no se hereda
// del ambito de la vista. El guard deja la conexion en $GLOBALS['pdo'].
$pdo = $GLOBALS['pdo'] ?? ($pdo ?? null);
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/engine.php';

$id  = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$pre = $id > 0 ? go_fetch('go_presupuestos', $id) : null;
if (!$pre) { echo go_pdf_shell('Presupuesto', '<p>Presupuesto no encontrado.</p>'); return; }

$estados = go_estados_presupuesto();
$tot = go_calc_totales((float)$pre['pem'], (float)$pre['gg_pct'], (float)$pre['bi_pct'], (float)$pre['indirectos_pct'], (float)$pre['margen_pct']);

// Cabecera (datos clave)
$kv = '<div class="kv">'
    . '<p><b>Nº</b>' . s($pre['numero']) . '</p>'
    . '<p><b>Cliente</b>' . s(go_client_name((int)$pre['client_id'])) . '</p>'
    . '<p><b>Tipo de obra</b>' . s(go_type_label($pre['tipo_obra'])) . '</p>'
    . '<p><b>Estado</b>' . s($estados[$pre['estado']]['label'] ?? $pre['estado']) . '</p>'
    . '<p><b>Válido hasta</b>' . s(go_date_es($pre['valido_hasta'])) . '</p>'
    . '<p><b>Fecha</b>' . s(go_date_es($pre['created_at'])) . '</p>'
    . '</div>';

// Detalle de capítulos/partidas
$body = '';
$stCap = $pdo->prepare('SELECT * FROM go_presupuesto_capitulos WHERE presupuesto_id=? ORDER BY orden, id');
$stCap->execute([$id]);
foreach ($stCap->fetchAll(PDO::FETCH_ASSOC) as $cap) {
    $stPar = $pdo->prepare('SELECT * FROM go_presupuesto_partidas WHERE capitulo_id=? ORDER BY orden, id');
    $stPar->execute([(int)$cap['id']]);
    $parts = $stPar->fetchAll(PDO::FETCH_ASSOC);
    $sub = 0.0; foreach ($parts as $p) $sub += (float)$p['importe'];
    $body .= '<div class="section-title">' . s(trim($cap['codigo'] . ' ' . $cap['nombre'])) . '</div>';
    $body .= '<table><thead><tr><th>Código</th><th>Descripción</th><th>Ud.</th><th>Cant.</th><th>Unitario</th><th>Importe</th></tr></thead><tbody>';
    foreach ($parts as $p) {
        $body .= '<tr><td>' . s($p['codigo']) . '</td><td>' . s($p['descripcion']) . '</td><td>' . s($p['unidad']) . '</td>'
              . '<td>' . number_format((float)$p['cantidad'], 2, ',', '.') . '</td>'
              . '<td>' . go_money($p['precio_unitario']) . '</td><td>' . go_money($p['importe']) . '</td></tr>';
    }
    $body .= '<tr class="total-row"><td colspan="5">Subtotal ' . s($cap['nombre']) . '</td><td>' . go_money($sub) . '</td></tr>';
    $body .= '</tbody></table>';
}

// Resumen de totales
$body .= '<div class="section-title">Resumen económico</div><table><tbody>'
      . '<tr><td>Presupuesto de ejecución material (PEM)</td><td>' . go_money($tot['pem']) . '</td></tr>'
      . '<tr><td>Gastos generales (' . go_pct($pre['gg_pct'], 0) . ')</td><td>' . go_money($tot['gg']) . '</td></tr>'
      . '<tr><td>Beneficio industrial (' . go_pct($pre['bi_pct'], 0) . ')</td><td>' . go_money($tot['bi']) . '</td></tr>'
      . '<tr><td>Costes indirectos (' . go_pct($pre['indirectos_pct'], 0) . ')</td><td>' . go_money($tot['indirectos']) . '</td></tr>'
      . '<tr><td>Margen (' . go_pct($pre['margen_pct'], 0) . ')</td><td>' . go_money($tot['margen']) . '</td></tr>'
      . '<tr class="total-row"><td>PEC (presupuesto por contrata)</td><td>' . go_money($tot['pec']) . '</td></tr>'
      . '</tbody></table>';

if (!empty($pre['resumen_ia'])) {
    $body .= '<div class="filters" style="margin-top:12px"><b>Resumen:</b> ' . s($pre['resumen_ia']) . '</div>';
}

echo go_pdf_shell('Presupuesto ' . $pre['numero'], $kv . $body, ['title' => 'Presupuesto ' . $pre['numero']]);
return;
