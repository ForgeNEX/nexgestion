<?php
/**
 * BLOG · blog_ai_seo — sugiere título SEO y hashtags a partir del contenido.
 * POST {title, content} → ['ok'=>true,'seo_title'=>string,'hashtags'=>string[]].
 */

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

$bg_finish = function (array $payload) use ($__bgObBase): array {
    while (function_exists('ob_get_level') && ob_get_level() > $__bgObBase) { @ob_end_clean(); }
    return $payload;
};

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

$title   = trim((string)($_POST['title'] ?? ''));
$content = trim(strip_tags((string)($_POST['content'] ?? '')));
if ($title === '' && $content === '') {
    return $bg_finish(['ok' => false, 'error' => 'Escribe primero el título o el contenido del post.']);
}
$content = mb_substr($content, 0, 6000);

$system = 'Eres un consultor SEO senior en español. A partir del borrador de un post de blog, propones '
    . 'un título optimizado para buscadores (50-60 caracteres, con la keyword principal al inicio, '
    . 'alineado con lo que ya posiciona en ese sector) y hashtags relevantes. '
    . 'Respondes SIEMPRE y SOLO con JSON válido: {"seo_title": string, "hashtags": array de 5-8 strings que empiezan por #}';

$user = "TÍTULO ACTUAL: " . ($title !== '' ? $title : '(sin título)') . "\n\nCONTENIDO:\n" . ($content !== '' ? $content : '(sin contenido)') . "\n\nDevuelve SOLO el JSON.";

// Igual que blog_ai_write: si el motor externo falla por lo que sea, se
// genera la sugerencia con includes/ai_fallback.php en vez de dar un error.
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
            'blog_seo_suggest',
            ['temperature' => 0.5, 'max_tokens' => 500, 'timeout' => 45]
        );
        if (!empty($result['ok'])) {
            $parsed = $bg_json_from_ai((string)($result['content'] ?? ''));
            if ($parsed && !empty($parsed['seo_title'])) {
                $data       = $parsed;
                $engineUsed = 'deepseek';
            }
        }
    } catch (Throwable $e) {
        // Silencioso a propósito: cae al generador local de abajo.
    }
}

if ($data === null) {
    $data = bg_ai_fallback_seo($title, $content);
}

$hashtags = [];
foreach ((array)($data['hashtags'] ?? []) as $h) {
    $h = trim((string)$h);
    if ($h === '') continue;
    $hashtags[] = str_starts_with($h, '#') ? $h : '#' . $h;
}

return $bg_finish([
    'ok'        => true,
    'engine'    => $engineUsed,
    'seo_title' => (string)$data['seo_title'],
    'hashtags'  => $hashtags,
]);
