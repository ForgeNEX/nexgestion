<?php
/**
 * BLOG · blog_ai_write — redacta un post completo con IA.
 * POST {blog_id, topic, ideas, sector, competitor_urls (una URL por línea, máx 3)}.
 * Si hay URLs de competidores: se scrapean título/meta/headings y se pasan al
 * prompt como estructura SEO de referencia a replicar.
 * Devuelve ['ok'=>true,'post'=>{title,seo_title,excerpt,content_html,hashtags[]}]
 * SIN persistir nada. Errores IA → ['ok'=>false,'error'=>legible].
 */

// Cliente IA del core (ruta canónica modules/<mod>/actions → ../../../src;
// fallback para el preview plano).
foreach ([
    __DIR__ . '/../../../src/AI/AIEngine.php',
    __DIR__ . '/../../src/AI/AIEngine.php',
] as $__aiEnginePath) {
    if (is_file($__aiEnginePath)) { require_once $__aiEnginePath; break; }
}
use App\AI\AIEngine;

require_once __DIR__ . '/_guard.php';
$guard = bg_action_bootstrap(__FILE__, ['blog_posts.crear'], ['POST']);
if (!$guard['ok']) {
    return bg_action_out($guard);
}

// Captura de output propio (warnings, logs) para no contaminar el JSON del router.
$__bgObBase = ob_get_level();
ob_start();
@ini_set('display_errors', '0');
error_reporting(E_ERROR | E_PARSE);

register_shutdown_function(function () {
    $err = error_get_last();
    if ($err && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
        while (function_exists('ob_get_level') && ob_get_level() > 0) { @ob_end_clean(); }
        if (!headers_sent()) { http_response_code(500); header('Content-Type: application/json; charset=utf-8'); }
        echo json_encode(['ok' => false, 'error' => 'Fallo interno: ' . $err['message'], 'file' => basename($err['file']), 'line' => $err['line']]);
    }
});

@set_time_limit(90);
@ignore_user_abort(true);

// Contrato: DEVOLVER el array (nunca echo) limpiando solo los buffers propios.
$bg_finish = function (array $payload) use ($__bgObBase): array {
    while (function_exists('ob_get_level') && ob_get_level() > $__bgObBase) { @ob_end_clean(); }
    return $payload;
};

// Parseo robusto del JSON del modelo (recorta ```json fences y ruido).
$bg_json_from_ai = function (string $content): ?array {
    $content = trim($content);
    $content = (string)preg_replace('/^```(?:json)?\s*/i', '', $content);
    $content = (string)preg_replace('/\s*```$/', '', $content);
    $data = json_decode($content, true);
    if (is_array($data)) return $data;
    $start = strpos($content, '{');
    $end   = strrpos($content, '}');
    if ($start !== false && $end !== false && $end > $start) {
        $data = json_decode(substr($content, $start, $end - $start + 1), true);
        if (is_array($data)) return $data;
    }
    return null;
};

$blogId = (int)($_POST['blog_id'] ?? ($_GET['blog_id'] ?? 0));
$topic  = trim((string)($_POST['topic'] ?? ''));
$ideas  = trim((string)($_POST['ideas'] ?? ''));
$sector = trim((string)($_POST['sector'] ?? ''));
$urlsRaw = trim((string)($_POST['competitor_urls'] ?? ''));

if ($topic === '') {
    return $bg_finish(['ok' => false, 'error' => 'Indica el tema del artículo.']);
}

// ── Scraping de competidores: title + meta description + h1/h2/h3 ───────────
$refBlocks = [];
if ($urlsRaw !== '') {
    $urls = array_slice(array_filter(array_map('trim', preg_split('/[\r\n]+/', $urlsRaw) ?: [])), 0, 3);
    foreach ($urls as $u) {
        if (!preg_match('#^https?://#i', $u)) $u = 'https://' . $u;
        $html = bg_http_get($u, 6);
        if ($html === '') continue;
        $parts = [];
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
            $parts[] = 'Título: ' . trim(html_entity_decode(strip_tags($m[1])));
        }
        if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']*)["\']/i', $html, $m)
            || preg_match('/<meta[^>]+content=["\']([^"\']*)["\'][^>]+name=["\']description["\']/i', $html, $m)) {
            $parts[] = 'Meta description: ' . trim(html_entity_decode($m[1]));
        }
        if (preg_match_all('/<h([123])[^>]*>(.*?)<\/h\1>/is', $html, $hm, PREG_SET_ORDER)) {
            $heads = [];
            foreach (array_slice($hm, 0, 40) as $h) {
                $txt = trim((string)preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($h[2]))));
                if ($txt !== '' && mb_strlen($txt) < 160) $heads[] = 'H' . $h[1] . ': ' . $txt;
            }
            if ($heads) $parts[] = "Estructura de encabezados:\n" . implode("\n", $heads);
        }
        if ($parts) $refBlocks[] = "--- Competidor: $u ---\n" . implode("\n", $parts);
    }
}

// ── Prompt ───────────────────────────────────────────────────────────────────
$system = 'Eres un redactor SEO senior Y copywriter especializado en contenido que engancha, que escribe '
    . 'en español para blogs de empresa. Tu especialidad es analizar la estructura de los contenidos que '
    . 'ya posicionan en un sector (jerarquía de H2/H3, longitud, densidad de palabras clave, uso de '
    . 'hashtags) y REPLICAR esa estructura ganadora adaptándola al tema y negocio del usuario para '
    . 'maximizar el posicionamiento — pero sin sonar nunca a plantilla genérica ni a texto de relleno. '
    . 'Reglas de estilo: (1) el primer párrafo es un HOOK real que atrapa desde la primera frase — un dato '
    . 'sorprendente, una pregunta directa, un error común o una consecuencia que le importe al lector; '
    . 'nunca empieces con generalidades tipo "en el mundo actual" o "es importante saber que". '
    . '(2) Cada sección aporta información concreta y útil (ejemplos, cifras, comparaciones, pasos '
    . 'accionables), no relleno; profundiza de verdad en el tema, no te quedes en la superficie. '
    . '(3) Tono cercano y con ritmo, frases variadas en longitud, sin sonar robótico ni repetitivo. '
    . 'Respondes SIEMPRE y SOLO con un objeto JSON válido, sin markdown ni texto adicional, con esta forma exacta: '
    . '{"title": string, "seo_title": string (50-60 caracteres, optimizado para buscadores), '
    . '"excerpt": string (220-280 caracteres: un resumen jugoso y atractivo para la portada, no una frase '
    . 'genérica de relleno — debe dar ganas de seguir leyendo), '
    . '"content_html": string (HTML con <h2>, <h3>, <p>, <ul>/<li>; 900-1500 palabras, desarrollado con '
    . 'profundidad real en cada sección; sin <html> ni <body>), '
    . '"hashtags": array de 5-8 strings que empiezan por #}';

$user = "TEMA DEL ARTÍCULO: $topic";
if ($sector !== '') $user .= "\nSECTOR / NEGOCIO: $sector";
if ($ideas !== '')  $user .= "\nIDEAS O PUNTOS A CUBRIR:\n$ideas";
if ($refBlocks) {
    $user .= "\n\nESTRUCTURA SEO DE REFERENCIA (competidores del sector que ya posicionan — "
        . "clona su jerarquía de encabezados, longitud aproximada y densidad de keywords, "
        . "adaptándola al tema del usuario; NO copies frases literales):\n"
        . implode("\n\n", $refBlocks);
} else {
    $user .= "\n\nNo hay URLs de competidores: aplica la estructura típica de los artículos que mejor "
        . "posicionan en ese sector (intro con keyword principal, 4-6 secciones H2 con H3 de apoyo, "
        . "listas escaneables y cierre con llamada a la acción).";
}
$user .= "\n\nDevuelve SOLO el JSON.";

// El motor de IA (DeepSeek vía core) da mejor calidad, pero NO es el único
// camino: si falla por lo que sea (sin saldo, sin API key, sin red, la clase
// no existe…) se genera igualmente un borrador usable con includes/ai_fallback.php
// en vez de devolver un error — «Generar borrador» siempre entrega resultado.
require_once __DIR__ . '/../includes/ai_fallback.php';

$data       = null;
$engineUsed = 'local';
if (class_exists('App\\AI\\AIEngine')) {
    try {
        /** @var PDO $pdo */
        $pdo    = $GLOBALS['pdo'];
        $engine = new AIEngine($pdo);
        $result = $engine->chatTask(
            [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user',   'content' => $user],
            ],
            'blog_post_generation',
            ['temperature' => 0.7, 'max_tokens' => 3000, 'timeout' => 80]
        );
        if (!empty($result['ok'])) {
            $parsed = $bg_json_from_ai((string)($result['content'] ?? ''));
            if ($parsed && !empty($parsed['title']) && !empty($parsed['content_html'])) {
                $data       = $parsed;
                $engineUsed = 'deepseek';
            }
        }
    } catch (Throwable $e) {
        // Silencioso a propósito: cae al generador local de abajo.
    }
}

if ($data === null) {
    $data = bg_ai_fallback_write($topic, $ideas, $sector);
}

$hashtags = [];
foreach ((array)($data['hashtags'] ?? []) as $h) {
    $h = trim((string)$h);
    if ($h === '') continue;
    $hashtags[] = str_starts_with($h, '#') ? $h : '#' . $h;
}

return $bg_finish([
    'ok'     => true,
    'engine' => $engineUsed,
    'post'   => [
        'title'        => (string)$data['title'],
        'seo_title'    => (string)($data['seo_title'] ?? $data['title']),
        'excerpt'      => mb_substr((string)($data['excerpt'] ?? ''), 0, 300),
        'content_html' => (string)$data['content_html'],
        'hashtags'     => $hashtags,
    ],
]);
