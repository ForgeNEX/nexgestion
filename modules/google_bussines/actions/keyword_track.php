<?php
/**
 * GOOGLE BUSINESS · keyword_track — «Actualizar posiciones»: SIMULA la medición
 * del día para TODAS las keywords activas de la ficha (el preview no tiene API
 * SEO real; punto de enchufe: sustituir gb_seo_medir_posicion por el driver
 * real). Determinista por (keyword, día): mt_srand(crc32(keyword.fecha)), la
 * nueva posición se desplaza ±1-2 sobre la última medición ANTERIOR a hoy con
 * sesgo por tendencia (subiendo mejora, bajando empeora), clamp 1..30.
 * Idempotente: repetir el mismo día reescribe la fila de hoy (DELETE+INSERT,
 * portable: en MySQL sería REPLACE) y no encadena posicion_anterior.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_seo.editar'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';

$pdo = $GLOBALS['pdo'];

$listingId = (int)($_POST['listing_id'] ?? 0);
$listing   = $listingId ? gb_listing($listingId) : null;
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha indicada no existe.']);
}

$st = $pdo->prepare('SELECT * FROM gb_keywords WHERE listing_id = ? AND activo = 1 ORDER BY id');
$st->execute([$listingId]);
$keywords = $st->fetchAll(PDO::FETCH_ASSOC);
if (!$keywords) {
    return gb_action_respond(['ok' => true, 'medidas' => 0,
        'msg' => 'Esta ficha aún no tiene keywords activas que medir. Añade la primera keyword.']);
}

$hoy   = date('Y-m-d');
$ahora = date('Y-m-d H:i:s');

$stPrev = $pdo->prepare('SELECT posicion FROM gb_rankings WHERE keyword_id = ? AND fecha < ? ORDER BY fecha DESC LIMIT 1');
$stDel  = $pdo->prepare('DELETE FROM gb_rankings WHERE keyword_id = ? AND fecha = ?');
$stIns  = $pdo->prepare('INSERT INTO gb_rankings (keyword_id, fecha, posicion) VALUES (?,?,?)');
$stUpd  = $pdo->prepare('UPDATE gb_keywords SET posicion = ?, posicion_anterior = ?, updated_at = ? WHERE id = ?');

$suben = 0; $bajan = 0; $igual = 0;
foreach ($keywords as $kw) {
    $kid = (int)$kw['id'];

    // Base: última medición ANTERIOR a hoy (así repetir hoy no encadena),
    // si no hay histórico, la posición cacheada; si tampoco, arranque determinista.
    mt_srand(crc32($kw['keyword'] . $hoy));
    $stPrev->execute([$kid, $hoy]);
    $base = $stPrev->fetchColumn();
    if ($base === false || $base === null) {
        $base = $kw['posicion'] !== null ? (int)$kw['posicion'] : mt_rand(8, 22);
    }
    $base = max(1, min(30, (int)$base));

    // Desplazamiento ±1-2 con sesgo por tendencia (posición menor = mejor).
    $mov = mt_rand(1, 2) * (mt_rand(0, 1) ? 1 : -1);
    if ($kw['tendencia'] === 'subiendo') $mov -= 1;   // sesgo a mejorar
    if ($kw['tendencia'] === 'bajando')  $mov += 1;   // sesgo a empeorar
    $nueva = max(1, min(30, $base + $mov));

    // Medición de hoy: DELETE+INSERT (equivale a REPLACE en MySQL; portable total).
    $stDel->execute([$kid, $hoy]);
    $stIns->execute([$kid, $hoy, $nueva]);
    $stUpd->execute([$nueva, $base, $ahora, $kid]);

    if ($nueva < $base) $suben++;
    elseif ($nueva > $base) $bajan++;
    else $igual++;
}

$resumen = count($keywords) . ' keyword' . (count($keywords) === 1 ? '' : 's') . ' medida' . (count($keywords) === 1 ? '' : 's')
         . ': ' . $suben . ' sube' . ($suben === 1 ? '' : 'n')
         . ' · ' . $bajan . ' baja' . ($bajan === 1 ? '' : 'n')
         . ' · ' . $igual . ' sin cambio';
gb_historial_log($listingId, 'sistema', 'Medición de posiciones SEO', null, $resumen);

return gb_action_respond(['ok' => true, 'medidas' => count($keywords),
    'suben' => $suben, 'bajan' => $bajan, 'igual' => $igual,
    'msg' => 'Posiciones actualizadas — ' . $resumen . '.']);
