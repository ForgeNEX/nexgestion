<?php
/**
 * GOOGLE BUSINESS · radar_informe — informe semanal del radar en lenguaje
 * natural con los datos reales de la ficha: resumen redactado con IA,
 * keywords con evolución, comparativa de competidores, alertas abiertas y
 * oportunidades priorizadas. Documento standalone IMPRIMIBLE (gb_pdf_shell);
 * la vista lo abre con hx-boost="false" target="_blank". Emite HTML y return.
 */
require_once __DIR__ . '/_guard.php';
$guard = gb_action_bootstrap(__FILE__, ['gb_radar.ver'], ['POST']);
if (!$guard['ok']) return $guard;
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/export.php';
require_once __DIR__ . '/../includes/ai.php';
require_once __DIR__ . '/../includes/radar.php';

$pdo       = $GLOBALS['pdo'];
$listingId = (int)($_POST['listing_id'] ?? 0);
$listing   = gb_listing($listingId);
if (!$listing) {
    return gb_action_respond(['ok' => false, 'type' => 'error', 'msg' => 'La ficha no existe o fue eliminada.']);
}

$config = gb_radar_config($listingId);
$hace7  = date('Y-m-d', strtotime('-7 days'));

// ── Datos reales ─────────────────────────────────────────────────────────────
$st = $pdo->prepare('SELECT * FROM gb_keywords WHERE listing_id = ? AND activo = 1 ORDER BY volumen DESC');
$st->execute([$listingId]);
$keywords = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$st = $pdo->prepare('SELECT * FROM gb_competidores WHERE listing_id = ? AND activo = 1 ORDER BY num_reviews DESC');
$st->execute([$listingId]);
$competidores = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$st = $pdo->prepare('SELECT * FROM gb_alertas WHERE listing_id = ? AND leida = 0 ORDER BY created_at DESC LIMIT 12');
$st->execute([$listingId]);
$alertas = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$st = $pdo->prepare("SELECT * FROM gb_recomendaciones WHERE listing_id = ? AND estado = 'nueva' ORDER BY puntuacion DESC LIMIT 8");
$st->execute([$listingId]);
$recos = $st->fetchAll(PDO::FETCH_ASSOC) ?: [];

$st = $pdo->prepare('SELECT * FROM gb_radar_runs WHERE listing_id = ? ORDER BY fecha DESC LIMIT 1');
$st->execute([$listingId]);
$ultimoRun = $st->fetch(PDO::FETCH_ASSOC) ?: null;

// Métricas propias para el contexto (reseñas y media).
$st = $pdo->prepare('SELECT COUNT(*), AVG(rating) FROM gb_reviews WHERE listing_id = ?');
$st->execute([$listingId]);
[$numRevProp, $mediaProp] = $st->fetch(PDO::FETCH_NUM) ?: [0, null];

// Posición media y deltas de keywords.
$posSuma = 0; $posN = 0; $stPrev = $pdo->prepare('SELECT posicion FROM gb_rankings WHERE keyword_id = ? AND fecha <= ? ORDER BY fecha DESC LIMIT 1');
foreach ($keywords as $k) { if ($k['posicion'] !== null) { $posSuma += (int)$k['posicion']; $posN++; } }
$posMedia = $posN ? round($posSuma / $posN, 1) : null;

// ── Resumen semanal en lenguaje natural ──────────────────────────────────────
$datos = [
    'ficha'                  => $listing['nombre'] . ' (' . ($listing['categoria_principal'] ?: 'sin categoría') . ')',
    'reseñas propias'        => gb_num($numRevProp) . ($mediaProp !== null ? ' · media ' . number_format((float)$mediaProp, 1, ',', '.') . '★' : ''),
    'keywords vigiladas'     => count($keywords) . ($posMedia !== null ? ' · posición media ' . str_replace('.', ',', (string)$posMedia) : ''),
    'competidores vigilados' => count($competidores),
    'competidor más fuerte'  => $competidores ? $competidores[0]['nombre'] . ' (' . gb_num($competidores[0]['num_reviews']) . ' reseñas, ' . str_replace('.', ',', (string)$competidores[0]['rating']) . '★)' : 'ninguno',
    'alertas sin leer'       => count($alertas),
    'oportunidades abiertas' => count($recos),
    'último análisis'        => $config['ultimo_analisis'] ? gb_datetime_es($config['ultimo_analisis']) : 'nunca',
];
$ia = gb_ai_generate('seo',
    'Redacta el resumen ejecutivo (2 párrafos, en español, tono profesional) del informe semanal del radar de competencia '
    . 'local de esta ficha de Google Business, a partir de los datos facilitados. Cierra con la acción más importante de la semana.',
    ['listing' => $listing, 'datos' => $datos]);
$resumen = !empty($ia['ok']) && trim((string)$ia['texto']) !== '' ? trim((string)$ia['texto'])
         : (string)($ultimoRun['resumen'] ?? 'Sin análisis del radar todavía: pulsa «Analizar ahora» en la vista Radar.');

// ── Cuerpo del documento ─────────────────────────────────────────────────────
$tendencias = gb_tendencias();
$tiposReco  = gb_tipos_recomendacion();

$body  = '<div class="kv">';
foreach ([
    ['Ficha', $listing['nombre']],
    ['Categoría', $listing['categoria_principal'] ?: '—'],
    ['Zona vigilada', ($config['zona'] ?: '—') . ' · radio ' . str_replace('.', ',', (string)$config['radio_km']) . ' km'],
    ['Frecuencia del radar', gb_radar_frecuencias()[$config['frecuencia']]['label'] ?? $config['frecuencia']],
    ['Último análisis', $config['ultimo_analisis'] ? gb_datetime_es($config['ultimo_analisis']) : 'nunca'],
    ['Fuente del último análisis', (string)($ultimoRun['fuente'] ?? '—')],
] as [$kk, $vv]) {
    $body .= '<p><b>' . s((string)$kk) . ':</b> ' . s((string)$vv) . '</p>';
}
$body .= '</div>';

$body .= '<div class="section-title">Resumen de la semana</div>'
       . '<p style="white-space:pre-line;line-height:1.55">' . s($resumen) . '</p>';

// Keywords
$body .= '<div class="section-title">Keywords vigiladas (' . count($keywords) . ')</div>';
if ($keywords) {
    $body .= '<table><thead><tr><th>Keyword</th><th>Origen</th><th>Volumen/mes</th><th>Tendencia</th><th>Dificultad</th><th>Posición</th><th>Hace 7 días</th><th>Señales</th></tr></thead><tbody>';
    foreach ($keywords as $k) {
        $stPrev->execute([(int)$k['id'], $hace7]);
        $prev = $stPrev->fetchColumn();
        $senales = array_filter([
            (int)$k['es_gap'] === 1 ? 'gap' : '',
            (int)$k['estacional'] === 1 ? 'estacional' : '',
            (int)$k['viral'] === 1 ? 'viral' : '',
        ]);
        $body .= '<tr><td>' . s((string)$k['keyword']) . '</td><td>' . s((string)$k['origen']) . '</td>'
               . '<td>' . ($k['volumen'] !== null ? gb_num($k['volumen']) : '—') . '</td>'
               . '<td>' . s($tendencias[(string)$k['tendencia']]['label'] ?? (string)$k['tendencia']) . '</td>'
               . '<td>' . ($k['dificultad'] !== null ? (int)$k['dificultad'] . '/100' : '—') . '</td>'
               . '<td>' . ($k['posicion'] !== null ? '#' . (int)$k['posicion'] : 'sin datos') . '</td>'
               . '<td>' . ($prev !== false && $prev !== null ? '#' . (int)$prev : '—') . '</td>'
               . '<td>' . s(implode(' · ', $senales) ?: '—') . '</td></tr>';
    }
    $body .= '</tbody></table>';
} else {
    $body .= '<p style="color:#64748b">Sin keywords vigiladas todavía.</p>';
}

// Competidores
$body .= '<div class="section-title">Tú frente a la competencia (' . count($competidores) . ' vigilados)</div>';
$body .= '<table><thead><tr><th>Negocio</th><th>Rating</th><th>Reseñas</th><th>Posts/mes</th><th>Completitud</th><th>Distancia</th><th>Origen</th></tr></thead><tbody>';
$postsMesPropio = 0;
try {
    $st = $pdo->prepare("SELECT COUNT(*) FROM gb_posts WHERE listing_id = ? AND estado = 'publicado' AND fecha_publicado >= ?");
    $st->execute([$listingId, date('Y-m-d', strtotime('-30 days'))]);
    $postsMesPropio = (int)$st->fetchColumn();
} catch (Throwable $e) {}
$body .= '<tr class="total-row"><td>' . s((string)$listing['nombre']) . ' (tu ficha)</td>'
       . '<td>' . ($mediaProp !== null ? number_format((float)$mediaProp, 1, ',', '.') . '★' : '—') . '</td>'
       . '<td>' . gb_num($numRevProp) . '</td><td>' . $postsMesPropio . '</td>'
       . '<td>' . (int)$listing['completitud'] . '%</td><td>—</td><td>—</td></tr>';
foreach ($competidores as $c) {
    $body .= '<tr><td>' . s((string)$c['nombre']) . '</td>'
           . '<td>' . ($c['rating'] !== null ? number_format((float)$c['rating'], 1, ',', '.') . '★' : '—') . '</td>'
           . '<td>' . ($c['num_reviews'] !== null ? gb_num($c['num_reviews']) : '—') . '</td>'
           . '<td>' . ($c['posts_mes'] !== null ? (int)$c['posts_mes'] : '—') . '</td>'
           . '<td>' . ($c['completitud'] !== null ? (int)$c['completitud'] . '%' : '—') . '</td>'
           . '<td>' . ($c['distancia_km'] !== null ? number_format((float)$c['distancia_km'], 1, ',', '.') . ' km' : '—') . '</td>'
           . '<td>' . ((int)$c['detectado_auto'] === 1 ? 'Radar' : 'Manual') . '</td></tr>';
}
$body .= '</tbody></table>';

// Alertas
$body .= '<div class="section-title">Alertas sin leer (' . count($alertas) . ')</div>';
if ($alertas) {
    $body .= '<table><thead><tr><th>Fecha</th><th>Tipo</th><th>Prioridad</th><th>Alerta</th></tr></thead><tbody>';
    foreach ($alertas as $a) {
        $body .= '<tr><td>' . s(gb_date_es((string)$a['created_at'])) . '</td><td>' . s((string)$a['tipo']) . '</td>'
               . '<td><span class="badge">' . s((string)$a['prioridad']) . '</span></td>'
               . '<td><b>' . s((string)$a['titulo']) . '</b><br>' . s((string)($a['detalle'] ?? '')) . '</td></tr>';
    }
    $body .= '</tbody></table>';
} else {
    $body .= '<p style="color:#64748b">Sin alertas pendientes. Todo revisado.</p>';
}

// Oportunidades
$body .= '<div class="section-title">Oportunidades priorizadas (' . count($recos) . ')</div>';
if ($recos) {
    $body .= '<table><thead><tr><th>Puntuación</th><th>Tipo</th><th>Prioridad</th><th>Recomendación</th></tr></thead><tbody>';
    foreach ($recos as $r) {
        $body .= '<tr><td><b>' . (int)$r['puntuacion'] . '/100</b></td>'
               . '<td>' . s($tiposReco[(string)$r['tipo']]['label'] ?? (string)$r['tipo']) . '</td>'
               . '<td>' . ['1' => 'Alta', '2' => 'Media', '3' => 'Baja'][(string)$r['prioridad']] . '</td>'
               . '<td><b>' . s((string)$r['titulo']) . '</b><br>' . s((string)($r['detalle'] ?? '')) . '</td></tr>';
    }
    $body .= '</tbody></table>';
} else {
    $body .= '<p style="color:#64748b">Sin oportunidades abiertas: ejecuta un análisis para regenerarlas.</p>';
}

echo gb_pdf_shell('Informe semanal del radar · ' . $listing['nombre'], $body, [
    'filters'     => 'Semana ' . date('W/o') . ' · generado el ' . date('d/m/Y H:i'),
    'orientation' => 'portrait',
]);
return;
