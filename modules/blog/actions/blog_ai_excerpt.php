<?php
/**
 * BLOG · blog_ai_excerpt — genera el extracto/resumen para la portada.
 * POST {content} → ['ok'=>true,'excerpt'=>string (máx 160 caracteres)].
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

$content = trim(strip_tags((string)($_POST['content'] ?? '')));
if ($content === '') {
    return $bg_finish(['ok' => false, 'error' => 'Escribe primero el contenido del post.']);
}
$content = mb_substr($content, 0, 6000);

$system = 'Eres un editor de contenidos en español. Resumes artículos de blog en un extracto atractivo '
    . 'para la portada: máximo 160 caracteres, que enganche y dé ganas de leer, sin comillas ni emojis. '
    . 'Respondes SIEMPRE y SOLO con JSON válido: {"excerpt": string}';

$user = "CONTENIDO DEL POST:\n" . $content . "\n\nDevuelve SOLO el JSON.";

// Igual que blog_ai_write: si el motor externo falla por lo que sea, se
// genera el extracto con includes/ai_fallback.php en vez de dar un error.
require_once __DIR__ . '/../includes/ai_fallback.php';

$excerpt    = '';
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
            'blog_excerpt',
            ['temperature' => 0.6, 'max_tokens' => 200, 'timeout' => 40]
        );
        if (!empty($result['ok'])) {
            $parsed = $bg_json_from_ai((string)($result['content'] ?? ''));
            $cand   = trim((string)($parsed['excerpt'] ?? ''));
            if ($cand !== '') { $excerpt = $cand; $engineUsed = 'deepseek'; }
        }
    } catch (Throwable $e) {
        // Silencioso a propósito: cae al generador local de abajo.
    }
}

if ($excerpt === '') {
    $fallback = bg_ai_fallback_excerpt($content);
    $excerpt  = $fallback['excerpt'];
}

return $bg_finish(['ok' => true, 'engine' => $engineUsed, 'excerpt' => mb_substr($excerpt, 0, 300)]);
