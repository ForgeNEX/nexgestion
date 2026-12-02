<?php
/**
 * BLOG · blog_post_analyze — analiza estructura y SEO del borrador actual.
 * POST {title, excerpt, content, hashtags} → ['ok'=>true,'score'=>0-100,'checks'=>[
 *   {label, status: ok|warn|bad, hint}
 * ]]. Heurística en PHP puro (sin IA): no depende de saldo/latencia del
 * motor externo, se puede llamar sin límite mientras se escribe.
 */
require_once __DIR__ . '/_guard.php';
$guard = bg_action_bootstrap(__FILE__, ['blog_posts.crear'], ['POST']);
if (!$guard['ok']) {
    return bg_action_out($guard);
}

$title    = trim((string)($_POST['title'] ?? ''));
$excerpt  = trim((string)($_POST['excerpt'] ?? ''));
$hashtags = bg_hashtags_parse((string)($_POST['hashtags'] ?? ''));
$html     = (string)($_POST['content'] ?? '');
$text     = trim((string)preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($html))));
$words    = $text === '' ? 0 : count(preg_split('/\s+/', $text));
$h2Count  = preg_match_all('/<h2[\s>]/i', $html);
$h3Count  = preg_match_all('/<h3[\s>]/i', $html);
$imgTotal = preg_match_all('/<img\b[^>]*>/i', $html, $imgs);
$imgNoAlt = 0;
if ($imgTotal) {
    foreach ($imgs[0] as $tag) {
        if (!preg_match('/\balt\s*=\s*"[^"]+"/i', $tag)) $imgNoAlt++;
    }
}

$checks = [];
$add = function (string $label, string $status, string $hint) use (&$checks) {
    $checks[] = ['label' => $label, 'status' => $status, 'hint' => $hint];
};

// ── Título ───────────────────────────────────────────────────────────────────
$tLen = mb_strlen($title);
if ($title === '') {
    $add('Título', 'warn', 'No hay título: en la portada solo se verá la imagen. Si conectas la web destino puede que no lo necesites, pero para SEO ayuda tener uno.');
} elseif ($tLen < 20) {
    $add('Título', 'warn', "Muy corto ($tLen car.): un título de 40-60 caracteres con la palabra clave principal posiciona mejor.");
} elseif ($tLen > 65) {
    $add('Título', 'warn', "Muy largo ($tLen car.): los buscadores lo recortan a partir de ~60-65 caracteres.");
} else {
    $add('Título', 'ok', "Longitud correcta ($tLen car.).");
}

// ── Extracto / meta descripción ─────────────────────────────────────────────
$eLen = mb_strlen($excerpt);
if ($excerpt === '') {
    $add('Extracto / meta descripción', 'warn', 'Sin extracto: no aparecerá resumen en la portada ni como meta descripción al compartir el enlace.');
} elseif ($eLen < 70) {
    $add('Extracto / meta descripción', 'warn', "Corto ($eLen car.): lo ideal son 120-160 caracteres para aprovechar el espacio en buscadores.");
} elseif ($eLen > 165) {
    $add('Extracto / meta descripción', 'warn', "Largo ($eLen car.): se recorta a partir de ~160 caracteres.");
} else {
    $add('Extracto / meta descripción', 'ok', "Longitud correcta ($eLen car.).");
}

// ── Longitud del contenido ──────────────────────────────────────────────────
if ($words === 0) {
    $add('Contenido', 'bad', 'El artículo está vacío.');
} elseif ($words < 150) {
    $add('Contenido', 'warn', "Solo $words palabras: los artículos que mejor posicionan suelen tener 300+ palabras.");
} elseif ($words < 300) {
    $add('Contenido', 'warn', "$words palabras: aceptable, pero por debajo de las 300+ recomendadas para SEO.");
} else {
    $add('Contenido', 'ok', "$words palabras: buena extensión para posicionar.");
}

// ── Estructura de encabezados ───────────────────────────────────────────────
if ($words > 0 && $h2Count === 0) {
    $add('Estructura (H2/H3)', 'warn', 'No hay ningún H2: divide el contenido en secciones con títulos (botón «H2» del editor) para que se lea y se rastree mejor.');
} elseif ($h2Count === 1 && $words > 400) {
    $add('Estructura (H2/H3)', 'warn', "Solo 1 H2 para $words palabras: añade más secciones para que sea más escaneable.");
} elseif ($h2Count > 0) {
    $add('Estructura (H2/H3)', 'ok', "$h2Count H2" . ($h3Count ? " y $h3Count H3" : '') . ' — buena jerarquía.');
}

// ── Imágenes ────────────────────────────────────────────────────────────────
if ($imgTotal > 0 && $imgNoAlt > 0) {
    $add('Imágenes', 'warn', "$imgNoAlt de $imgTotal imagen(es) sin texto alternativo (accesibilidad y SEO de imágenes).");
} elseif ($imgTotal > 0) {
    $add('Imágenes', 'ok', "$imgTotal imagen(es), todas con texto alternativo.");
}

// ── Hashtags ─────────────────────────────────────────────────────────────────
$hCount = count($hashtags);
if ($hCount === 0) {
    $add('Hashtags', 'warn', 'Sin hashtags: ayudan a categorizar el post y a compartirlo en redes.');
} elseif ($hCount > 10) {
    $add('Hashtags', 'warn', "$hCount hashtags: con más de 10 puede parecer spam; 3-8 relevantes es suficiente.");
} else {
    $add('Hashtags', 'ok', "$hCount hashtags.");
}

// ── Puntuación global ───────────────────────────────────────────────────────
$weight = ['ok' => 1, 'warn' => 0.5, 'bad' => 0];
$sum = 0; $n = count($checks);
foreach ($checks as $c) $sum += $weight[$c['status']];
$score = $n > 0 ? (int)round(($sum / $n) * 100) : 0;

return bg_action_out(['ok' => true, 'score' => $score, 'checks' => $checks]);
