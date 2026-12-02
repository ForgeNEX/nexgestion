<?php
/**
 * gobp_pre_precio_mercado · Pregunta a la IA (DeepSeek vía \App\AI\AIEngine) una
 * estimación ORIENTATIVA del precio de mercado actual (España) de una partida a
 * partir de su descripción, unidad y tipo de obra. Es una OPINIÓN externa de la
 * IA, no una fuente de la cascada de precios reales del motor (proveedor →
 * catálogo → histórico → banco → manual): se etiqueta siempre como estimación
 * a revisar y nunca se aplica sola. Honesto: si la IA no está disponible
 * (sin API key o sin saldo) lo dice, no inventa un precio.
 */

require_once __DIR__ . '/_guard.php';
$__guard = gob_presupuestos_action_bootstrap(__FILE__, ['gobp_presupuesto_form.crear'], ['POST']);
if (!$__guard['ok']) {
    return $__guard;
}
require_once __DIR__ . '/../lib.php';

$descripcion = trim((string)($_POST['descripcion'] ?? ''));
$unidad      = trim((string)($_POST['unidad'] ?? 'ud'));
$tipoObra    = trim((string)($_POST['tipo_obra'] ?? ''));

if ($descripcion === '') {
    return gob_action_respond(['ok' => false, 'msg' => 'Describe la partida (material, calidad, dimensiones…) para poder estimarla.', 'type' => 'error']);
}
if (!gobp_ai_available()) {
    return gob_action_respond(['ok' => false, 'type' => 'warning',
        'msg' => 'La IA no está disponible ahora mismo (sin clave configurada o sin saldo). No se ha inventado ningún precio: consulta el Banco de precios o pide tarifa real a un proveedor.']);
}

$uniLabel = gobp_unidades()[$unidad]['label'] ?? $unidad;
$sys = "Eres un experto en presupuestos de construcción y reformas en España. Te piden una estimación "
     . "ORIENTATIVA de precio de mercado actual (materiales + mano de obra si aplica) de una partida. "
     . "Sé honesto: si el precio depende mucho de la marca/calidad/zona dilo en el texto. No inventes cifras "
     . "absurdas; da un rango realista de mercado español actual. Responde EXCLUSIVAMENTE con un JSON válido "
     . "(sin texto fuera del JSON): {\"precio_min\":numero,\"precio_max\":numero,\"nota\":\"string breve (máx 200 caracteres) con matices/factores de variación\"}. "
     . "Los precios son EUR por " . $uniLabel . ", sin IVA.";
$user = 'Partida: ' . $descripcion . ($tipoObra !== '' ? ("\nTipo de obra: " . gobp_engine_tipo_obra_label($tipoObra)) : '');

$res = gobp_ai_llm([
    ['role' => 'system', 'content' => $sys],
    ['role' => 'user', 'content' => $user],
]);

if (!$res['ok']) {
    return gob_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'No se pudo consultar a la IA: ' . ($res['error'] ?? 'error desconocido') . '. No se ha inventado ningún precio.']);
}

$texto = trim($res['content']);
if (preg_match('/```(?:json)?\s*(.+?)```/is', $texto, $m)) $texto = trim($m[1]);
$data = json_decode($texto, true);
if (!is_array($data)) {
    $a = strpos($texto, '{'); $b = strrpos($texto, '}');
    if ($a !== false && $b !== false && $b > $a) $data = json_decode(substr($texto, $a, $b - $a + 1), true);
}
if (!is_array($data) || !isset($data['precio_min']) || !isset($data['precio_max'])) {
    return gob_action_respond(['ok' => false, 'type' => 'error',
        'msg' => 'La IA respondió en un formato inesperado. Inténtalo de nuevo o afina la descripción.']);
}

$min = round((float)$data['precio_min'], 2);
$max = round((float)$data['precio_max'], 2);
if ($min > $max) [$min, $max] = [$max, $min];
$nota = trim((string)($data['nota'] ?? ''));
if (mb_strlen($nota) > 250) $nota = mb_substr($nota, 0, 250) . '…';

gob_audit('presupuestos', 'gob_presupuestos', 0, 'precio_ia', 'partida', null, $descripcion . ' → ' . $min . '-' . $max . ' €/' . $unidad);

return gob_action_respond([
    'ok'        => true,
    'precio_min' => $min,
    'precio_max' => $max,
    'nota'       => $nota,
    'msg'        => 'Estimación de la IA: ' . gob_money($min) . ' – ' . gob_money($max) . ' / ' . $uniLabel . '. Es orientativa, no una fuente verificada: revísala antes de usarla.',
]);
