<?php
/** @var PDO $pdo */
// Contrato: la acción DEVUELVE el array de resultado; el router/core lo emite como JSON.
// Carga del cliente IA del core (misma ruta que el resto de módulos, con
// fallback para el entorno de preview plano).
foreach ([
    __DIR__ . '/../../../src/AI/AIEngine.php',
    __DIR__ . '/../../src/AI/AIEngine.php',
] as $__aiEnginePath) {
    if (is_file($__aiEnginePath)) { require_once $__aiEnginePath; break; }
}
use App\AI\AIEngine;

if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $s, string $enc = 'UTF-8'): string { return strtolower($s); }
}

require_once __DIR__ . '/_guard.php';
$guard = email_studio_action_bootstrap(__FILE__, ['email_studio_panel.editar'], ['POST']);
if (!$guard['ok']) {
    return $guard;
}
if (!headers_sent()) { header('Content-Type: application/json; charset=utf-8'); }

$original    = trim((string)($_POST['text'] ?? ''));
$instruction = trim((string)($_POST['instruction'] ?? ''));
$tone        = trim((string)($_POST['tone'] ?? 'professional'));

if ($original === '') {
    return ['ok' => false, 'error' => 'No hay texto para reescribir.'];
}

/**
 * Reescritura local sin IA: interpreta palabras clave de la instrucción y
 * transforma el texto de verdad (acortar, tono urgente/formal/cercano,
 * más persuasivo). Se usa como fallback cuando el motor de IA no responde
 * (p.ej. sin saldo) para que el botón nunca devuelva el texto sin cambios.
 */
function es_local_rewrite(string $text, string $instruction, string $tone): string {
    $sentences = array_values(array_filter(array_map('trim', preg_split('/(?<=[.!?])\s+/', $text))));
    if (empty($sentences)) return $text;

    $instr = mb_strtolower($instruction);
    $wantShort      = (bool)preg_match('/\b(cort|breve|resum|concis|acorta)/u', $instr);
    $wantUrgent     = (bool)preg_match('/\b(urgen|prisa|ya\b|ahora mismo)/u', $instr);
    $wantFormal     = (bool)preg_match('/\b(formal|profesional|serio)/u', $instr);
    $wantFriendly   = (bool)preg_match('/\b(cercan|amigable|cálid|calid|informal|natural)/u', $instr);
    $wantPersuasive = (bool)preg_match('/\b(persuasiv|venta|convenc|conversion|conversión)/u', $instr);
    $wantLong       = (bool)preg_match('/\b(larg|amplía|amplia|extiende|detall)/u', $instr);

    $body = $wantShort ? implode(' ', array_slice($sentences, 0, max(1, (int)ceil(count($sentences) / 2)))) : implode(' ', $sentences);

    $openers = [
        'urgent'    => ['⚡ Sin rodeos: ', '⏰ Directo al grano: ', '🔥 Rápido: '],
        'formal'    => ['En síntesis, ', 'Para resumir, ', 'Concretamente, '],
        'friendly'  => ['Oye, esto es lo importante: ', 'Mira, te lo resumo: ', 'En pocas palabras: '],
        'default'   => ['', '', ''],
    ];
    $closers = [
        'urgent'      => ' No lo dejes pasar.',
        'formal'      => ' Quedamos a su disposición.',
        'friendly'    => ' ¡Gracias por leer hasta aquí!',
        'persuasive'  => ' Merece la pena dar el paso ahora.',
        'default'     => '',
    ];

    $key = $wantUrgent ? 'urgent' : ($wantFormal ? 'formal' : ($wantFriendly ? 'friendly' : 'default'));
    $opener = $openers[$key][array_rand($openers[$key])];
    $closer = $wantPersuasive ? $closers['persuasive'] : ($closers[$key] ?? '');

    if ($wantFormal) {
        $body = str_replace(['¡', '!'], '', $body);
    }
    if ($wantLong && !$wantShort) {
        $extra = [
            'professional' => ' Esto refuerza el valor de la propuesta para quienes buscan resultados medibles.',
            'friendly'     => ' Y sabemos que te va a encantar tanto como a nosotros.',
            'urgent'       => ' Cada día que pasa es una oportunidad menos.',
            'inspirational'=> ' Es el tipo de decisión que marca un antes y un después.',
            'informative'  => ' Iremos compartiendo más detalles próximamente.',
            'luxury'       => ' Un matiz que marca la diferencia entre lo bueno y lo excepcional.',
        ];
        $body .= $extra[$tone] ?? $extra['professional'];
    }

    $result = trim($opener . $body . $closer);
    return $result !== '' ? $result : $text;
}

try {
    if (!class_exists('App\\AI\\AIEngine')) {
        throw new RuntimeException('AIEngine del core no disponible');
    }
    $engine   = new AIEngine($pdo);
    $messages = [
        ['role' => 'system', 'content' => 'Eres un experto en copywriting. Reescribe el texto según las instrucciones del usuario. Devuelve SOLO el texto reescrito, sin explicaciones, sin markdown, sin comillas.'],
        ['role' => 'user',   'content' => "Texto original: {$original}\nInstrucción: {$instruction}\nTono deseado: {$tone}\nReescribe el texto:"],
    ];
    $aiResult = $engine->chatTask($messages, 'summary', ['temperature' => 0.7, 'max_tokens' => 500, 'timeout' => 20]);
    if ($aiResult['ok'] && trim($aiResult['content']) !== '') {
        return ['ok' => true, 'original' => $original, 'rewritten' => trim($aiResult['content']), 'used_ai' => true];
    }
    $rewritten = es_local_rewrite($original, $instruction, $tone);
    return ['ok' => true, 'original' => $original, 'rewritten' => $rewritten, 'used_ai' => false];
} catch (Throwable $e) {
    error_log('email_studio rewrite_block error: ' . $e->getMessage());
    $rewritten = es_local_rewrite($original, $instruction, $tone);
    return ['ok' => true, 'original' => $original, 'rewritten' => $rewritten, 'used_ai' => false];
}
