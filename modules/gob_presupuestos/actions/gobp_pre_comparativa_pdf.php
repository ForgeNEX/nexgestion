<?php
/**
 * gobp_pre_comparativa_pdf · Documento imprimible (gob_pdf_shell, con la marca real
 * de la empresa) de la COMPARATIVA de un presupuesto:
 *   1) Histórico de versiones del linaje (PEM/PEC por versión y salto entre ellas).
 *   2) Comparación detallada versión A vs versión B (capítulos, partidas y
 *      diferencia por capítulo) si llegan id_a/id_b.
 *   3) Comparativa con presupuestos SIMILARES (mismo tipo de obra) y su media.
 * Nada inventado: si no hay linaje o no hay similares, se dice expresamente.
 * Emite HTML y hace return; (no array), igual que gobp_pre_pdf.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuesto_detalle.exportar', 'gobp_presupuestos.exportar'], ['GET', 'POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';
$pdo = $GLOBALS['pdo'];

$id  = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
$pre = $id > 0 ? gob_fetch('gob_presupuestos', $id) : null;
if (!$pre) { echo gob_pdf_shell('Comparativa de presupuesto', '<p>Presupuesto no encontrado.</p>'); return; }

$idA = (int)($_POST['id_a'] ?? $_GET['id_a'] ?? 0);
$idB = (int)($_POST['id_b'] ?? $_GET['id_b'] ?? 0);

$estados = gobp_estados_presupuesto();
$estadoLabel = fn($e) => (string)($estados[$e]['label'] ?? $e);
$signo = fn(?float $v) => $v === null ? '—' : (($v > 0 ? '+' : '') . gob_money($v));

// ── Cabecera ────────────────────────────────────────────────────────────────
$kv = '<div class="kv">'
    . '<p><b>Presupuesto</b>' . s($pre['numero']) . ' · v' . (int)$pre['version'] . '</p>'
    . '<p><b>Cliente</b>' . s(gob_client_name((int)$pre['client_id'])) . '</p>'
    . '<p><b>Tipo de obra</b>' . s(gob_type_label($pre['tipo_obra'])) . '</p>'
    . '<p><b>Estado</b>' . s($estadoLabel($pre['estado'])) . '</p>'
    . '<p><b>PEM actual</b>' . gob_money($pre['pem']) . '</p>'
    . '<p><b>PEC actual</b>' . gob_money($pre['pec']) . '</p>'
    . '</div>';

$body = '';

// ── 1) Histórico de versiones ───────────────────────────────────────────────
$versiones = gobp_versiones_linaje($pdo, $id);
$body .= '<div class="section-title">Histórico de versiones</div>';
if (count($versiones) < 2) {
    $body .= '<p>Este presupuesto no tiene otras versiones en su linaje: no hay evolución que comparar.</p>';
} else {
    $body .= '<table><thead><tr><th>Versión</th><th>Número</th><th>Fecha</th><th>Estado</th><th>PEM</th><th>PEC</th><th>Salto PEC</th><th>Salto %</th></tr></thead><tbody>';
    foreach ($versiones as $v) {
        $esActual = (int)$v['id'] === $id;
        $body .= '<tr' . ($esActual ? ' class="total-row"' : '') . '>'
              . '<td>v' . (int)$v['version'] . ($esActual ? ' (actual)' : '') . '</td>'
              . '<td>' . s($v['numero']) . '</td>'
              . '<td>' . s(gob_date_es($v['created_at'])) . '</td>'
              . '<td>' . s($estadoLabel($v['estado'])) . '</td>'
              . '<td>' . gob_money($v['pem']) . '</td>'
              . '<td>' . gob_money($v['pec']) . '</td>'
              . '<td>' . $signo($v['delta_pec']) . '</td>'
              . '<td>' . ($v['delta_pec_pct'] === null ? '—' : (($v['delta_pec_pct'] > 0 ? '+' : '') . gob_pct($v['delta_pec_pct'], 1))) . '</td>'
              . '</tr>';
    }
    $primera = $versiones[0];
    $ultima  = $versiones[count($versiones) - 1];
    $totalDelta = round((float)$ultima['pec'] - (float)$primera['pec'], 2);
    $totalPct   = (float)$primera['pec'] > 0 ? round($totalDelta / (float)$primera['pec'] * 100, 1) : null;
    $body .= '<tr class="total-row"><td colspan="6">Variación total v' . (int)$primera['version'] . ' → v' . (int)$ultima['version'] . '</td>'
          . '<td>' . $signo($totalDelta) . '</td>'
          . '<td>' . ($totalPct === null ? '—' : (($totalPct > 0 ? '+' : '') . gob_pct($totalPct, 1))) . '</td></tr>';
    $body .= '</tbody></table>';
}

// ── 2) Comparación detallada A vs B ─────────────────────────────────────────
if ($idA > 0 && $idB > 0 && $idA !== $idB) {
    $a = gob_fetch('gob_presupuestos', $idA);
    $b = gob_fetch('gob_presupuestos', $idB);
    if ($a && $b) {
        /** Capítulos con subtotal y partidas de un presupuesto. */
        $ladoFn = function (int $pid) use ($pdo): array {
            $st = $pdo->prepare('SELECT * FROM gob_presupuesto_capitulos WHERE presupuesto_id=? ORDER BY orden, id');
            $st->execute([$pid]);
            $caps = $st->fetchAll(PDO::FETCH_ASSOC);
            $stP = $pdo->prepare('SELECT * FROM gob_presupuesto_partidas WHERE capitulo_id=? ORDER BY orden, id');
            $out = [];
            foreach ($caps as $c) {
                $stP->execute([(int)$c['id']]);
                $parts = $stP->fetchAll(PDO::FETCH_ASSOC);
                $sub = 0.0; foreach ($parts as $pp) $sub += (float)$pp['importe'];
                $out[(string)$c['nombre']] = ['subtotal' => round($sub, 2), 'partidas' => $parts];
            }
            return $out;
        };
        $ladoA = $ladoFn($idA);
        $ladoB = $ladoFn($idB);

        $body .= '<div class="section-title">Comparación v' . (int)$a['version'] . ' (' . s($a['numero']) . ') vs v' . (int)$b['version'] . ' (' . s($b['numero']) . ')</div>';
        $body .= '<table><thead><tr><th>Capítulo</th><th>v' . (int)$a['version'] . '</th><th>v' . (int)$b['version'] . '</th><th>Diferencia</th></tr></thead><tbody>';
        foreach (array_unique(array_merge(array_keys($ladoA), array_keys($ladoB))) as $nombre) {
            $sa = (float)($ladoA[$nombre]['subtotal'] ?? 0);
            $sb = (float)($ladoB[$nombre]['subtotal'] ?? 0);
            $body .= '<tr><td>' . s($nombre) . '</td><td>' . (isset($ladoA[$nombre]) ? gob_money($sa) : 'No existe')
                  . '</td><td>' . (isset($ladoB[$nombre]) ? gob_money($sb) : 'No existe')
                  . '</td><td>' . $signo(round($sb - $sa, 2)) . '</td></tr>';
        }
        $totA = gobp_calc_totales((float)$a['pem'], (float)$a['gg_pct'], (float)$a['bi_pct'], (float)$a['indirectos_pct'], (float)$a['margen_pct']);
        $totB = gobp_calc_totales((float)$b['pem'], (float)$b['gg_pct'], (float)$b['bi_pct'], (float)$b['indirectos_pct'], (float)$b['margen_pct']);
        $body .= '<tr class="total-row"><td>PEM</td><td>' . gob_money($totA['pem']) . '</td><td>' . gob_money($totB['pem']) . '</td><td>' . $signo(round($totB['pem'] - $totA['pem'], 2)) . '</td></tr>';
        $body .= '<tr class="total-row"><td>PEC</td><td>' . gob_money($totA['pec']) . '</td><td>' . gob_money($totB['pec']) . '</td><td>' . $signo(round($totB['pec'] - $totA['pec'], 2)) . '</td></tr>';
        $body .= '</tbody></table>';

        // Detalle de partidas de cada lado (una tabla por versión)
        foreach ([[$a, $ladoA], [$b, $ladoB]] as [$cab, $lado]) {
            $body .= '<div class="section-title">Detalle v' . (int)$cab['version'] . ' · ' . s($cab['numero']) . '</div>';
            $body .= '<table><thead><tr><th>Capítulo</th><th>Código</th><th>Descripción</th><th>Cant.</th><th>Unitario</th><th>Importe</th></tr></thead><tbody>';
            if (!$lado) $body .= '<tr><td colspan="6">Sin capítulos.</td></tr>';
            foreach ($lado as $nombre => $datos) {
                foreach ($datos['partidas'] as $pp) {
                    $body .= '<tr><td>' . s($nombre) . '</td><td>' . s($pp['codigo']) . '</td><td>' . s($pp['descripcion']) . '</td>'
                          . '<td>' . number_format((float)$pp['cantidad'], 2, ',', '.') . '</td>'
                          . '<td>' . gob_money($pp['precio_unitario']) . '</td><td>' . gob_money($pp['importe']) . '</td></tr>';
                }
                $body .= '<tr class="total-row"><td colspan="5">Subtotal ' . s($nombre) . '</td><td>' . gob_money($datos['subtotal']) . '</td></tr>';
            }
            $body .= '</tbody></table>';
        }
    }
}

// ── 3) Presupuestos similares ───────────────────────────────────────────────
$similares = gobp_presupuestos_similares($pdo, $pre, 12);
$body .= '<div class="section-title">Presupuestos similares (' . s(gob_type_label($pre['tipo_obra'])) . ')</div>';
if (!$similares) {
    $body .= '<p>No hay otros presupuestos de este tipo de obra en el histórico con los que comparar.</p>';
} else {
    $suma = 0.0;
    foreach ($similares as $sim) $suma += (float)$sim['pec'];
    $media = round($suma / count($similares), 2);
    $pec   = round((float)$pre['pec'], 2);
    $difPct = $media > 0 ? round(($pec - $media) / $media * 100, 1) : null;

    $body .= '<table><thead><tr><th>Número</th><th>Cliente</th><th>Fecha</th><th>Estado</th><th>PEM</th><th>PEC</th><th>Dif. vs este</th></tr></thead><tbody>';
    foreach ($similares as $sim) {
        $body .= '<tr><td>' . s($sim['numero']) . '</td>'
              . '<td>' . s(gob_client_name((int)$sim['client_id'])) . '</td>'
              . '<td>' . s(gob_date_es($sim['created_at'])) . '</td>'
              . '<td>' . s($estadoLabel($sim['estado'])) . '</td>'
              . '<td>' . gob_money($sim['pem']) . '</td>'
              . '<td>' . gob_money($sim['pec']) . '</td>'
              . '<td>' . $signo(round($pec - (float)$sim['pec'], 2)) . '</td></tr>';
    }
    $body .= '<tr class="total-row"><td colspan="5">Media de ' . count($similares) . ' presupuesto(s) similares</td>'
          . '<td>' . gob_money($media) . '</td>'
          . '<td>' . ($difPct === null ? '—' : (($difPct > 0 ? '+' : '') . gob_pct($difPct, 1))) . '</td></tr>';
    $body .= '</tbody></table>';
    $body .= '<div class="filters" style="margin-top:10px"><b>Lectura:</b> este presupuesto (' . gob_money($pec) . ') está '
          . ($difPct === null ? 'sin referencia comparable' :
             (abs($difPct) < 0.05 ? 'en línea con la media' :
              (number_format(abs($difPct), 1, ',', '.') . '% por ' . ($difPct > 0 ? 'encima' : 'debajo') . ' de la media')))
          . ' de ' . count($similares) . ' presupuesto(s) del mismo tipo de obra (media ' . gob_money($media) . ').</div>';
}

echo gob_pdf_shell('Comparativa · ' . $pre['numero'], $kv . $body, [
    'title'       => 'Comparativa · ' . $pre['numero'],
    'orientation' => 'landscape',
    'filters'     => 'Linaje de versiones, comparación de versiones y presupuestos similares del mismo tipo de obra',
]);
return;
